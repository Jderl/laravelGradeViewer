<?php

namespace App\Http\Controllers;

use App\Models\StudentScore;
use App\Support\ScoreSnapshot;
use App\Support\StudentId;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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
        $validator = Validator::make($request->only('student_id'), [
            'student_id' => StudentScore::lookupRules()['student_id'],
        ]);

        if ($validator->fails()) {
            return $this->page(message: 'Enter a valid Student ID.', status: 422);
        }

        $studentId = $validator->validated()['student_id'];

        try {
            if (config('scores.file_only')) {
                $scores = ScoreSnapshot::byStudentNumber(ScoreSnapshot::path());
                $row = $scores[StudentId::normalize($studentId)] ?? null;
                $result = $row === null ? null : new StudentScore($row);
            } else {
                $matches = StudentScore::query()->forStudentId($studentId)->limit(2)->get(['department', 'written_score']);
                $result = $matches->count() === 1 ? $matches->first() : null;
            }
        } catch (RuntimeException|JsonException|ValidationException) {
            Log::warning('Score lookup could not read the score source.');

            return $this->page(
                message: 'Score lookup is temporarily unavailable. Try again later.',
                status: 503,
            );
        }

        if ($result === null) {
            return $this->page(
                message: 'No score matched that Student ID.',
                status: 404,
            );
        }

        return $this->page(score: $result);
    }

    private function page(
        ?StudentScore $score = null,
        ?string $message = null,
        int $status = 200,
    ): Response {
        return response()->view('scores', [
            'classes' => StudentScore::DEPARTMENTS,
            'score' => $score,
            'message' => $message,
        ], $status);
    }
}
