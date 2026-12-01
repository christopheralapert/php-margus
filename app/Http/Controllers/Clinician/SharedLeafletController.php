<?php

namespace App\Http\Controllers\Clinician;

use App\Http\Controllers\Controller;
use App\Models\SharedLeaflet;
use Illuminate\Http\Response;

final class SharedLeafletController extends Controller
{
    public function __invoke(string $token): Response
    {
        $share = config('clinician.share_days') > 0
            ? SharedLeaflet::available(app()->getLocale(), $token)->first()
            : null;

        if ($share === null) {
            return response()->view('errors.404', status: 404);
        }

        return response()->view('leaflet.shared', [
            'doc' => ReviewedDocument::restore(['locale' => $share->locale] + $share->content),
            'expiresAt' => $share->expires_at,
        ]);
    }
}
