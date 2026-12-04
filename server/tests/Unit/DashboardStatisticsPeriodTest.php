<?php

namespace Tests\Unit;

use App\Models\User;
use App\Policies\DashboardPolicy;
use App\Services\DashboardService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Mockery;
use ReflectionMethod;
use Tests\TestCase;

class DashboardStatisticsPeriodTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::connection()->getPdo()->sqliteCreateFunction(
            'DATE_FORMAT',
            fn (?string $date, string $format): ?string => $date === null ? null : substr($date, 0, 7)
        );

        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('code');
            $table->string('role_name');
            $table->boolean('is_deleted')->default(false);
        });
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('role_id');
            $table->boolean('is_deleted')->default(false);
            $table->boolean('is_locked')->default(false);
        });
        Schema::create('subjects', function (Blueprint $table): void {
            $table->id();
            $table->string('subject_name');
            $table->boolean('is_deleted')->default(false);
        });
        Schema::create('course_groups', function (Blueprint $table): void {
            $table->id();
            $table->string('group_name');
            $table->unsignedBigInteger('subject_id');
            $table->boolean('is_deleted')->default(false);
            $table->boolean('is_hidden')->default(false);
        });
        Schema::create('course_group_students', function (Blueprint $table): void {
            $table->unsignedBigInteger('course_group_id');
            $table->unsignedBigInteger('student_id');
        });
        Schema::create('exams', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('subject_id');
            $table->string('exam_name');
            $table->dateTime('start_time');
            $table->dateTime('end_time');
            $table->dateTime('created_at');
            $table->boolean('is_deleted')->default(false);
        });
        Schema::create('exam_assignments', function (Blueprint $table): void {
            $table->unsignedBigInteger('exam_id');
            $table->unsignedBigInteger('course_group_id');
            $table->dateTime('start_time');
            $table->dateTime('end_time');
        });
        Schema::create('exam_attempts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('exam_id');
            $table->unsignedBigInteger('student_id');
            $table->dateTime('start_time');
            $table->string('status');
            $table->decimal('total_score', 5, 2)->nullable();
            $table->dateTime('deadline_at')->nullable();
        });
        Schema::create('chapters', function (Blueprint $table): void {
            $table->id();
            $table->string('chapter_name');
            $table->boolean('is_deleted')->default(false);
        });
        Schema::create('difficulties', function (Blueprint $table): void {
            $table->id();
            $table->string('difficulty_name');
        });
        Schema::create('questions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('subject_id');
            $table->unsignedBigInteger('chapter_id')->nullable();
            $table->unsignedBigInteger('difficulty_id')->nullable();
            $table->dateTime('created_at');
            $table->string('status');
            $table->boolean('is_deleted')->default(false);
        });
        Schema::create('exam_questions', function (Blueprint $table): void {
            $table->unsignedBigInteger('exam_id');
            $table->unsignedBigInteger('question_id');
            $table->dateTime('created_at')->nullable();
        });

        DB::table('roles')->insert([
            ['id' => 1, 'code' => 'ADMIN', 'role_name' => 'Admin'],
            ['id' => 2, 'code' => 'STUDENT', 'role_name' => 'Student'],
        ]);
        DB::table('users')->insert([
            ['id' => 1, 'role_id' => 1],
            ['id' => 2, 'role_id' => 2],
        ]);
        DB::table('subjects')->insert(['id' => 1, 'subject_name' => 'Tin học']);
        DB::table('course_groups')->insert(['id' => 1, 'group_name' => 'Lớp A', 'subject_id' => 1]);
        DB::table('course_group_students')->insert(['course_group_id' => 1, 'student_id' => 2]);
        DB::table('exams')->insert([
            ['id' => 1, 'subject_id' => 1, 'exam_name' => 'Đề tháng 12', 'start_time' => '2026-12-31 22:00:00', 'end_time' => '2027-01-01 02:00:00', 'created_at' => '2026-12-31 23:59:59'],
            ['id' => 2, 'subject_id' => 1, 'exam_name' => 'Đề tháng 1', 'start_time' => '2027-01-01 00:00:00', 'end_time' => '2027-01-01 02:00:00', 'created_at' => '2027-01-01 00:00:00'],
        ]);
        DB::table('exam_assignments')->insert([
            ['exam_id' => 1, 'course_group_id' => 1, 'start_time' => '2026-12-31 22:00:00', 'end_time' => '2027-01-01 02:00:00'],
            ['exam_id' => 2, 'course_group_id' => 1, 'start_time' => '2027-01-01 00:00:00', 'end_time' => '2027-01-01 02:00:00'],
        ]);
        DB::table('exam_attempts')->insert([
            ['id' => 1, 'exam_id' => 1, 'student_id' => 2, 'start_time' => '2026-12-31 23:59:59', 'status' => 'SUBMITTED', 'total_score' => 6],
            ['id' => 2, 'exam_id' => 1, 'student_id' => 2, 'start_time' => '2027-01-01 00:00:00', 'status' => 'SUBMITTED', 'total_score' => 8],
        ]);
        DB::table('questions')->insert([
            ['id' => 1, 'subject_id' => 1, 'created_at' => '2026-12-31 23:59:59', 'status' => 'public'],
            ['id' => 2, 'subject_id' => 1, 'created_at' => '2027-01-01 00:00:00', 'status' => 'private'],
        ]);
        DB::table('exam_questions')->insert([
            ['exam_id' => 1, 'question_id' => 1, 'created_at' => null],
            ['exam_id' => 2, 'question_id' => 2, 'created_at' => '2027-01-01 00:00:00'],
        ]);
        Carbon::setTestNow('2026-12-31 23:30:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_month_and_custom_filters_use_inclusive_calendar_days(): void
    {
        $policy = Mockery::mock(DashboardPolicy::class);
        $policy->shouldReceive('viewStatistics')->andReturn(true);
        $service = new DashboardService($policy);
        $actor = User::query()->findOrFail(1);

        $december = $service->getAdminStatistics($actor, 'exams', 'month', '2026-12');
        $january = $service->getAdminStatistics($actor, 'exams', 'month', '2027-01');
        $this->assertSame(1, $december['summary']['total_exams']);
        $this->assertSame(1, $january['summary']['total_exams']);
        $this->assertSame(1, $december['attempt_trend']->last()['attempt_count']);
        $this->assertSame(1, $january['attempt_trend']->first()['attempt_count']);
        $this->assertSame(1, $december['summary']['active_exams']);
        $this->assertSame(2, $january['summary']['active_exams']);

        $decemberResults = $service->getAdminStatistics($actor, 'learning-outcomes', 'month', '2026-12');
        $januaryResults = $service->getAdminStatistics($actor, 'learning-outcomes', 'month', '2027-01');
        $this->assertSame(1, $decemberResults['summary']['submitted_attempts']);
        $this->assertSame(1, $januaryResults['summary']['submitted_attempts']);
        $this->assertSame(6.0, $decemberResults['summary']['average_score']);
        $this->assertSame(8.0, $januaryResults['summary']['average_score']);
        $this->assertCount(5, $decemberResults['score_distribution']);
        $this->assertSame(6.0, $decemberResults['assignment_stats']->firstWhere('exam_id', 1)['average_score']);
        $this->assertSame(8.0, $januaryResults['assignment_stats']->firstWhere('exam_id', 1)['average_score']);

        $decemberQuestions = $service->getAdminStatistics($actor, 'questions', 'month', '2026-12');
        $januaryQuestions = $service->getAdminStatistics($actor, 'questions', 'month', '2027-01');
        $this->assertSame(1, $decemberQuestions['question_stats']['total_questions']);
        $this->assertSame(1, $januaryQuestions['question_stats']['total_questions']);
        $this->assertSame(1, $decemberQuestions['question_stats']['total_usage']);
        $this->assertSame(1, $januaryQuestions['question_stats']['total_usage']);
        $this->assertSame(1, $decemberQuestions['most_used_questions']->first()['usage_count']);

        $custom = $service->getAdminStatistics($actor, 'learning-outcomes', 'custom', '', '2026-12-31', '2027-01-01');
        $this->assertSame(2, $custom['summary']['submitted_attempts']);
        $this->assertSame('2027-01-01', $custom['period']['end_date']);
    }

    public function test_presets_produce_exact_exclusive_end_boundaries(): void
    {
        $range = new ReflectionMethod(DashboardService::class, 'statisticsPeriodRange');
        $range->setAccessible(true);
        $service = new DashboardService(Mockery::mock(DashboardPolicy::class));

        foreach ([
            ['month', '2026-12', '2026-12-01', '2027-01-01'],
            ['quarter', '2026-Q4', '2026-10-01', '2027-01-01'],
            ['year', '2026', '2026-01-01', '2027-01-01'],
        ] as [$type, $value, $start, $end]) {
            [$actualStart, $actualEnd] = $range->invoke($service, $type, $value, null, null);
            $this->assertSame($start, $actualStart->toDateString());
            $this->assertSame($end, $actualEnd->toDateString());
        }
    }

    public function test_quarter_year_and_current_class_snapshot_use_the_expected_basis(): void
    {
        $policy = Mockery::mock(DashboardPolicy::class);
        $policy->shouldReceive('viewStatistics')->andReturn(true);
        $service = new DashboardService($policy);
        $actor = User::query()->findOrFail(1);

        $quarter = $service->getAdminStatistics($actor, 'exams', 'quarter', '2026-Q4');
        $year = $service->getAdminStatistics($actor, 'exams', 'year', '2026');
        $this->assertSame(1, $quarter['summary']['total_exams']);
        $this->assertSame(1, $year['summary']['total_exams']);
        $this->assertSame(1, $quarter['attempt_trend']->last()['attempt_count']);
        $this->assertSame(1, $year['attempt_trend']->last()['attempt_count']);

        $decemberClasses = $service->getAdminStatistics($actor, 'classes', 'month', '2026-12');
        $januaryClasses = $service->getAdminStatistics($actor, 'classes', 'month', '2027-01');
        $this->assertSame(1, $decemberClasses['class_stats']['active_classes']);
        $this->assertSame($decemberClasses['class_stats'], $januaryClasses['class_stats']);
        $this->assertSame(
            $decemberClasses['subject_enrollment']->toArray(),
            $januaryClasses['subject_enrollment']->toArray()
        );

        $longCustom = $service->getAdminStatistics($actor, 'exams', 'custom', '', '2026-11-01', '2027-01-31');
        $this->assertSame(['2026-11', '2026-12', '2027-01'], $longCustom['attempt_trend']->pluck('bucket')->all());
        $this->assertSame([0, 1, 1], $longCustom['attempt_trend']->pluck('attempt_count')->all());
    }

    public function test_invalid_custom_dates_are_rejected(): void
    {
        $range = new ReflectionMethod(DashboardService::class, 'statisticsPeriodRange');
        $range->setAccessible(true);
        $service = new DashboardService(Mockery::mock(DashboardPolicy::class));

        foreach ([
            ['2026-02-30', '2026-03-01'],
            ['2027-01-01', '2026-12-31'],
            ['2020-01-01', '2031-01-01'],
            ['2020-01-01', '2030-01-02'],
        ] as [$start, $end]) {
            try {
                $range->invoke($service, 'custom', '', $start, $end);
                $this->fail("Expected invalid range {$start} – {$end} to be rejected.");
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('end_date', $exception->errors());
            }
        }
    }

    public function test_exact_ten_year_custom_range_is_accepted(): void
    {
        $range = new ReflectionMethod(DashboardService::class, 'statisticsPeriodRange');
        $range->setAccessible(true);
        $service = new DashboardService(Mockery::mock(DashboardPolicy::class));

        [$start, $end] = $range->invoke($service, 'custom', '', '2020-01-01', '2030-01-01');
        $this->assertSame('2020-01-01', $start->toDateString());
        $this->assertSame('2030-01-02', $end->toDateString());
    }

    public function test_out_of_range_scores_are_counted_but_not_used_as_scores_out_of_ten(): void
    {
        DB::table('users')->insert(['id' => 3, 'role_id' => 2]);
        DB::table('course_group_students')->insert(['course_group_id' => 1, 'student_id' => 3]);
        DB::table('exam_attempts')->insert([
            'id' => 3,
            'exam_id' => 1,
            'student_id' => 3,
            'start_time' => '2026-12-31 23:59:58',
            'status' => 'SUBMITTED',
            'total_score' => 14,
        ]);

        $policy = Mockery::mock(DashboardPolicy::class);
        $policy->shouldReceive('viewStatistics')->andReturn(true);
        $service = new DashboardService($policy);
        $actor = User::query()->findOrFail(1);

        $results = $service->getAdminStatistics($actor, 'learning-outcomes', 'month', '2026-12');
        $activity = $service->getAdminStatistics($actor, 'exams', 'month', '2026-12');

        $this->assertSame(2, $results['summary']['submitted_attempts']);
        $this->assertSame(1, $results['summary']['out_of_range_scores']);
        $this->assertSame(6.0, $results['summary']['average_score']);
        $this->assertSame(1, $results['score_distribution']->last()['attempt_count']);
        $this->assertSame('out-of-range', $results['score_distribution']->last()['range']);
        $this->assertSame(6.0, $results['average_score_by_subject']->first()['average_score']);
        $this->assertSame(6.0, $results['assignment_stats']->first()['average_score']);
        $this->assertSame(2, $activity['attempt_trend']->last()['attempt_count']);
        $this->assertSame(6.0, $activity['attempt_trend']->last()['average_score']);
        $this->assertSame(6.0, $activity['top_exams']->first()['average_score']);
        $this->assertSame(1, $activity['summary']['out_of_range_scores']);
    }
}
