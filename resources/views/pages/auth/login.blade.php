<x-layouts::auth :title="__('Sign in')">
    <div class="flex flex-col gap-6">
        <x-app.ui.auth.header :eyebrow="__('Sign in')" :title="__('Welcome back')" :description="__('Enter your email and password to continue')" />

        <!-- Session Status -->
        <x-app.ui.auth.session-status class="text-center" :status="session('status')" />

        <x-app.ui.auth.passkey-verify />

        <form method="POST" action="{{ route('login.store') }}" class="flex flex-col gap-6">
            @csrf

            <!-- Email Address -->
            <flux:input
                name="email"
                :label="__('Email address')"
                :value="old('email')"
                type="email"
                required
                autofocus
                autocomplete="email"
                placeholder="email@example.com"
            />

            <!-- Password -->
            <div class="relative">
                <flux:input
                    name="password"
                    :label="__('Password')"
                    type="password"
                    required
                    autocomplete="current-password"
                    :placeholder="__('Password')"
                    viewable
                />

                @if (Route::has('password.request'))
                    <flux:link class="absolute top-0 text-sm end-0" :href="route('password.request')" wire:navigate>
                        {{ __('Forgot your password?') }}
                    </flux:link>
                @endif
            </div>

            <!-- Remember Me -->
            <flux:checkbox name="remember" :label="__('Remember me')" :checked="old('remember')" />

            <div class="flex items-center justify-end">
                <flux:button variant="primary" type="submit" class="w-full" data-test="login-button">
                    {{ __('Sign in') }}
                </flux:button>
            </div>
        </form>

        <div class="space-x-1 text-sm text-center rtl:space-x-reverse text-ink-600 dark:text-ink-400">
            <span>{{ __('Don\'t have an account?') }}</span>
            <flux:link
                :href="route('register')"
                data-test="register-link"
                wire:navigate
            >
                {{ __('Create account') }}
            </flux:link>
        </div>
    </div>
</x-layouts::auth>
