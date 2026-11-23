<?php

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Console & Scheduler Routes (Laravel 11)
|--------------------------------------------------------------------------
| Menjalankan pembuatan tagihan otomatis setiap tanggal 1 pukul 00:05 WIB
| serta pemeriksaan harian status jatuh tempo (overdue).
*/

Schedule::command('silatkas:generate-bills')->dailyAt('00:05')->withoutOverlapping();
