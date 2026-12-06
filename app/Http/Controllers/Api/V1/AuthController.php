<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AccountRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\ApiPresenter;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        /** @var array{name: string, email: string, password: string, device_name?: string|null} $validated */
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)],
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
            'device_name' => ['nullable', 'string', 'max:80'],
        ]);

        $user = new User([
            'name' => $validated['name'],
            'email' => strtolower(trim($validated['email'])),
            'password' => $validated['password'],
        ]);
        $user->role = AccountRole::User;
        $user->save();

        if ($request->hasSession()) {
            Auth::guard('web')->login($user);
            $request->session()->regenerate();
        }

        $payload = [
            'message' => 'Account created successfully.',
            'user' => ApiPresenter::user($user, includePermissions: true),
        ];

        if (! empty($validated['device_name'])) {
            $payload['token'] = $user->createToken($validated['device_name'])->plainTextToken;
        }

        return response()->json($payload, 201);
    }

    public function login(Request $request): JsonResponse
    {
        /** @var array{email: string, password: string, remember?: bool, device_name?: string|null} $validated */
        $validated = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['sometimes', 'boolean'],
            'device_name' => ['nullable', 'string', 'max:80'],
        ]);

        $email = strtolower(trim($validated['email']));
        $user = User::query()->where('email', $email)->first();

        if ($user === null || ! Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials do not match our records.'],
            ]);
        }

        if (Hash::needsRehash($user->password)) {
            $user->forceFill(['password' => $validated['password']])->save();
        }

        if ($request->hasSession()) {
            Auth::guard('web')->login($user, (bool) ($validated['remember'] ?? false));
            $request->session()->regenerate();
        }

        $payload = [
            'message' => 'Signed in successfully.',
            'user' => ApiPresenter::user($user, includePermissions: true),
        ];

        if (! empty($validated['device_name'])) {
            $payload['token'] = $user->createToken($validated['device_name'])->plainTextToken;
        }

        return response()->json($payload);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        /** @var array{email: string} $validated */
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        \Illuminate\Support\Facades\Password::sendResetLink([
            'email' => strtolower(trim($validated['email'])),
        ]);

        // Always return an identical message to prevent account email enumeration.
        return response()->json([
            'message' => 'If an account matches that email, a password reset link has been sent.',
        ]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        /** @var array{token: string, email: string, password: string} $validated */
        $validated = $request->validate([
            'token' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
        ]);

        $status = \Illuminate\Support\Facades\Password::reset(
            [
                'token' => $validated['token'],
                'email' => strtolower(trim($validated['email'])),
                'password' => $validated['password'],
                'password_confirmation' => $validated['password'],
            ],
            static function (User $user, string $newPassword): void {
                $user->forceFill([
                    'password' => $newPassword,
                    'remember_token' => Str::random(60),
                ])->save();

                $user->tokens()->delete();

                if (config('session.driver') === 'database') {
                    DB::table('sessions')
                        ->where('user_id', $user->id)
                        ->delete();
                }

                event(new PasswordReset($user));
            },
        );

        if ($status !== \Illuminate\Support\Facades\Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => [__($status)],
            ]);
        }

        return response()->json([
            'message' => 'Your password has been reset. You can now sign in with your new credentials.',
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user !== null) {
            /** @var object|null $currentToken */
            $currentToken = $user->currentAccessToken();

            if ($currentToken !== null && method_exists($currentToken, 'delete')) {
                $currentToken->delete();
            }
        }

        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['message' => 'Signed out successfully.']);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'user' => ApiPresenter::user($user, includePermissions: true),
        ]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array{name: string, email: string} $validated */
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)->ignore($user->id)],
        ]);

        $email = strtolower(trim($validated['email']));
        $emailChanged = $email !== $user->email;

        $user->fill([
            'name' => $validated['name'],
            'email' => $email,
        ]);

        if ($emailChanged) {
            $user->email_verified_at = null;
        }

        $user->save();

        return response()->json([
            'message' => 'Profile updated.',
            'user' => ApiPresenter::user($user, includePermissions: true),
        ]);
    }

    public function updatePassword(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array{current_password: string, password: string} $validated */
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
        ]);

        if (! Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['The current password is incorrect.'],
            ]);
        }

        $user->forceFill([
            'password' => $validated['password'],
            'remember_token' => Str::random(60),
        ])->save();

        if (config('session.driver') === 'database') {
            $currentSessionId = $request->hasSession() ? $request->session()->getId() : null;

            DB::table('sessions')
                ->where('user_id', $user->id)
                ->when($currentSessionId !== null, fn ($q) => $q->where('id', '!=', $currentSessionId))
                ->delete();
        }

        return response()->json(['message' => 'Password updated successfully.']);
    }

    public function listTokens(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $tokens = $user->tokens()
            ->latest()
            ->get()
            ->map(static fn (PersonalAccessToken $token): array => [
                'id' => $token->id,
                'name' => $token->name,
                'abilities' => $token->abilities,
                'last_used_at' => $token->last_used_at?->toIso8601String(),
                'created_at' => $token->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        return response()->json(['tokens' => $tokens]);
    }

    public function createToken(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array{name: string} $validated */
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
        ]);

        if ($user->tokens()->count() >= 10) {
            throw ValidationException::withMessages([
                'name' => ['Maximum of 10 active API tokens reached. Revoke an unused token first.'],
            ]);
        }

        $newToken = $user->createToken($validated['name']);

        return response()->json([
            'message' => 'API token generated. Copy it now — it will not be shown again.',
            'plain_text_token' => $newToken->plainTextToken,
            'token' => [
                'id' => $newToken->accessToken->id,
                'name' => $newToken->accessToken->name,
                'abilities' => $newToken->accessToken->abilities,
                'last_used_at' => null,
                'created_at' => $newToken->accessToken->created_at?->toIso8601String(),
            ],
        ], 201);
    }

    public function revokeToken(Request $request, int $tokenId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $deleted = $user->tokens()->where('id', $tokenId)->delete();

        if ($deleted === 0) {
            return response()->json(['message' => 'API token not found.'], 404);
        }

        return response()->json(['message' => 'API token revoked.']);
    }

    public function destroyAccount(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array{password: string} $validated */
        $validated = $request->validate([
            'password' => ['required', 'string'],
        ]);

        if (! Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages([
                'password' => ['The provided password is incorrect.'],
            ]);
        }

        if ($user->isAdmin() && User::query()->where('role', AccountRole::Admin->value)->count() <= 1) {
            throw ValidationException::withMessages([
                'password' => ['Cannot delete the last administrator account.'],
            ]);
        }

        $user->tokens()->delete();

        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        $user->delete();

        return response()->json(['message' => 'Your account has been permanently deleted.']);
    }
}
