<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json([
    'name' => config('app.name'),
    'description' => 'Lecture notification fan-out API. See the README for the design overview.',
    'api' => url('/api'),
]));
