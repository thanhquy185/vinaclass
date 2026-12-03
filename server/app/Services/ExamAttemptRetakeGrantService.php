<?php

namespace App\Services;

use App\Models\CourseGroup;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamAttemptRetakeGrant;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ExamAttemptRetakeGrantService
{
    public function __construct(private ExamQueryService $examQueryService)
    {
    }

    public function grant(array $data, User $actor): ExamAttemptRetakeGrant
    {
        $actorId = (int) $actor->id;
        $studentId = (int) $data['student_id'];
        $courseGroupId = (int) $data['course_group_id'];
        $examId = (int) $data['exam_id'];

        return DB::transaction(function () use ($actorId, $studentId, $courseGroupId, $examId): ExamAttemptRetakeGrant {
            $lockedUsers = $this->lockUsers($actorId, $studentId);
            $currentActor = $lockedUsers[$actorId];
            $student = $lockedUsers[$studentId];

            abort_unless(
                !$currentActor->is_locked
                    && !$currentActor->is_deleted
                    && $currentActor->hasRoleCode('ADMIN', 'TEACHER'),
                403
            );
            abort_unless(
                !$student->is_locked && !$student->is_deleted && $student->hasRoleCode('STUDENT'),
                422,
                'Tài khoản được chọn không phải sinh viên đang hoạt động'
            );

            $exam = Exam::query()
                ->with('courseGroups')
                ->lockForUpdate()
                ->findOrFail($examId);
            $courseGroup = CourseGroup::query()
                ->lockForUpdate()
                ->findOrFail($courseGroupId);

            $this->examQueryService->assertCanViewGroupResults($currentActor, $courseGroup, $exam);
            abort_unless(
                $courseGroup->students()->whereKey($studentId)->exists(),
                422,
                'Sinh viên không thuộc lớp học phần này'
            );

            $now = now();
            abort_unless(
                $this->examQueryService->isOpenForCourseGroup($exam, $courseGroup, $now),
                422,
                'Đề thi hiện không mở cho lớp học phần này'
            );

            $latestAttempt = ExamAttempt::query()
                ->where('student_id', $studentId)
                ->where('exam_id', $examId)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            abort_unless(
                $latestAttempt && in_array($latestAttempt->status, ['SUBMITTED', 'CANCELLED'], true),
                409,
                'Chỉ có thể cấp lượt thi lại sau khi bài làm hiện tại đã kết thúc'
            );

            $hasPendingGrant = ExamAttemptRetakeGrant::query()
                ->where('exam_id', $examId)
                ->where('student_id', $studentId)
                ->whereNull('consumed_attempt_id')
                ->lockForUpdate()
                ->exists();

            abort_unless(!$hasPendingGrant, 409, 'Sinh viên đã có một lượt thi lại đang chờ sử dụng');

            return ExamAttemptRetakeGrant::create([
                'exam_id' => $examId,
                'student_id' => $studentId,
                'granted_by' => $actorId,
            ]);
        });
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
