<?php

declare(strict_types=1);

namespace SyncCal\Mail;

/**
 * Branded, mobile-friendly booking emails. Returns [subject, html, text].
 */
final class Templates
{
    /**
     * @param array<string,mixed> $ws
     * @param array<string,mixed> $b booking row
     * @return array{string,string,string}
     */
    public static function confirmation(array $ws, array $b, bool $forHost = false): array
    {
        $when = fmt_local(from_db_time($b['start_utc']), $forHost ? $ws['timezone'] : $b['invitee_tz']);
        $subject = $forHost
            ? "New booking: {$b['title']} with {$b['invitee_name']}"
            : "Confirmed: {$b['title']} with {$ws['name']}";
        $intro = $forHost
            ? e($b['invitee_name']) . ' (' . e($b['invitee_email']) . ') booked a time with you.'
            : 'Hi ' . e($b['invitee_name']) . ', your booking is confirmed. A calendar invite is attached.';
        return self::wrap($ws, $subject, $intro, $b, $when, $forHost);
    }

    /** @return array{string,string,string} */
    public static function cancellation(array $ws, array $b, bool $forHost = false): array
    {
        $when = fmt_local(from_db_time($b['start_utc']), $forHost ? $ws['timezone'] : $b['invitee_tz']);
        $subject = "Cancelled: {$b['title']}" . ($forHost ? " with {$b['invitee_name']}" : " with {$ws['name']}");
        $intro = 'This booking has been cancelled.' . (!empty($b['cancel_reason']) ? ' Reason: ' . e($b['cancel_reason']) : '');
        return self::wrap($ws, $subject, $intro, $b, $when, $forHost, false);
    }

    /** @return array{string,string,string} */
    public static function reminder(array $ws, array $b): array
    {
        $when = fmt_local(from_db_time($b['start_utc']), $b['invitee_tz']);
        $subject = "Reminder: {$b['title']} with {$ws['name']}";
        $intro = 'Hi ' . e($b['invitee_name']) . ', this is a reminder of your upcoming booking.';
        return self::wrap($ws, $subject, $intro, $b, $when, false);
    }

    /** @return array{string,string,string} */
    private static function wrap(array $ws, string $subject, string $intro, array $b, string $when, bool $forHost, bool $showManage = true): array
    {
        $color = preg_match('/^#[0-9a-f]{3,8}$/i', (string) $ws['brand_color']) ? $ws['brand_color'] : '#2563eb';
        $manage = url('b/' . $b['uid'] . '?token=' . $b['cancel_token']);
        $rows = [
            'What' => e($b['title']),
            'When' => e($when),
        ];
        if (!empty($b['location'])) {
            $rows['Where'] = e($b['location']);
        }
        if (!empty($b['meeting_url'])) {
            $rows['Join'] = '<a href="' . e($b['meeting_url']) . '">' . e($b['meeting_url']) . '</a>';
        }
        if ($forHost) {
            $rows['Invitee'] = e($b['invitee_name']) . ' &lt;' . e($b['invitee_email']) . '&gt;';
            $rows['Their timezone'] = e($b['invitee_tz']);
            foreach (json_decode((string) ($b['answers'] ?? ''), true) ?: [] as $q => $a) {
                if ($a !== '') {
                    $rows[e($q)] = nl2br(e($a));
                }
            }
        }

        $table = '';
        $text = strip_tags(str_replace('<br />', '', $intro)) . "\n\n";
        foreach ($rows as $k => $v) {
            $table .= '<tr><td style="padding:6px 12px 6px 0;color:#64748b;vertical-align:top;white-space:nowrap">' . $k . '</td><td style="padding:6px 0;color:#0f172a">' . $v . '</td></tr>';
            $text .= html_entity_decode(strip_tags($k), ENT_QUOTES) . ': ' . html_entity_decode(strip_tags(str_replace('<br />', ' ', $v)), ENT_QUOTES) . "\n";
        }
        $button = '';
        if ($showManage && !$forHost) {
            $button = '<p style="margin:24px 0 0"><a href="' . e($manage) . '" style="display:inline-block;background:' . $color . ';color:#fff;text-decoration:none;padding:10px 18px;border-radius:8px;font-weight:600">Need to cancel?</a></p>';
            $text .= "\nCancel or manage: $manage\n";
        } elseif ($forHost) {
            $button = '<p style="margin:24px 0 0"><a href="' . e(url('admin')) . '" style="color:' . $color . '">Open your SyncCal dashboard</a></p>';
        }

        $logo = !empty($ws['logo_url']) ? '<img src="' . e($ws['logo_url']) . '" alt="" style="max-height:40px;margin-bottom:12px"><br>' : '';
        $html = '<!doctype html><html><body style="margin:0;background:#f1f5f9;font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif">'
            . '<div style="max-width:560px;margin:0 auto;padding:24px 16px">'
            . '<div style="background:#fff;border-radius:12px;padding:28px;border-top:4px solid ' . $color . '">'
            . $logo . '<h1 style="font-size:20px;margin:0 0 12px;color:#0f172a">' . e($subject) . '</h1>'
            . '<p style="margin:0 0 16px;color:#334155;line-height:1.5">' . $intro . '</p>'
            . '<table style="border-collapse:collapse;font-size:15px">' . $table . '</table>' . $button
            . '</div><p style="text-align:center;color:#94a3b8;font-size:12px;margin-top:16px">' . e($ws['name']) . '</p>'
            . '</div></body></html>';

        return [$subject, $html, $text];
    }
}
