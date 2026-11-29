<?php

namespace App\Http\Controllers;

use App\Models\StudentScore;
use App\Support\ScoreSnapshot;
use App\Support\StudentId;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use JsonException;
use RuntimeException;

class ScoreController extends Controller
{
    public function show(): Response
    {
        return $this->page();
    }

    public function lookup(Request $request): Response
    {
        $fileOnly = config('scores.file_only');
        $rules = StudentScore::lookupRules();
        if ($fileOnly) {
            $rules = Arr::only($rules, ['student_id']);
        }
        $validator = Validator::make($request->only(array_keys($rules)), $rules);

        if ($validator->fails()) {
            return $this->page(
                message: $fileOnly ? 'Enter a valid student number.' : 'Select your class and enter a valid Student ID.',
                status: 422,
            );
        }

        $input = $validator->validated();
        $department = $input['department'] ?? null;

        try {
            if ($fileOnly) {
                $scores = ScoreSnapshot::byStudentNumber(ScoreSnapshot::path());
                $row = $scores[StudentId::normalize($input['student_id'])] ?? null;
                $result = $row === null ? null : new StudentScore($row);
            } else {
                $result = StudentScore::query()
                    ->where('department', $department)
                    ->where('student_id_hash', StudentId::fingerprint($department, $input['student_id']))
                    ->first(['department', 'written_score']);
            }
        } catch (RuntimeException|JsonException|ValidationException) {
            Log::warning('Score lookup could not read the score source.');

            return $this->page(
                message: 'Score lookup is temporarily unavailable. Try again later.',
                status: 503,
                department: $department,
            );
        }

        if ($result === null) {
            return $this->page(
                message: $fileOnly
                    ? 'No score matched that student number.'
                    : 'No score matched those details. Check your selected class and Student ID.',
                status: 404,
                department: $department,
            );
        }

        return $this->page(score: $result);
    }

    private function page(
        ?StudentScore $score = null,
        ?string $message = null,
        int $status = 200,
        ?string $department = null,
    ): Response {
        return response()->view('scores', [
            'classes' => StudentScore::DEPARTMENTS,
            'fileOnly' => config('scores.file_only'),
            'score' => $score,
            'message' => $message,
            'department' => $department,
        ], $status);
    }
}
