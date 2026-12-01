<?php

namespace App\Services\Clinician;

final class GenerationTimeout
{
    public static function forProcedures(int $count): int
    {
        return min(120, max(1, config('clinician.openai.timeout') + 20 * max(0, $count - 1)));
    }
}
