<?php

declare(strict_types=1);

namespace SyncCal\Mail;

/**
 * Dependency-free SMTP client: SSL (465), STARTTLS (587) or plain (25), AUTH LOGIN/PLAIN.
 * Works with Gmail, Outlook/Office 365, Yahoo, Zoho, cPanel mail and any standard SMTP server.
 */
final class SmtpClient
{
    /** @var resource */
    private $socket;
    private string $log = '';

    /**
     * @param array{host:string,port:int|string,encryption?:string,username?:string,password?:string} $cfg
     * @param list<string> $recipients
     */
    public function send(array $cfg, string $from, array $recipients, string $data, int $timeout = 20): void
    {
        $host = (string) $cfg['host'];
        $port = (int) $cfg['port'];
        $enc = strtolower((string) ($cfg['encryption'] ?? 'tls'));
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host, 'SNI_enabled' => true]]);
        $socket = @stream_socket_client(($enc === 'ssl' ? 'ssl://' : 'tcp://') . "$host:$port", $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $ctx);
        if (!$socket) {
            throw new \RuntimeException("Could not connect to SMTP server $host:$port ($errstr).");
        }
        $this->socket = $socket;
        stream_set_timeout($this->socket, $timeout);

        try {
            $this->expect(220);
            $ehloHost = gethostname() ?: 'localhost';
            $ext = $this->command("EHLO $ehloHost", 250);
            if ($enc === 'tls') {
                $this->command('STARTTLS', 220);
                if (!stream_socket_enable_crypto($this->socket, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                    throw new \RuntimeException('STARTTLS negotiation failed.');
                }
                $ext = $this->command("EHLO $ehloHost", 250);
            }
            if (!empty($cfg['username'])) {
                if (preg_match('/AUTH[ =][^\r\n]*\bLOGIN\b/i', $ext)) {
                    $this->command('AUTH LOGIN', 334);
                    $this->command(base64_encode((string) $cfg['username']), 334, true);
                    $this->command(base64_encode((string) ($cfg['password'] ?? '')), 235, true);
                } else {
                    $this->command('AUTH PLAIN ' . base64_encode("\0" . $cfg['username'] . "\0" . ($cfg['password'] ?? '')), 235, true);
                }
            }
            $this->command("MAIL FROM:<$from>", 250);
            foreach ($recipients as $rcpt) {
                $this->command("RCPT TO:<$rcpt>", [250, 251]);
            }
            $this->command('DATA', 354);
            $data = preg_replace('/^\./m', '..', str_replace(["\r\n", "\r"], "\n", $data)) ?? '';
            $this->command(str_replace("\n", "\r\n", rtrim($data, "\n")) . "\r\n.", 250);
            $this->command('QUIT', 221);
        } finally {
            fclose($this->socket);
        }
    }

    /** @param int|list<int> $expect */
    private function command(string $line, int|array $expect, bool $secret = false): string
    {
        fwrite($this->socket, $line . "\r\n");
        $this->log .= '> ' . ($secret ? '***' : substr($line, 0, 200)) . "\n";
        return $this->expect($expect);
    }

    /** @param int|list<int> $expect */
    private function expect(int|array $expect): string
    {
        $response = '';
        while (($line = fgets($this->socket, 1024)) !== false) {
            $response .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        $code = (int) substr($response, 0, 3);
        $this->log .= '< ' . trim($response) . "\n";
        if (!in_array($code, (array) $expect, true)) {
            throw new \RuntimeException('SMTP error: ' . trim($response ?: 'connection closed'));
        }
        return $response;
    }
}
