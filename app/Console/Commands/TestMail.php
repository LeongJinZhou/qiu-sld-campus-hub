<?php

namespace App\Console\Commands;

use App\Services\Mail\MailHealth;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('mail:test {to : the address to send the test email to}')]
#[Description('Send a test email now and say which mail server took it, or why none did')]
class TestMail extends Command
{
    public function handle(MailHealth $health): int
    {
        $to = (string) $this->argument('to');
        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $this->error('That is not an email address.');

            return self::FAILURE;
        }
        $result = $health->sendTest($to, 'there');
        $result['ok'] ? $this->info($result['message']) : $this->error($result['message']);

        $status = $health->status();
        $this->line("Waiting in the queue: {$status['waiting']}. Failed: {$status['failed']}.");
        if ($status['stuck']) {
            $this->warn('Emails have waited over 5 minutes. With WORK_AFTER_RESPONSE (or QUEUE_VIA_SCHEDULER) on they go out after each page visit; check storage/logs.');
        }

        return $result['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
