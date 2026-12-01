import Badge from '@/Components/ui/Badge';
import Button from '@/Components/ui/Button';
import Icon from '@/Components/ui/Icon';
import PortalLayout from '@/Layouts/PortalLayout';
import { url } from '@/lib/url';
import { Head, useForm } from '@inertiajs/react';

interface Status {
    sends: boolean;
    mailer: string;
    gmailReady: boolean;
    from: string;
    waiting: number;
    stuck: boolean;
    failed: number;
    lastError: string | null;
    lastFailedAt: string | null;
}

const SAMPLES = [
    { key: 'approval', label: 'Approval needed' },
    { key: 'payment', label: 'Payment due' },
    { key: 'returned', label: 'Returned' },
    { key: 'approved', label: 'Approved' },
    { key: 'event', label: 'Event' },
    { key: 'post', label: 'Club post' },
];

/** One sentence on the state of email, worst problem first. */
function verdict(s: Status): { tone: 'success' | 'warning' | 'danger'; text: string } {
    if (!s.sends) return { tone: 'danger', text: 'Email is switched off on this server (MAIL_MAILER is "' + s.mailer + '"). Nobody receives emails.' };
    if (s.stuck) return { tone: 'danger', text: 'Emails have waited over 5 minutes. They go out after each page visit; if they still wait, the details are in the server log (storage/logs).' };
    if (s.failed > 0) return { tone: 'warning', text: `${s.failed} email(s) failed. Send yourself a test email to see why, fix it, then send them again.` };
    if (!s.gmailReady && s.mailer === 'failover') return { tone: 'warning', text: 'No Gmail backup is set. If the Haraka mail server stops, emails wait until it is back.' };
    return { tone: 'success', text: 'Email is set up. Send yourself a test email to be sure it arrives.' };
}

function Stat({ label, value, tone }: { label: string; value: string; tone?: 'danger' | 'warning' }) {
    const ink = tone === 'danger' ? 'text-danger' : tone === 'warning' ? 'text-warning' : 'text-ink';
    return (
        <div className="rounded-card border border-line bg-surface p-4 shadow-card">
            <p className="text-xs font-medium uppercase tracking-wide text-ink-muted">{label}</p>
            <p className={`mt-1 text-2xl font-semibold tabular-nums ${ink}`}>{value}</p>
        </div>
    );
}

export default function Index({ status }: { status: Status }) {
    const test = useForm({});
    const retry = useForm({});
    const busy = test.processing || retry.processing;
    const v = verdict(status);
    const banner = { success: 'border-success/30 bg-success/5', warning: 'border-warning/30 bg-warning/5', danger: 'border-danger/30 bg-danger/5' }[v.tone];
    const mark = { success: 'text-success', warning: 'text-warning', danger: 'text-danger' }[v.tone];

    return (
        <PortalLayout title="Email">
            <Head title="Email" />
            <div className="grid gap-4">
                <section className={`flex items-start gap-3 rounded-card border p-4 ${banner}`} role="status">
                    <span className={`mt-0.5 shrink-0 ${mark}`}>
                        <Icon name={v.tone === 'success' ? 'check' : 'bell'} size={20} />
                    </span>
                    <p className="text-sm text-ink">{v.text}</p>
                </section>

                <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <Stat label="Waiting to send" value={String(status.waiting)} tone={status.stuck ? 'danger' : undefined} />
                    <Stat label="Failed" value={String(status.failed)} tone={status.failed > 0 ? 'warning' : undefined} />
                    <Stat label="Gmail backup" value={status.gmailReady ? 'Ready' : 'Not set'} tone={status.gmailReady ? undefined : 'warning'} />
                    <Stat label="Sent from" value={status.from.split('@')[0] || '—'} />
                </div>

                <section className="grid gap-3 rounded-card border border-line bg-surface p-4 shadow-card sm:grid-cols-[1fr_auto] sm:items-center">
                    <div className="grid gap-1 text-sm text-ink-muted">
                        <p>Every notification (approvals, payments, reminders, SLD requests, club news) is also emailed to the person. The test email goes to your own address only.</p>
                        {status.lastError && (
                            <p className="text-warning">
                                Last failure{status.lastFailedAt ? ` (${status.lastFailedAt})` : ''}: {status.lastError}
                            </p>
                        )}
                    </div>
                    <div className="flex flex-wrap gap-2 sm:justify-end">
                        <Button loading={test.processing} disabled={busy} onClick={() => test.post(url('/admin/email/test'), { preserveScroll: true })}>
                            Send me a test email
                        </Button>
                        <Button variant="secondary" loading={retry.processing} disabled={busy || status.failed === 0} onClick={() => retry.post(url('/admin/email/retry'), { preserveScroll: true })}>
                            Send failed emails again
                        </Button>
                    </div>
                </section>

                <section className="grid gap-3 rounded-card border border-line bg-surface p-4 shadow-card">
                    <div className="flex items-center justify-between gap-3">
                        <h2 className="text-base font-semibold">What people receive</h2>
                        <Badge>Opens in a new tab</Badge>
                    </div>
                    <p className="text-sm text-ink-muted">Each email says what it is in the subject and the coloured label, and tells the reader what to do.</p>
                    <div className="flex flex-wrap gap-2">
                        {SAMPLES.map((s) => (
                            <a
                                key={s.key}
                                href={url(`/admin/email/preview/${s.key}`)}
                                target="_blank"
                                rel="noopener"
                                className="rounded-full border border-line px-3 py-1.5 text-sm text-ink transition hover:border-primary hover:text-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary active:scale-95"
                            >
                                {s.label}
                            </a>
                        ))}
                    </div>
                </section>
            </div>
        </PortalLayout>
    );
}
