<?php

namespace App\Services\Clinician;

final readonly class DentalDetails
{
    /** @param list<string> $teeth */
    public function __construct(
        public array $teeth = [],
        public ?string $location = null,
        public ?string $sutures = null,
        public ?string $temporaryRestoration = null,
        public ?string $anaesthesia = null,
        public ?string $medication = null,
        public ?string $followUp = null,
    ) {}

    public function isEmpty(): bool
    {
        return ! array_filter($this->toArray(), fn ($value) => filled($value));
    }

    public static function fromArray(array $data): self
    {
        return new self(
            self::teethFromString(is_array($data['teeth'] ?? null) ? implode(' ', $data['teeth']) : ($data['teeth'] ?? '')),
            $data['location'] ?? null,
            $data['sutures'] ?? null,
            $data['temporary_restoration'] ?? null,
            $data['anaesthesia'] ?? null,
            $data['medication'] ?? null,
            $data['follow_up'] ?? null,
        );
    }

    /** @return list<string> */
    public static function teethFromString(string $text): array
    {
        $teeth = array_unique(preg_split('/[,\s]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: []);
        sort($teeth, SORT_STRING);

        return $teeth;
    }

    public function toArray(): array
    {
        return [
            'teeth' => $this->teeth,
            'location' => $this->location,
            'sutures' => $this->sutures,
            'temporary_restoration' => $this->temporaryRestoration,
            'anaesthesia' => $this->anaesthesia,
            'medication' => $this->medication,
            'follow_up' => $this->followUp,
        ];
    }
}
