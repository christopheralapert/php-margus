<?php

namespace App\Services\Leaflet;

use Carbon\CarbonImmutable;

final readonly class SharedLeafletLink
{
    public function __construct(public string $url, public CarbonImmutable $expiresAt) {}

    public static function forToken(string $locale, string $token, CarbonImmutable $expiresAt): self
    {
        $path = route('leaflet.shared', compact('locale', 'token'), absolute: false);

        return new self(rtrim(config('app.url'), '/').$path, $expiresAt);
    }
}
