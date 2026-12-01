<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Notifications\BrandedEmail;
use App\Services\AuditLogger;
use App\Services\Mail\MailHealth;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/** SLD Admin > Email (Super Admin): is email getting out, a test email to yourself, and retrying failed emails. */
class EmailController extends Controller
{
    public function index(MailHealth $health): Response
    {
        return Inertia::render('Admin/Email/Index', ['status' => $health->status()]);
    }

    /** The test goes only to the signed-in Super Admin's own address, so this can never be used to send mail to others. */
    public function test(Request $request, MailHealth $health, AuditLogger $audit): RedirectResponse
    {
        $user = $request->user();
        $result = $health->sendTest($user->email, (string) $user->name);
        $audit->log('email.test', $user, ['ok' => $result['ok']]);

        return back()->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    /** Sample emails in the real design, so the Super Admin sees what people receive. Fixed text, no real data. */
    public function preview(Request $request, string $sample): HttpResponse
    {
        $samples = [
            'approval' => ['Event proposal waiting for you', 'Photography Club sent "Night Shoot 2027" for your signature. It must be signed before 12 Jan 2027.', '/approvals/1'],
            'payment' => ['Complete your Chess Club membership', 'Your membership payment of RM 20.00 is still outstanding.', '/membership/join'],
            'returned' => ['Event proposal returned', 'Dr Lim (Advisor) returned it: please add the venue booking. You can correct it and submit again; everyone signs again.', '/documents/1'],
            'approved' => ['Event proposal approved', 'All approvers have signed. You can now run the event.', '/documents/1'],
            'event' => ['You are helping at Welcome Night', 'You can scan tickets and attendance at the door.', '/events/1/attendance'],
            'post' => ['Debate Club posted', 'Trials for the national debate team are this Friday at 4 PM in LT2.', '/posts/1'],
        ];
        abort_unless(isset($samples[$sample]), 404);
        [$title, $body, $path] = $samples[$sample];

        return response()->view('emails.notification', BrandedEmail::data((string) $request->user()->name, $title, $body, url($path), $sample === 'post' ? 'club_posts' : null));
    }

    public function retry(MailHealth $health, AuditLogger $audit): RedirectResponse
    {
        $count = $health->retryFailed();
        $audit->log('email.retry', null, ['count' => $count]);

        return back()->with('success', $count === 0 ? 'No failed emails to send again.' : "{$count} failed email(s) are back in the queue and will go out within a minute.");
    }
}
