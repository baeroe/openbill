<?php

// Closure-based console commands go here; class-based commands live in app/Console/Commands.

use Illuminate\Support\Facades\Schedule;

Schedule::command('app:generate-recurring')->hourly()->withoutOverlapping();
