<?php

namespace App\Http\Controllers;

use App\Enums\ScopeType;
use App\Enums\StudentStatus;
use App\Models\Event;
use App\Models\Student;
use App\Services\Time\SessionResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Type-ahead for committee forms: a name, QIU email or student ID gives up to 8 active students with their
 * name, email and student ID, so nobody retypes them. Only current authority may look people up: SLD, the acting
 * club committee or advisor (handover training excluded), or an event committee for an event in the current session.
 */
class PeopleLookupController extends Controller
{
    public const LIMIT = 20;

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $session = app(SessionResolver::class)->current();
        $hasActiveRole = $user->isSldAdmin() || $user->roleAssignments()->acting($session)->exists()
            || $user->roleAssignments()->where('scope_type', ScopeType::Event)
                ->whereIn('scope_id', Event::query()->where('session_id', $session->id)->select('id'))
                ->where(fn (Builder $q) => $q->whereNull('starts_on')->orWhereDate('starts_on', '<=', today()))
                ->where(fn (Builder $q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', today()))->exists();
        abort_unless($hasActiveRole, 403);
        $q = trim((string) $request->validate(['q' => ['required', 'string', 'min:1', 'max:100']])['q']);
        $words = array_slice(preg_split('/\s+/', $q) ?: [], 0, 4);

        $students = Student::query()->where('status', StudentStatus::Active)
            ->where(function (Builder $b) use ($q, $words): void {
                $b->where('student_number', 'like', $this->like($q))->orWhere('email', 'like', $this->like($q))
                    // "202507008503" finds QIU-202507-008503: the ID with its dashes left out.
                    ->orWhereRaw("REPLACE(student_number, '-', '') LIKE ?", [$this->like(str_replace('-', '', $q))])
                    ->orWhere(fn (Builder $n) => array_map(fn (string $w) => $n->where('name', 'like', $this->like($w)), $words));
            })
            ->orderByRaw('CASE WHEN student_number = ? OR email = ? THEN 0 ELSE 1 END', [$q, $q])->orderBy('name')
            ->limit(self::LIMIT)->get();

        return response()->json($students->map(fn (Student $s) => [
            'student_number' => $s->student_number,
            'name' => $s->name,
            'email' => $s->email,
            'programme' => $s->programmeShortForm(),
        ])->values());
    }

    private function like(string $value): string
    {
        return '%'.addcslashes($value, '%_\\').'%';
    }
}
