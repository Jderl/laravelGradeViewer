<?php

namespace App\Http\Controllers;

use App\Models\StudentScore;
use App\Support\StudentId;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class ScoreController extends Controller
{
    public function show(): Response
    {
        return $this->page();
    }

    public function lookup(Request $request): Response
    {
        if (! config('app.public_score_lookup')) {
            return $this->page(status: 403);
        }

        $validator = Validator::make($request->only('department', 'student_id'), StudentScore::lookupRules());

        if ($validator->fails()) {
            return $this->page(message: 'Select your class and enter a valid Student ID.', status: 422);
        }

        $input = $validator->validated();

        try {
            $result = StudentScore::query()
                ->where('department', $input['department'])
                ->where('student_id_hash', StudentId::fingerprint($input['department'], $input['student_id']))
                ->first(['department', 'written_score']);
        } catch (QueryException) {
            Log::warning('Score lookup could not access the database.');

            return $this->page(
                message: 'Score lookup is temporarily unavailable. Try again later.',
                status: 503,
                department: $input['department'],
            );
        }

        if ($result === null) {
            return $this->page(
                message: 'No score matched those details. Check your selected class and Student ID.',
                status: 404,
                department: $input['department'],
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
            'score' => $score,
            'message' => $message,
            'department' => $department,
            'publicLookup' => config('app.public_score_lookup'),
        ], $status);
    }
}
