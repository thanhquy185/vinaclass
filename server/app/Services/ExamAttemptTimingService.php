<?php

namespace App\Services;

use App\Jobs\SubmitTestJob;
use App\Models\Exam;
use App\Models\ExamAttempt;

class ExamAttemptTimingService
{
    public function remainingSeconds(ExamAttempt $attempt, Exam $exam): int
    {
        $deadline = min(
            $attempt->deadline_at?->timestamp ?? PHP_INT_MAX,
            $attempt->start_time->copy()->addMinutes((int) $exam->duration_minutes)->timestamp,
            $exam->end_time->timestamp
        );

        return max(0, $deadline - now()->timestamp);
    }

    public function scheduleAutomaticSubmission(int $examAttemptId, int $seconds): void
    {
        $delaySeconds = max(0, $seconds) + 10;

        SubmitTestJob::dispatch($examAttemptId, $delaySeconds + 86400)
            ->onConnection('database')
            ->delay(now()->addSeconds($delaySeconds));
    }
}
