<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Support\QueryInput;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** SLD Admin > Students: everyone from the directory (or camsys), searchable, with who has signed in and who has not. */
class StudentController extends Controller
{
    public function index(Request $request): Response
    {
        $q = trim(QueryInput::text($request, 'q', 100));
        $signed = QueryInput::oneOf($request, 'signed', ['all', 'yes', 'no'], 'all');
        $like = '%'.addcslashes($q, '%_\\').'%';

        $students = Student::query()
            ->with('user:id,last_login_at')
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w
                ->where('name', 'like', $like)
                ->orWhere('email', 'like', $like)
                ->orWhere('student_number', 'like', $like)))
            ->when($signed === 'yes', fn (Builder $b) => $b->whereHas('user', fn (Builder $u) => $u->whereNotNull('last_login_at')))
            ->when($signed === 'no', fn (Builder $b) => $b->whereDoesntHave('user', fn (Builder $u) => $u->whereNotNull('last_login_at')))
            ->orderBy('name')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (Student $s) => [
                ...$s->only('id', 'name', 'email', 'student_number', 'programme', 'year_group'),
                'status' => $s->status->value,
                'last_login_at' => $s->user?->last_login_at?->toDateTimeString(),
            ]);

        return Inertia::render('Admin/Students/Index', [
            'students' => $students,
            'filters' => ['q' => $q, 'signed' => $signed],
            'counts' => [
                'all' => Student::count(),
                'signedIn' => Student::whereHas('user', fn (Builder $u) => $u->whereNotNull('last_login_at'))->count(),
            ],
        ]);
    }
}
