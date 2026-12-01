<?php

namespace App\Services\Clinician;

final readonly class ProcedureEntry
{
    public function __construct(public ?string $slug, public ?string $customName = null, public ?string $note = null) {}

    public function isCustom(): bool
    {
        return $this->slug === null;
    }

    public function ref(int $i): string
    {
        return 'p'.($i + 1);
    }
}
