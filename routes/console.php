<?php

use Illuminate\Foundation\Inspiring;
use App\Models\TiketPemeliharaan;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('pemeliharaan:pengingat-kedaluwarsa', function () {
    $jumlah = TiketPemeliharaan::kirimPengingatKedaluwarsa();
    $this->info("{$jumlah} pengingat kedaluwarsa dikirim.");
})->purpose('Ingatkan supervisor umum tentang unit yang isinya kedaluwarsa dalam 30 hari');

Schedule::command('pemeliharaan:pengingat-kedaluwarsa')->dailyAt('07:00');
