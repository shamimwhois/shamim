<?php

use App\Concerns\PasswordValidationRules;
use App\Enums\AccountRole;
use App\Livewire\Actions\Logout;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

new class extends Component
{
    use PasswordValidationRules;

    public string $password = '';

    /**
     * Reset form state when the modal closes.
     */
    public function resetForm(): void
    {
        $this->reset('password');
        $this->resetErrorBag();
    }

    /**
     * Delete the currently authenticated user.
     */
    public function deleteUser(Logout $logout): void
    {
        $user = Auth::user();
        $rateKey = 'delete-account:'.$user->id;

        if (RateLimiter::tooManyAttempts($rateKey, 5)) {
            $seconds = RateLimiter::availableIn($rateKey);
            $this->reset('password');
            $this->addError('password', __('Too many attempts. Please try again in :seconds seconds.', ['seconds' => $seconds]));

            return;
        }

        try {
            $this->validate([
                'password' => $this->currentPasswordRules(),
            ]);
        } catch (ValidationException $e) {
            RateLimiter::hit($rateKey, 300);
            $this->reset('password');

            throw $e;
        }

        if ($user->role === AccountRole::Admin && User::query()->where('role', AccountRole::Admin)->count() <= 1) {
            $this->reset('password');
            $this->addError('password', __('You cannot delete the last remaining administrator account.'));

            return;
        }

        RateLimiter::clear($rateKey);

        Log::warning('user.account_deleted', [
            'user_id' => $user->id,
            'role' => $user->role->value,
        ]);

        tap($user, $logout(...))->delete();

        $this->redirect('/', navigate: true);
    }
}; ?>

<x-app.ui.modal
    name="confirm-user-deletion"
    title="{{ __('Delete your account?') }}"
    :description="__('Once your account is deleted, all of its resources and data will be permanently deleted. Please enter your password to confirm.')"
    icon="exclamation-triangle"
    tone="danger"
    @close="$wire.resetForm()"
>
    <form method="POST" wire:submit="deleteUser" class="space-y-6">
        <flux:input wire:model="password" :label="__('Password')" type="password" viewable />

        <x-app.ui.modal.actions danger :submit="__('Delete account')">
            <flux:modal.close>
                <flux:button variant="filled" class="w-full sm:w-auto">{{ __('Cancel') }}</flux:button>
            </flux:modal.close>

            <flux:button
                variant="danger"
                type="submit"
                class="w-full sm:w-auto"
                data-test="confirm-delete-user-button"
            >
                {{ __('Delete account') }}
            </flux:button>
        </x-app.ui.modal.actions>
    </form>
</x-app.ui.modal>
