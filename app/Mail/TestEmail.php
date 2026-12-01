<?php

namespace App\Mail;

use App\Notifications\BrandedEmail;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A test email in the same design as every notification. Sent at once (not queued) so the result is known. */
class TestEmail extends Mailable
{
    private const TITLE = 'Email from Campus Hub works';

    public function __construct(private readonly string $name) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: '[Test] '.self::TITLE);
    }

    public function content(): Content
    {
        $data = BrandedEmail::data(
            $this->name,
            self::TITLE,
            'This is a test from SLD Admin. Approvals, payments, reminders and club news will reach people in this design.',
            url('/admin/email'),
        );

        return new Content(
            view: 'emails.notification',
            text: 'emails.notification-text',
            with: ['kind' => 'Test email', 'todo' => 'Nothing to do. If you can read this, email works.'] + $data,
        );
    }
}
