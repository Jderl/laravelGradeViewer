<?php

namespace App\Http\Controllers;

use App\Models\StudentScore;
use App\Support\StudentAccessCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminStudentAccessController extends Controller
{
    public function issue(Request $request): StreamedResponse|RedirectResponse
    {
        abort_unless(config('app.student_access_code_required'), 404);
        $data = $request->validate(['department' => StudentScore::lookupRules()['department']]);
        $department = $data['department'];
        $rows = DB::transaction(function () use ($department): array {
            return StudentScore::query()
                ->where('department', $department)
                ->whereNull('student_access_hash')
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->map(fn (StudentScore $score) => $this->replaceCode($score))
                ->all();
        });

        if ($rows === []) {
            return to_route('admin.index', ['department' => $department])
                ->with('status', 'This class has no scores awaiting an access code.');
        }

        return $this->download($rows, 'student-access-'.$department.'.csv');
    }

    public function rotate(StudentScore $score): StreamedResponse
    {
        abort_unless(config('app.student_access_code_required'), 404);
        $row = DB::transaction(function () use ($score): array {
            $current = StudentScore::query()->lockForUpdate()->findOrFail($score->getKey());

            return $this->replaceCode($current);
        });

        return $this->download([$row], 'student-access-code.csv');
    }

    private function replaceCode(StudentScore $score): array
    {
        $id = $score->studentId();
        $code = StudentAccessCode::generate();
        $score->student_access_hash = StudentAccessCode::hash($code);
        $score->save();

        return [$score->department, $id, $code];
    }

    private function download(array $rows, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows): void {
            $stream = fopen('php://output', 'wb');
            fputcsv($stream, ['department', 'student_id', 'access_code'], escape: '');
            foreach ($rows as $row) {
                fputcsv($stream, $row, escape: '');
            }
            fclose($stream);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
