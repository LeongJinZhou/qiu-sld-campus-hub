<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CamsysSyncRun;
use App\Services\Camsys\CamsysSync;
use App\Services\Directory\DirectoryClient;
use App\Services\Directory\DirectoryImport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SyncController extends Controller
{
    public function index(DirectoryClient $directory): Response
    {
        return Inertia::render('Admin/Sync/Index', [
            'directoryReady' => $directory->configured(),
            'runs' => CamsysSyncRun::latest('id')->limit(50)->get()->map(fn (CamsysSyncRun $r) => [
                ...$r->only('id', 'source', 'trigger', 'records_seen', 'upserted', 'error'),
                'started_at' => $r->started_at->toDateTimeString(),
                'seconds' => $r->finished_at?->diffInSeconds($r->started_at, absolute: true),
            ]),
        ]);
    }

    public function store(Request $request, CamsysSync $sync): RedirectResponse
    {
        $run = $sync->syncAll('manual', $request->user());
        $sync->recomputeYearGroups();

        return back()->with($run->error ? 'error' : 'success', $run->error ?? "Synced {$run->upserted} of {$run->records_seen} students.");
    }

    public function directory(Request $request, DirectoryImport $import): RedirectResponse
    {
        $run = $import->run('manual', $request->user());

        return back()->with(
            $run->error ? 'error' : 'success',
            $run->error ?? "Directory read: {$run->records_seen} people, {$run->upserted} added or updated.",
        );
    }
}
