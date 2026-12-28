<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Fila pelo cron (A18)
|--------------------------------------------------------------------------
|
| Na hospedagem compartilhada não há worker permanente. O cron chama
| `php artisan schedule:run` a cada minuto e o scheduler esvazia a fila
| em até 50 s, sem sobrepor execuções. Ver docs/infra/staging.md.
|
*/

Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')
    ->everyMinute()
    ->withoutOverlapping(5);
