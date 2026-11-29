<?php

namespace App\Support;

use Illuminate\Support\Facades\Crypt;

final class StudentId
{
    public static function normalize(string $studentId): string
    {
        return strtoupper(trim($studentId));
    }

    public static function fingerprint(string $department, string $studentId): string
    {
        return hash_hmac(
            'sha256',
            "scoreviewer.student-id.v1\0".$department."\0".self::normalize($studentId),
            Crypt::getKey(),
        );
    }

    public static function storage(string $department, string $studentId): array
    {
        return [
            'student_id_ciphertext' => Crypt::encryptString(self::normalize($studentId)),
            'student_id_hash' => self::fingerprint($department, $studentId),
        ];
    }
}
