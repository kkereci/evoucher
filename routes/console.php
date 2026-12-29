<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
return [
    \App\Console\Commands\CheckCredinsOrderStatus::class,
    \App\Console\Commands\FetchVouchers::class,
    \App\Console\Commands\FinalVerification::class,
    \App\Console\Commands\ReleaseReservedVouchers::class,
    \App\Console\Commands\NotifyLowVoucherStock::class,
    \App\Console\Commands\ReleaseExpiredBktReservations::class,
];
