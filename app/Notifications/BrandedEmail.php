<?php

namespace App\Notifications;

/**
 * What every Campus Hub email shows, worked out from the notification itself: a coloured label saying what kind of
 * email it is, one line saying what to do, the button text and a subject that starts with the label, so the reader
 * knows from the inbox list what the email is and whether they must act.
 */
final class BrandedEmail
{
    /** Label colours: [label background, label text, accent]. Red = act now, amber = soon, green = done, blue = news. */
    private const TONES = [
        'act' => ['#fbe9ea', '#b21f27', '#d12a32'],
        'soon' => ['#fdf1dc', '#8a5300', '#d98a00'],
        'done' => ['#e3f5ea', '#1b6b3a', '#23944f'],
        'news' => ['#e6effc', '#1d4f99', '#2f6fd1'],
        'quiet' => ['#efeff1', '#4b4b53', '#71717a'],
    ];

    /**
     * Everything the email view needs.
     *
     * @return array<string, mixed>
     */
    public static function data(string $name, string $title, string $body, string $url, ?string $category = null): array
    {
        [$kind, $tone, $todo] = self::kind($title, $url, $category);
        [$pillBg, $pillInk, $accent] = self::TONES[$tone];

        return [
            'name' => self::greetingName($name),
            'title' => $title,
            'body' => $body,
            'url' => $url,
            'action' => self::actionLabel($url),
            'kind' => $kind,
            'todo' => $todo,
            'pillBg' => $pillBg,
            'pillInk' => $pillInk,
            'accent' => $accent,
            'urgent' => $tone === 'act',
            'bannerUrl' => url('brand/email-banner.gif'),
            'notificationsUrl' => url('/notifications'),
            'settingsUrl' => url('/notifications?settings=1'),
            'mutable' => $category !== null,
        ];
    }

    /** "[Approval needed] Event proposal waiting for you", one line only: a line break can never add an email header. */
    public static function subject(string $title, string $url, ?string $category = null): string
    {
        $clean = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $title));

        return mb_substr('['.self::kind($title, $url, $category)[0].'] '.$clean, 0, 180);
    }

    /**
     * The kind of email: [label, tone, what to do]. Checked from the most to the least urgent.
     *
     * @return array{0: string, 1: key-of<self::TONES>, 2: string}
     */
    public static function kind(string $title, string $url, ?string $category = null): array
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $t = mb_strtolower($title);
        $has = static fn (string ...$words): bool => array_any($words, static fn (string $w): bool => str_contains($t, $w));

        return match (true) {
            $category === 'club_posts' => ['Club post', 'news', 'A club you follow posted something new. Open it to read more.'],
            in_array($category, ['likes', 'comments', 'saves', 'follows'], true) => ['Club activity', 'quiet', 'Nothing to do. Open it to see who it was.'],
            $has('not approved', 'returned', 'rejected', 'declined') => ['Returned', 'soon', 'Read the comment, correct it and submit again.'],
            $has(' approved', 'all approvers have signed') => ['Approved', 'done', 'Nothing more to do. Open it to view or download.'],
            $has('with higher authorities') => ['In progress', 'news', 'Nothing to do yet. You will get an email when it is decided.'],
            str_contains($path, '/approvals/'), $has('waiting for you', 'to approve') => ['Approval needed', 'act', 'Check the details, then sign or return it with a comment.'],
            str_contains($path, '/withdrawals/'), str_starts_with($t, 'sign ') => ['Signature needed', 'act', 'Check the details and sign.'],
            str_contains($path, '/indemnit') => ['Form to sign', 'act', 'Read the form and sign it before the closing date.'],
            str_contains($path, '/pay'), str_contains($path, '/membership'), $has('membership') => ['Payment due', 'soon', 'Pay to keep your membership active.'],
            $has('due', 'reminder', 'unfinished', 'deadline') => ['Reminder', 'soon', 'This needs doing soon. Open it to finish.'],
            str_contains($path, '/certificates'), $has('thank you for your service', 'certificate') => ['Certificate', 'done', 'Your certificate is ready to download.'],
            $has('reported') => ['Needs review', 'act', 'A post was reported. Review it in Moderation.'],
            str_contains($path, '/agm'), str_contains($path, '/meetings/'), $has('meeting', 'agm') => ['Meeting', 'news', 'Note the date and time. Open it for the details.'],
            str_contains($path, '/events/'), str_contains($path, '/elections/'), $has('event', 'election') => ['Event', 'news', 'Open it for the details.'],
            str_contains($path, '/admin/') => ['For SLD', 'act', 'This waits for SLD. Open it in SLD Admin.'],
            default => ['Campus Hub update', 'quiet', 'Open Campus Hub for the details.'],
        };
    }

    /** The button says what the link does. */
    public static function actionLabel(string $url): string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);

        return match (true) {
            str_contains($path, '/approvals/') => 'Review and sign',
            str_contains($path, '/withdrawals/') => 'Open the fund withdrawal',
            str_contains($path, '/pay') => 'Pay now',
            str_contains($path, '/indemnit') => 'Sign the form',
            str_contains($path, '/meetings/') => 'Open the meeting',
            str_contains($path, '/events/') => 'View the event',
            str_contains($path, '/posts/') => 'View the post',
            str_contains($path, '/admin/') => 'Open in SLD Admin',
            str_contains($path, '/clubs/') => 'Open the club',
            default => 'Open Campus Hub',
        };
    }

    /** First word of the name; a title ("Dr", "Ms") needs the next word too, or the email opens with "Dear Dr,". */
    public static function greetingName(string $name): string
    {
        $words = preg_split('/\s+/', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $first = $words[0] ?? 'there';
        if (isset($words[1]) && preg_match('/^(dr|mr|mrs|ms|miss|prof|ir|ts|dato|datuk|datin|puan|encik|cik)\.?$/i', $first)) {
            $first .= ' '.$words[1];
        }

        return $first;
    }
}
