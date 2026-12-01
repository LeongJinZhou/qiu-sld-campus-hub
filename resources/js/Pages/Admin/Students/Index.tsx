import Badge from '@/Components/ui/Badge';
import EmptyState from '@/Components/ui/EmptyState';
import Input from '@/Components/ui/Input';
import Pagination from '@/Components/ui/Pagination';
import Table from '@/Components/ui/Table';
import PortalLayout from '@/Layouts/PortalLayout';
import { url } from '@/lib/url';
import { Head, router } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';

interface StudentRow {
    id: number;
    name: string;
    email: string;
    student_number: string;
    programme: string;
    year_group: string | null;
    status: string;
    last_login_at: string | null;
}
interface Page {
    data: StudentRow[];
    links: { url: string | null; label: string; active: boolean }[];
    total: number;
}
type Signed = 'all' | 'yes' | 'no';
interface Props {
    students: Page;
    filters: { q: string; signed: Signed };
    counts: { all: number; signedIn: number };
}

const COLUMNS = [
    { key: 'name' as const, label: 'Name' },
    { key: 'student_number' as const, label: 'Student ID' },
    { key: 'programme' as const, label: 'Programme' },
    { key: 'year_group' as const, label: 'Year' },
    { key: 'last_login_at' as const, label: 'Signed in' },
];

export default function Index({ students, filters, counts }: Props) {
    const [q, setQ] = useState(filters.q);
    const go = (next: Partial<Props['filters']>): void =>
        router.get(url('/admin/students'), { ...filters, q, ...next }, { preserveState: true, preserveScroll: true, replace: true });
    const search = (e: FormEvent): void => {
        e.preventDefault();
        go({ q });
    };
    const tabs: { key: Signed; label: string }[] = [
        { key: 'all', label: `All (${counts.all})` },
        { key: 'yes', label: `Signed in (${counts.signedIn})` },
        { key: 'no', label: `Not yet (${counts.all - counts.signedIn})` },
    ];

    return (
        <PortalLayout title="Students">
            <Head title="Students" />
            <div className="grid gap-4">
                <section className="grid gap-3 rounded-card border border-line bg-surface p-4 shadow-card">
                    <form onSubmit={search} role="search">
                        <Input label="Search" value={q} onChange={setQ} placeholder="Name, email or student ID, then Enter" maxLength={100} />
                    </form>
                    <div className="flex flex-wrap gap-2" role="tablist" aria-label="Signed in or not">
                        {tabs.map((t) => (
                            <button
                                key={t.key}
                                type="button"
                                role="tab"
                                aria-selected={filters.signed === t.key}
                                onClick={() => go({ signed: t.key })}
                                className={`rounded-full border px-3 py-1.5 text-sm transition active:scale-95 focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary ${
                                    filters.signed === t.key ? 'border-ink bg-ink text-white' : 'border-line text-ink hover:border-primary hover:text-primary'
                                }`}
                            >
                                {t.label}
                            </button>
                        ))}
                    </div>
                </section>

                {students.data.length === 0 ? (
                    <EmptyState title="No students found" description={filters.q ? 'Try another name, email or student ID.' : 'Press Refresh from directory on Student records sync to bring students in.'} />
                ) : (
                    <Table
                        columns={COLUMNS}
                        rows={students.data}
                        rowKey="id"
                        cells={{
                            name: (row) => (
                                <span className="grid">
                                    <span className="font-medium text-ink">{row.name}</span>
                                    <span className="text-xs text-ink-muted">{row.email}</span>
                                </span>
                            ),
                            year_group: (row) => row.year_group ?? '—',
                            last_login_at: (row) => (row.last_login_at ? <Badge tone="success">{row.last_login_at.slice(0, 10)}</Badge> : <Badge>Not yet</Badge>),
                        }}
                    />
                )}
                <Pagination links={students.links} />
            </div>
        </PortalLayout>
    );
}
