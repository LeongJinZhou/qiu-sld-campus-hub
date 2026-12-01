<?php

namespace App\Services\System;

use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\Artisan;
use Throwable;

/**
 * The database update (Laravel migrations) from the browser, for hosting without a terminal: the Super Admin sees
 * when one is waiting and applies it with one button instead of `php artisan migrate --force`.
 */
class DatabaseUpdate
{
    public function __construct(private readonly Migrator $migrator) {}

    /** @return list<string> names of the updates not applied yet */
    public function pending(): array
    {
        $files = $this->migrator->getMigrationFiles([database_path('migrations')]);
        $ran = $this->migrator->repositoryExists() ? $this->migrator->getRepository()->getRan() : [];

        return array_values(array_diff(array_keys($files), $ran));
    }

    /** Applies every waiting update. @return array{ok: bool, count: int} */
    public function run(): array
    {
        $count = count($this->pending());
        try {
            $code = Artisan::call('migrate', ['--force' => true]);

            return ['ok' => $code === 0, 'count' => $count];
        } catch (Throwable $e) {
            report($e);

            return ['ok' => false, 'count' => 0];
        }
    }
}
