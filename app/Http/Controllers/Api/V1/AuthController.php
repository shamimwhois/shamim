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
    /**
     * Constant-time dummy Argon2id hash used to equalize login response timing
     * when a submitted email does not match any account.
     */
    private const DUMMY_ARGON2ID_HASH = '$argon2id$v=19$m=65536,t=4,p=1$Y29uc3RhbnR0aW1lZHVtbXk$K8f4L7sW4m5P6q2R1t9V0w3X5y7Z8a1B2c3D4e5F6g8';

    private const MAX_ACTIVE_TOKENS = 10;

    public function register(Request $request): JsonResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => strtolower(trim($request->input('email')))]);
        }

        /** @var array{name: string, email: string, password: string, account_type?: string|null, device_name?: string|null} $validated */
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)],
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
            'account_type' => ['nullable', 'string', Rule::in([AccountRole::User->value, AccountRole::Seller->value])],
            'device_name' => ['nullable', 'string', 'max:80'],
        ]);

        $user = new User([
            'name' => trim($validated['name']),
            'email' => $validated['email'],
            'password' => $validated['password'],
        ]);
        $user->role = ($validated['account_type'] ?? AccountRole::User->value) === AccountRole::Seller->value
            ? AccountRole::Seller
            : AccountRole::User;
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
            $payload['token'] = $this->issueDeviceToken($user, trim($validated['device_name']));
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

        if ($user === null) {
            // Equalize Argon2id computation time to prevent email timing enumeration.
            Hash::check($validated['password'], self::DUMMY_ARGON2ID_HASH);

            throw ValidationException::withMessages([
                'email' => ['The provided credentials do not match our records.'],
            ]);
        }

        if (! Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials do not match our records.'],
            ]);
        }

        if ($user->isSuspended()) {
            throw ValidationException::withMessages([
                'email' => ['This account has been suspended. Please contact the administrator.'],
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
            $payload['token'] = $this->issueDeviceToken($user, trim($validated['device_name']));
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
            // Single generic error prevents distinguishing nonexistent emails from expired/invalid tokens.
            throw ValidationException::withMessages([
                'email' => ['This password reset link is invalid or has expired.'],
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

        if (is_string($request->input('email'))) {
            $request->merge(['email' => strtolower(trim($request->input('email')))]);
        }

        /** @var array{name: string, email: string, current_password?: string|null} $validated */
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)->ignore($user->id)],
            'current_password' => ['nullable', 'string'],
        ]);

        $email = $validated['email'];
        $emailChanged = $email !== $user->email;

        if ($emailChanged) {
            $providedPassword = (string) ($validated['current_password'] ?? '');

            if ($providedPassword === '' || ! Hash::check($providedPassword, $user->password)) {
                throw ValidationException::withMessages([
                    'current_password' => ['Enter your current password to confirm an email address change.'],
                ]);
            }
        }

        $user->fill([
            'name' => trim($validated['name']),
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

        // Revoke all Sanctum Personal Access Tokens on password rotation so leaked tokens cannot persist.
        $user->tokens()->delete();

        if (config('session.driver') === 'database') {
            $currentSessionId = $request->hasSession() ? $request->session()->getId() : null;

            DB::table('sessions')
                ->where('user_id', $user->id)
                ->when($currentSessionId !== null, fn ($q) => $q->where('id', '!=', $currentSessionId))
                ->delete();
        }

        return response()->json(['message' => 'Password updated and all API tokens & other sessions revoked.']);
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
                'expires_at' => $token->expires_at?->toIso8601String(),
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

        /** @var array{name: string, expires_in_days?: int|null} $validated */
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'expires_in_days' => ['nullable', 'integer', Rule::in([7, 30, 90, 365])],
        ]);

        if ($user->tokens()->count() >= self::MAX_ACTIVE_TOKENS) {
            throw ValidationException::withMessages([
                'name' => ['Maximum of '.self::MAX_ACTIVE_TOKENS.' active API tokens reached. Revoke an unused token first.'],
            ]);
        }

        $expiresAt = isset($validated['expires_in_days'])
            ? now()->addDays((int) $validated['expires_in_days'])
            : null;

        $newToken = $user->createToken(trim($validated['name']), ['*'], $expiresAt);

        return response()->json([
            'message' => 'API token generated. Copy it now — it will not be shown again.',
            'plain_text_token' => $newToken->plainTextToken,
            'token' => [
                'id' => $newToken->accessToken->id,
                'name' => $newToken->accessToken->name,
                'abilities' => $newToken->accessToken->abilities,
                'last_used_at' => null,
                'expires_at' => $newToken->accessToken->expires_at?->toIso8601String(),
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

    public function listSessions(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $driver = (string) config('session.driver');

        if ($driver !== 'database') {
            return response()->json([
                'supported' => false,
                'driver' => $driver,
                'sessions' => [],
            ]);
        }

        $currentSessionId = $request->hasSession() ? $request->session()->getId() : null;

        $rows = DB::table('sessions')
            ->where('user_id', $user->id)
            ->orderByDesc('last_activity')
            ->limit(20)
            ->get(['id', 'ip_address', 'user_agent', 'last_activity']);

        $sessions = $rows->map(static function (object $row) use ($currentSessionId): array {
            $id = is_string($row->id ?? null) ? $row->id : '';
            $ip = is_string($row->ip_address ?? null) ? $row->ip_address : null;
            $ua = is_string($row->user_agent ?? null) ? Str::limit($row->user_agent, 140) : 'Unknown client';
            $lastActivity = is_numeric($row->last_activity ?? null) ? (int) $row->last_activity : time();

            return [
                'id' => $id,
                'ip_address' => $ip,
                'user_agent' => $ua,
                'is_current' => $currentSessionId !== null && hash_equals($currentSessionId, $id),
                'last_active_at' => now()->setTimestamp($lastActivity)->toIso8601String(),
            ];
        })->values()->all();

        return response()->json([
            'supported' => true,
            'driver' => $driver,
            'sessions' => $sessions,
        ]);
    }

    public function revokeSession(Request $request, string $sessionId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (config('session.driver') !== 'database') {
            return response()->json(['message' => 'Session revocation requires the database session driver.'], 422);
        }

        $currentSessionId = $request->hasSession() ? $request->session()->getId() : null;
        if ($currentSessionId !== null && hash_equals($currentSessionId, $sessionId)) {
            return response()->json(['message' => 'Use Sign Out to terminate your current session.'], 422);
        }

        $deleted = DB::table('sessions')
            ->where('user_id', $user->id)
            ->where('id', $sessionId)
            ->delete();

        if ($deleted === 0) {
            return response()->json(['message' => 'Session not found.'], 404);
        }

        return response()->json(['message' => 'Device session revoked.']);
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

    /**
     * Issue a device token while enforcing the active token ceiling (rotating oldest if full).
     */
    private function issueDeviceToken(User $user, string $deviceName): string
    {
        // Replace an existing token with the same device label first.
        $user->tokens()->where('name', $deviceName)->delete();

        $excess = $user->tokens()->count() - (self::MAX_ACTIVE_TOKENS - 1);
        if ($excess > 0) {
            $oldestIds = $user->tokens()->oldest()->limit($excess)->pluck('id');
            $user->tokens()->whereIn('id', $oldestIds)->delete();
        }

        return $user->createToken($deviceName, ['*'], now()->addDays(90))->plainTextToken;
    }
}
