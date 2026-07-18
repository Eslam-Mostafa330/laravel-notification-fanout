<?php

use App\Http\Controllers\Api\Admin\LectureController;
use Illuminate\Support\Facades\Route;

Route::post('/courses/{course}/lectures', [LectureController::class, 'store']);