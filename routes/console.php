<?php

use App\Models\SharedLeaflet;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::command('db:backup --keep=14')->dailyAt('03:15')->withoutOverlapping();
Schedule::command('leaflets:purge')->dailyAt('03:30')->withoutOverlapping();
Schedule::command('clinician:prune-shared')->daily()->withoutOverlapping();

Artisan::command('clinician:prune-shared', function (): void {
    SharedLeaflet::where('expires_at', '<=', now())->delete();
})->purpose(__('clinician.share_prune'));

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
