<?php

namespace Tests\Feature;

use App\Models\CourseGroup;
use App\Models\AnswerOption;
use App\Models\Exam;
use App\Models\ExamAssignment;
use App\Models\ExamAttempt;
use App\Models\ExamAttemptAnswer;
use App\Models\ExamConfiguration;
use App\Models\ExamAttemptLog;
use App\Models\ExamAttemptRetakeGrant;
use App\Models\ExamQuestion;
use App\Models\Question;
use App\Models\Role;
use App\Models\Subject;
use App\Models\User;
use App\Policies\ExamAttemptPolicy;
use App\Services\ExamAttemptAnswerService;
use App\Services\ExamAttemptLogService;
use App\Services\ExamAttemptQueryService;
use App\Services\ExamAttemptReviewService;
use App\Services\ExamUpdateService;
use App\Services\ExamCreationService;
use App\Services\ExamAssignmentService;
use App\Services\ExamAttemptRetakeGrantService;
use App\Services\ExamAttemptService;
use App\Services\ExamAttemptStartService;
use App\Services\ExamAttemptSubmissionService;
use App\Services\ExamAttemptTimingService;
use App\Services\ExamQueryService;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Mockery;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ExamAttemptRetakeFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_submitted_attempt_cannot_start_again_without_a_grant(): void
    {
        [, $student, , $exam] = $this->createFixture();
        ExamAttempt::query()->create([
            'student_id' => $student->id,
            'exam_id' => $exam->id,
            'start_time' => now()->subMinutes(20),
            'submission_time' => now()->subMinutes(5),
            'status' => 'SUBMITTED',
        ]);

        $examQueryService = Mockery::mock(ExamQueryService::class);
        $examQueryService->shouldReceive('isOpenForCourseGroup')->once()->andReturn(true);
        $examQueryService->shouldNotReceive('getQuestions');

        $startService = new ExamAttemptStartService(
            new ExamAttemptLogService(new ExamAttemptPolicy()),
            new ExamAttemptAnswerService(),
            new ExamAttemptPolicy(),
            Mockery::mock(ExamAttemptTimingService::class),
            $examQueryService,
            app(ExamAttemptSubmissionService::class)
        );

        try {
            $startService->startTest([
                'student_id' => $student->id,
                'exam_id' => $exam->id,
            ], $student);
            $this->fail('A submitted attempt must require a teacher retake grant.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }

        $this->assertDatabaseCount('exam_attempts', 1);
        $this->assertDatabaseCount('exam_attempt_retake_grants', 0);
    }

    public function test_a_teacher_grant_creates_one_new_attempt_and_is_consumed(): void
    {
        [$teacher, $student, $courseGroup, $exam, $question] = $this->createFixture();
        $now = now();
        $originalAttempt = ExamAttempt::query()->create([
            'student_id' => $student->id,
            'exam_id' => $exam->id,
            'start_time' => $now->copy()->subMinutes(20),
            'submission_time' => $now->copy()->subMinutes(5),
            'total_score' => 8,
            'correct_answer_count' => 1,
            'status' => 'SUBMITTED',
        ]);

        $examQueryService = Mockery::mock(ExamQueryService::class);
        $examQueryService->shouldReceive('assertCanViewGroupResults')->once();
        $examQueryService->shouldReceive('isOpenForCourseGroup')->times(3)->andReturn(true);
        $examQueryService->shouldReceive('getQuestions')
            ->once()
            ->with($exam->id)
            ->andReturn(collect([$question]));

        $grant = (new ExamAttemptRetakeGrantService($examQueryService))->grant([
            'course_group_id' => $courseGroup->id,
            'exam_id' => $exam->id,
            'student_id' => $student->id,
        ], $teacher);

        $timingService = Mockery::mock(ExamAttemptTimingService::class);
        $timingService->shouldReceive('scheduleAutomaticSubmission')->once();
        $timingService->shouldReceive('remainingSeconds')->twice()->andReturn(1800, 120);
        $startService = new ExamAttemptStartService(
            new ExamAttemptLogService(new ExamAttemptPolicy()),
            new ExamAttemptAnswerService(),
            new ExamAttemptPolicy(),
            $timingService,
            $examQueryService,
            app(ExamAttemptSubmissionService::class)
        );

        $newAttempt = $startService->startTest([
            'student_id' => $student->id,
            'exam_id' => $exam->id,
        ], $student);

        $this->assertNotSame($originalAttempt->id, $newAttempt->id);
        $this->assertSame('IN_PROGRESS', $newAttempt->status);
        $this->assertCount(1, $newAttempt->examAttemptAnswers);
        $this->assertNotNull($newAttempt->examAttemptLog);
        $this->assertDatabaseHas('exam_attempt_retake_grants', [
            'id' => $grant->id,
            'consumed_attempt_id' => $newAttempt->id,
        ]);
        $this->assertDatabaseCount('exam_attempts', 2);

        try {
            $startService->startTest([
                'student_id' => $student->id,
                'exam_id' => $exam->id,
            ], $student);
            $this->fail('A second attempt must not start while the retake is still in progress.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }

        $this->assertDatabaseCount('exam_attempts', 2);
    }

    /** @dataProvider expiredAttemptStatuses */
    public function test_start_submits_an_expired_attempt_instead_of_resuming_it(string $status): void
    {
        [, $student, , $exam, $question] = $this->createFixture();
        ExamConfiguration::query()->create([
            'exam_id' => $exam->id,
            'is_enable_resume' => true,
        ]);
        $attempt = ExamAttempt::query()->create([
            'student_id' => $student->id,
            'exam_id' => $exam->id,
            'start_time' => now()->subMinutes(35),
            'deadline_at' => now()->subMinutes(5),
            'status' => $status,
        ]);
        ExamAttemptAnswer::query()->create([
            'exam_attempt_id' => $attempt->id,
            'question_id' => $question->id,
            'is_selected_correct' => true,
            'score' => 10,
        ]);

        $examQueryService = Mockery::mock(ExamQueryService::class);
        $examQueryService->shouldNotReceive('isOpenForCourseGroup');
        $examQueryService->shouldNotReceive('getQuestions');
        $timingService = new ExamAttemptTimingService();
        $startService = new ExamAttemptStartService(
            new ExamAttemptLogService(new ExamAttemptPolicy()),
            new ExamAttemptAnswerService(),
            new ExamAttemptPolicy(),
            $timingService,
            $examQueryService,
            app(ExamAttemptSubmissionService::class)
        );

        try {
            $startService->startTest([
                'student_id' => $student->id,
                'exam_id' => $exam->id,
            ], $student);
            $this->fail('An expired attempt must not be resumed.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }

        $this->assertDatabaseHas('exam_attempts', [
            'id' => $attempt->id,
            'status' => 'SUBMITTED',
            'total_score' => 10,
            'correct_answer_count' => 1,
        ]);
        $this->assertDatabaseCount('exam_attempts', 1);
    }

    public static function expiredAttemptStatuses(): array
    {
        return [['IN_PROGRESS'], ['SAVED']];
    }

    public function test_start_finalizes_an_expired_attempt_after_the_exam_window_closes(): void
    {
        [, $student, , $exam, $question] = $this->createFixture();
        ExamConfiguration::query()->create([
            'exam_id' => $exam->id,
            'is_enable_resume' => true,
        ]);
        $attempt = ExamAttempt::query()->create([
            'student_id' => $student->id,
            'exam_id' => $exam->id,
            'start_time' => now()->subMinutes(20),
            'status' => 'IN_PROGRESS',
        ]);
        ExamAttemptAnswer::query()->create([
            'exam_attempt_id' => $attempt->id,
            'question_id' => $question->id,
            'is_selected_correct' => true,
            'score' => 10,
        ]);
        $exam->update(['end_time' => now()->subMinute()]);

        try {
            app(ExamAttemptStartService::class)->startTest([
                'student_id' => $student->id,
                'exam_id' => $exam->id,
            ], $student);
            $this->fail('An expired attempt must be submitted after the exam closes.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }

        $this->assertDatabaseHas('exam_attempts', [
            'id' => $attempt->id,
            'status' => 'SUBMITTED',
            'total_score' => 10,
        ]);
        $this->assertDatabaseCount('exam_attempts', 1);
    }

    public function test_start_does_not_create_an_attempt_after_the_exam_window_closes(): void
    {
        [, $student, , $exam] = $this->createFixture();
        $exam->update(['end_time' => now()->subMinute()]);

        try {
            app(ExamAttemptStartService::class)->startTest([
                'student_id' => $student->id,
                'exam_id' => $exam->id,
            ], $student);
            $this->fail('A new attempt cannot start after the exam closes.');
        } catch (HttpException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
        }

        $this->assertDatabaseCount('exam_attempts', 0);
    }

    public function test_start_still_resumes_an_attempt_with_time_remaining(): void
    {
        [, $student, , $exam, $question] = $this->createFixture();
        ExamConfiguration::query()->create([
            'exam_id' => $exam->id,
            'is_enable_resume' => true,
        ]);
        $attempt = ExamAttempt::query()->create([
            'student_id' => $student->id,
            'exam_id' => $exam->id,
            'start_time' => now()->subMinutes(5),
            'deadline_at' => now()->addMinutes(25),
            'status' => 'SAVED',
        ]);
        $answer = AnswerOption::query()->create([
            'question_id' => $question->id,
            'option_content' => 'Selected',
            'is_correct_answer' => true,
        ]);
        ExamAttemptAnswer::query()->create([
            'exam_attempt_id' => $attempt->id,
            'question_id' => $question->id,
            'answer_option_id' => $answer->id,
            'is_selected_correct' => true,
            'score' => 10,
        ]);

        $examQueryService = Mockery::mock(ExamQueryService::class);
        $examQueryService->shouldReceive('isOpenForCourseGroup')->once()->andReturn(true);
        $timingService = Mockery::mock(ExamAttemptTimingService::class);
        $timingService->shouldReceive('remainingSeconds')->twice()->andReturn(1500);
        $timingService->shouldReceive('scheduleAutomaticSubmission')->once()->with($attempt->id, 1500);
        $startService = new ExamAttemptStartService(
            new ExamAttemptLogService(new ExamAttemptPolicy()),
            new ExamAttemptAnswerService(),
            new ExamAttemptPolicy(),
            $timingService,
            $examQueryService,
            app(ExamAttemptSubmissionService::class)
        );

        $resumed = $startService->startTest([
            'student_id' => $student->id,
            'exam_id' => $exam->id,
        ], $student);

        $this->assertSame($attempt->id, $resumed->id);
        $this->assertSame('SAVED', $resumed->status);
        $this->assertSame(1500, $resumed->remaining_seconds);
        $this->assertSame([
            'question_id' => $question->id,
            'answer_option_id' => $answer->id,
        ], $resumed->toArray()['exam_attempt_answers'][0]);
        $this->assertDatabaseHas('exam_attempt_answers', [
            'exam_attempt_id' => $attempt->id,
            'is_selected_correct' => true,
            'score' => 10,
        ]);
        $this->assertDatabaseCount('exam_attempts', 1);
    }

    public function test_classwork_does_not_offer_resume_after_attempt_duration_expires(): void
    {
        [, $student, $courseGroup, $exam] = $this->createFixture();
        ExamConfiguration::query()->create([
            'exam_id' => $exam->id,
            'is_enable_resume' => true,
        ]);
        $attempt = ExamAttempt::query()->create([
            'student_id' => $student->id,
            'exam_id' => $exam->id,
            'start_time' => now()->subMinutes(35),
            'deadline_at' => now()->addMinutes(25),
            'status' => 'SAVED',
        ]);

        $classwork = app(ExamQueryService::class)
            ->getByCourseGroupAndStudent($courseGroup, $student, $student);
        $progress = app(ExamAttemptQueryService::class)
            ->getByCourseGroupAndStudent($courseGroup, $student, $student);
        $tasks = app(ExamAttemptQueryService::class)->getOfStudent($student, $student);

        $this->assertFalse($classwork->exams->first()->can_resume);
        $this->assertFalse($progress->exams->first()->can_resume);
        $this->assertFalse($tasks['exam_attempts']->first()->can_resume);

        $attempt->update(['start_time' => now()->subMinutes(5)]);
        $classwork = app(ExamQueryService::class)
            ->getByCourseGroupAndStudent($courseGroup, $student, $student);
        $tasks = app(ExamAttemptQueryService::class)->getOfStudent($student, $student);
        $this->assertTrue($classwork->exams->first()->can_resume);
        $this->assertTrue($tasks['exam_attempts']->first()->can_resume);
    }

    public function test_group_results_include_the_stored_question_score_and_correctness(): void
    {
        [$teacher, $student, $courseGroup, $exam, $question] = $this->createFixture();
        $answer = AnswerOption::query()->create([
            'question_id' => $question->id,
            'option_content' => 'Correct',
            'is_correct_answer' => true,
        ]);
        $attempt = ExamAttempt::query()->create([
            'student_id' => $student->id,
            'exam_id' => $exam->id,
            'start_time' => now()->subMinutes(20),
            'submission_time' => now(),
            'status' => 'SUBMITTED',
            'total_score' => 7,
            'correct_answer_count' => 1,
        ]);
        ExamAttemptAnswer::query()->create([
            'exam_attempt_id' => $attempt->id,
            'question_id' => $question->id,
            'answer_option_id' => $answer->id,
            'is_selected_correct' => true,
            'score' => 7,
        ]);

        $response = app(ExamAttemptQueryService::class)
            ->getOfCourseGroupAndExam($courseGroup, $exam, $teacher);
        $questionResult = $response['examAttempts']->first()['questions']->first()->toArray();

        $this->assertSame('7.00', $questionResult['earned_score']);
        $this->assertTrue($questionResult['is_selected_correct']);
        $this->assertSame($answer->id, $questionResult['selected_answer']);
    }

    public function test_review_of_legacy_attempt_with_missing_answer_returns_unanswered_question(): void
    {
        [, $student, , $exam, $question] = $this->createFixture();
        ExamConfiguration::query()->create([
            'exam_id' => $exam->id,
            'show_score' => true,
            'show_detail_results' => true,
        ]);
        $attempt = ExamAttempt::query()->create([
            'student_id' => $student->id,
            'exam_id' => $exam->id,
            'start_time' => now()->subMinutes(20),
            'submission_time' => now(),
            'status' => 'SUBMITTED',
            'total_score' => 0,
            'correct_answer_count' => 0,
        ]);

        $result = app(ExamAttemptReviewService::class)->reviewResult($attempt, $student);

        $this->assertSame($question->id, $result['questions']->first()->id);
        $this->assertNull($result['questions']->first()->selected_answer);
    }

    public function test_student_review_includes_the_stored_violation_count(): void
    {
        [, $student, , $exam] = $this->createFixture();
        ExamConfiguration::query()->create([
            'exam_id' => $exam->id,
            'show_score' => true,
            'show_detail_results' => true,
        ]);
        $attempt = ExamAttempt::query()->create([
            'student_id' => $student->id,
            'exam_id' => $exam->id,
            'start_time' => now()->subMinutes(10),
            'submission_time' => now(),
            'status' => 'SUBMITTED',
            'total_score' => 0,
            'correct_answer_count' => 0,
        ]);
        ExamAttemptLog::query()->create([
            'exam_attempt_id' => $attempt->id,
            'tab_switch_count' => 1,
        ]);

        $this->withToken($this->issueAccessToken($student))
            ->getJson("/api/exam-attempts/review-result/{$attempt->id}")
            ->assertOk()
            ->assertJsonPath('data.examAttempt.examAttemptLog.tabSwitchCount', 1);
    }

    public function test_updating_legacy_exam_with_attempt_keeps_archived_question_link(): void
    {
        [, $student, , $exam, $question] = $this->createFixture();
        $adminRole = Role::query()->firstOrCreate(
            ['code' => 'ADMIN'],
            ['role_name' => 'admin']
        );
        $admin = User::query()->create([
            'username' => 'legacy-exam-admin',
            'email' => 'legacy-exam-admin@example.edu',
            'password' => 'AdminPass123',
            'role_id' => $adminRole->id,
        ]);
        $question->update(['status' => 'archive']);
        ExamAttempt::query()->create([
            'student_id' => $student->id,
            'exam_id' => $exam->id,
            'start_time' => now()->subMinutes(20),
            'submission_time' => now(),
            'status' => 'SUBMITTED',
        ]);
        $link = ExamQuestion::query()->where('exam_id', $exam->id)->firstOrFail();

        app(ExamUpdateService::class)->update([
            'exam_name' => 'Updated legacy exam',
            'questions' => [[
                'id' => $question->id,
                'order' => 1,
                'score' => 10,
            ]],
        ], $exam, $admin);

        $this->assertSame('Updated legacy exam', $exam->fresh()->exam_name);
        $this->assertSame($link->id, ExamQuestion::query()->where('exam_id', $exam->id)->firstOrFail()->id);
    }

    public function test_admin_create_student_start_answer_and_submit_exam(): void
    {
        [, $student, $courseGroup, $existingExam, $question] = $this->createFixture();
        $adminRole = Role::query()->firstOrCreate(
            ['code' => 'ADMIN'],
            ['role_name' => 'admin']
        );
        $admin = User::query()->create([
            'username' => 'lifecycle-admin',
            'email' => 'lifecycle-admin@example.edu',
            'password' => 'AdminPass123',
            'role_id' => $adminRole->id,
        ]);
        $answer = AnswerOption::query()->create([
            'question_id' => $question->id,
            'option_content' => 'Correct',
            'is_correct_answer' => true,
        ]);

        $exam = app(ExamCreationService::class)->add([
            'subject_id' => $existingExam->subject_id,
            'exam_name' => 'Lifecycle exam',
            'start_time' => now()->subMinute()->toDateTimeString(),
            'end_time' => now()->addHour()->toDateTimeString(),
            'duration_minutes' => 30,
            'course_group_ids' => [$courseGroup->id],
            'questions' => [['id' => $question->id, 'order' => 1, 'score' => 10]],
            'configuration' => ['show_score' => true, 'show_detail_results' => true],
        ], $admin);

        $attempt = app(ExamAttemptService::class)->startTest([
            'student_id' => $student->id,
            'exam_id' => $exam->id,
        ], $student);
        $result = app(ExamAttemptService::class)->submitTest([
            'answers' => [['question_id' => $question->id, 'answer_id' => $answer->id]],
        ], $attempt->id, $student);

        $this->assertSame('SUBMITTED', $result['examAttempt']->status);
        $this->assertSame(10, (int) $result['examAttempt']->total_score);
        $this->assertSame($answer->id, $result['questions']->first()->selected_answer);
    }

    public function test_creating_and_editing_exam_keeps_vietnam_local_schedule(): void
    {
        [, , $courseGroup, $existingExam, $question] = $this->createFixture();
        $adminRole = Role::query()->firstOrCreate(
            ['code' => 'ADMIN'],
            ['role_name' => 'admin']
        );
        $admin = User::query()->create([
            'username' => 'schedule-admin',
            'email' => 'schedule-admin@example.edu',
            'password' => 'AdminPass123',
            'role_id' => $adminRole->id,
        ]);

        $exam = app(ExamCreationService::class)->add([
            'subject_id' => $existingExam->subject_id,
            'exam_name' => 'Schedule exam',
            'start_time' => '2026-03-01T01:00:00.000Z',
            'end_time' => '2026-03-01T02:00:00.000Z',
            'duration_minutes' => 30,
            'course_group_ids' => [$courseGroup->id],
            'questions' => [['id' => $question->id, 'order' => 1, 'score' => 10]],
            'configuration' => ['show_score' => true, 'show_detail_results' => true],
        ], $admin);

        $this->assertDatabaseHas('exams', [
            'id' => $exam->id,
            'start_time' => '2026-03-01 08:00:00',
            'end_time' => '2026-03-01 09:00:00',
        ]);
        $this->assertDatabaseHas('exam_assignments', [
            'exam_id' => $exam->id,
            'course_group_id' => $courseGroup->id,
            'start_time' => '2026-03-01 08:00:00',
            'end_time' => '2026-03-01 09:00:00',
        ]);

        app(ExamAssignmentService::class)->update([
            'start_time' => '2026-03-01T01:15:00Z',
            'end_time' => '2026-03-01T01:45:00Z',
        ], ExamAssignment::query()->where('exam_id', $exam->id)->firstOrFail());
        $this->assertDatabaseHas('exam_assignments', [
            'exam_id' => $exam->id,
            'course_group_id' => $courseGroup->id,
            'start_time' => '2026-03-01 08:15:00',
            'end_time' => '2026-03-01 08:45:00',
        ]);

        app(ExamUpdateService::class)->update([
            'start_time' => '2026-03-02T03:00:00.000Z',
            'end_time' => '2026-03-02T04:00:00.000Z',
        ], $exam, $admin);

        $this->assertDatabaseHas('exams', [
            'id' => $exam->id,
            'start_time' => '2026-03-02 10:00:00',
            'end_time' => '2026-03-02 11:00:00',
        ]);
        $this->assertDatabaseHas('exam_assignments', [
            'exam_id' => $exam->id,
            'course_group_id' => $courseGroup->id,
            'start_time' => '2026-03-02 10:00:00',
            'end_time' => '2026-03-02 11:00:00',
        ]);
    }

    public function test_legacy_attempt_times_from_utc_are_saved_as_vietnam_local_time(): void
    {
        [, $student, , $exam] = $this->createFixture();
        $adminRole = Role::query()->firstOrCreate(
            ['code' => 'ADMIN'],
            ['role_name' => 'admin']
        );
        $admin = User::query()->create([
            'username' => 'attempt-time-admin',
            'email' => 'attempt-time-admin@example.edu',
            'password' => 'AdminPass123',
            'role_id' => $adminRole->id,
        ]);

        $service = app(ExamAttemptService::class);
        $attempt = $service->add([
            'student_id' => $student->id,
            'exam_id' => $exam->id,
            'start_time' => '2026-03-01T01:00:00Z',
            'submission_time' => '2026-03-01T01:30:00Z',
            'status' => 'SUBMITTED',
        ], $admin);
        $this->assertDatabaseHas('exam_attempts', [
            'id' => $attempt->id,
            'start_time' => '2026-03-01 08:00:00',
            'submission_time' => '2026-03-01 08:30:00',
        ]);

        $service->update([
            'submission_time' => '2026-03-01T02:00:00Z',
        ], $attempt, $admin);
        $this->assertDatabaseHas('exam_attempts', [
            'id' => $attempt->id,
            'submission_time' => '2026-03-01 09:00:00',
        ]);
    }

    public function test_teacher_group_results_include_ordered_focus_transitions_and_duration(): void
    {
        [$teacher, $student, $courseGroup, $exam] = $this->createFixture();
        $attempt = ExamAttempt::query()->create([
            'student_id' => $student->id,
            'exam_id' => $exam->id,
            'start_time' => now()->subMinutes(20),
            'status' => 'IN_PROGRESS',
        ]);
        ExamAttemptLog::query()->create([
            'exam_attempt_id' => $attempt->id,
            'tab_switch_count' => 2,
        ]);
        DB::table('exam_attempt_tab_switch_events')->insert([
            [
                'exam_attempt_id' => $attempt->id,
                'event_id' => '0a5df5ec-bfd7-4a43-bdf5-1d18905ae701',
                'event_type' => 'TAB_BLUR',
                'duration_seconds' => null,
                'created_at' => now()->subMinutes(10),
                'updated_at' => now()->subMinutes(10),
            ],
            [
                'exam_attempt_id' => $attempt->id,
                'event_id' => 'b61f39c5-7c25-4927-bd9d-f27666a54f2d',
                'event_type' => 'FULLSCREEN_EXIT',
                'duration_seconds' => null,
                'created_at' => now()->subMinutes(9)->subSeconds(30),
                'updated_at' => now()->subMinutes(9)->subSeconds(30),
            ],
            [
                'exam_attempt_id' => $attempt->id,
                'event_id' => 'a211f3d5-2372-46b5-bf1a-70b812802b32',
                'event_type' => 'FOCUS',
                'duration_seconds' => 60,
                'created_at' => now()->subMinutes(9),
                'updated_at' => now()->subMinutes(9),
            ],
            [
                'exam_attempt_id' => $attempt->id,
                'event_id' => '7a1b07ae-0fd7-42c0-a06e-0a9bf775ed1b',
                'event_type' => 'TAB_BLUR',
                'duration_seconds' => null,
                'created_at' => now()->subMinutes(5),
                'updated_at' => now()->subMinutes(5),
            ],
            [
                'exam_attempt_id' => $attempt->id,
                'event_id' => '2431142f-90f2-48c5-a39e-3a27615f2478',
                'event_type' => 'FOCUS',
                'duration_seconds' => 30,
                'created_at' => now()->subMinutes(4),
                'updated_at' => now()->subMinutes(4),
            ],
        ]);

        $response = app(ExamAttemptQueryService::class)
            ->getOfCourseGroupAndExam($courseGroup, $exam, $teacher);
        $resultAttempt = $response['examAttempts']->first()['examAttempt'];
        $serializedEvents = $resultAttempt->tabSwitchEvents->toArray();

        $this->assertSame(2, $resultAttempt->examAttemptLog->tab_switch_count);
        $this->assertCount(5, $serializedEvents);
        $this->assertSame('TAB_BLUR', $serializedEvents[0]['event_type']);
        $this->assertSame('FULLSCREEN_EXIT', $serializedEvents[1]['event_type']);
        $this->assertSame('FOCUS', $serializedEvents[2]['event_type']);
        $this->assertSame(60, $serializedEvents[2]['duration_seconds']);
        $this->assertSame('FOCUS', $serializedEvents[4]['event_type']);
        $this->assertLessThan(
            $serializedEvents[2]['created_at'],
            $serializedEvents[0]['created_at']
        );
        $this->assertArrayNotHasKey('event_id', $serializedEvents[0]);
        $this->assertArrayNotHasKey('exam_attempt_id', $serializedEvents[0]);
    }

    public function test_monitoring_records_blur_focus_and_duration_without_switch_limit(): void
    {
        [, $student, , $exam] = $this->createFixture();
        $attempt = ExamAttempt::query()->create([
            'student_id' => $student->id,
            'exam_id' => $exam->id,
            'start_time' => now()->subMinutes(20),
            'status' => 'IN_PROGRESS',
        ]);
        ExamConfiguration::query()->create([
            'exam_id' => $exam->id,
            'has_monitoring' => true,
            'is_limit_switch_tab' => false,
            'tab_switch_limit' => 1,
        ]);

        $this->travelTo(now()->startOfDay()->setTime(14, 15, 22));
        $accessToken = $this->issueAccessToken($student);

        $this->withToken($accessToken)
            ->postJson("/api/exam-attempt-logs/{$attempt->id}/tab-switch", [
                'event_id' => '4d961f96-7d20-4ad0-a56d-940e9ea38041',
                'event_type' => 'TAB_BLUR',
            ])
            ->assertOk()
            ->assertJsonPath('data.tabSwitchCount', 1)
            ->assertJsonPath('data.autoSubmitted', false);

        $this->travel(5)->seconds();
        $this->postJson("/api/exam-attempt-logs/{$attempt->id}/tab-switch", [
            'event_id' => 'bb7c7520-e786-4d52-9ba2-63ce778086d2',
            'event_type' => 'FULLSCREEN_EXIT',
        ])
            ->assertOk()
            ->assertJsonPath('data.tabSwitchCount', 1)
            ->assertJsonPath('data.autoSubmitted', false);

        $this->travel(8)->seconds();
        $this->postJson("/api/exam-attempt-logs/{$attempt->id}/tab-switch", [
            'event_id' => 'd39edf66-2efd-48ee-a396-6baaae8fbced',
            'event_type' => 'FOCUS',
        ])
            ->assertOk()
            ->assertJsonPath('data.tabSwitchCount', 1)
            ->assertJsonPath('data.autoSubmitted', false);

        $this->assertDatabaseHas('exam_attempt_tab_switch_events', [
            'exam_attempt_id' => $attempt->id,
            'event_type' => 'TAB_BLUR',
            'duration_seconds' => null,
        ]);
        $this->assertDatabaseHas('exam_attempt_tab_switch_events', [
            'exam_attempt_id' => $attempt->id,
            'event_type' => 'FULLSCREEN_EXIT',
            'duration_seconds' => null,
        ]);
        $this->assertDatabaseHas('exam_attempt_tab_switch_events', [
            'exam_attempt_id' => $attempt->id,
            'event_type' => 'FOCUS',
            'duration_seconds' => 13,
        ]);
        $this->assertDatabaseHas('exam_attempt_logs', [
            'exam_attempt_id' => $attempt->id,
            'tab_switch_count' => 1,
        ]);
        $this->assertSame('IN_PROGRESS', $attempt->fresh()->status);
    }

    public function test_review_of_unsubmitted_attempt_returns_conflict_and_business_message(): void
    {
        [, $student, , $exam] = $this->createFixture();
        $attempt = ExamAttempt::query()->create([
            'student_id' => $student->id,
            'exam_id' => $exam->id,
            'start_time' => now()->subMinutes(10),
            'status' => 'IN_PROGRESS',
        ]);
        $adminRole = Role::query()->firstOrCreate(
            ['code' => 'ADMIN'],
            ['role_name' => 'admin']
        );
        $admin = User::query()->create([
            'username' => 'review-admin',
            'email' => 'review-admin@example.edu',
            'password' => 'AdminPass123',
            'role_id' => $adminRole->id,
        ]);

        $this->withToken($this->issueAccessToken($admin))
            ->getJson("/api/exam-attempts/review-result/{$attempt->id}")
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Bài thi chưa được nộp nên chưa thể xem kết quả');
    }

    public function test_fullscreen_exit_after_submission_is_ignored(): void
    {
        [, $student, , $exam] = $this->createFixture();
        $attempt = ExamAttempt::query()->create([
            'student_id' => $student->id,
            'exam_id' => $exam->id,
            'start_time' => now()->subMinutes(10),
            'submission_time' => now(),
            'status' => 'SUBMITTED',
        ]);
        ExamConfiguration::query()->create([
            'exam_id' => $exam->id,
            'has_monitoring' => true,
            'is_limit_switch_tab' => false,
            'tab_switch_limit' => 1,
        ]);

        $this->withToken($this->issueAccessToken($student))
            ->postJson("/api/exam-attempt-logs/{$attempt->id}/tab-switch", [
                'event_id' => 'e8fa8c2c-b227-45b0-9bc1-9a3d8ae46a31',
                'event_type' => 'FULLSCREEN_EXIT',
            ])
            ->assertOk()
            ->assertJsonPath('data.tabSwitchCount', 0)
            ->assertJsonPath('data.autoSubmitted', false);

        $this->assertDatabaseMissing('exam_attempt_tab_switch_events', [
            'exam_attempt_id' => $attempt->id,
            'event_type' => 'FULLSCREEN_EXIT',
        ]);
    }

    public function test_switch_limit_still_auto_submits_on_blur_only(): void
    {
        [, $student, , $exam] = $this->createFixture();
        $attempt = ExamAttempt::query()->create([
            'student_id' => $student->id,
            'exam_id' => $exam->id,
            'start_time' => now()->subMinutes(20),
            'status' => 'IN_PROGRESS',
        ]);
        ExamConfiguration::query()->create([
            'exam_id' => $exam->id,
            'has_monitoring' => true,
            'is_limit_switch_tab' => true,
            'tab_switch_limit' => 1,
        ]);
        $accessToken = $this->issueAccessToken($student);

        $examAttemptService = Mockery::mock(ExamAttemptService::class);
        $examAttemptService->shouldReceive('submitAfterTabSwitchLimit')
            ->once()
            ->with($attempt->id, Mockery::on(
                fn (User $actor) => (int) $actor->id === (int) $student->id
            ));
        $this->app->instance(ExamAttemptService::class, $examAttemptService);

        $this->withToken($accessToken)
            ->postJson("/api/exam-attempt-logs/{$attempt->id}/tab-switch", [
                'event_id' => '37d97248-d6e1-43d9-82b2-874012de9b39',
                'event_type' => 'TAB_BLUR',
            ])
            ->assertOk()
            ->assertJsonPath('data.tabSwitchCount', 1)
            ->assertJsonPath('data.autoSubmitted', true);
    }

    private function createFixture(): array
    {
        $teacherRole = Role::query()->firstOrCreate(
            ['code' => 'TEACHER'],
            ['role_name' => 'teacher']
        );
        $studentRole = Role::query()->firstOrCreate(
            ['code' => 'STUDENT'],
            ['role_name' => 'student']
        );
        $teacher = User::query()->create([
            'username' => 'retake-teacher',
            'email' => 'retake-teacher@example.edu',
            'password' => 'TeacherPass123',
            'role_id' => $teacherRole->id,
        ]);
        $student = User::query()->create([
            'username' => 'retake-student',
            'email' => 'retake-student@example.edu',
            'password' => 'StudentPass123',
            'role_id' => $studentRole->id,
        ]);
        $subject = Subject::query()->create([
            'subject_code' => 'RET101',
            'subject_name' => 'Retake test subject',
            'credit_count' => 3,
        ]);
        $courseGroup = CourseGroup::query()->create([
            'subject_id' => $subject->id,
            'group_name' => 'Retake test group',
            'join_code' => 'RETAKE-01',
            'semester' => 1,
            'academic_year' => 2026,
            'teacher_id' => $teacher->id,
        ]);

        $now = now();
        $exam = Exam::query()->create([
            'subject_id' => $subject->id,
            'creator_id' => $teacher->id,
            'exam_name' => 'Retake flow test',
            'start_time' => $now->copy()->subHour(),
            'end_time' => $now->copy()->addHour(),
            'duration_minutes' => 30,
        ]);

        $courseGroup->exams()->attach($exam->id, [
            'start_time' => $now->copy()->subHour(),
            'end_time' => $now->copy()->addHour(),
        ]);
        $student->courseGroups()->attach($courseGroup->id);

        $question = Question::query()->create([
            'subject_id' => $subject->id,
            'creator_id' => $teacher->id,
            'question_content' => 'Retake flow question',
            'status' => 'private',
        ]);
        ExamQuestion::query()->create([
            'question_id' => $question->id,
            'exam_id' => $exam->id,
            'question_order' => 1,
            'score' => 10,
        ]);

        return [$teacher, $student, $courseGroup, $exam, $question];
    }

    private function issueAccessToken(User $user): string
    {
        config(['jwt.secret' => 'exam-focus-event-test-secret']);

        return app(AuthSessionService::class)->issueForUser(
            $user,
            Request::create('/api/exam-attempt-logs', 'POST')
        )['access_token'];
    }
}
