<?php

namespace App\Http\Controllers;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SchoolDataController extends Controller
{
    private const TABLES = [
        'students' => 'students', 'classes' => 'school_classes', 'courses' => 'courses',
        'attendance' => 'attendance_records', 'grades' => 'grade_records', 'fees' => 'fee_payments',
        'meals' => 'meal_plans', 'notes' => 'student_notes', 'staff' => 'users', 'class-courses' => 'class_courses',
    ];

    public function index(Request $request, string $resource): JsonResponse
    {
        $table = $this->table($resource);
        $this->authorizeResource($request, $resource, 'read');
        $query = DB::table($table)->where($table.'.school_id', $request->user()->school_id);
        if ($resource === 'students') {
            $query->leftJoin('school_classes', 'students.class_id', '=', 'school_classes.id')
                ->select('students.*', 'school_classes.name as class_name');
            if ($request->user()->role === 'teacher') {
                $query->whereIn('students.class_id', $this->taughtClassIds($request));
            }
        }
        if ($resource === 'classes') {
            $query->addSelect(DB::raw('(select count(*) from students where students.class_id = school_classes.id and students.status = \'active\') as student_count'));
            if ($request->user()->role === 'teacher') {
                $query->whereIn('school_classes.id', $this->taughtClassIds($request));
            }
        }
        if ($resource === 'courses' && $request->user()->role === 'teacher') {
            $query->whereIn('courses.id', DB::table('class_courses')->select('course_id')->where('school_id', $request->user()->school_id)->where('teacher_id', $request->user()->id));
        }
        if ($resource === 'attendance') {
            $query->join('students', 'attendance_records.student_id', '=', 'students.id')
                ->select('attendance_records.*', 'students.first_name', 'students.last_name', 'students.student_number');
            if ($request->user()->role === 'teacher') {
                $query->whereIn('students.class_id', $this->taughtClassIds($request));
            }
        }
        if ($resource === 'grades' && isset($validated['student_id'], $validated['class_course_id'])) {
            $query->join('students', 'grade_records.student_id', '=', 'students.id')
                ->join('class_courses', 'grade_records.class_course_id', '=', 'class_courses.id')
                ->join('courses', 'class_courses.course_id', '=', 'courses.id')
                ->select('grade_records.*', 'students.first_name', 'students.last_name', 'courses.name as course_name');
            if ($request->user()->role === 'teacher') {
                $query->where('class_courses.teacher_id', $request->user()->id);
            }
        }
        if ($resource === 'class-courses') {
            $query->join('school_classes', 'class_courses.class_id', '=', 'school_classes.id')
                ->join('courses', 'class_courses.course_id', '=', 'courses.id')
                ->leftJoin('users', 'class_courses.teacher_id', '=', 'users.id')
                ->select('class_courses.*', 'school_classes.name as class_name', 'courses.name as course_name', 'users.name as teacher_name');
            if ($request->user()->role === 'teacher') {
                $query->where('class_courses.teacher_id', $request->user()->id);
            }
        }
        if ($resource === 'notes') {
            $query->join('students', 'student_notes.student_id', '=', 'students.id')
                ->select('student_notes.*', 'students.first_name', 'students.last_name');
            if ($request->user()->role === 'teacher') {
                $query->whereIn('students.class_id', $this->taughtClassIds($request));
            }
        }
        if ($resource === 'fees') {
            $query->join('students', 'fee_payments.student_id', '=', 'students.id')
                ->select('fee_payments.*', 'students.first_name', 'students.last_name', 'students.student_number');
        }
        if ($resource === 'staff') {
            $query->where('id', '!=', $request->user()->id)->select(['id', 'name', 'email', 'phone', 'role', 'is_active', 'created_at']);
        }
        $items = $query->orderByDesc($resource === 'students' ? 'students.created_at' : $table.'.created_at')->limit(250)->get();

        return response()->json(['data' => $items]);
    }

    public function store(Request $request, string $resource): JsonResponse
    {
        $table = $this->table($resource);
        $this->authorizeResource($request, $resource, 'write');
        $data = $this->validated($request, $resource);
        $data['school_id'] = $request->user()->school_id;
        $data['created_at'] = now();
        $data['updated_at'] = now();
        if ($resource === 'attendance') {
            $data['recorded_by'] = $request->user()->id;
        }
        if ($resource === 'grades') {
            $data['recorded_by'] = $request->user()->id;
        }
        if ($resource === 'fees') {
            $data['received_by'] = $request->user()->id;
            $data['paid_at'] = ($data['status'] ?? 'paid') === 'paid' ? ($data['paid_at'] ?? now()) : null;
        }
        if ($resource === 'notes') {
            $data['recorded_by'] = $request->user()->id;
        }
        if ($resource === 'staff') {
            $data['password'] = Hash::make($data['temporary_password']);
            unset($data['temporary_password']);
            $data['is_active'] = $data['is_active'] ?? true;
        }
        $id = DB::table($table)->insertGetId($data);
        $record = DB::table($table)->where('id', $id)->first();
        if ($resource === 'staff') {
            $record = DB::table($table)->where('id', $id)->select(['id', 'name', 'email', 'phone', 'role', 'is_active', 'created_at'])->first();
        }

        return response()->json(['data' => $record], 201);
    }

    public function update(Request $request, string $resource, int $id): JsonResponse
    {
        $table = $this->table($resource);
        $this->authorizeResource($request, $resource, 'write');
        $existing = DB::table($table)->where('school_id', $request->user()->school_id)->where('id', $id)->first();
        abort_unless($existing, 404);
        if ($request->user()->role === 'teacher' && in_array($resource, ['attendance', 'notes'], true)) {
            abort_unless(DB::table('students')->where('id', $existing->student_id)->whereIn('class_id', $this->taughtClassIds($request))->exists(), 403);
        }
        if ($request->user()->role === 'teacher' && $resource === 'grades') {
            abort_unless(DB::table('class_courses')->where('id', $existing->class_course_id)->where('teacher_id', $request->user()->id)->exists(), 403);
        }
        $data = $this->validated($request, $resource, true);
        if ($resource === 'staff' && isset($data['temporary_password'])) {
            $data['password'] = Hash::make($data['temporary_password']);
            unset($data['temporary_password']);
        }
        DB::table($table)->where('school_id', $request->user()->school_id)->where('id', $id)->update([...$data, 'updated_at' => now()]);
        $query = DB::table($table)->where('school_id', $request->user()->school_id)->where('id', $id);
        if ($resource === 'staff') {
            $query->select(['id', 'name', 'email', 'phone', 'role', 'is_active', 'created_at']);
        }

        return response()->json(['data' => $query->first()]);
    }

    public function destroy(Request $request, string $resource, int $id): JsonResponse
    {
        $this->table($resource);
        $this->authorizeResource($request, $resource, 'delete');
        $table = self::TABLES[$resource];
        $deleted = DB::table($table)->where('school_id', $request->user()->school_id)->where('id', $id)->delete();
        abort_unless($deleted, 404);

        return response()->json(['ok' => true]);
    }

    public function snapshot(Request $request): JsonResponse
    {
        $schoolId = $request->user()->school_id;
        $students = DB::table('students')->where('school_id', $schoolId);
        $classes = DB::table('school_classes')->where('school_id', $schoolId);
        $attendance = DB::table('attendance_records')->where('school_id', $schoolId)->whereDate('date', today());
        $recentStudents = DB::table('students')->leftJoin('school_classes', 'students.class_id', '=', 'school_classes.id')->where('students.school_id', $schoolId);
        if ($request->user()->role === 'teacher') {
            $classIds = $this->taughtClassIds($request);
            $students->whereIn('class_id', $classIds);
            $classes->whereIn('id', $classIds);
            $attendance->whereIn('student_id', DB::table('students')->select('id')->where('school_id', $schoolId)->whereIn('class_id', $classIds));
            $recentStudents->whereIn('students.class_id', $classIds);
        }

        return response()->json([
            'school' => $request->user()->school->only('id', 'name', 'currency'),
            'user' => $request->user()->only('id', 'name', 'email', 'role'),
            'stats' => [
                'students' => (clone $students)->where('status', 'active')->count(),
                'classes' => $classes->count(),
                'staff' => $request->user()->role === 'teacher' ? null : DB::table('users')->where('school_id', $schoolId)->where('is_active', true)->count(),
                'fees_month' => $request->user()->isOneOf('directeur', 'econome') ? DB::table('fee_payments')->where('school_id', $schoolId)->where('status', 'paid')->whereMonth('paid_at', now()->month)->sum('amount') : 0,
                'attendance_today' => (clone $attendance)->where('status', 'present')->count(),
                'absences_today' => (clone $attendance)->whereIn('status', ['absent', 'late'])->count(),
            ],
            'recent_students' => $recentStudents->select('students.id', 'students.first_name', 'students.last_name', 'students.student_number', 'students.status', 'school_classes.name as class_name')->latest('students.created_at')->limit(6)->get(),
        ]);
    }

    public function bulletin(Request $request): JsonResponse
    {
        abort_unless($request->user()->isOneOf('directeur', 'teacher'), 403);
        $data = $request->validate(['class_id' => ['required', 'integer'], 'term' => ['required', 'string', 'max:30'], 'academic_year' => ['required', 'string', 'max:9']]);
        $schoolId = $request->user()->school_id;
        $class = DB::table('school_classes')->where('school_id', $schoolId)->where('id', $data['class_id'])->first();
        abort_unless($class, 404);
        if ($request->user()->role === 'teacher') {
            abort_unless($this->taughtClassIds($request)->where('class_id', $class->id)->exists(), 403);
        }
        $grades = DB::table('grade_records')->join('students', 'grade_records.student_id', '=', 'students.id')
            ->join('class_courses', 'grade_records.class_course_id', '=', 'class_courses.id')
            ->join('courses', 'class_courses.course_id', '=', 'courses.id')
            ->where('grade_records.school_id', $schoolId)->where('class_courses.class_id', $class->id)
            ->where('grade_records.term', $data['term'])->where('grade_records.academic_year', $data['academic_year'])
            ->select('students.id as student_id', 'students.student_number', 'students.first_name', 'students.last_name', 'courses.name as course', 'grade_records.assessment', 'grade_records.score', 'grade_records.max_score')->get();
        $lastAverage = null;
        $lastRank = 0;
        $students = $grades->groupBy('student_id')->map(function ($rows) {
            $first = $rows->first();
            $percentage = $rows->avg(fn ($r) => $r->max_score > 0 ? ($r->score / $r->max_score) * 100 : 0);

            return ['student_number' => $first->student_number, 'name' => $first->first_name.' '.$first->last_name, 'average' => round($percentage, 2), 'subjects' => $rows->groupBy('course')->map(fn ($marks, $course) => ['course' => $course, 'average' => round($marks->avg(fn ($r) => $r->max_score > 0 ? ($r->score / $r->max_score) * 100 : 0), 2)])->values()];
        })->sortByDesc('average')->values()->map(function ($student, $index) use (&$lastAverage, &$lastRank) {
            if ($student['average'] !== $lastAverage) {
                $lastRank = $index + 1;
                $lastAverage = $student['average'];
            }

            return [...$student, 'rank' => $lastRank];
        });

        return response()->json(['class' => $class->name, 'school' => $request->user()->school->name, 'term' => $data['term'], 'academic_year' => $data['academic_year'], 'students' => $students]);
    }

    private function table(string $resource): string
    {
        abort_unless(isset(self::TABLES[$resource]), 404);

        return self::TABLES[$resource];
    }

    private function taughtClassIds(Request $request): Builder
    {
        return DB::table('class_courses')
            ->select('class_id')
            ->where('school_id', $request->user()->school_id)
            ->where('teacher_id', $request->user()->id);
    }

    private function authorizeResource(Request $request, string $resource, string $action): void
    {
        $role = $request->user()->role;
        $allowed = match ($resource) {
            'staff' => ['directeur'],
            'classes', 'courses', 'class-courses' => $action === 'read' ? ['directeur', 'teacher'] : ['directeur'],
            'students' => $action === 'read' ? ['directeur', 'teacher', 'econome', 'directeur_internat', 'encadreur'] : ['directeur', 'encadreur'],
            'attendance' => ['directeur', 'teacher', 'encadreur', 'directeur_internat'],
            'grades' => ['directeur', 'teacher'],
            'fees' => ['directeur', 'econome'],
            'meals' => ['directeur', 'econome', 'directeur_internat'],
            'notes' => ['directeur', 'teacher', 'encadreur', 'directeur_internat'],
            default => [],
        };
        if ($action === 'delete' && ! in_array($resource, ['students', 'classes', 'courses', 'class-courses'], true)) {
            $allowed = [];
        }
        abort_unless(in_array($role, $allowed, true), 403, 'Votre rôle ne permet pas cette action.');
    }

    private function validated(Request $request, string $resource, bool $updating = false): array
    {
        $required = $updating && $resource !== 'grades' ? 'sometimes' : 'required';
        $validated = match ($resource) {
            'classes' => $request->validate(['name' => [$required, 'string', 'max:80'], 'level' => ['nullable', 'string', 'max:80'], 'academic_year' => [$required, 'regex:/^\d{4}-\d{4}$/'], 'capacity' => [$required, 'integer', 'min:1', 'max:500']]),
            'courses' => $request->validate(['name' => [$required, 'string', 'max:120'], 'code' => [$required, 'string', 'max:30']]),
            'students' => $request->validate(['class_id' => ['nullable', 'integer', Rule::exists('school_classes', 'id')->where('school_id', $request->user()->school_id)], 'student_number' => [$required, 'string', 'max:40'], 'first_name' => [$required, 'string', 'max:100'], 'last_name' => [$required, 'string', 'max:100'], 'gender' => ['nullable', Rule::in(['F', 'M', 'Autre'])], 'date_of_birth' => ['nullable', 'date', 'before:today'], 'guardian_name' => ['nullable', 'string', 'max:120'], 'guardian_phone' => ['nullable', 'string', 'max:40'], 'boarding' => ['sometimes', 'boolean'], 'status' => ['sometimes', Rule::in(['active', 'inactive', 'graduated', 'transferred'])]]),
            'attendance' => $request->validate(['student_id' => [$required, 'integer', Rule::exists('students', 'id')->where('school_id', $request->user()->school_id)], 'date' => [$required, 'date'], 'status' => [$required, Rule::in(['present', 'absent', 'late', 'excused'])], 'note' => ['nullable', 'string', 'max:500']]),
            'grades' => $request->validate(['student_id' => [$required, 'integer', Rule::exists('students', 'id')->where('school_id', $request->user()->school_id)], 'class_course_id' => [$required, 'integer', Rule::exists('class_courses', 'id')->where('school_id', $request->user()->school_id)], 'academic_year' => [$required, 'regex:/^\d{4}-\d{4}$/'], 'term' => [$required, 'string', 'max:30'], 'assessment' => [$required, 'string', 'max:100'], 'score' => [$required, 'numeric', 'min:0'], 'max_score' => [$required, 'numeric', 'gt:0']]),
            'fees' => $request->validate(['student_id' => [$required, 'integer', Rule::exists('students', 'id')->where('school_id', $request->user()->school_id)], 'receipt_number' => [$required, 'string', 'max:40'], 'fee_type' => [$required, 'string', 'max:80'], 'amount' => [$required, 'numeric', 'gt:0'], 'currency' => [$required, 'string', 'size:3'], 'method' => ['nullable', 'string', 'max:40'], 'status' => ['sometimes', Rule::in(['paid', 'pending', 'refunded'])], 'paid_at' => ['nullable', 'date'], 'note' => ['nullable', 'string', 'max:500']]),
            'meals' => $request->validate(['date' => [$required, 'date'], 'meal' => [$required, Rule::in(['breakfast', 'lunch', 'dinner'])], 'menu' => [$required, 'string', 'max:500'], 'price' => [$required, 'numeric', 'min:0']]),
            'notes' => $request->validate(['student_id' => [$required, 'integer', Rule::exists('students', 'id')->where('school_id', $request->user()->school_id)], 'category' => [$required, Rule::in(['encouragement', 'concern', 'follow_up'])], 'title' => [$required, 'string', 'max:120'], 'details' => [$required, 'string', 'max:4000'], 'follow_up_at' => ['nullable', 'date'], 'guardian_contacted' => ['sometimes', 'boolean']]),
            'class-courses' => $request->validate(['class_id' => [$required, 'integer', Rule::exists('school_classes', 'id')->where('school_id', $request->user()->school_id)], 'course_id' => [$required, 'integer', Rule::exists('courses', 'id')->where('school_id', $request->user()->school_id)], 'teacher_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('school_id', $request->user()->school_id)->where('role', 'teacher')]]),
            'staff' => $request->validate(['name' => [$required, 'string', 'max:120'], 'email' => [$required, 'email', 'max:180', Rule::unique('users', 'email')->ignore($request->route('id'))], 'phone' => ['nullable', 'string', 'max:40'], 'role' => [$required, Rule::in(['directeur', 'econome', 'directeur_internat', 'encadreur', 'teacher'])], 'is_active' => ['sometimes', 'boolean'], 'temporary_password' => [$updating ? 'sometimes' : 'required', 'string', 'min:12']]),
            default => abort(404),
        };

        if ($resource === 'grades') {
            $isStudentEnrolledInClass = DB::table('students')
                ->join('class_courses', 'students.class_id', '=', 'class_courses.class_id')
                ->where('students.school_id', $request->user()->school_id)
                ->where('class_courses.school_id', $request->user()->school_id)
                ->where('students.id', $validated['student_id'])
                ->where('class_courses.id', $validated['class_course_id'])
                ->exists();

            if (! $isStudentEnrolledInClass) {
                throw ValidationException::withMessages(['student_id' => 'L’élève doit être inscrit dans la classe du cours choisi.']);
            }
            if ($request->user()->role === 'teacher' && ! DB::table('class_courses')->where('school_id', $request->user()->school_id)->where('id', $validated['class_course_id'])->where('teacher_id', $request->user()->id)->exists()) {
                throw ValidationException::withMessages(['class_course_id' => 'Vous ne pouvez noter que les cours qui vous sont affectés.']);
            }
        }
        if ($resource === 'grades' && isset($validated['score'], $validated['max_score']) && (float) $validated['score'] > (float) $validated['max_score']) {
            throw ValidationException::withMessages(['score' => 'La note obtenue ne peut pas dépasser la note maximale.']);
        }

        if ($request->user()->role === 'teacher' && in_array($resource, ['attendance', 'notes'], true) && isset($validated['student_id'])) {
            $isStudentInTaughtClass = DB::table('students')
                ->where('school_id', $request->user()->school_id)
                ->where('id', $validated['student_id'])
                ->whereIn('class_id', $this->taughtClassIds($request))
                ->exists();

            if (! $isStudentInTaughtClass) {
                throw ValidationException::withMessages(['student_id' => 'Vous pouvez seulement intervenir sur les élèves de vos classes.']);
            }
        }

        return $validated;
    }
}
