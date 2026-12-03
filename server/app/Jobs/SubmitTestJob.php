<?php

namespace App\Jobs;

use App\Services\ExamAttemptService;
use App\Models\ExamAttempt;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpException;

class SubmitTestJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Create a new job instance.
     *
     * @return void
     */

    public $tries = 3; // Maximum number of retry attempts.
    public $backoff = 10; // retry sau 10s
    public $timeout = 30;


    protected $baiLamId;

    /** Keep duplicate schedules for the same attempt from filling the queue. */
    public $uniqueFor;

    public function __construct(int $baiLamId, int $uniqueFor = 86400)
    {
        $this->baiLamId = $baiLamId;
        $this->uniqueFor = max(86400, $uniqueFor);
    }

    public function uniqueId(): string
    {
        return (string) $this->baiLamId;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle(ExamAttemptService $examAttemptService)
    {
        $attempt = ExamAttempt::find($this->baiLamId);
        if (!$attempt || $attempt->status === 'SUBMITTED') {
            return;
        }

        try {
            $examAttemptService->submitExpiredTest($this->baiLamId);
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 409) {
                throw $exception;
            }
        }
        Log::info("submit bài id: $this->baiLamId");
    }
}
