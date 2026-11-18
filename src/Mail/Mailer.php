<?php

declare(strict_types=1);

namespace SyncCal\Mail;

use SyncCal\App;
use SyncCal\Crypto;

/**
 * Sends booking emails. Each workspace (client site) can use its own SMTP account
 * so confirmations come from the client's domain; otherwise the global config is used.
 *
 * Transports: smtp | mail (PHP mail(), works on most cPanel hosts) | log | array (tests).
 */
final class Mailer
{
    public const SMTP_PRESETS = [
        'gmail' => ['label' => 'Gmail / Google Workspace', 'host' => 'smtp.gmail.com', 'port' => 587, 'encryption' => 'tls'],
        'outlook' => ['label' => 'Outlook.com / Microsoft 365', 'host' => 'smtp.office365.com', 'port' => 587, 'encryption' => 'tls'],
        'yahoo' => ['label' => 'Yahoo Mail', 'host' => 'smtp.mail.yahoo.com', 'port' => 465, 'encryption' => 'ssl'],
        'icloud' => ['label' => 'iCloud Mail', 'host' => 'smtp.mail.me.com', 'port' => 587, 'encryption' => 'tls'],
        'zoho' => ['label' => 'Zoho Mail', 'host' => 'smtp.zoho.com', 'port' => 465, 'encryption' => 'ssl'],
        'cpanel' => ['label' => 'cPanel / hosting mailbox', 'host' => 'mail.yourdomain.com', 'port' => 465, 'encryption' => 'ssl'],
    ];

    /** @var list<array<string,mixed>> Captured messages when transport = array. */
    public static array $sent = [];

    /** @param array<string,mixed> $cfg */
    public function __construct(private array $cfg)
    {
    }

    /** @param array<string,mixed>|null $workspace */
    public static function forWorkspace(?array $workspace): self
    {
        $cfg = (array) App::config('mail', []);
        if (!$workspace) {
            return new self($cfg);
        }
        // Emails are branded with the client's business name by default.
        $cfg['from_name'] = $workspace['name'];
        if (!empty($workspace['smtp_enc'])) {
            $ws = Crypto::decryptJson($workspace['smtp_enc']);
            if (!empty($ws['host'])) {
                $cfg['transport'] = 'smtp';
                $cfg['smtp'] = $ws;
                $cfg['from_email'] = ($ws['from_email'] ?? '') ?: ($ws['username'] ?? '') ?: ($cfg['from_email'] ?? '');
                $cfg['from_name'] = ($ws['from_name'] ?? '') ?: $workspace['name'];
            }
        }
        return new self($cfg);
    }

    /**
     * @param list<array{filename:string,content:string,type:string}> $attachments
     * @param string|null $calendar raw ICS sent as an inline text/calendar alternative (shows RSVP buttons in Gmail/Outlook)
     */
    public function send(string $toEmail, string $toName, string $subject, string $html, string $text, array $attachments = [], ?string $calendar = null, ?string $calendarMethod = null, ?string $replyTo = null): void
    {
        $fromEmail = (string) ($this->cfg['from_email'] ?? '');
        if ($fromEmail === '') {
            $fromEmail = 'no-reply@' . (parse_url((string) App::config('app_url', 'http://localhost'), PHP_URL_HOST) ?: 'localhost');
        }
        $fromName = (string) ($this->cfg['from_name'] ?? 'SyncCal');
        $transport = (string) ($this->cfg['transport'] ?? 'mail');

        if ($transport === 'array') {
            self::$sent[] = compact('toEmail', 'toName', 'subject', 'html', 'text', 'attachments', 'calendar', 'calendarMethod', 'replyTo');
            return;
        }

        [$headers, $body] = $this->build($fromEmail, $fromName, $toEmail, $toName, $subject, $html, $text, $attachments, $calendar, $calendarMethod, $replyTo);

        switch ($transport) {
            case 'log':
                log_line('mail.log', "To: $toEmail | Subject: $subject\n" . $text);
                return;
            case 'smtp':
                $data = 'To: ' . self::address($toEmail, $toName) . "\r\nSubject: " . self::header($subject) . "\r\n" . $headers . "\r\n\r\n" . $body;
                (new SmtpClient())->send((array) $this->cfg['smtp'], $fromEmail, [$toEmail], $data);
                return;
            default:
                if (!mail(self::address($toEmail, $toName), self::header($subject), $body, $headers, '-f' . $fromEmail)) {
                    throw new \RuntimeException('PHP mail() failed. Configure SMTP in Settings.');
                }
        }
    }

    /** @return array{string,string} headers, body */
    private function build(string $fromEmail, string $fromName, string $toEmail, string $toName, string $subject, string $html, string $text, array $attachments, ?string $calendar, ?string $method, ?string $replyTo): array
    {
        $mixed = 'mix_' . bin2hex(random_bytes(8));
        $alt = 'alt_' . bin2hex(random_bytes(8));
        $domain = substr(strrchr($fromEmail, '@') ?: '@localhost', 1);

        $h = [
            'From: ' . self::address($fromEmail, $fromName),
            'Date: ' . date('r'),
            'Message-ID: <' . bin2hex(random_bytes(12)) . "@$domain>",
            'MIME-Version: 1.0',
            "Content-Type: multipart/mixed; boundary=\"$mixed\"",
            'X-Mailer: SyncCal',
        ];
        if ($replyTo) {
            $h[] = 'Reply-To: ' . $replyTo;
        }

        $b = "--$mixed\r\nContent-Type: multipart/alternative; boundary=\"$alt\"\r\n\r\n";
        $b .= "--$alt\r\n" . self::part('text/plain; charset=utf-8', $text);
        $b .= "--$alt\r\n" . self::part('text/html; charset=utf-8', $html);
        if ($calendar !== null) {
            $b .= "--$alt\r\n" . self::part('text/calendar; charset=utf-8; method=' . ($method ?: 'REQUEST'), $calendar);
        }
        $b .= "--$alt--\r\n";
        foreach ($attachments as $a) {
            $b .= "--$mixed\r\n" . self::part($a['type'] . '; name="' . $a['filename'] . '"', $a['content'], 'attachment; filename="' . $a['filename'] . '"');
        }
        $b .= "--$mixed--\r\n";

        return [implode("\r\n", $h), $b];
    }

    private static function part(string $type, string $content, ?string $disposition = null): string
    {
        $p = "Content-Type: $type\r\nContent-Transfer-Encoding: base64\r\n";
        if ($disposition) {
            $p .= "Content-Disposition: $disposition\r\n";
        }
        return $p . "\r\n" . chunk_split(base64_encode($content)) . "\r\n";
    }

    private static function header(string $s): string
    {
        return preg_match('/[^\x20-\x7e]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s;
    }

    private static function address(string $email, string $name): string
    {
        $email = str_replace(["\r", "\n", '<', '>'], '', $email);
        $name = trim(str_replace(["\r", "\n", '"'], '', $name));
        return $name === '' ? $email : self::header($name) . " <$email>";
    }
}
