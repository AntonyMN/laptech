<?php

use App\Models\Setting;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('blog:generate-daily')
    ->dailyAt((function (): string {
        try {
            if (Schema::hasTable('settings')) {
                $time = (string) Setting::get('blog_auto_time', '08:00');
                if (preg_match('/^\d{2}:\d{2}$/', $time)) {
                    return $time;
                }
            }
        } catch (\Throwable) {
            // Fall back safely before migrations or DB boot
        }

        return '08:00';
    })())
    ->timezone('Africa/Nairobi')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('blog:publish-pending')
    ->everyMinute()
    ->withoutOverlapping();
