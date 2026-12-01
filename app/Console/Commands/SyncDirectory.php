<?php

namespace App\Console\Commands;

use App\Services\Directory\DirectoryClient;
use App\Services\Directory\DirectoryImport;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('directory:sync')]
#[Description('Bring students and staff in from the QIU Directory Hub link (DIRECTORY_LINK)')]
class SyncDirectory extends Command
{
    public function handle(DirectoryClient $client, DirectoryImport $import): int
    {
        if (! $client->configured()) {
            $this->warn('DIRECTORY_LINK is not set; nothing to do.');

            return self::SUCCESS;
        }
        $run = $import->run('schedule');
        if ($run->error) {
            $this->error($run->error);

            return self::FAILURE;
        }
        $this->info("Directory: {$run->upserted} added or updated of {$run->records_seen} people.");

        return self::SUCCESS;
    }
}
