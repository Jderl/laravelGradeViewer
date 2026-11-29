<?php

namespace App\Support;

use Illuminate\Support\Facades\Crypt;

final class StudentAccessCode
{
    public const PATTERN = 'regex:/\ASV-[A-F0-9]{24}\z/i';

    public static function generate(): string
    {
        return 'SV-'.strtoupper(bin2hex(random_bytes(12)));
    }

    public static function hash(string $code): string
    {
        return hash_hmac('sha256', "scoreviewer.student-access.v1\0".strtoupper($code), Crypt::getKey());
    }
}
