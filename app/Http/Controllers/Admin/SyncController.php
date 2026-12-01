<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CamsysSyncRun;
use App\Services\Camsys\CamsysSync;
use App\Services\Directory\DirectoryClient;
use App\Services\Directory\DirectoryImport;
use App\Services\AuditLogger;
use App\Services\System\DatabaseUpdate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class SyncController extends Controller
{
    private const MIGRATE = 'The database is not up to date yet. Press Update database at the top of this page, then try again.';

    public function index(DirectoryClient $directory, CamsysSync $camsys, DatabaseUpdate $database): Response
    {
        return Inertia::render('Admin/Sync/Index', [
            'directoryReady' => $directory->configured(),
            'camsysReady' => $camsys->configured(),
            // New code can bring database changes (e.g. the directory columns); until they are applied, saving fails.
            'pendingUpdates' => count($database->pending()),
            'runs' => CamsysSyncRun::latest('id')->limit(50)->get()->map(fn (CamsysSyncRun $r) => [
                ...$r->only('id', 'trigger', 'records_seen', 'upserted'),
                'source' => $r->source ?? 'camsys',
                'error' => $this->plainError($r->error),
                'started_at' => $r->started_at->toDateTimeString(),
                'seconds' => $r->finished_at?->diffInSeconds($r->started_at, absolute: true),
            ]),
        ]);
    }

    /** Older runs saved the raw database error (host, table, query): never show that, only what to do. */
    private function plainError(?string $error): ?string
    {
        return $error !== null && (str_contains($error, 'SQLSTATE') || str_contains($error, 'SQL:')) ? CamsysSync::FAILED : $error;
    }

    public function store(Request $request, CamsysSync $sync): RedirectResponse
    {
        if (! $sync->configured()) {
            return back()->with('error', CamsysSync::NOT_SET);
        }
        $run = $sync->syncAll('manual', $request->user());
        $sync->recomputeYearGroups();

        return back()->with($run->error ? 'error' : 'success', $run->error ?? "Synced {$run->upserted} of {$run->records_seen} students.");
    }

    /** One button instead of `php artisan migrate --force`: adds the new tables and columns. Audited. */
    public function updateDatabase(DatabaseUpdate $database, AuditLogger $audit): RedirectResponse
    {
        $result = $database->run();
        $audit->log('database.update', null, $result);

        return back()->with(
            $result['ok'] ? 'success' : 'error',
            $result['ok'] ? "Database updated ({$result['count']} change(s)). Everything is ready." : 'The database update failed. The details are in the server log (storage/logs).',
        );
    }

    public function directory(Request $request, DirectoryImport $import): RedirectResponse
    {
        if (! Schema::hasColumn('students', 'hub_id')) {
            return back()->with('error', self::MIGRATE);
        }
        $run = $import->run('manual', $request->user());
        if ($run->error) {
            return back()->with('error', $run->error);
        }
        $s = $import->summary;
        $message = "Directory read: {$run->records_seen} people, {$run->upserted} added or updated ({$s['students']} students, {$s['staff']} staff).";
        $leftOut = array_sum($s['reasons']) + $s['skipped'];
        if ($leftOut > 0) {
            $why = collect($s['reasons'])->map(fn (int $n, string $reason) => "{$n} {$reason}")->values()->all();
            if ($s['skipped'] > 0) {
                $why[] = "{$s['skipped']} without an email";
            }
            $message .= " {$leftOut} left out: ".implode('; ', array_slice($why, 0, 4)).'.';
        }

        return back()->with('success', $message);
    }
}
