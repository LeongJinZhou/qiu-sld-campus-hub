<?php

namespace App\Services\Camsys;

use App\Enums\StudentStatus;
use App\Models\CamsysSyncRun;
use App\Models\IntakeMap;
use App\Models\Student;
use App\Models\User;
use App\Services\Time\YearGroupCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * Pulls students from camsys (SELECT only) into `students`, copying only the columns the SLD rules allow.
 * A student can have several rows (e.g. Foundation then Degree); the latest intake wins.
 */
class CamsysSync
{
    /** The only camsys columns the portal may read. */
    public const ALLOWED_COLUMNS = [
        'STUDENT_NUMBER', 'STUDENT_NAME', 'GENDER', 'STUDENT_MOBILE_NO', 'E_MAIL', 'PROGRAMME_STATUS',
        'PROFILE_STATUS', 'PROGRAMME', 'PROGRAMME_CODE', 'TYPE_OF_PROGRAMME', 'YEAR_ENTRY', 'INTAKE_NUMBER',
        'COURSE_DURATION', 'GRADUATED_DATE',
    ];

    public function __construct(
        private readonly StatusMapper $statuses,
        private readonly YearGroupCalculator $yearGroups,
    ) {}

    /** Shown instead of the database error, which can hold hosts, table names and queries. */
    public const NOT_SET = 'camsys is not connected on this server (CAMSYS_HOST is empty). Use Refresh from directory instead.';

    public const FAILED = 'Could not read camsys. Nothing was changed. The details are in the server log.';

    /** Is a camsys database set up here? A MySQL camsys needs a host and a user; the local copy needs its file. */
    public function configured(): bool
    {
        $connection = (array) config('database.connections.camsys');

        return ($connection['driver'] ?? null) === 'mysql'
            ? filled($connection['host'] ?? null) && filled($connection['username'] ?? null)
            : is_file((string) ($connection['database'] ?? ''));
    }

    public function syncAll(string $trigger, ?User $actor = null): CamsysSyncRun
    {
        $run = CamsysSyncRun::create(['trigger' => $trigger, 'triggered_by' => $actor?->id, 'started_at' => now()]);
        $parser = new StudentIdParser(IntakeMap::months());

        if (! $this->configured()) {
            $run->error = self::NOT_SET;
        } else {
            try {
                $this->query()->orderBy('STUDENT_NUMBER')->chunk(500, function ($rows) use ($run, $parser): void {
                    foreach ($this->latestPerStudent($rows->all()) as $row) {
                        $run->records_seen++;
                        $run->upserted += $this->upsert($row, $parser) ? 1 : 0;
                    }
                });
            } catch (Throwable $e) {
                $run->error = self::FAILED;
                report($e);
            }
        }

        $run->finished_at = now();
        $run->save();

        return $run;
    }

    /** Refreshes one student by their QIU email (used on every login). */
    public function syncByEmail(string $email): ?Student
    {
        if (! $this->configured()) {
            // No camsys here (the QIU Directory Hub is the source): sign in from the stored record, no error per login.
            return Student::where('email', strtolower($email))->first();
        }
        try {
            $rows = $this->query()->whereRaw('LOWER(E_MAIL) = ?', [strtolower($email)])->get()->all();
        } catch (Throwable $e) {
            // camsys down or not configured: sign in from the last nightly copy instead of failing every login.
            report($e);

            return Student::where('email', strtolower($email))->first();
        }
        $row = $this->latestPerStudent($rows)[0] ?? null;

        return $row ? $this->upsert($row, new StudentIdParser(IntakeMap::months())) : null;
    }

    /** Recomputes year groups from stored data; the date moves even when camsys does not. */
    public function recomputeYearGroups(): int
    {
        $today = CarbonImmutable::now();
        $updated = 0;
        Student::query()->whereNotNull('intake_month')->chunkById(500, function ($students) use ($today, &$updated): void {
            foreach ($students as $student) {
                $student->year_group = $this->yearGroups->calculate(
                    $student->year_entry,
                    $student->intake_month,
                    $today,
                    $student->course_duration,
                    $student->type_of_programme,
                    $student->status === StudentStatus::Alumni,
                )->label;
                $updated += (int) $student->isDirty('year_group');
                $student->save();
            }
        });

        return $updated;
    }

    private function query(): Builder
    {
        return DB::connection('camsys')->table('qapi_registration_mdl')->select(self::ALLOWED_COLUMNS);
    }

    /**
     * @param  list<object>  $rows
     * @return list<object>
     */
    private function latestPerStudent(array $rows): array
    {
        $latest = [];
        foreach ($rows as $row) {
            $current = $latest[$row->STUDENT_NUMBER] ?? null;
            if (! $current || [$row->YEAR_ENTRY, $row->INTAKE_NUMBER] > [$current->YEAR_ENTRY, $current->INTAKE_NUMBER]) {
                $latest[$row->STUDENT_NUMBER] = $row;
            }
        }

        return array_values($latest);
    }

    private function upsert(object $row, StudentIdParser $parser): ?Student
    {
        try {
            $intake = $parser->parse((string) $row->STUDENT_NUMBER, (int) $row->YEAR_ENTRY, $row->INTAKE_NUMBER !== null ? (int) $row->INTAKE_NUMBER : null);
        } catch (InvalidArgumentException $e) {
            Log::warning('camsys sync skipped student', ['reason' => $e->getMessage()]);

            return null;
        }

        $status = $this->statuses->map($row->PROGRAMME_STATUS);
        $email = strtolower(trim((string) $row->E_MAIL));

        return Student::updateOrCreate(['student_number' => $row->STUDENT_NUMBER], [
            // An email change in camsys must not cut the link to the existing account (sign-in re-points its email).
            'user_id' => User::where('email', $email)->value('id') ?? Student::where('student_number', $row->STUDENT_NUMBER)->value('user_id'),
            'name' => $row->STUDENT_NAME,
            'email' => $email,
            'gender' => $row->GENDER,
            'mobile_no' => $row->STUDENT_MOBILE_NO,
            'programme' => $row->PROGRAMME,
            'programme_code' => $row->PROGRAMME_CODE,
            'type_of_programme' => $row->TYPE_OF_PROGRAMME,
            'programme_status' => $row->PROGRAMME_STATUS,
            'profile_status' => $row->PROFILE_STATUS,
            'year_entry' => $intake->year,
            'intake_number' => $row->INTAKE_NUMBER,
            'intake_month' => $intake->month,
            'course_duration' => $row->COURSE_DURATION,
            'expected_end_date' => $this->date($row->GRADUATED_DATE),
            'status' => $status,
            'year_group' => $this->yearGroups->calculate(
                $intake->year,
                $intake->month,
                CarbonImmutable::now(),
                $row->COURSE_DURATION,
                $row->TYPE_OF_PROGRAMME,
                $status === StudentStatus::Alumni,
            )->label,
            'synced_at' => now(),
        ]);
    }

    /** camsys stores dates as varchar. */
    private function date(?string $value): ?string
    {
        try {
            return $value ? CarbonImmutable::parse($value)->toDateString() : null;
        } catch (Throwable) {
            return null;
        }
    }
}
