<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CamsysSyncRun;
use App\Services\Camsys\CamsysSync;
use App\Services\Directory\DirectoryClient;
use App\Services\Directory\DirectoryImport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class SyncController extends Controller
{
    private const MIGRATE = 'The database update has not been run on this server. Run php artisan migrate --force, then try again.';

    public function index(DirectoryClient $directory, CamsysSync $camsys): Response
    {
        return Inertia::render('Admin/Sync/Index', [
            'directoryReady' => $directory->configured(),
            'camsysReady' => $camsys->configured(),
            // The directory columns come with a database update; until `migrate` runs, the import cannot save.
            'needsMigration' => ! Schema::hasColumn('students', 'hub_id') || ! Schema::hasColumn('camsys_sync_runs', 'source'),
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

    public function directory(Request $request, DirectoryImport $import): RedirectResponse
    {
        if (! Schema::hasColumn('students', 'hub_id')) {
            return back()->with('error', self::MIGRATE);
        }
        $run = $import->run('manual', $request->user());

        return back()->with(
            $run->error ? 'error' : 'success',
            $run->error ?? "Directory read: {$run->records_seen} people, {$run->upserted} added or updated.",
        );
    }
}
