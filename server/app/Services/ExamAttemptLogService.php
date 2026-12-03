<?php

namespace App\Services;

use App\Models\ExamAttempt;
use App\Models\ExamAttemptLog;
use App\Models\User;
use App\Policies\ExamAttemptPolicy;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ExamAttemptLogService
{
    public function __construct(private ExamAttemptPolicy $examAttemptPolicy)
    {
    }

    public function getAll()
    {
        return ExamAttemptLog::all();
    }

    public function getOne(ExamAttemptLog $examAttemptLog)
    {
        return $examAttemptLog;
    }

    public function add(array $data)
    {
        return ExamAttemptLog::create($data);
    }

    public function recordTabTransition(
        string $eventId,
        string $eventType,
        ExamAttempt $examAttempt,
        User $actor
    ): int {
        $actorId = (int) $actor->id;
        $attemptId = (int) $examAttempt->id;

        return DB::transaction(function () use ($eventId, $eventType, $attemptId, $actorId) {
            // Serialize all writes for an attempt and re-check ownership under the lock.
            $currentActor = User::query()
                ->with('role')
                ->lockForUpdate()
                ->findOrFail($actorId);
            $lockedAttempt = ExamAttempt::query()
                ->lockForUpdate()
                ->findOrFail($attemptId);

            abort_unless(
                $this->examAttemptPolicy->updateOwnLog($currentActor, $lockedAttempt),
                403
            );

            $events = DB::table('exam_attempt_tab_switch_events');
            $eventExists = (clone $events)
                ->where('exam_attempt_id', $lockedAttempt->id)
                ->where('event_id', $eventId)
                ->exists();
            $log = ExamAttemptLog::query()
                ->where('exam_attempt_id', $lockedAttempt->id)
                ->lockForUpdate()
                ->first();
            $previousCount = (int) ($log?->tab_switch_count ?? 0);
            $previousEventCount = (clone $events)
                ->where('exam_attempt_id', $lockedAttempt->id)
                ->whereIn('event_type', ['TAB_BLUR', 'TAB_SWITCH'])
                ->count();

            if (!$eventExists) {
                $isActiveAttempt = in_array(
                    $lockedAttempt->status,
                    ['IN_PROGRESS', 'SAVED'],
                    true
                );
                if ($eventType === 'FULLSCREEN_EXIT' && !$isActiveAttempt) {
                    return $previousCount;
                }

                if ($eventType === 'TAB_BLUR' && !$isActiveAttempt) {
                    throw new HttpException(409, 'Bài thi không còn hoạt động');
                }

                $durationSeconds = null;
                if ($eventType === 'FOCUS') {
                    $lastDeparture = (clone $events)
                        ->where('exam_attempt_id', $lockedAttempt->id)
                        ->where('event_type', 'TAB_BLUR')
                        ->orderByDesc('id')
                        ->first(['event_type', 'created_at']);
                    $lastReturn = (clone $events)
                        ->where('exam_attempt_id', $lockedAttempt->id)
                        ->where('event_type', 'FOCUS')
                        ->orderByDesc('id')
                        ->first(['id']);

                    // A focus is meaningful only when it closes a recorded departure.
                    if (!$lastDeparture || ($lastReturn && $lastReturn->id > $lastDeparture->id)) {
                        return $previousCount;
                    }

                    $durationSeconds = max(
                        0,
                        (int) Carbon::parse($lastDeparture->created_at)->diffInSeconds(now())
                    );
                }

                $now = now();
                DB::table('exam_attempt_tab_switch_events')->insertOrIgnore([
                    'exam_attempt_id' => $lockedAttempt->id,
                    'event_id' => $eventId,
                    'event_type' => $eventType,
                    'duration_seconds' => $durationSeconds,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $recordedDepartures = (clone $events)
                ->where('exam_attempt_id', $lockedAttempt->id)
                ->whereIn('event_type', ['TAB_BLUR', 'TAB_SWITCH'])
                ->count();
            // Keep aggregate counts from attempts that predate detailed events.
            $eventCount = max(0, $previousCount - $previousEventCount) + $recordedDepartures;

            if (!$log) {
                $log = ExamAttemptLog::create([
                    'exam_attempt_id' => $lockedAttempt->id,
                    'tab_switch_count' => $eventCount,
                ]);
            }

            $log->tab_switch_count = $eventCount;
            $log->save();

            return $eventCount;
        });
    }

    public function delete(ExamAttemptLog $examAttemptLog)
    {
        return $examAttemptLog->delete();
    }
}
