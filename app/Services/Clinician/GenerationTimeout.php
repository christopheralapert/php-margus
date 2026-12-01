<?php

namespace App\Services\Clinician;

final class GenerationTimeout
{
    public static function request(): int
    {
        return min(120, max(1, config('clinician.openai.timeout')));
    }

    public static function execution(): int
    {
        return self::request() + 15;
    }
}
