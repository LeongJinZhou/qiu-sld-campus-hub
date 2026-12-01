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
use Illuminate\Support\Facades\DB;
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
        'name' => 'STUDENT_NAME',
        'mobile_no' => 'STUDENT_MOBILE_NO',
        'programme' => 'PROGRAMME',
        'programme_code' => 'PROGRAMME_CODE',
    ];

    public function __construct(
        private readonly DirectoryClient $client,
        private readonly YearGroupCalculator $yearGroups,
        private readonly AuditLogger $audit,
    ) {}

    public function run(string $trigger, ?User $actor = null): CamsysSyncRun
    {
        $run = CamsysSyncRun::create(['source' => 'directory', 'trigger' => $trigger, 'triggered_by' => $actor?->id, 'started_at' => now()]);
        $counts = ['students' => 0, 'staff' => 0, 'skipped' => 0];

        try {
            $data = $this->client->fetch();
            $run->records_seen = count($data['students']) + count($data['staff']);
            DB::transaction(function () use ($data, &$counts): void {
                $parser = new StudentIdParser(IntakeMap::months());
                foreach ($data['students'] as $row) {
                    $this->count($counts, 'students', is_array($row) ? $this->student($row, $parser) : null);
                }
                foreach ($data['staff'] as $row) {
                    $this->count($counts, 'staff', is_array($row) ? $this->staff($row) : null);
                }
            });
            $run->upserted = $counts['students'] + $counts['staff'];
        } catch (DirectoryError $e) {
            $run->error = $e->getMessage();
        } catch (Throwable $e) {
            report($e);
            $run->error = 'The directory import failed. Nothing was changed.';
        }

        $run->finished_at = now();
        $run->save();
        $this->audit->log('directory.import', $run, $counts + ['seen' => $run->records_seen, 'failed' => $run->error !== null]);

        return $run;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return bool|null true = added or changed, false = already up to date, null = skipped (no email or ID)
     */
    private function student(array $row, StudentIdParser $parser): ?bool
    {
        $hubId = $this->int($row['HUB_ID'] ?? null);
        $email = strtolower($this->text($row['E_MAIL'] ?? null) ?? '');
        $number = $this->text($row['STUDENT_NUMBER'] ?? null);
        if ($hubId === null || ! filter_var($email, FILTER_VALIDATE_EMAIL) || $number === null) {
            return null;
        }

        $student = Student::where('hub_id', $hubId)->first()
            ?? Student::where('student_number', $number)->first()
            ?? Student::where('email', $email)->first();

        if ($student) {
            $student->hub_id = $hubId;
            $student->user_id ??= User::where('email', $student->email)->value('id');
            // The hub is the daily source: its non-empty values replace stored ones (email and ID stay, they link sign-in).
            foreach (self::STUDENT_FIELDS as $column => $field) {
                $student->{$column} = $this->text($row[$field] ?? null) ?? $student->{$column};
            }
        } else {
            $intake = $this->intake($parser, $number, $this->int($row['YEAR_ENTRY'] ?? null));
            if ($intake === null) {
                return null;
            }
            $student = new Student([
                'hub_id' => $hubId,
                'student_number' => $number,
                'user_id' => User::where('email', $email)->value('id'),
                'name' => $this->text($row['STUDENT_NAME'] ?? null) ?? $email,
                'email' => $email,
                'mobile_no' => $this->text($row['STUDENT_MOBILE_NO'] ?? null),
                'programme' => $this->text($row['PROGRAMME'] ?? null) ?? '',
                'programme_code' => $this->text($row['PROGRAMME_CODE'] ?? null) ?? '',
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
        $staff->user_id ??= User::where('email', $email)->value('id');
        foreach (['name' => 'STAFF_NAME', 'staff_number' => 'STAFF_NUMBER', 'department' => 'DEPARTMENT', 'title' => 'JOB_TITLE'] as $column => $field) {
            $staff->{$column} = $this->text($row[$field] ?? null) ?? $staff->{$column};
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

    /** @return array{year: int, month: int|null}|null the intake from a real QIU ID, else the hub's entry year. */
    private function intake(StudentIdParser $parser, string $number, ?int $yearEntry): ?array
    {
        try {
            $parsed = $parser->parse($number, $yearEntry);

            return ['year' => $parsed->year, 'month' => $parsed->month];
        } catch (InvalidArgumentException) {
            return $yearEntry !== null && $yearEntry > 1990 && $yearEntry <= (int) date('Y') + 1 ? ['year' => $yearEntry, 'month' => null] : null;
        }
    }

    private function text(mixed $value): ?string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';

        return $value === '' ? null : mb_substr($value, 0, 255);
    }

    private function int(mixed $value): ?int
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }
}
