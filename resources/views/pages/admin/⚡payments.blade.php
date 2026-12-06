<?php

use App\Enums\AccountPermission;
use App\Models\PaymentGateway;
use App\Services\Payments\PaymentGatewayManager;
use App\Support\Seo;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::admin.dashboard')] #[Title('Payment Gateways')] class extends Component
{
    public string $editingDriver = '';

    public bool $isEnabled = false;

    public string $mode = 'live';

    public string $currenciesCsv = 'USD';

    /** @var array<string, string> */
    public array $publicFields = [];

    /** @var array<string, string> */
    public array $secretFields = [];

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermission(AccountPermission::ConfigurePayments), 403);
    }

    public function mount(): void
    {
        app(Seo::class)->set([
            'title' => 'Payment Gateways',
            'noindex' => true,
        ]);
    }

    /**
     * @return Collection<int, PaymentGateway>
     */
    #[Computed]
    public function gateways(): Collection
    {
        $manager = app(PaymentGatewayManager::class);

        return PaymentGateway::query()
            ->orderBy('sort_order')
            ->get()
            ->filter(fn (PaymentGateway $gw): bool => $manager->hasDriver($gw->driver))
            ->values();
    }

    /**
     * @return array<string, list<string>>
     */
    #[Computed]
    public function readiness(): array
    {
        return app(PaymentGatewayManager::class)->readinessReport($this->gateways);
    }

    public function editGateway(string $driver): void
    {
        $gateway = PaymentGateway::query()->where('driver', $driver)->firstOrFail();

        $this->resetErrorBag();
        $this->editingDriver = $gateway->driver;
        $this->isEnabled = $gateway->is_enabled;
        $this->mode = $gateway->driver === 'manual' ? 'live' : $gateway->mode;
        $this->currenciesCsv = implode(', ', $gateway->supported_currencies);
        $this->publicFields = [];
        $this->secretFields = [];

        foreach ($this->schemaFor($driver)['public'] as $field => $meta) {
            $this->publicFields[$field] = (string) ($gateway->public_config[$field] ?? '');
        }

        // Never populate secret inputs with decrypted values; leave blank to keep existing.
        foreach ($this->schemaFor($driver)['secret'] as $field => $meta) {
            $this->secretFields[$field] = '';
        }
    }

    public function closeEditor(): void
    {
        $this->resetErrorBag();
        $this->editingDriver = '';
        $this->publicFields = [];
        $this->secretFields = [];
    }

    public function toggleGateway(string $driver, PaymentGatewayManager $manager): void
    {
        $gateway = PaymentGateway::query()->where('driver', $driver)->firstOrFail();
        $targetState = ! $gateway->is_enabled;

        if ($targetState) {
            $issues = $manager->readinessErrors($gateway);

            if ($issues !== []) {
                $this->editGateway($driver);
                $this->isEnabled = true;
                $this->addError('isEnabled', implode(' ', $issues));
                Flux::toast(
                    variant: 'danger',
                    text: __('Configure required credentials before enabling :name.', ['name' => $gateway->display_name]),
                );

                return;
            }
        }

        $gateway->forceFill(['is_enabled' => $targetState])->save();

        Log::info('commerce.gateway_toggled', [
            'driver' => $driver,
            'is_enabled' => $gateway->is_enabled,
            'actor_id' => auth()->id(),
        ]);

        unset($this->gateways, $this->readiness);
        Flux::toast(
            variant: 'success',
            text: $gateway->is_enabled
                ? __(':name enabled for live checkout.', ['name' => $gateway->display_name])
                : __(':name disabled.', ['name' => $gateway->display_name]),
        );
    }

    public function saveGateway(PaymentGatewayManager $manager): void
    {
        $gateway = PaymentGateway::query()->where('driver', $this->editingDriver)->firstOrFail();

        $this->validate([
            'mode' => ['required', 'in:sandbox,live'],
            'currenciesCsv' => ['required', 'string', 'max:60'],
        ]);

        $currencies = array_values(array_unique(array_filter(array_map(
            fn (string $c): string => strtoupper(trim($c)),
            explode(',', $this->currenciesCsv),
        ), fn (string $c): bool => in_array($c, ['USD', 'BDT', 'EUR', 'GBP'], true))));

        if ($currencies === []) {
            $currencies = ['USD'];
        }

        $publicConfig = $gateway->public_config ?? [];
        foreach ($this->schemaFor($gateway->driver)['public'] as $field => $meta) {
            $publicConfig[$field] = trim((string) ($this->publicFields[$field] ?? ''));
        }

        $secretConfig = $gateway->secret_config ?? [];
        foreach ($this->schemaFor($gateway->driver)['secret'] as $field => $meta) {
            $incoming = trim((string) ($this->secretFields[$field] ?? ''));
            if ($incoming !== '') {
                $secretConfig[$field] = $incoming;
            }
        }

        $effectiveMode = $gateway->driver === 'manual' ? 'live' : $this->mode;

        // Validate readiness against the candidate configuration BEFORE saving.
        $candidate = clone $gateway;
        $candidate->forceFill([
            'mode' => $effectiveMode,
            'supported_currencies' => $currencies,
            'public_config' => $publicConfig,
            'secret_config' => $secretConfig,
        ]);

        $issues = $manager->readinessErrors($candidate);

        if ($this->isEnabled && $issues !== []) {
            $this->addError('isEnabled', implode(' ', $issues));
            Flux::toast(
                variant: 'danger',
                text: __('Cannot enable :name until all required credentials pass validation.', ['name' => $gateway->display_name]),
            );

            return;
        }

        $gateway->forceFill([
            'is_enabled' => $this->isEnabled,
            'mode' => $effectiveMode,
            'supported_currencies' => $currencies,
            'public_config' => $publicConfig,
            'secret_config' => $secretConfig,
            'last_verified_at' => $issues === [] ? now() : null,
        ])->save();

        Log::info('commerce.gateway_configured', [
            'driver' => $gateway->driver,
            'mode' => $gateway->mode,
            'is_enabled' => $gateway->is_enabled,
            'ready' => $issues === [],
            'actor_id' => auth()->id(),
        ]);

        $this->closeEditor();
        unset($this->gateways, $this->readiness);
        Flux::toast(variant: 'success', text: __(':name configuration saved (secrets encrypted at rest).', ['name' => $gateway->display_name]));
    }

    /**
     * Field definitions per real payment gateway driver.
     *
     * @return array{public: array<string, string>, secret: array<string, string>}
     */
    public function schemaFor(string $driver): array
    {
        return match ($driver) {
            'stripe' => [
                'public' => ['publishable_key' => 'Publishable Key (pk_live_... or pk_test_...)'],
                'secret' => ['secret_key' => 'Secret Key (sk_live_... or sk_test_...)', 'webhook_secret' => 'Webhook Signing Secret (whsec_...)'],
            ],
            'sslcommerz' => [
                'public' => ['store_id' => 'SSLCommerz Store ID'],
                'secret' => ['store_password' => 'SSLCommerz Store Password'],
            ],
            'bkash' => [
                'public' => ['app_key' => 'bKash App Key', 'username' => 'Merchant Username'],
                'secret' => ['app_secret' => 'bKash App Secret', 'password' => 'Merchant Password'],
            ],
            'nagad' => [
                'public' => ['merchant_id' => 'Nagad Merchant ID', 'merchant_number' => 'Merchant Account Number'],
                'secret' => ['merchant_private_key' => 'Merchant Private Key (PEM)', 'nagad_public_key' => 'Nagad Public Key (PEM)'],
            ],
            'manual' => [
                'public' => ['instructions' => 'Customer Bank / bKash / Nagad Transfer Instructions'],
                'secret' => [],
            ],
            default => [
                'public' => [],
                'secret' => [],
            ],
        };
    }
}; ?>

<div>
    <x-app.ui.header
        eyebrow="Admin Console"
        title="Payment Gateways"
        description="Configure real payment providers with AES-256 encrypted secrets and cryptographic webhook verification. Gateways remain disabled until valid credentials are saved."
        :breadcrumbs="[
            ['label' => 'Admin Console', 'href' => route('admin.dashboard')],
            ['label' => 'Settings', 'href' => route('admin.settings')],
            ['label' => 'Payment Gateways'],
        ]"
    />

    <x-app.ui.body>
        <div class="mb-6 rounded-lg border border-sui-hairline bg-sui-surface-subtle p-4 text-xs leading-relaxed text-sui-body">
            <span class="font-mono font-semibold uppercase tracking-wider text-sui-ink">{{ __('Strict production policy:') }}</span>
            {{ __('No simulated or fake gateways exist in this application. Every payment provider starts disabled and can only be enabled after its required API keys, PEM certificates, or bank instructions pass driver validation.') }}
        </div>

        <div class="grid gap-5 lg:grid-cols-2">
            @foreach ($this->gateways as $gw)
                @php
                    $issues = $this->readiness[$gw->driver] ?? [];
                    $isReady = $issues === [];
                    $schema = $this->schemaFor($gw->driver);
                @endphp
                <div wire:key="admin-gw-{{ $gw->driver }}" class="sui-card flex flex-col justify-between p-5">
                    <div>
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <h2 class="text-base font-semibold text-sui-ink">{{ $gw->display_name }}</h2>
                                    <span @class([
                                        'sui-chip-success' => $gw->is_enabled && $isReady,
                                        'sui-chip-warning' => ! $gw->is_enabled && $isReady,
                                        'sui-chip-neutral' => ! $isReady,
                                    ])>
                                        @if ($gw->is_enabled && $isReady)
                                            {{ __('Enabled') }}
                                        @elseif ($isReady)
                                            {{ __('Ready (Disabled)') }}
                                        @else
                                            {{ __('Not configured') }}
                                        @endif
                                    </span>
                                    <span class="rounded border border-sui-hairline px-2 py-0.5 font-mono text-2xs uppercase text-sui-muted">
                                        {{ $gw->mode === 'live' ? __('Live API') : __('Provider Test API') }}
                                    </span>
                                </div>
                                <p class="mt-2 text-xs leading-relaxed text-sui-body">{{ $gw->description }}</p>
                            </div>
                        </div>

                        <div class="mt-4 space-y-1.5 font-mono text-2xs text-sui-muted">
                            <p>{{ __('Currencies:') }} <span class="text-sui-ink">{{ implode(', ', $gw->supported_currencies) }}</span></p>
                            @if ($gw->driver !== 'manual')
                                <p class="break-all">
                                    {{ __('Webhook (POST):') }} <span class="text-sui-ink">{{ route('webhooks.payments', ['driver' => $gw->driver]) }}</span>
                                </p>
                            @endif
                            @if (in_array($gw->driver, ['bkash', 'nagad'], true))
                                <p class="break-all">
                                    {{ __('Callback (GET):') }} <span class="text-sui-ink">{{ route('payments.callback', ['driver' => $gw->driver]) }}</span>
                                </p>
                            @endif
                            @if ($schema['secret'] !== [])
                                <p>
                                    {{ __('Encrypted secrets:') }}
                                    @foreach ($schema['secret'] as $key => $label)
                                        <span class="{{ $gw->hasSecret($key) ? 'text-signal-600 dark:text-signal-400' : 'text-amber-600 dark:text-amber-400' }}">
                                            {{ $key }}={{ $gw->hasSecret($key) ? 'saved' : 'unset' }}
                                        </span>@if (! $loop->last), @endif
                                    @endforeach
                                </p>
                            @endif
                        </div>

                        @if ($issues !== [])
                            <ul class="mt-3 space-y-1 rounded-md border border-amber-300/60 bg-amber-50/60 p-3 text-xs text-amber-900 dark:border-amber-800/60 dark:bg-amber-950/30 dark:text-amber-200">
                                @foreach ($issues as $issue)
                                    <li>&bull; {{ $issue }}</li>
                                @endforeach
                            </ul>
                        @else
                            <p class="mt-3 font-mono text-2xs text-signal-700 dark:text-signal-400">
                                &#10003; {{ __('Credentials verified and ready for checkout.') }}
                            </p>
                        @endif
                    </div>

                    <div class="mt-5 flex flex-wrap items-center justify-between gap-2 border-t border-sui-hairline pt-4">
                        <button
                            type="button"
                            wire:click="toggleGateway('{{ $gw->driver }}')"
                            class="sui-focus rounded-md border border-sui-hairline px-3 py-1.5 text-xs font-medium text-sui-body hover:text-sui-ink"
                        >
                            {{ $gw->is_enabled ? __('Disable') : __('Enable') }}
                        </button>

                        <button
                            type="button"
                            wire:click="editGateway('{{ $gw->driver }}')"
                            class="sui-focus rounded-md bg-sui-accent px-3.5 py-1.5 text-xs font-semibold text-sui-ink-on-accent"
                        >
                            {{ __('Configure') }}
                        </button>
                    </div>
                </div>
            @endforeach
        </div>

        @if ($editingDriver !== '')
            @php($schema = $this->schemaFor($editingDriver))
            <x-app.ui.section
                :title="'Configure '.strtoupper($editingDriver)"
                description="Secrets are stored encrypted via AES-256-CBC and are never returned raw after saving. Leave secret fields blank to keep existing saved credentials."
                icon="key"
            >
                <form wire:submit="saveGateway" class="space-y-4">
                    @error('isEnabled')
                        <div role="alert" class="rounded-md border border-red-300 bg-red-50 px-4 py-3 text-xs font-medium text-red-800 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-200">
                            {{ $message }}
                        </div>
                    @enderror

                    <div class="grid gap-4 sm:grid-cols-3">
                        <label class="flex items-center gap-2 text-sm text-sui-ink">
                            <input type="checkbox" wire:model="isEnabled" class="accent-signal-600" />
                            <span>{{ __('Enable for checkout') }}</span>
                        </label>

                        @if ($editingDriver !== 'manual')
                            <div>
                                <label for="gw-mode" class="sui-label">{{ __('Provider API environment') }}</label>
                                <select id="gw-mode" wire:model="mode" class="sui-control mt-1 w-full">
                                    <option value="live">{{ __('Live (Production API)') }}</option>
                                    <option value="sandbox">{{ __('Test (Provider Sandbox API)') }}</option>
                                </select>
                            </div>
                        @endif

                        <div>
                            <label for="gw-curr" class="sui-label">{{ __('Currencies (CSV)') }}</label>
                            <input id="gw-curr" type="text" wire:model="currenciesCsv" class="sui-control mt-1 w-full font-mono text-xs" />
                        </div>
                    </div>

                    @foreach ($schema['public'] as $field => $label)
                        <div>
                            <label for="pub-{{ $field }}" class="sui-label">{{ $label }}</label>
                            @if ($field === 'instructions')
                                <textarea id="pub-{{ $field }}" rows="4" wire:model="publicFields.{{ $field }}" placeholder="{{ __('Enter your real bank account, bKash, or Nagad merchant payment instructions...') }}" class="sui-control mt-1 w-full text-xs"></textarea>
                            @else
                                <input id="pub-{{ $field }}" type="text" wire:model="publicFields.{{ $field }}" class="sui-control mt-1 w-full font-mono text-xs" />
                            @endif
                        </div>
                    @endforeach

                    @foreach ($schema['secret'] as $field => $label)
                        <div>
                            <label for="sec-{{ $field }}" class="sui-label">{{ $label }} <span class="text-sui-muted">({{ __('encrypted') }})</span></label>
                            @if (in_array($field, ['merchant_private_key', 'nagad_public_key'], true))
                                <textarea id="sec-{{ $field }}" rows="4" autocomplete="off" wire:model="secretFields.{{ $field }}" placeholder="{{ __('Paste PEM key block or leave blank to keep existing saved key') }}" class="sui-control mt-1 w-full font-mono text-xs"></textarea>
                            @else
                                <input id="sec-{{ $field }}" type="password" autocomplete="new-password" wire:model="secretFields.{{ $field }}" placeholder="{{ __('Enter real secret or leave blank to keep existing') }}" class="sui-control mt-1 w-full font-mono text-xs" />
                            @endif
                        </div>
                    @endforeach

                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" wire:click="closeEditor" class="rounded-md border border-sui-hairline px-4 py-2 text-xs font-medium text-sui-body">
                            {{ __('Cancel') }}
                        </button>
                        <button type="submit" class="rounded-md bg-sui-accent px-4 py-2 text-xs font-semibold text-sui-ink-on-accent">
                            {{ __('Save configuration') }}
                        </button>
                    </div>
                </form>
            </x-app.ui.section>
        @endif
    </x-app.ui.body>
</div>
