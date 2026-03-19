<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('payliance:settle')
    ->dailyAt(config('services.payliance.schedule_time', '19:00'))
    ->timezone(config('services.payliance.schedule_timezone', 'America/New_York'));
