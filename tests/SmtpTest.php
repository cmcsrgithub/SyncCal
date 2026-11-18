<?php

declare(strict_types=1);

use SyncCal\Mail\Mailer;

/** Spin up a throwaway SMTP server in a child process and capture what the client sends. */
function fake_smtp(callable $client): string
{
    $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    $port = (int) substr(strrchr(stream_socket_get_name($server, false), ':'), 1);
    $out = tempnam(sys_get_temp_dir(), 'smtp');
    $pid = pcntl_fork();
    if ($pid === 0) {
        $c = stream_socket_accept($server, 5);
        $log = '';
        $w = static function ($s) use ($c) { fwrite($c, $s . "\r\n"); };
        $w('220 fake ESMTP');
        $inData = false;
        $auth = 0; // 1 = waiting for username, 2 = waiting for password
        while (($line = fgets($c)) !== false) {
            $log .= $line;
            $trim = rtrim($line, "\r\n");
            if ($inData) {
                if ($trim === '.') {
                    $inData = false;
                    $w('250 queued');
                }
                continue;
            }
            if ($auth === 1) { $auth = 2; $w('334 UGFzc3dvcmQ6'); continue; }
            if ($auth === 2) { $auth = 0; $w('235 ok'); continue; }
            $cmd = strtoupper(substr($trim, 0, 4));
            if ($cmd === 'EHLO') { $w("250-fake\r\n250-AUTH PLAIN LOGIN\r\n250 OK"); }
            elseif (strtoupper($trim) === 'AUTH LOGIN') { $auth = 1; $w('334 VXNlcm5hbWU6'); }
            elseif ($cmd === 'DATA') { $inData = true; $w('354 go'); }
            elseif ($cmd === 'QUIT') { $w('221 bye'); break; }
            else { $w('250 ok'); }
        }
        file_put_contents($out, $log);
        exit(0);
    }
    fclose($server);
    $client($port);
    pcntl_waitpid($pid, $status);
    $log = (string) file_get_contents($out);
    unlink($out);
    return $log;
}

return [
    'SMTP client authenticates and delivers a MIME invite' => function () {
        if (!function_exists('pcntl_fork')) {
            return;
        }
        $log = fake_smtp(function (int $port) {
            $m = new Mailer([
                'transport' => 'smtp', 'from_email' => 'bookings@agency.test', 'from_name' => 'Agência Viagens',
                'smtp' => ['host' => '127.0.0.1', 'port' => $port, 'encryption' => 'none', 'username' => 'u@agency.test', 'password' => 'pw'],
            ]);
            $m->send('ana@example.com', 'Ana', 'Confirmed: Consult', '<p>Hi</p>', "Hi\n.\nline starting with dot", [['filename' => 'invite.ics', 'content' => 'BEGIN:VCALENDAR', 'type' => 'application/ics']], 'BEGIN:VCALENDAR', 'REQUEST');
        });
        assert_true(str_contains($log, 'AUTH LOGIN'));
        assert_true(str_contains($log, base64_encode('u@agency.test')));
        assert_true(str_contains($log, 'MAIL FROM:<bookings@agency.test>'));
        assert_true(str_contains($log, 'RCPT TO:<ana@example.com>'));
        assert_true(str_contains($log, 'text/calendar; charset=utf-8; method=REQUEST'));
        assert_true(str_contains($log, 'filename="invite.ics"'));
        assert_true(str_contains($log, '=?UTF-8?B?'), 'non-ASCII From name encoded');
    },
];
