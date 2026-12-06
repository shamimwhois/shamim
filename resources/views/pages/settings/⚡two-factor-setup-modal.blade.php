<?php

use Flux\Flux;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Validate;
use Livewire\Component;

new class extends Component
{
    #[Locked]
    public bool $requiresConfirmation = true;

    #[Locked]
    public string $qrCodeSvg = '';

    #[Locked]
    public string $manualSetupKey = '';

    #[Locked]
    public bool $showVerificationStep = false;

    #[Locked]
    public bool $setupComplete = false;

    #[Validate('required|string|size:6', onUpdate: false)]
    public string $code = '';

    /**
     * Mount the component.
     */
    public function mount(bool $requiresConfirmation): void
    {
        $this->requiresConfirmation = $requiresConfirmation;
    }

    #[On('start-two-factor-setup')]
    public function startTwoFactorSetup(): void
    {
        abort_unless(Features::canManageTwoFactorAuthentication(), 403);

        $enableTwoFactorAuthentication = app(EnableTwoFactorAuthentication::class);
        $enableTwoFactorAuthentication(auth()->user());

        $this->loadSetupData();
    }

    /**
     * Load the two-factor authentication setup data for the user.
     */
    private function loadSetupData(): void
    {
        $user = auth()->user()?->fresh();

        try {
            if (! $user || ! $user->two_factor_secret) {
                throw new RuntimeException('Two-factor setup secret is not available.');
            }

            $this->qrCodeSvg = $user->twoFactorQrCodeSvg();
            $this->manualSetupKey = decrypt($user->two_factor_secret);
        } catch (Throwable $e) {
            report($e);
            $this->addError('setupData', __('Failed to fetch setup data.'));

            $this->reset('qrCodeSvg', 'manualSetupKey');
        }
    }

    /**
     * Show the two-factor verification step if necessary.
     */
    public function showVerificationIfNecessary(): void
    {
        if ($this->requiresConfirmation) {
            $this->showVerificationStep = true;

            $this->resetErrorBag();

            return;
        }

        $this->setupComplete = true;
        $this->closeModal();
        Flux::modal('two-factor-setup-modal')->close();
        $this->dispatch('two-factor-enabled');
    }

    /**
     * Confirm two-factor authentication for the user.
     */
    public function confirmTwoFactor(ConfirmTwoFactorAuthentication $confirmTwoFactorAuthentication): void
    {
        abort_unless(Features::canManageTwoFactorAuthentication(), 403);

        $user = auth()->user();
        $rateKey = 'two-factor-confirm:'.$user->id;

        if (RateLimiter::tooManyAttempts($rateKey, 5)) {
            $seconds = RateLimiter::availableIn($rateKey);
            $this->addError('code', __('Too many verification attempts. Try again in :seconds seconds.', ['seconds' => $seconds]));

            return;
        }

        $this->validate();

        RateLimiter::hit($rateKey, 60);

        $confirmTwoFactorAuthentication($user, $this->code);

        RateLimiter::clear($rateKey);

        Log::info('user.two_factor_enabled', ['user_id' => $user->id]);

        $this->setupComplete = true;

        $this->closeModal();
        Flux::modal('two-factor-setup-modal')->close();

        $this->dispatch('two-factor-enabled');
        Flux::toast(variant: 'success', text: __('Two-factor authentication enabled.'));
    }

    /**
     * Reset two-factor verification state.
     */
    public function resetVerification(): void
    {
        $this->reset('code', 'showVerificationStep');

        $this->resetErrorBag();
    }

    /**
     * Close the two-factor authentication modal and discard any unconfirmed secret.
     */
    public function closeModal(): void
    {
        $user = auth()->user()?->fresh();

        if (
            ! $this->setupComplete
            && $user !== null
            && Fortify::confirmsTwoFactorAuthentication()
            && $user->two_factor_secret !== null
            && $user->two_factor_confirmed_at === null
        ) {
            app(DisableTwoFactorAuthentication::class)($user);
        }

        $this->reset(
            'code',
            'manualSetupKey',
            'qrCodeSvg',
            'showVerificationStep',
            'setupComplete',
        );

        $this->resetErrorBag();
    }

    /**
     * Get the current modal configuration state.
     *
     * @return array{title: string, description: string, buttonText: string}
     */
    #[Computed]
    public function modalConfig(): array
    {
        if ($this->setupComplete) {
            return [
                'title' => __('Two-factor authentication enabled'),
                'description' => __('Two-factor authentication is now enabled. Scan the QR code or enter the setup key in your authenticator app.'),
                'buttonText' => __('Close'),
            ];
        }

        if ($this->showVerificationStep) {
            return [
                'title' => __('Verify authentication code'),
                'description' => __('Enter the 6-digit code from your authenticator app.'),
                'buttonText' => __('Continue'),
            ];
        }

        return [
            'title' => __('Enable two-factor authentication'),
            'description' => __('To finish enabling two-factor authentication, scan the QR code or enter the setup key in your authenticator app.'),
            'buttonText' => __('Continue'),
        ];
    }
}; ?>

<x-app.ui.modal
    name="two-factor-setup-modal"
    :title="$this->modalConfig['title']"
    :description="$this->modalConfig['description']"
    max-width="md"
    class="md:min-w-md"
    :show-on-error="false"
    @close="$wire.closeModal()"
>
    @if ($showVerificationStep)
        <div class="space-y-6">
            <div
                class="flex flex-col items-center justify-center space-y-3"
                x-data
                x-init="$nextTick(() => $el.querySelector('input')?.focus())"
            >
                <flux:otp
                    name="code"
                    wire:model="code"
                    length="6"
                    label="OTP Code"
                    label:sr-only
                    class="mx-auto"
                />

                @error('code', 'confirmTwoFactorAuthentication')
                    <p role="alert" class="text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror

                @error('code')
                    <p role="alert" class="text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex items-center space-x-3">
                <flux:button
                    variant="outline"
                    class="flex-1"
                    wire:click="resetVerification"
                >
                    {{ __('Back') }}
                </flux:button>

                <flux:button
                    variant="primary"
                    class="flex-1"
                    wire:click="confirmTwoFactor"
                    x-bind:disabled="$wire.code.length < 6"
                >
                    {{ __('Confirm') }}
                </flux:button>
            </div>
        </div>
    @else
        @error('setupData')
            <flux:callout variant="danger" icon="x-circle" heading="{{ $message }}" />
        @enderror

        <div class="flex justify-center">
            <div class="relative aspect-square w-64 overflow-hidden rounded-lg border border-ink-200 dark:border-ink-700">
                @empty($qrCodeSvg)
                    <div class="absolute inset-0 flex items-center justify-center bg-white dark:bg-ink-900">
                        <flux:icon.loading />
                    </div>
                @else
                    <div class="flex h-full items-center justify-center bg-white p-4">
                        {!! $qrCodeSvg !!}
                    </div>
                @endempty
            </div>
        </div>

        <div>
            <flux:button
                :disabled="$errors->has('setupData')"
                variant="primary"
                class="w-full"
                wire:click="showVerificationIfNecessary"
            >
                {{ $this->modalConfig['buttonText'] }}
            </flux:button>
        </div>

        <div class="space-y-4">
            <div class="relative flex w-full items-center justify-center">
                <div class="absolute inset-0 top-1/2 h-px w-full bg-ink-200 dark:bg-ink-700"></div>
                <span class="relative bg-white px-2 text-xs text-ink-600 dark:bg-ink-900 dark:text-ink-400">
                    {{ __('or, enter the code manually') }}
                </span>
            </div>

            <div
                class="flex items-center space-x-2"
                x-data="{
                    copied: false,
                    async copy() {
                        const key = $wire.manualSetupKey;
                        if (! key) return;
                        try {
                            await navigator.clipboard.writeText(key);
                            this.copied = true;
                            setTimeout(() => this.copied = false, 1500);
                        } catch (e) {
                            console.warn('Could not copy to clipboard');
                        }
                    }
                }"
            >
                <div class="flex w-full items-stretch rounded-lg border border-ink-200 dark:border-ink-700">
                    @empty($manualSetupKey)
                        <div class="flex w-full items-center justify-center bg-ink-50 p-3 dark:bg-ink-900">
                            <flux:icon.loading variant="mini" />
                        </div>
                    @else
                        <input
                            type="text"
                            readonly
                            aria-label="{{ __('Manual setup key') }}"
                            value="{{ $manualSetupKey }}"
                            class="w-full bg-transparent p-3 font-mono text-xs text-ink-900 outline-none dark:text-ink-100"
                        />

                        <button
                            type="button"
                            @click="copy()"
                            aria-label="{{ __('Copy setup key') }}"
                            class="cursor-pointer border-l border-ink-200 px-3 text-ink-600 transition-colors hover:text-ink-900 dark:border-ink-700 dark:text-ink-400 dark:hover:text-ink-100"
                        >
                            <flux:icon.document-duplicate x-show="!copied" variant="outline" class="size-4" />
                            <flux:icon.check
                                x-show="copied"
                                x-cloak
                                variant="solid"
                                class="size-4 text-signal-600 dark:text-signal-400"
                            />
                        </button>
                    @endempty
                </div>
            </div>
        </div>
    @endif
</x-app.ui.modal>
