<?php

namespace App\Services\Directory;

use App\Enums\StudentStatus;
use App\Models\CamsysSyncRun;
use App\Models\IntakeMap;
use App\Models\Staff;
use App\Models\Student;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Camsys\StudentIdParser;
use App\Services\Time\YearGroupCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * Brings students and staff in from the QIU Directory Hub so they can be appointed before their first sign-in.
 *
 * Run by hand only (no timer). The hub is the source: each run updates name, phone and programme of known students
 * and name, number, department and title of staff from the hub's non-empty values. Safe by design: one transaction
 * (a failed read changes nothing); never deletes or deactivates anyone; a student's email, ID, intake and status are
 * kept; staff roles, approver roles and the active flag are never touched; empty hub values never wipe stored ones.
 */
class DirectoryImport
{
    /** Student columns refreshed from the hub on every run, as column => hub field. */
    private const STUDENT_FIELDS = [
        'name' => ['STUDENT_NAME', 255],
        'mobile_no' => ['STUDENT_MOBILE_NO', 255],
        'programme' => ['PROGRAMME', 255],
        'programme_code' => ['PROGRAMME_CODE', 50],
    ];

    public function __construct(
        private readonly DirectoryClient $client,
        private readonly YearGroupCalculator $yearGroups,
        private readonly AuditLogger $audit,
    ) {}

    /** What the last run did, for the message on the page: counts and why rows were left out (no personal data). */
    public array $summary = [];

    public function run(string $trigger, ?User $actor = null): CamsysSyncRun
    {
        $run = CamsysSyncRun::create(['source' => 'directory', 'trigger' => $trigger, 'triggered_by' => $actor?->id, 'started_at' => now()]);
        $counts = ['students' => 0, 'staff' => 0, 'skipped' => 0];
        $reasons = [];

        try {
            $data = $this->client->fetch();
            $run->records_seen = count($data['students']) + count($data['staff']);
            DB::transaction(function () use ($data, &$counts, &$reasons): void {
                $parser = new StudentIdParser(IntakeMap::months());
                foreach ($data['students'] as $row) {
                    $this->count($counts, 'students', $this->safely($reasons, fn () => is_array($row) ? $this->student($row, $parser) : null));
                }
                foreach ($data['staff'] as $row) {
                    $this->count($counts, 'staff', $this->safely($reasons, fn () => is_array($row) ? $this->staff($row) : null));
                }
            });
            $run->upserted = $counts['students'] + $counts['staff'];
        } catch (DirectoryError $e) {
            $run->error = $e->getMessage();
        } catch (Throwable $e) {
            Log::error('directory.import failed', ['reason' => $this->reason($e)]);
            $run->error = 'The directory import failed ('.$this->reason($e).'). Nothing was changed.';
        }

        $run->finished_at = now();
        $run->save();
        arsort($reasons);
        $this->summary = $counts + ['seen' => $run->records_seen, 'reasons' => $reasons];
        if ($reasons !== []) {
            Log::warning('directory.import left rows out', $reasons);
        }
        $this->audit->log('directory.import', $run, $counts + ['seen' => $run->records_seen, 'failed' => $run->error !== null, 'left_out' => $reasons]);

        return $run;
    }

    /**
     * One row in its own savepoint: a row the database refuses is left out and counted by reason, and every other
     * row still saves (before, one bad row out of 6000 cancelled the whole import).
     *
     * @param  array<string, int>  $reasons
     * @param  callable(): (bool|null)  $save
     */
    private function safely(array &$reasons, callable $save): ?bool
    {
        try {
            return DB::transaction($save);
        } catch (Throwable $e) {
            $reason = $this->reason($e);
            $reasons[$reason] = ($reasons[$reason] ?? 0) + 1;

            return null;
        }
    }

    /** Why the database refused a row, named by column or key only (the raw message can hold emails and names). */
    private function reason(Throwable $e): string
    {
        if (! $e instanceof QueryException) {
            return class_basename($e);
        }
        $code = (int) ($e->errorInfo[1] ?? 0);
        $message = (string) ($e->errorInfo[2] ?? $e->getMessage());
        $name = preg_match("/(?:column|for key) '([^']+)'|constraint failed: ([\\w.]+)/i", $message, $m) ? ($m[1] ?: $m[2]) : 'unknown';

        return match (true) {
            $code === 1062 || str_contains($message, 'UNIQUE') => "already used by another record ({$name})",
            $code === 1406 => "value too long ({$name})",
            $code === 1048 || str_contains($message, 'NOT NULL') => "missing value ({$name})",
            in_array($code, [1265, 1366, 1292], true) => "value in the wrong format ({$name})",
            default => "database error {$code}",
        };
    }

    /**
     * @param  array<string, mixed>  $row
     * @return bool|null true = added or changed, false = already up to date, null = skipped (no email or ID)
     */
    private function student(array $row, StudentIdParser $parser): ?bool
    {
        $hubId = $this->int($row['HUB_ID'] ?? null);
        $email = strtolower($this->text($row['E_MAIL'] ?? null) ?? '');
        if ($hubId === null || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null; // no way to sign in without an email
        }
        // Everyone with an email comes in: a missing student ID gets a placeholder SLD can see and correct.
        $number = $this->text($row['STUDENT_NUMBER'] ?? null, 50) ?? "HUB-{$hubId}";

        $student = Student::where('hub_id', $hubId)->first()
            ?? Student::where('student_number', $number)->first()
            ?? Student::where('email', $email)->first();

        if ($student) {
            $student->hub_id = $hubId;
            $student->user_id ??= $this->freeUser($email, 'students');
            // The hub is the daily source: its non-empty values replace stored ones (email and ID stay, they link sign-in).
            foreach (self::STUDENT_FIELDS as $column => [$field, $max]) {
                $student->{$column} = $this->text($row[$field] ?? null, $max) ?? $student->{$column};
            }
        } else {
            $intake = $this->intake($parser, $number, $this->int($row['YEAR_ENTRY'] ?? null));
            $student = new Student([
                'hub_id' => $hubId,
                'student_number' => $number,
                'user_id' => $this->freeUser($email, 'students'),
                'name' => $this->text($row['STUDENT_NAME'] ?? null) ?? $email,
                'email' => $email,
                'mobile_no' => $this->text($row['STUDENT_MOBILE_NO'] ?? null),
                'programme' => $this->text($row['PROGRAMME'] ?? null) ?? '',
                'programme_code' => $this->text($row['PROGRAMME_CODE'] ?? null, 50) ?? '',
                // The hub lists current students only.
                'programme_status' => 'Active',
                'status' => StudentStatus::Active,
                'year_entry' => $intake['year'],
                'intake_month' => $intake['month'],
                'year_group' => $intake['month'] === null ? null : $this->yearGroups->calculate($intake['year'], $intake['month'], CarbonImmutable::now())->label,
                'synced_at' => now(),
            ]);
        }

        return $this->saveIfChanged($student);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return bool|null as for student()
     */
    private function staff(array $row): ?bool
    {
        $hubId = $this->int($row['HUB_ID'] ?? null);
        $email = strtolower($this->text($row['E_MAIL'] ?? null) ?? '');
        if ($hubId === null || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        $staff = Staff::where('hub_id', $hubId)->first() ?? Staff::firstOrNew(['email' => $email]);
        if (! $staff->exists) {
            $staff->active = true;
        }
        $staff->hub_id = $hubId;
        $staff->email = $email;
        $staff->user_id ??= $this->freeUser($email, 'staff');
        foreach (['name' => ['STAFF_NAME', 255], 'staff_number' => ['STAFF_NUMBER', 50], 'department' => ['DEPARTMENT', 255], 'title' => ['JOB_TITLE', 255]] as $column => [$field, $max]) {
            $staff->{$column} = $this->text($row[$field] ?? null, $max) ?? $staff->{$column};
        }
        $staff->name ??= $email;

        return $this->saveIfChanged($staff);
    }

    /**
     * @param  array{students: int, staff: int, skipped: int}  $counts
     * @param  'students'|'staff'  $type
     */
    private function count(array &$counts, string $type, ?bool $result): void
    {
        match ($result) {
            null => $counts['skipped']++,
            true => $counts[$type]++,
            false => null,
        };
    }

    private function saveIfChanged(Student|Staff $model): bool
    {
        if ($model->exists && ! $model->isDirty()) {
            return false;
        }
        $model->save();

        return true;
    }

    /**
     * The intake from a real QIU ID, else the hub's entry year, else this year (the column needs a year; the year
     * group then stays empty because the month is unknown).
     *
     * @return array{year: int, month: int|null}
     */
    private function intake(StudentIdParser $parser, string $number, ?int $yearEntry): array
    {
        try {
            $parsed = $parser->parse($number, $yearEntry);

            return ['year' => $parsed->year, 'month' => $parsed->month];
        } catch (InvalidArgumentException) {
            $valid = $yearEntry !== null && $yearEntry > 1990 && $yearEntry <= (int) date('Y') + 1;

            return ['year' => $valid ? $yearEntry : (int) date('Y'), 'month' => null];
        }
    }

    /** The account with this email, unless it is already linked to another row of the table (user_id is unique). */
    private function freeUser(string $email, string $table): ?int
    {
        $id = User::where('email', $email)->value('id');

        return $id !== null && ! DB::table($table)->where('user_id', $id)->exists() ? $id : null;
    }

    private function text(mixed $value, int $max = 255): ?string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    private function int(mixed $value): ?int
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }
}
