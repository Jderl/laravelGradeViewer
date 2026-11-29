<?php

namespace App\Http\Controllers;

use App\Models\StudentScore;
use App\Support\StudentId;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdminScoreController extends Controller
{
    public function index(Request $request): View
    {
        $department = $request->query('department');
        $department = is_string($department) && isset(StudentScore::DEPARTMENTS[$department]) ? $department : null;
        $scores = StudentScore::query()
            ->when($department, fn ($query) => $query->where('department', $department))
            ->orderByDesc('id')->paginate(25);

        if ($department !== null) {
            $scores->appends(['department' => $department]);
        }

        return view('admin.index', $this->dashboardData() + ['scores' => $scores, 'searching' => false]);
    }

    public function search(Request $request): View
    {
        $input = $request->validate(['student_id' => StudentScore::lookupRules()['student_id']]);
        $hashes = array_map(
            fn (string $department) => StudentId::fingerprint($department, $input['student_id']),
            array_keys(StudentScore::DEPARTMENTS),
        );
        $scores = StudentScore::query()->whereIn('student_id_hash', $hashes)->orderBy('department')->get();

        return view('admin.index', $this->dashboardData() + ['scores' => $scores, 'searching' => true]);
    }

    public function create(): View
    {
        return view('admin.form', ['score' => new StudentScore, 'classes' => StudentScore::DEPARTMENTS]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->saveScore($request, new StudentScore);

        return to_route('admin.index')->with('status', 'Score added.');
    }

    public function edit(StudentScore $score): View
    {
        return view('admin.form', ['score' => $score, 'classes' => StudentScore::DEPARTMENTS]);
    }

    public function update(Request $request, StudentScore $score): RedirectResponse
    {
        DB::transaction(function () use ($request, $score): void {
            $current = StudentScore::query()->lockForUpdate()->findOrFail($score->getKey());
            $this->saveScore($request, $current);
        });

        return to_route('admin.index')->with('status', 'Score updated.');
    }

    public function destroy(StudentScore $score): RedirectResponse
    {
        $score->delete();

        return to_route('admin.index')->with('status', 'Score deleted.');
    }

    private function saveScore(Request $request, StudentScore $score): void
    {
        $rules = StudentScore::scoreRules();
        if ($score->exists) {
            $rules['student_id'][0] = 'nullable';
        }
        $input = $request->validate($rules);

        $score->fill([
            'department' => $input['department'],
            'written_score' => $input['written_score'],
        ]);

        if (isset($input['student_id']) || $score->isDirty('department')) {
            $score->setStudentId($input['student_id'] ?? $score->studentId());
        }

        try {
            $score->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['student_id' => 'This class already has a score for that Student ID.']);
        }
    }

    private function dashboardData(): array
    {
        return [
            'classes' => StudentScore::DEPARTMENTS,
            'counts' => StudentScore::query()->selectRaw('department, COUNT(*) AS total')
                ->groupBy('department')->pluck('total', 'department'),
        ];
    }
}
