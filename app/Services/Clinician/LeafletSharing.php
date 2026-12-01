<?php

namespace App\Services\Clinician;

use App\Models\SharedLeaflet;
use App\Services\Leaflet\SharedLeafletLink;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class LeafletSharing
{
    public function approve(array $snapshot, string $snapshotHash, ?array $previous): ?array
    {
        $days = config('clinician.share_days');
        if ($days <= 0) {
            return $previous;
        }

        $locale = $snapshot['locale'];
        $previousToken = $this->token($previous);
        if ($previousToken !== null && ($previous['snapshot_hash'] ?? null) === $snapshotHash
            && SharedLeaflet::available($locale, $previousToken)->exists()) {
            return $previous;
        }

        // Catalogue slugs have no underscores. Reserve this prefix for shares.
        $token = '_'.strtr(rtrim(base64_encode(random_bytes(31)), '='), '+/', '-_');
        $content = Arr::only($snapshot, ['clinicianInstructions', 'sections']);
        $content['sections'] = array_map(function (array $section): array {
            $section['procedure'] = Arr::except($section['procedure'], ['review_note', 'reviewed_by', 'reviewed_at', 'search_keywords']);

            return $section;
        }, $content['sections']);

        $state = ['snapshot_hash' => $snapshotHash, 'token' => Crypt::encryptString($token)];
        DB::transaction(function () use ($token, $locale, $content, $days, $previousToken): void {
            SharedLeaflet::create([
                'token_hash' => hash('sha256', $token),
                'locale' => $locale,
                'content' => $content,
                'expires_at' => now()->addDays($days),
            ]);

            if ($previousToken !== null) {
                SharedLeaflet::where('token_hash', hash('sha256', $previousToken))->delete();
            }
        });

        return $state;
    }

    public function link(?array $state, string $locale, string $snapshotHash): ?SharedLeafletLink
    {
        if (config('clinician.share_days') <= 0 || ($state['snapshot_hash'] ?? null) !== $snapshotHash) {
            return null;
        }

        $token = $this->token($state);
        $share = $token === null ? null : SharedLeaflet::available($locale, $token)->first(['expires_at']);

        return $share === null ? null : SharedLeafletLink::forToken($locale, $token, $share->expires_at);
    }

    private function token(?array $state): ?string
    {
        try {
            return isset($state['token']) ? Crypt::decryptString($state['token']) : null;
        } catch (DecryptException) {
            return null;
        }
    }
}
