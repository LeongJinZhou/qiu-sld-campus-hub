<?php

namespace App\Notifications\Concerns;

use App\Notifications\BrandedEmail;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Every notification also goes to the person's email (through the SMTP server in MAIL_*), in one branded template:
 * a label saying what kind of email it is, the title, the message, one line saying what to do, a button straight to
 * the action (sign an approval, pay, open the record) and a link to all notifications. The in-app copy is saved at
 * once; the email is queued.
 */
trait SendsBrandedMail
{
    /** @return array<string, string> the in-app notice is written immediately; only the email waits for the queue */
    public function viaConnections(): array
    {
        return ['database' => 'sync'];
    }

    protected function brandedMail(object $notifiable, string $title, string $body, string $url, ?string $category = null): MailMessage
    {
        return (new MailMessage)
            ->subject(BrandedEmail::subject($title, $url, $category))
            ->view(
                ['html' => 'emails.notification', 'text' => 'emails.notification-text'],
                BrandedEmail::data((string) ($notifiable->name ?? ''), $title, $body, $url, $category),
            );
    }
}
