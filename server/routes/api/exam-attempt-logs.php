<?php

use App\Http\Controllers\ExamAttemptLogController;
use Illuminate\Support\Facades\Route;



Route::post(
    '/exam-attempt-logs/{examAttempt}/tab-switch',
    [ExamAttemptLogController::class, 'recordTabSwitch']
);


