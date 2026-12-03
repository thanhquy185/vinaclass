<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreExamAttemptLogRequest;
use App\Http\Requests\RecordExamAttemptTabSwitchRequest;
use App\Models\ExamAttempt;
use App\Models\ExamAttemptLog;
use App\Models\User;
use App\Services\ExamAttemptLogService;
use App\Services\ExamAttemptService;
use App\Traits\ApiResponseTrait;
use Illuminate\Support\Facades\DB;

class ExamAttemptLogController extends Controller
{
    use ApiResponseTrait;

    protected ExamAttemptLogService $examAttemptLogService;
    protected ExamAttemptService $examAttemptService;

    public function __construct(ExamAttemptLogService $examAttemptLogService, ExamAttemptService $examAttemptService)
    {
        $this->examAttemptLogService = $examAttemptLogService;
        $this->examAttemptService = $examAttemptService;
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $data = $this->examAttemptLogService->getAll();

        return $this->success($data);
    }

    public function store(StoreExamAttemptLogRequest $request)
    {
        $data = $this->examAttemptLogService->add($request->validated());

        return $this->created($data);
    }

    public function show(ExamAttemptLog $examAttemptLog)
    {
        $data = $this->examAttemptLogService->getOne($examAttemptLog);

        return $this->success($data);
    }

    public function recordTabSwitch(
        RecordExamAttemptTabSwitchRequest $request,
        ExamAttempt $examAttempt
    ) {
        return DB::transaction(function () use ($request, $examAttempt) {
            $actor = User::query()
                ->with('role')
                ->lockForUpdate()
                ->findOrFail((int) $request->user()->id);
            $lockedAttempt = ExamAttempt::query()
                ->whereKey($examAttempt->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedAttempt->load('exam.examConfiguration', 'examAttemptLog');
            $configuration = $lockedAttempt->exam?->examConfiguration;
            if (!$configuration?->has_monitoring && !$configuration?->is_limit_switch_tab) {
                return $this->success([
                    'tab_switch_count' => (int) ($lockedAttempt->examAttemptLog?->tab_switch_count ?? 0),
                    'auto_submitted' => false,
                ]);
            }

            $eventType = $request->validated('event_type');
            if ($eventType === 'FULLSCREEN_EXIT' && !$configuration?->has_monitoring) {
                return $this->success([
                    'tab_switch_count' => (int) ($lockedAttempt->examAttemptLog?->tab_switch_count ?? 0),
                    'auto_submitted' => false,
                ]);
            }

            $count = $this->examAttemptLogService->recordTabTransition(
                $request->validated('event_id'),
                $eventType,
                $lockedAttempt,
                $actor
            );

            $autoSubmitted = false;
            if ($eventType === 'TAB_BLUR'
                && $configuration?->is_limit_switch_tab
                && $count >= $configuration->tab_switch_limit) {
                if ($lockedAttempt->status !== 'SUBMITTED') {
                    $this->examAttemptService->submitAfterTabSwitchLimit(
                        $lockedAttempt->id,
                        $actor
                    );
                }
                $autoSubmitted = true;
            }

            return $this->success([
                'tab_switch_count' => $count,
                'auto_submitted' => $autoSubmitted,
            ]);
        });
    }

    public function destroy(ExamAttemptLog $examAttemptLog)
    {
        $data = $this->examAttemptLogService->delete($examAttemptLog);

        return $this->success($data);
    }
}
