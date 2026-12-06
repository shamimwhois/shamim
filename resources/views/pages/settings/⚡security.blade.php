<?php

use App\Concerns\PasswordValidationRules;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Laravel\Passkeys\Actions\DeletePasskey;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
/* @chisel-passkeys */
use Livewire\Attributes\Title;
/* @end-chisel-passkeys */
/* @chisel-2fa */
use Livewire\Component;

/* @end-chisel-2fa */

new #[Title('Security settings')] class extends Component
{
    use PasswordValidationRules;

    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    /* @chisel-2fa */
    #[Locked]
    public bool $canManageTwoFactor = false;

    #[Locked]
    public bool $twoFactorEnabled = false;

    #[Locked]
    public bool $requiresConfirmation = false;
    /* @end-chisel-2fa */

    /* @chisel-passkeys */
    #[Locked]
    public bool $canManagePasskeys = false;

    /** @var array<int, array{id: int, name: string, authenticator: ?string, created_at_diff: string, last_used_at_diff: ?string}> */
    #[Locked]
    public array $passkeys = [];

    public bool $showDeleteModal = false;

    #[Locked]
    public ?int $deletingPasskeyId = null;

    #[Locked]
    public string $deletingPasskeyName = '';
    /* @end-chisel-passkeys */

    /**
     * Mount the component.
     */
    public function mount(DisableTwoFactorAuthentication $disableTwoFactorAuthentication): void
    {
        /* @chisel-2fa */
        $this->canManageTwoFactor = Features::canManageTwoFactorAuthentication();

        if ($this->canManageTwoFactor) {
            if (Fortify::confirmsTwoFactorAuthentication() && is_null(auth()->user()->two_factor_confirmed_at)) {
                $disableTwoFactorAuthentication(auth()->user());
            }

            $this->twoFactorEnabled = auth()->user()->hasEnabledTwoFactorAuthentication();
            $this->requiresConfirmation = Features::optionEnabled(Features::twoFactorAuthentication(), 'confirm');
        }
        /* @end-chisel-2fa */

        /* @chisel-passkeys */
        $this->canManagePasskeys = Features::canManagePasskeys();

        if ($this->canManagePasskeys) {
            $this->loadPasskeys();
        }
        /* @end-chisel-passkeys */
    }

    /**
     * Update the password for the currently authenticated user.
     */
    public function updatePassword(): void
    {
        $user = Auth::user();
        $rateKey = 'password-update:'.$user->id;

        if (RateLimiter::tooManyAttempts($rateKey, 5)) {
            $seconds = RateLimiter::availableIn($rateKey);
            $this->reset('current_password', 'password', 'password_confirmation');
            $this->addError('current_password', __('Too many password attempts. Please try again in :seconds seconds.', ['seconds' => $seconds]));

            return;
        }

        try {
            $validated = $this->validate([
                'current_password' => $this->currentPasswordRules(),
                'password' => $this->passwordRules(),
            ]);
        } catch (ValidationException $e) {
            RateLimiter::hit($rateKey, 300);
            $this->reset('current_password', 'password', 'password_confirmation');

            throw $e;
        }

        RateLimiter::clear($rateKey);

        $user->forceFill([
            'password' => $validated['password'],
            'remember_token' => Str::random(60),
        ])->save();

        // Keep the current session authenticated against the new password hash
        // and invalidate any other active sessions for this account.
        $currentSessionId = null;

        if (request()->hasSession()) {
            request()->session()->put('password_hash_web', $user->getAuthPassword());
            $currentSessionId = request()->session()->getId();
        }

        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $user->getAuthIdentifier())
                ->when($currentSessionId !== null, fn ($q) => $q->where('id', '!=', $currentSessionId))
                ->delete();
        }

        Log::info('user.password_changed', ['user_id' => $user->id]);

        $this->reset('current_password', 'password', 'password_confirmation');

        Flux::toast(variant: 'success', text: __('Password updated. Other sessions were signed out.'));
    }

    /* @chisel-passkeys */
    /**
     * Load the user's passkeys.
     */
    public function loadPasskeys(): void
    {
        $this->passkeys = auth()->user()->passkeys()
            ->select(['id', 'name', 'credential', 'created_at', 'last_used_at'])
            ->latest()
            ->get()
            ->map(fn ($passkey) => [
                'id' => $passkey->id,
                'name' => $passkey->name,
                'authenticator' => $passkey->authenticator,
                'created_at_diff' => $passkey->created_at->diffForHumans(),
                'last_used_at_diff' => $passkey->last_used_at?->diffForHumans(),
            ])
            ->toArray();
    }

    /**
     * Show the delete confirmation modal.
     */
    public function confirmDelete(int $passkeyId): void
    {
        abort_unless($this->canManagePasskeys, 403);

        $passkey = auth()->user()->passkeys()->findOrFail($passkeyId);

        $this->deletingPasskeyId = $passkey->id;
        $this->deletingPasskeyName = $passkey->name;
        $this->showDeleteModal = true;
    }

    /**
     * Delete the passkey.
     */
    public function deletePasskey(DeletePasskey $deletePasskey): void
    {
        abort_unless($this->canManagePasskeys, 403);

        if (! $this->deletingPasskeyId) {
            return;
        }

        $passkey = auth()->user()->passkeys()->findOrFail($this->deletingPasskeyId);

        $deletePasskey(auth()->user(), $passkey);

        Log::info('user.passkey_deleted', [
            'user_id' => auth()->id(),
            'passkey_id' => $passkey->id,
        ]);

        $this->closeDeleteModal();
        $this->loadPasskeys();

        Flux::toast(variant: 'success', text: __('Passkey removed.'));
    }

    /**
     * Close the delete confirmation modal.
     */
    public function closeDeleteModal(): void
    {
        $this->showDeleteModal = false;
        $this->deletingPasskeyId = null;
        $this->deletingPasskeyName = '';
    }
    /* @end-chisel-passkeys */

    /* @chisel-2fa */
    /**
     * Handle the two-factor authentication enabled event.
     */
    #[On('two-factor-enabled')]
    public function onTwoFactorEnabled(): void
    {
        $this->twoFactorEnabled = auth()->user()->fresh()->hasEnabledTwoFactorAuthentication();
    }

    /**
     * Disable two-factor authentication for the user.
     */
    public function disable(DisableTwoFactorAuthentication $disableTwoFactorAuthentication): void
    {
        abort_unless($this->canManageTwoFactor, 403);

        $disableTwoFactorAuthentication(auth()->user());

        Log::info('user.two_factor_disabled', ['user_id' => auth()->id()]);

        $this->twoFactorEnabled = false;

        Flux::toast(variant: 'success', text: __('Two-factor authentication disabled.'));
    }
    /* @end-chisel-2fa */
}; ?>

<section class="w-full">
    <x-pages::settings.layout :heading="__('Security')" :subheading="__('Password, two-factor authentication and passkeys')">
        <div class="border-b border-ink-200 pb-5 dark:border-ink-800">
            <flux:heading level="2">{{ __('Update password') }}</flux:heading>
            <flux:subheading>{{ __('Ensure your account is using a long, random password to stay secure') }}</flux:subheading>
        </div>

        <form method="POST" wire:submit="updatePassword" class="mt-6 space-y-6">
            <flux:input
                wire:model="current_password"
                :label="__('Current password')"
                type="password"
                required
                autocomplete="current-password"
                viewable
            />
            <flux:input
                wire:model="password"
                :label="__('New password')"
                type="password"
                required
                autocomplete="new-password"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />
            <flux:input
                wire:model="password_confirmation"
                :label="__('Confirm password')"
                type="password"
                required
                autocomplete="new-password"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <div class="flex items-center gap-4">
                <flux:button variant="primary" type="submit" data-test="update-password-button">
                    {{ __('Save') }}
                </flux:button>
            </div>
        </form>

        {{-- @chisel-2fa --}}
        @if ($canManageTwoFactor)
            <section class="mt-12 border-t border-ink-200 pt-10 dark:border-ink-800">
                <flux:heading level="2">{{ __('Two-factor authentication') }}</flux:heading>
                <flux:subheading>{{ __('Manage your two-factor authentication settings') }}</flux:subheading>

                <div class="mt-6 flex w-full flex-col space-y-6 text-sm" wire:cloak>
                    @if ($twoFactorEnabled)
                        <div class="space-y-4">
                            <flux:text>
                                {{ __('You will be prompted for a secure, random pin during login, which you can retrieve from the TOTP-supported application on your phone.') }}
                            </flux:text>

                            <div class="flex justify-start">
                                <flux:button
                                    variant="danger"
                                    wire:click="disable"
                                    wire:confirm="{{ __('Disable two-factor authentication? Your account will rely on your password or passkeys alone.') }}"
                                >
                                    {{ __('Disable 2FA') }}
                                </flux:button>
                            </div>

                            <livewire:pages::settings.two-factor.recovery-codes />
                        </div>
                    @else
                        <div class="space-y-4">
                            <flux:text variant="subtle">
                                {{ __('When you enable two-factor authentication, you will be prompted for a secure pin during login. This pin can be retrieved from a TOTP-supported application on your phone.') }}
                            </flux:text>

                            <x-app.ui.modal.trigger name="two-factor-setup-modal">
                                <flux:button
                                    variant="primary"
                                    wire:click="$dispatch('start-two-factor-setup')"
                                >
                                    {{ __('Enable 2FA') }}
                                </flux:button>
                            </x-app.ui.modal.trigger>

                            <livewire:pages::settings.two-factor-setup-modal :requires-confirmation="$requiresConfirmation" />
                        </div>
                    @endif
                </div>
            </section>
        @endif
        {{-- @end-chisel-2fa --}}

        {{-- @chisel-passkeys --}}
        @if ($canManagePasskeys)
            <section class="mt-12 border-t border-ink-200 pt-10 dark:border-ink-800">
                <flux:heading level="2">{{ __('Passkeys') }}</flux:heading>
                <flux:subheading>{{ __('Manage your passkeys for passwordless sign-in') }}</flux:subheading>

                <div class="mt-6 flex w-full flex-col space-y-6 text-sm" wire:cloak>
                    <div class="overflow-hidden rounded-lg border border-ink-200 dark:border-ink-800">
                        @forelse ($passkeys as $passkey)
                            <div
                                wire:key="passkey-{{ $passkey['id'] }}"
                                class="flex items-center justify-between p-4 {{ ! $loop->last ? 'border-b border-ink-200 dark:border-ink-800' : '' }}"
                            >
                                <div class="flex items-center gap-4">
                                    <div class="flex size-10 shrink-0 items-center justify-center rounded-lg border border-ink-200 bg-ink-50 dark:border-ink-800 dark:bg-ink-900">
                                        <flux:icon.key class="size-5 text-ink-500 dark:text-ink-400" />
                                    </div>
                                    <div class="space-y-1">
                                        <div class="flex items-center gap-2.5">
                                            <p class="font-medium tracking-tight text-ink-900 dark:text-ink-50">{{ $passkey['name'] }}</p>
                                            @if ($passkey['authenticator'])
                                                <flux:badge size="sm">{{ $passkey['authenticator'] }}</flux:badge>
                                            @endif
                                        </div>
                                        <p class="text-xs text-ink-500 dark:text-ink-400">
                                            {{ __('Added :time', ['time' => $passkey['created_at_diff']]) }}
                                            @if ($passkey['last_used_at_diff'])
                                                <span class="mx-1 opacity-60">/</span>
                                                {{ __('Last used :time', ['time' => $passkey['last_used_at_diff']]) }}
                                            @endif
                                        </p>
                                    </div>
                                </div>

                                <flux:button
                                    variant="ghost"
                                    size="sm"
                                    icon="trash"
                                    icon:variant="outline"
                                    aria-label="{{ __('Remove passkey :name', ['name' => $passkey['name']]) }}"
                                    wire:click="confirmDelete({{ $passkey['id'] }})"
                                    class="text-red-600 hover:bg-red-50 hover:text-red-700 dark:text-red-400 dark:hover:bg-red-950/50"
                                />
                            </div>
                        @empty
                            <div class="p-8 text-center">
                                <div class="mx-auto mb-4 flex size-12 items-center justify-center rounded-lg border border-ink-200 bg-ink-50 dark:border-ink-800 dark:bg-ink-900">
                                    <flux:icon.key class="size-6 text-ink-500 dark:text-ink-400" />
                                </div>
                                <p class="font-medium text-ink-900 dark:text-ink-50">{{ __('No passkeys yet') }}</p>
                                <flux:text class="mt-1">{{ __('Add a passkey to sign in without a password') }}</flux:text>
                            </div>
                        @endforelse
                    </div>

                    <x-app.ui.auth.passkey-registration />
                </div>
            </section>
        @endif
        {{-- @end-chisel-passkeys --}}
    </x-pages::settings.layout>

    {{-- @chisel-passkeys --}}
    <x-app.ui.modal
        name="delete-passkey-modal"
        :title="__('Remove passkey')"
        :description="__('Are you sure you want to remove the passkey \':name\'? You will no longer be able to use it to sign in.', ['name' => $deletingPasskeyName])"
        icon="key"
        tone="danger"
        max-width="md"
        :show-on-error="false"
        wire:model="showDeleteModal"
        @close="$wire.closeDeleteModal()"
    >
        <x-app.ui.modal.actions>
            <flux:button variant="outline" wire:click="closeDeleteModal">
                {{ __('Cancel') }}
            </flux:button>
            <flux:button variant="danger" wire:click="deletePasskey">
                {{ __('Remove passkey') }}
            </flux:button>
        </x-app.ui.modal.actions>
    </x-app.ui.modal>
    {{-- @end-chisel-passkeys --}}
</section>
