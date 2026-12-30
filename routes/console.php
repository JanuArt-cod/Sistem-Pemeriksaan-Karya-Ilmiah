<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Catatan O-001: pendaftaran scheduler diset per menit; frekuensi eksekusi cron aktual
// mengikuti interval terpendek yang diizinkan paket Hostinger hPanel setelah diverifikasi.
Schedule::command('sirapi:queue-tick')
    ->everyMinute()
    ->withoutOverlapping(5);
