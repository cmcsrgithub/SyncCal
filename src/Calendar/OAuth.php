<?php

declare(strict_types=1);

namespace SyncCal\Calendar;

use SyncCal\App;
use SyncCal\Http\HttpClient;

/**
 * OAuth 2.0 authorization-code flow for Google Calendar and Microsoft 365 / Outlook.com.
 */
final class OAuth
{
    /** @return array<string,array<string,string>> */
    private static function providers(): array
    {
        $tenant = (string) App::config('microsoft.tenant', 'common') ?: 'common';
        return [
            'google' => [
                'authorize' => 'https://accounts.google.com/o/oauth2/v2/auth',
                'token' => 'https://oauth2.googleapis.com/token',
                'scope' => 'openid email https://www.googleapis.com/auth/calendar.events https://www.googleapis.com/auth/calendar.readonly',
            ],
            'microsoft' => [
                'authorize' => "https://login.microsoftonline.com/$tenant/oauth2/v2.0/authorize",
                'token' => "https://login.microsoftonline.com/$tenant/oauth2/v2.0/token",
                'scope' => 'openid email offline_access User.Read Calendars.ReadWrite',
            ],
        ];
    }

    public static function configured(string $provider): bool
    {
        return isset(self::providers()[$provider])
            && App::config("$provider.client_id") && App::config("$provider.client_secret");
    }

    public static function redirectUri(string $provider): string
    {
        return url("oauth/$provider/callback");
    }

    public static function authorizeUrl(string $provider, string $state): string
    {
        $p = self::providers()[$provider] ?? throw new \InvalidArgumentException('Unknown provider');
        $params = [
            'client_id' => (string) App::config("$provider.client_id"),
            'redirect_uri' => self::redirectUri($provider),
            'response_type' => 'code',
            'scope' => $p['scope'],
            'state' => $state,
            'prompt' => $provider === 'google' ? 'consent' : 'select_account',
        ];
        if ($provider === 'google') {
            $params['access_type'] = 'offline';
            $params['include_granted_scopes'] = 'true';
        }
        return $p['authorize'] . '?' . http_build_query($params);
    }

    /** @return array{access_token:string,refresh_token:string,expires_at:int,email:string} */
    public static function exchange(string $provider, string $code): array
    {
        $p = self::providers()[$provider] ?? throw new \InvalidArgumentException('Unknown provider');
        $data = HttpClient::form($p['token'], [
            'client_id' => (string) App::config("$provider.client_id"),
            'client_secret' => (string) App::config("$provider.client_secret"),
            'code' => $code,
            'grant_type' => 'authorization_code',
            'redirect_uri' => self::redirectUri($provider),
        ]);
        if (empty($data['refresh_token'])) {
            throw new \RuntimeException('The provider did not return a refresh token. Remove SyncCal from the account\'s connected apps and try again.');
        }
        $token = (string) $data['access_token'];
        $email = $provider === 'google'
            ? (string) (HttpClient::json('GET', 'https://openidconnect.googleapis.com/v1/userinfo', ['Authorization' => "Bearer $token"])['email'] ?? '')
            : (function () use ($token) {
                $me = HttpClient::json('GET', 'https://graph.microsoft.com/v1.0/me?$select=mail,userPrincipalName', ['Authorization' => "Bearer $token"]);
                return (string) ($me['mail'] ?? $me['userPrincipalName'] ?? '');
            })();

        return [
            'access_token' => $token,
            'refresh_token' => (string) $data['refresh_token'],
            'expires_at' => time() + (int) ($data['expires_in'] ?? 3600),
            'email' => $email,
        ];
    }

    /** @return array{access_token:string,refresh_token:string,expires_at:int} */
    public static function refresh(string $provider, string $refreshToken): array
    {
        $p = self::providers()[$provider];
        $fields = [
            'client_id' => (string) App::config("$provider.client_id"),
            'client_secret' => (string) App::config("$provider.client_secret"),
            'refresh_token' => $refreshToken,
            'grant_type' => 'refresh_token',
        ];
        if ($provider === 'microsoft') {
            $fields['scope'] = $p['scope'];
        }
        $data = HttpClient::form($p['token'], $fields);
        return [
            'access_token' => (string) $data['access_token'],
            // Microsoft rotates refresh tokens; Google usually doesn't return a new one.
            'refresh_token' => (string) ($data['refresh_token'] ?? $refreshToken),
            'expires_at' => time() + (int) ($data['expires_in'] ?? 3600),
        ];
    }
}
