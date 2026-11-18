<?php

declare(strict_types=1);

namespace SyncCal\Http;

/**
 * Minimal cURL client used for Google, Microsoft Graph, CalDAV and ICS feeds.
 * Tests swap in a fake via HttpClient::$fake.
 */
final class HttpClient
{
    /** @var (callable(string,string,array,string|null):array)|null */
    public static $fake = null;

    /**
     * @param array<string,string> $headers
     * @return array{status:int,body:string,headers:array<string,string>,url:string}
     */
    public static function request(string $method, string $url, array $headers = [], ?string $body = null, int $timeout = 20): array
    {
        if (self::$fake !== null) {
            return (self::$fake)($method, $url, $headers, $body) + ['headers' => [], 'url' => $url];
        }

        $ch = curl_init($url);
        $responseHeaders = [];
        $headerLines = [];
        foreach ($headers as $k => $v) {
            $headerLines[] = "$k: $v";
        }
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_USERAGENT => 'SyncCal/' . SYNCCAL_VERSION,
            CURLOPT_ENCODING => '',
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$responseHeaders): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return strlen($line);
            },
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $result = curl_exec($ch);
        if ($result === false) {
            $err = curl_error($ch);
            curl_close($ch);
            throw new \RuntimeException("HTTP request to " . parse_url($url, PHP_URL_HOST) . " failed: $err");
        }
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $effective = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        curl_close($ch);

        return ['status' => $status, 'body' => (string) $result, 'headers' => $responseHeaders, 'url' => $effective];
    }

    /**
     * JSON helper. Throws on non-2xx with the provider's error message.
     * @param array<string,string> $headers
     * @return array<string,mixed>
     */
    public static function json(string $method, string $url, array $headers = [], ?array $payload = null): array
    {
        if ($payload !== null) {
            $headers['Content-Type'] = 'application/json';
        }
        $headers['Accept'] = 'application/json';
        $res = self::request($method, $url, $headers, $payload !== null ? json_encode($payload, JSON_UNESCAPED_SLASHES) : null);
        $data = $res['body'] === '' ? [] : json_decode($res['body'], true);
        if ($res['status'] < 200 || $res['status'] >= 300) {
            $msg = is_array($data) ? ($data['error']['message'] ?? $data['error_description'] ?? (is_string($data['error'] ?? null) ? $data['error'] : null)) : null;
            throw new \RuntimeException(sprintf('%s returned HTTP %d%s', parse_url($url, PHP_URL_HOST), $res['status'], $msg ? ": $msg" : ''));
        }
        return is_array($data) ? $data : [];
    }

    /** @param array<string,string> $fields */
    public static function form(string $url, array $fields): array
    {
        $res = self::request('POST', $url, [
            'Content-Type' => 'application/x-www-form-urlencoded',
            'Accept' => 'application/json',
        ], http_build_query($fields));
        $data = json_decode($res['body'], true);
        if ($res['status'] < 200 || $res['status'] >= 300 || !is_array($data)) {
            $msg = is_array($data) ? ($data['error_description'] ?? $data['error'] ?? '') : '';
            throw new \RuntimeException(sprintf('Token request failed (HTTP %d) %s', $res['status'], is_string($msg) ? $msg : ''));
        }
        return $data;
    }
}
