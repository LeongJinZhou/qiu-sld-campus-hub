import Badge from '@/Components/ui/Badge';
import Button from '@/Components/ui/Button';
import Table from '@/Components/ui/Table';
import PortalLayout from '@/Layouts/PortalLayout';
import { url } from '@/lib/url';
import { Head, useForm } from '@inertiajs/react';

interface Run {
    id: number;
    source: 'camsys' | 'directory';
    trigger: string;
    records_seen: number;
    upserted: number;
    error: string | null;
    started_at: string;
    seconds: number | null;
}
const SOURCE = { camsys: 'Student system', directory: 'QIU Directory' } as const;
const COLUMNS = [
    { key: 'started_at' as const, label: 'Started', sortable: true },
    { key: 'source' as const, label: 'From', sortable: true },
    { key: 'trigger' as const, label: 'Started by', sortable: true },
    { key: 'upserted' as const, label: 'Updated / checked' },
    { key: 'seconds' as const, label: 'Duration' },
    { key: 'error' as const, label: 'Result' },
];

interface Props {
    runs: Run[];
    directoryReady: boolean;
    camsysReady: boolean;
    pendingUpdates: number;
}

export default function Index({ runs, directoryReady, camsysReady, pendingUpdates }: Props) {
    const camsys = useForm({});
    const directory = useForm({});
    const database = useForm({});
    const busy = camsys.processing || directory.processing || database.processing;
    const needsMigration = pendingUpdates > 0;
    return (
        <PortalLayout title="Student records sync">
            <Head title="Student records sync" />
            <div className="grid gap-4">
                {needsMigration && (
                    <section role="alert" className="grid gap-3 rounded-card border border-danger/30 bg-danger/5 p-4 sm:grid-cols-[1fr_auto] sm:items-center">
                        <p className="text-sm text-ink">
                            The new version needs {pendingUpdates} database update{pendingUpdates === 1 ? '' : 's'}. Until then the directory cannot be saved. Press the button once; it is the same as running
                            php artisan migrate.
                        </p>
                        <Button loading={database.processing} disabled={busy} onClick={() => database.post(url('/admin/sync/update-database'), { preserveScroll: true })}>
                            Update database
                        </Button>
                    </section>
                )}
                <section className="grid gap-3 rounded-card border border-line bg-surface p-4 shadow-card sm:grid-cols-[1fr_auto] sm:items-center">
                    <div className="grid gap-1 text-sm text-ink-muted">
                        <p>
                            Press Refresh after the QIU Directory is updated. New students and staff are added, and names, phone numbers, programmes and departments are updated to match the directory. Nothing runs on a
                            timer. It never removes anyone or changes roles.
                        </p>
                        {!directoryReady && <p className="text-warning">Not connected yet: put this app&apos;s link from the QIU Directory Hub in DIRECTORY_LINK on the server.</p>}
                    </div>
                    <Button loading={directory.processing} disabled={busy || !directoryReady || needsMigration} onClick={() => directory.post(url('/admin/sync/directory'), { preserveScroll: true })}>
                        Refresh from directory
                    </Button>
                </section>
                <section className="grid gap-3 rounded-card border border-line bg-surface p-4 shadow-card sm:grid-cols-[1fr_auto] sm:items-center">
                    <div className="grid gap-1 text-sm text-ink-muted">
                        <p>Copy student details from the university student system (camsys) when you press Sync now. Nothing runs on a timer. The portal only reads from camsys; it never changes it.</p>
                        {!camsysReady && <p>Not used on this server: camsys is not connected (CAMSYS_HOST is empty). The QIU Directory above is the source.</p>}
                    </div>
                    <Button variant="secondary" loading={camsys.processing} disabled={busy || !camsysReady} onClick={() => camsys.post(url('/admin/sync'), { preserveScroll: true })}>
                        Sync now
                    </Button>
                </section>
                <Table
                    columns={COLUMNS}
                    rows={runs}
                    rowKey="id"
                    cells={{
                        source: (row) => SOURCE[row.source],
                        upserted: (row) => `${row.upserted} / ${row.records_seen}`,
                        seconds: (row) => (row.seconds === null ? '—' : `${row.seconds}s`),
                        error: (row) =>
                            row.error ? (
                                <span title={row.error}>
                                    <Badge tone="danger">Failed</Badge>
                                </span>
                            ) : (
                                <Badge tone="success">OK</Badge>
                            ),
                    }}
                />
            </div>
        </PortalLayout>
    );
}
