<?php

namespace App\Services;

use App\Models\CourseGroup;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamAttemptRetakeGrant;
use App\Models\ExamQuestion;
use App\Models\Question;
use App\Models\User;
use App\Policies\ExamAttemptPolicy;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ExamAttemptStartService
{
    public function __construct(
        private ExamAttemptLogService $examAttemptLogService,
        private ExamAttemptAnswerService $examAttemptAnswerService,
        private ExamAttemptPolicy $examAttemptPolicy,
        private ExamAttemptTimingService $examAttemptTimingService,
        private ExamQueryService $examQueryService,
        private ExamAttemptSubmissionService $examAttemptSubmissionService
    ) {
    }

    public function startTest(array $data, User $actor)
    {
        $studentId = $data['student_id'];
        $examId = $data['exam_id'];

        $student = User::query()->findOrFail($studentId);
        if (!$this->examAttemptPolicy->startOwnAttempt($actor, $student)) {
            throw new HttpException(403, 'Tài khoản không đủ điều kiện dự thi');
        }

        [$examAttempt, $exam] = DB::transaction(function () use ($studentId, $examId, $actor) {
            // Lock both identities in a stable order before checking the current role and account state.
            $lockedUsers = $this->lockUsers((int) $actor->id, (int) $studentId);
            $currentActor = $lockedUsers[(int) $actor->id];
            $student = $lockedUsers[(int) $studentId];

            if (!$this->examAttemptPolicy->startOwnAttempt($currentActor, $student)) {
                throw new HttpException(403, 'Tài khoản không đủ điều kiện dự thi');
            }

            // Keep the exam definition stable while creating its attempt.
            $exam = Exam::query()
                ->with(['examConfiguration', 'courseGroups'])
                ->lockForUpdate()
                ->findOrFail($examId);
            $existingAttempt = ExamAttempt::query()
                ->where('student_id', $studentId)
                ->where('exam_id', $examId)
                ->lockForUpdate()
                ->latest('id')
                ->first();
            $now = Date::now();

            if ($existingAttempt
                && in_array($existingAttempt->status, ['IN_PROGRESS', 'SAVED'], true)
                && $this->examAttemptTimingService->remainingSeconds($existingAttempt, $exam) <= 0) {
                return [$existingAttempt, $exam];
            }

            if ($exam->is_deleted || $now->lt($exam->start_time) || $now->gte($exam->end_time)) {
                throw new HttpException(422, 'Đề thi chưa mở hoặc đã kết thúc');
            }

            $enrolledGroupIds = $student->courseGroups()
                ->where('course_groups.is_deleted', false)
                ->pluck('course_groups.id')
                ->map(fn ($id) => (int) $id)
                ->all();
            $eligibleGroup = $exam->courseGroups->first(function (CourseGroup $group) use ($enrolledGroupIds, $now, $exam) {
                return in_array((int) $group->id, $enrolledGroupIds, true)
                    && $this->examQueryService->isOpenForCourseGroup($exam, $group, $now);
            });

            if (!$eligibleGroup) {
                throw new HttpException(403, 'Sinh viên chưa được phân công đề thi này');
            }

            $retakeGrant = null;
            if ($existingAttempt) {
                if (in_array($existingAttempt->status, ['IN_PROGRESS', 'SAVED'], true)) {
                    if ($exam->examConfiguration?->is_enable_resume) {
                        return [$existingAttempt, $exam];
                    }

                    throw new HttpException(409, 'Sinh viên đang có bài thi chưa nộp');
                }

                $retakeGrant = ExamAttemptRetakeGrant::query()
                    ->where('student_id', $studentId)
                    ->where('exam_id', $examId)
                    ->whereNull('consumed_attempt_id')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->first();

                if (!$retakeGrant) {
                    throw new HttpException(409, 'Sinh viên đã sử dụng lượt thi của đề này');
                }
            }

            $questionIds = ExamQuestion::query()
                ->where('exam_id', $examId)
                ->orderBy('question_id')
                ->pluck('question_id');
            if ($questionIds->isEmpty()) {
                throw new HttpException(422, 'Đề thi chưa có câu hỏi');
            }

            $assignmentEnd = $eligibleGroup->pivot->end_time ?: $exam->end_time;
            $effectiveEndTimestamp = min(
                $exam->end_time->timestamp,
                Date::parse($assignmentEnd)->timestamp
            );
            $deadlineTimestamp = min(
                $now->copy()->addMinutes($exam->duration_minutes)->timestamp,
                $effectiveEndTimestamp
            );
            if ($deadlineTimestamp <= $now->timestamp) {
                throw new HttpException(422, 'Đề thi đã kết thúc theo lịch của lớp học');
            }

            // Prevent question edits from racing with the initial attempt snapshot.
            Question::query()
                ->whereIn('id', $questionIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $questions = $this->examQueryService->getQuestions($examId);

            $examAttempt = ExamAttempt::create([
                'student_id' => $studentId,
                'exam_id' => $examId,
                'start_time' => $now,
                'deadline_at' => $now->copy()->setTimestamp($deadlineTimestamp),
                'status' => 'IN_PROGRESS',
            ]);
            if ($retakeGrant) {
                $retakeGrant->update([
                    'consumed_attempt_id' => $examAttempt->id,
                    'consumed_at' => $now,
                ]);
            }
            $this->examAttemptLogService->add([
                'exam_attempt_id' => $examAttempt->id,
                'tab_switch_count' => 0,
            ]);

            $answerRows = $questions->map(fn ($question) => [
                'exam_attempt_id' => $examAttempt->id,
                'question_id' => $question->id,
            ]);
            $this->examAttemptAnswerService->addManyNonTrans($answerRows);

            return [$examAttempt, $exam];
        });

        $remainingSeconds = $this->examAttemptTimingService->remainingSeconds($examAttempt, $exam);
        if ($remainingSeconds <= 0) {
            try {
                $this->examAttemptSubmissionService->submitExpiredTest($examAttempt->id);
            } catch (HttpException $exception) {
                // The timeout job or another start request may have submitted it first.
                if ($exception->getStatusCode() !== 409 || $examAttempt->fresh()?->status !== 'SUBMITTED') {
                    throw $exception;
                }
            }

            throw new HttpException(409, 'Đã hết thời gian làm bài');
        }

        // Re-schedule on resume as a recovery path; unique jobs keep the queue idempotent.
        $this->examAttemptTimingService->scheduleAutomaticSubmission($examAttempt->id, $remainingSeconds);

        $examAttempt->setAttribute('remaining_seconds', $remainingSeconds);

        $examAttempt->load(['examAttemptAnswers', 'examAttemptLog']);
        $examAttempt->examAttemptAnswers->each(
            fn ($answer) => $answer->setVisible(['question_id', 'answer_option_id'])
        );

        return $examAttempt;
    }

    /**
     * @return array<int, User>
     */
    private function lockUsers(int $actorId, int $studentId): array
    {
        $userIds = array_values(array_unique([$actorId, $studentId]));
        sort($userIds);

        $lockedUsers = [];
        foreach ($userIds as $userId) {
            $lockedUsers[$userId] = User::query()
                ->with('role')
                ->lockForUpdate()
                ->findOrFail($userId);
        }

        return $lockedUsers;
    }
}
