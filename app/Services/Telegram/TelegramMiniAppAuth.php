<?php

declare(strict_types=1);

namespace App\Services\Telegram;

use App\Services\AutomationSettings;

/**
 * Cryptographic validator for Telegram Mini App (WebApp) `initData` payloads
 * following https://core.telegram.org/bots/webapps#validating-data-received-via-the-mini-app.
 *
 * Strictly enforces:
 * 1. HMAC-SHA256 signature verification using `HMAC_SHA256("WebAppData", bot_token)`
 * 2. Replay protection via `auth_date` freshness window (default 1 hour)
 * 3. Owner identity lock (`user.id` must timing-safe match configured `telegram_admin_chat_id`)
 */
final readonly class TelegramMiniAppAuth
{
    public function __construct(
        private AutomationSettings $automation,
    ) {}

    /**
     * Validate raw `window.Telegram.WebApp.initData` query string.
     *
     * @return array{ok: bool, status: int, error: string|null, user: array{id: string, first_name: string, last_name: string|null, username: string|null}|null}
     */
    public function validateInitData(string $initData, int $maxAgeSeconds = 3600): array
    {
        $raw = trim($initData);
        if ($raw === '') {
            return ['ok' => false, 'status' => 401, 'error' => 'Missing Telegram Mini App initData.', 'user' => null];
        }

        $botToken = $this->automation->telegramBotToken();
        $adminChatId = $this->automation->telegramAdminChatId();
        if ($botToken === null || $adminChatId === null) {
            return ['ok' => false, 'status' => 503, 'error' => 'Telegram Bot Token and Admin Chat ID must be configured.', 'user' => null];
        }

        $params = [];
        parse_str($raw, $params);

        $providedHash = is_string($params['hash'] ?? null) ? strtolower(trim($params['hash'])) : '';
        if ($providedHash === '' || preg_match('/^[a-f0-9]{64}$/', $providedHash) !== 1) {
            return ['ok' => false, 'status' => 401, 'error' => 'Malformed Telegram initData signature.', 'user' => null];
        }

        $authDate = isset($params['auth_date']) && is_numeric($params['auth_date']) ? (int) $params['auth_date'] : 0;
        if ($authDate <= 0 || abs(time() - $authDate) > $maxAgeSeconds) {
            return ['ok' => false, 'status' => 401, 'error' => 'Telegram Mini App session expired. Re-open from Telegram.', 'user' => null];
        }

        unset($params['hash']);
        ksort($params);

        $checkPairs = [];
        foreach ($params as $key => $value) {
            if (is_string($key) && is_string($value)) {
                $checkPairs[] = "{$key}={$value}";
            }
        }

        $dataCheckString = implode("\n", $checkPairs);
        $secretKey = hash_hmac('sha256', $botToken, 'WebAppData', true);
        $calculatedHash = hash_hmac('sha256', $dataCheckString, $secretKey);

        if (! hash_equals($calculatedHash, $providedHash)) {
            return ['ok' => false, 'status' => 401, 'error' => 'Invalid Telegram Mini App HMAC signature.', 'user' => null];
        }

        $userJson = is_string($params['user'] ?? null) ? $params['user'] : '';
        $decodedUser = $userJson !== '' ? json_decode($userJson, true) : null;
        if (! is_array($decodedUser) || ! isset($decodedUser['id']) || ! is_numeric($decodedUser['id'])) {
            return ['ok' => false, 'status' => 401, 'error' => 'Missing Telegram user identity in initData.', 'user' => null];
        }

        $telegramUserId = (string) $decodedUser['id'];
        if (! hash_equals($adminChatId, $telegramUserId)) {
            return ['ok' => false, 'status' => 403, 'error' => 'Access denied: Telegram account is not the configured Admin Chat ID.', 'user' => null];
        }

        return [
            'ok' => true,
            'status' => 200,
            'error' => null,
            'user' => [
                'id' => $telegramUserId,
                'first_name' => is_string($decodedUser['first_name'] ?? null) ? $decodedUser['first_name'] : 'Admin',
                'last_name' => is_string($decodedUser['last_name'] ?? null) ? $decodedUser['last_name'] : null,
                'username' => is_string($decodedUser['username'] ?? null) ? $decodedUser['username'] : null,
            ],
        ];
    }

    /**
     * Build a signed Telegram initData payload (primarily for automated security/E2E testing).
     *
     * @param  array<string, mixed>  $userPayload
     */
    public static function signInitData(string $botToken, array $userPayload, ?int $authDate = null): string
    {
        $fields = [
            'auth_date' => (string) ($authDate ?? time()),
            'query_id' => 'AAHdF6IQAAAAAN0XohDhrOrc',
            'user' => (string) json_encode($userPayload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ];
        ksort($fields);

        $checkPairs = [];
        foreach ($fields as $key => $value) {
            $checkPairs[] = "{$key}={$value}";
        }

        $secretKey = hash_hmac('sha256', $botToken, 'WebAppData', true);
        $fields['hash'] = hash_hmac('sha256', implode("\n", $checkPairs), $secretKey);

        return http_build_query($fields, '', '&', PHP_QUERY_RFC3986);
    }
}
