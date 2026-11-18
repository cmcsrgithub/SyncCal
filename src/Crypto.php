<?php

declare(strict_types=1);

namespace SyncCal;

/**
 * Encrypts stored secrets (OAuth tokens, CalDAV/SMTP passwords) with libsodium secretbox.
 */
final class Crypto
{
    public static function generateKey(): string
    {
        return 'base64:' . base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
    }

    private static function key(): string
    {
        $raw = (string) App::config('app_key', '');
        $key = str_starts_with($raw, 'base64:') ? base64_decode(substr($raw, 7), true) : false;
        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new \RuntimeException('app_key in config.php is missing or invalid.');
        }
        return $key;
    }

    public static function encrypt(string $plain): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, self::key()));
    }

    public static function decrypt(string $cipher): string
    {
        $bin = base64_decode($cipher, true);
        if ($bin === false || strlen($bin) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            throw new \RuntimeException('Corrupt encrypted value.');
        }
        $nonce = substr($bin, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plain = sodium_crypto_secretbox_open(substr($bin, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $nonce, self::key());
        if ($plain === false) {
            throw new \RuntimeException('Could not decrypt value (was app_key changed?).');
        }
        return $plain;
    }

    /** @param array<string,mixed> $data */
    public static function encryptJson(array $data): string
    {
        return self::encrypt(json_encode($data, JSON_THROW_ON_ERROR));
    }

    /** @return array<string,mixed> */
    public static function decryptJson(?string $cipher): array
    {
        if ($cipher === null || $cipher === '') {
            return [];
        }
        return json_decode(self::decrypt($cipher), true, 512, JSON_THROW_ON_ERROR);
    }

    public static function token(int $bytes = 24): string
    {
        return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
    }
}
