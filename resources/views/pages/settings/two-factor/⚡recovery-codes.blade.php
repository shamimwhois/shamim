<?php

use Flux\Flux;
use Illuminate\Support\Facades\Log;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    /** @var array<int, string> */
    #[Locked]
    public array $recoveryCodes = [];

    #[Locked]
    public bool $revealed = false;

    /**
     * Decrypt and show the recovery codes only on explicit user action.
     */
    public function reveal(): void
    {
        $this->loadRecoveryCodes();
        $this->revealed = true;
    }

    /**
     * Purge decrypted recovery codes from component state and DOM.
     */
    public function hide(): void
    {
        $this->recoveryCodes = [];
        $this->revealed = false;
        $this->resetErrorBag('recoveryCodes');
    }

    /**
     * Generate new recovery codes for the user.
     */
    public function regenerateRecoveryCodes(GenerateNewRecoveryCodes $generateNewRecoveryCodes): void
    {
        $user = auth()->user();

        if (! $user->hasEnabledTwoFactorAuthentication()) {
            return;
        }

        $generateNewRecoveryCodes($user);

        Log::info('user.recovery_codes_regenerated', ['user_id' => $user->id]);

        $this->loadRecoveryCodes();
        $this->revealed = true;

        Flux::toast(variant: 'success', text: __('New recovery codes generated.'));
    }

    /**
     * Load the recovery codes for the user.
     */
    private function loadRecoveryCodes(): void
    {
        $user = auth()->user()?->fresh();

        if ($user && $user->hasEnabledTwoFactorAuthentication() && $user->two_factor_recovery_codes) {
            try {
                $decoded = json_decode(decrypt($user->two_factor_recovery_codes), true);
                $this->recoveryCodes = is_array($decoded) ? array_values(array_filter($decoded, 'is_string')) : [];
            } catch (Throwable $e) {
                report($e);
                $this->addError('recoveryCodes', __('Failed to load recovery codes.'));

                $this->recoveryCodes = [];
            }
        }
    }
}; ?>

<div
    class="space-y-6 rounded-xl border border-ink-200 py-6 dark:border-ink-800"
    wire:cloak
>
    <div class="space-y-2 px-6">
        <div class="flex items-center gap-2">
            <flux:icon.lock-closed variant="outline" class="size-4 text-ink-500 dark:text-ink-400" />
            <flux:heading size="lg" level="3">{{ __('2FA recovery codes') }}</flux:heading>
        </div>
        <flux:text variant="subtle">
            {{ __('Recovery codes let you regain access if you lose your 2FA device. Store them in a secure password manager.') }}
        </flux:text>
    </div>

    <div class="px-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            @if (! $revealed)
                <flux:button
                    icon="eye"
                    icon:variant="outline"
                    variant="primary"
                    wire:click="reveal"
                    aria-expanded="false"
                    aria-controls="recovery-codes-section"
                >
                    {{ __('View recovery codes') }}
                </flux:button>
            @else
                <flux:button
                    icon="eye-slash"
                    icon:variant="outline"
                    variant="primary"
                    wire:click="hide"
                    aria-expanded="true"
                    aria-controls="recovery-codes-section"
                >
                    {{ __('Hide recovery codes') }}
                </flux:button>

                <flux:button
                    icon="arrow-path"
                    variant="filled"
                    wire:click="regenerateRecoveryCodes"
                    wire:confirm="{{ __('Regenerate recovery codes? Existing unused codes will stop working immediately.') }}"
                >
                    {{ __('Regenerate codes') }}
                </flux:button>
            @endif
        </div>

        @if ($revealed)
            <div
                id="recovery-codes-section"
                class="relative mt-4 space-y-3 overflow-hidden"
            >
                @error('recoveryCodes')
                    <flux:callout variant="danger" icon="x-circle" heading="{{ $message }}" />
                @enderror

                @if (filled($recoveryCodes))
                    <div
                        class="grid gap-1.5 rounded-lg border border-ink-200 bg-ink-50 p-4 font-mono text-sm text-ink-900 dark:border-ink-800 dark:bg-ink-900 dark:text-ink-100"
                        role="list"
                        aria-label="{{ __('Recovery codes') }}"
                    >
                        @foreach ($recoveryCodes as $code)
                            <div
                                wire:key="recovery-code-{{ $loop->index }}"
                                role="listitem"
                                class="select-text"
                                wire:loading.class="opacity-50"
                            >
                                {{ $code }}
                            </div>
                        @endforeach
                    </div>
                    <flux:text variant="subtle" class="text-xs">
                        {{ __('Each recovery code can be used once to access your account and will be removed after use. If you need more, click Regenerate codes above.') }}
                    </flux:text>
                @endif
            </div>
        @endif
    </div>
</div>
