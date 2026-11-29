<?php

namespace App\Models;

use App\Support\StudentId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;

class StudentScore extends Model
{
    public const DEPARTMENTS = [
        'BSIT1' => 'BSIT 1',
        'BSITAMG3' => 'BSIT AMG 3',
        'BSITWMAD' => 'BSIT WMAD',
        'BSAB1' => 'BS Agribusiness 1',
    ];

    protected $fillable = ['department', 'written_score'];

    protected $hidden = ['student_id_ciphertext', 'student_id_hash', 'student_access_hash'];

    protected function casts(): array
    {
        return ['written_score' => 'integer'];
    }

    public static function lookupRules(): array
    {
        return [
            'department' => ['required', 'string', Rule::in(array_keys(self::DEPARTMENTS))],
            'student_id' => ['required', 'string', 'regex:/\A[A-Za-z0-9][A-Za-z0-9-]{0,39}\z/'],
        ];
    }

    public static function scoreRules(): array
    {
        return self::lookupRules() + ['written_score' => ['required', 'integer', 'between:0,50']];
    }

    public function scopeForStudentId(Builder $query, string $studentId): Builder
    {
        $hashes = array_map(
            fn (string $department) => StudentId::fingerprint($department, $studentId),
            array_keys(self::DEPARTMENTS),
        );

        return $query->whereIn('student_id_hash', $hashes);
    }

    public function setStudentId(string $studentId): void
    {
        $this->forceFill(StudentId::storage($this->department, $studentId));
    }

    public function studentId(): string
    {
        return Crypt::decryptString($this->student_id_ciphertext);
    }

    public function maskedStudentId(): string
    {
        $id = $this->studentId();

        return '••••'.substr($id, max(1, strlen($id) - 4));
    }
}
