<?php

namespace App\Services\Clinician;

use RuntimeException;

final class ClinicianUnavailable extends RuntimeException
{
    public function __construct(public readonly string $reason = 'unavailable')
    {
        parent::__construct($reason);
    }
}
