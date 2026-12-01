<?php

namespace App\Services\Mail;

use App\Mail\TestEmail;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Is email getting out? Reads the mail settings (never the passwords), the emails waiting in the queue and the ones
 * that failed, sends a test email at once and puts failed emails back in the queue. Errors are turned into plain
 * words for the Super Admin; the full error goes to the server log only.
 */
class MailHealth
{
    /** Queued notification emails carry this class name in their payload. */
    private const MAIL_JOB = '%SendQueuedNotifications%';

    /** A queued email older than this means nothing is running the queue (the schedule:run cron). */
    private const STUCK_MINUTES = 5;

    private const ROUTE_NAMES = ['smtp' => 'the Haraka mail server', 'gmail' => 'Gmail directly'];

    /** @return array<string, mixed> */
    public function status(): array
    {
        $mailer = (string) config('mail.default');
        $oldest = DB::table('jobs')->where('payload', 'like', self::MAIL_JOB)->min('created_at');
        $failed = DB::table('failed_jobs')->where('payload', 'like', self::MAIL_JOB);
        $last = (clone $failed)->latest('failed_at')->first(['exception', 'failed_at']);
        $stuck = $oldest !== null && CarbonImmutable::createFromTimestamp((int) $oldest)->addMinutes(self::STUCK_MINUTES)->isPast();

        return [
            'sends' => ! in_array($mailer, ['log', 'array'], true),
            'mailer' => $mailer,
            'gmailReady' => filled(config('mail.mailers.gmail.username')) && filled(config('mail.mailers.gmail.password')),
            'from' => (string) config('mail.from.address'),
            'waiting' => DB::table('jobs')->where('payload', 'like', self::MAIL_JOB)->count(),
            'stuck' => $stuck,
            'failed' => $failed->count(),
            'lastError' => $last ? $this->plain((string) $last->exception) : null,
            'lastFailedAt' => $last?->failed_at,
        ];
    }

    /**
     * Sends the test email now, trying each mail server in the order real emails use, so the answer names the one
     * that worked or the reason the last one failed (the failover itself only says "all transports failed").
     *
     * @return array{ok: bool, message: string}
     */
    public function sendTest(string $to, string $name): array
    {
        $default = (string) config('mail.default');
        if (in_array($default, ['log', 'array'], true)) {
            return ['ok' => false, 'message' => $this->plain('mailer is log')];
        }
        $routes = $default === 'failover' ? (array) config('mail.mailers.failover.mailers') : [$default];
        $reason = 'no mail server set';
        foreach ($routes as $route) {
            try {
                Mail::mailer($route)->to($to)->send(new TestEmail($name));

                $via = self::ROUTE_NAMES[$route] ?? $route;

                return ['ok' => true, 'message' => "Test email sent to {$to} through {$via}. Check the inbox (and Spam)."];
            } catch (Throwable $e) {
                report($e);
                $reason = $e->getMessage();
            }
        }

        return ['ok' => false, 'message' => $this->plain($reason)];
    }

    /** Puts every failed email back in the queue. @return int how many */
    public function retryFailed(): int
    {
        $ids = DB::table('failed_jobs')->where('payload', 'like', self::MAIL_JOB)->pluck('uuid')->all();
        if ($ids !== []) {
            Artisan::call('queue:retry', ['id' => $ids]);
        }

        return count($ids);
    }

    /** What went wrong, in words the Super Admin can act on. Never echoes the server's own message (it can hold the login). */
    public function plain(string $error): string
    {
        $e = mb_strtolower($error);

        return match (true) {
            str_contains($e, 'all transports failed') => 'No mail server accepted the email. Press "Send me a test email" to see why.',
            str_contains($e, 'mailer is log') => 'Email is switched off: MAIL_MAILER is "log", so emails are only written to the log file. Set MAIL_MAILER=failover in .env, then run config:cache.',
            str_contains($e, 'authenticat'), str_contains($e, '535'), str_contains($e, 'username and password') => 'Gmail refused the login. Check GMAIL_USERNAME and GMAIL_APP_PASSWORD in .env: it must be a 16-letter Google app password, not the normal Gmail password.',
            str_contains($e, 'could not be established'), str_contains($e, 'timed out'), str_contains($e, 'refused'), str_contains($e, 'unable to connect') => filled(config('mail.mailers.gmail.password'))
                ? 'The mail server could not be reached. The host may block outgoing port 587 to smtp.gmail.com: ask the host to open it.'
                : 'The Haraka mail server is not running and no Gmail backup is set. Put the Google app password in GMAIL_APP_PASSWORD in .env, then run config:cache.',
            str_contains($e, 'certificate'), str_contains($e, 'ssl'), str_contains($e, 'tls') => 'The secure connection to the mail server failed. Check MAIL_VERIFY_PEER and the server certificate.',
            str_contains($e, 'daily'), str_contains($e, 'limit'), str_contains($e, '550 5.4.5') => 'Gmail\'s daily sending limit was reached. Emails will go out again tomorrow (Retry failed emails).',
            str_contains($e, 'address'), str_contains($e, 'rfc') => 'An email address was not valid.',
            default => 'Sending failed. The details are in storage/logs on the server.',
        };
    }
}
