<?php

use App\Concerns\ProfileValidationRules;
/* @chisel-email-verification */
use Flux\Flux;
/* @end-chisel-email-verification */
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Profile settings')] class extends Component
{
    use ProfileValidationRules;

    public string $name = '';

    public string $email = '';

    public string $current_password = '';

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $this->name = Auth::user()->name;
        $this->email = Auth::user()->email;
    }

    /**
     * Whether the submitted email differs from the persisted email.
     */
    #[Computed]
    public function emailChanged(): bool
    {
        return Str::lower(trim($this->email)) !== Str::lower((string) Auth::user()->email);
    }

    /**
     * Update the profile information for the currently authenticated user.
     */
    public function updateProfileInformation(): void
    {
        $user = Auth::user();
        $this->email = Str::lower(trim($this->email));

        $emailChanged = $this->email !== Str::lower((string) $user->email);
        $rules = $this->profileRules($user->id);

        if ($emailChanged) {
            $rateKey = 'profile-email-change:'.$user->id.'|'.request()->ip();

            if (RateLimiter::tooManyAttempts($rateKey, 5)) {
                $seconds = RateLimiter::availableIn($rateKey);
                $this->reset('current_password');
                $this->addError('current_password', __('Too many password verification attempts. Please try again in :seconds seconds.', ['seconds' => $seconds]));

                return;
            }

            $rules['current_password'] = ['required', 'string', 'current_password'];
        }

        try {
            $validated = $this->validate($rules);
        } catch (ValidationException $e) {
            if ($emailChanged) {
                RateLimiter::hit('profile-email-change:'.$user->id.'|'.request()->ip(), 300);
            }

            $this->reset('current_password');

            throw $e;
        }

        if ($emailChanged) {
            RateLimiter::clear('profile-email-change:'.$user->id.'|'.request()->ip());
        }

        $this->reset('current_password');

        $user->fill([
            'name' => $validated['name'],
            'email' => Str::lower($validated['email']),
        ]);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        if ($emailChanged) {
            Log::info('user.email_changed', ['user_id' => $user->id]);

            if ($user instanceof MustVerifyEmail) {
                $user->sendEmailVerificationNotification();
                Session::flash('status', 'verification-link-sent');
            }
        }

        Flux::toast(variant: 'success', text: __('Profile updated.'));
    }

    /* @chisel-email-verification */
    /**
     * Send an email verification notification to the current user.
     */
    public function resendVerificationNotification(): void
    {
        $user = Auth::user();

        if ($user->hasVerifiedEmail()) {
            $this->redirectIntended(default: route(auth()->user()->dashboardRoute(), absolute: false));

            return;
        }

        $rateKey = 'verify-email-resend:'.$user->id;

        if (RateLimiter::tooManyAttempts($rateKey, 3)) {
            $seconds = RateLimiter::availableIn($rateKey);
            Flux::toast(
                variant: 'warning',
                text: __('Please wait :seconds seconds before requesting another link.', ['seconds' => $seconds]),
            );

            return;
        }

        RateLimiter::hit($rateKey, 60);

        $user->sendEmailVerificationNotification();

        Session::flash('status', 'verification-link-sent');
        Flux::toast(variant: 'success', text: __('Verification link sent.'));
    }

    #[Computed]
    public function hasUnverifiedEmail(): bool
    {
        return Auth::user() instanceof MustVerifyEmail && ! Auth::user()->hasVerifiedEmail();
    }

    #[Computed]
    public function showDeleteUser(): bool
    {
        return ! Auth::user() instanceof MustVerifyEmail
            || (Auth::user() instanceof MustVerifyEmail && Auth::user()->hasVerifiedEmail());
    }
    /* @end-chisel-email-verification */
}; ?>

<section class="w-full">
    <x-pages::settings.layout :heading="__('Profile')" :subheading="__('Update your name and email address')">
        <form wire:submit="updateProfileInformation" class="my-6 w-full space-y-6">
            <flux:input wire:model="name" :label="__('Name')" type="text" required autofocus autocomplete="name" />

            <div>
                <flux:input wire:model.live.debounce.250ms="email" :label="__('Email')" type="email" required autocomplete="email" />

                {{-- @chisel-email-verification --}}
                @if ($this->hasUnverifiedEmail)
                    <div>
                        <flux:text class="mt-4">
                            {{ __('Your email address is unverified.') }}

                            <flux:link class="text-sm cursor-pointer" wire:click.prevent="resendVerificationNotification">
                                {{ __('Click here to re-send the verification email.') }}
                            </flux:link>
                        </flux:text>

                        @if (session('status') === 'verification-link-sent')
                            {{-- `signal-700`, not the 600: the 600 measures
                                 3.30:1 on white and fails AA at this size. --}}
                            <flux:text class="mt-2 font-medium !text-signal-700 dark:!text-signal-400">
                                {{ __('A new verification link has been sent to your email address.') }}
                            </flux:text>
                        @endif
                    </div>
                @endif
                {{-- @end-chisel-email-verification --}}
            </div>

            @if ($this->emailChanged)
                <flux:input
                    wire:model="current_password"
                    :label="__('Current password')"
                    :description="__('Required to confirm an email address change.')"
                    type="password"
                    required
                    autocomplete="current-password"
                    viewable
                />
            @endif

            <div class="flex items-center gap-4">
                <div class="flex items-center justify-end">
                    <flux:button variant="primary" type="submit" class="w-full" data-test="update-profile-button">
                        {{ __('Save') }}
                    </flux:button>
                </div>
            </div>
        </form>

        {{-- @chisel-email-verification --}}
        @if ($this->showDeleteUser)
        {{-- @end-chisel-email-verification --}}
            <livewire:pages::settings.delete-user-form />
        {{-- @chisel-email-verification --}}
        @endif
        {{-- @end-chisel-email-verification --}}
    </x-pages::settings.layout>
</section>
