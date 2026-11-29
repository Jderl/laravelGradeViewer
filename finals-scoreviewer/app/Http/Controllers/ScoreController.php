<?php

namespace App\Http\Controllers;

use App\Models\StudentScore;
use App\Support\StudentAccessCode;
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
        $rules = StudentScore::lookupRules();
        $requiresCode = config('app.student_access_code_required');
        if ($requiresCode) {
            $rules['access_code'] = ['required', 'string', StudentAccessCode::PATTERN];
        }

        $validator = Validator::make($request->only(array_keys($rules)), $rules);

        if ($validator->fails()) {
            return $this->page(
                message: $requiresCode
                    ? 'Select your class and enter your Student ID and access code.'
                    : 'Select your class and enter a valid Student ID.',
                status: 422,
            );
        }

        $input = $validator->validated();

        try {
            $result = StudentScore::query()
                ->where('department', $input['department'])
                ->where('student_id_hash', StudentId::fingerprint($input['department'], $input['student_id']))
                ->first(['department', 'written_score', 'student_access_hash']);
        } catch (QueryException) {
            Log::warning('Score lookup could not access the database.');

            return $this->page(
                message: 'Score lookup is temporarily unavailable. Try again later.',
                status: 503,
                department: $input['department'],
            );
        }

        $validCode = ! $requiresCode || hash_equals(
            $result?->student_access_hash ?? str_repeat('0', 64),
            StudentAccessCode::hash($input['access_code']),
        );
        if ($result === null || ! $validCode || ($requiresCode && $result->student_access_hash === null)) {
            return $this->page(
                message: $requiresCode
                    ? 'No score matched those details. Check your class, Student ID, and access code.'
                    : 'No score matched those details. Check your selected class and Student ID.',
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
            'requiresAccessCode' => config('app.student_access_code_required'),
        ], $status);
    }
}
