<?php

namespace Tests\Unit;

use App\Services\DashboardService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Tests\TestCase;

class DashboardAssignmentStatisticsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('role_id')->nullable();
            $table->boolean('is_deleted')->default(false);
            $table->boolean('is_locked')->default(false);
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
            $table->string('exam_name');
            $table->dateTime('start_time');
            $table->dateTime('end_time');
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
    }

    public function test_progress_counts_students_once_and_uses_latest_submitted_score(): void
    {
        DB::table('users')->insert([
            ['id' => 1, 'role_id' => 1, 'is_deleted' => false, 'is_locked' => false],
            ['id' => 2, 'role_id' => 1, 'is_deleted' => false, 'is_locked' => false],
            ['id' => 3, 'role_id' => 1, 'is_deleted' => false, 'is_locked' => false],
            ['id' => 4, 'role_id' => 1, 'is_deleted' => false, 'is_locked' => true],
        ]);
        DB::table('course_groups')->insert([
            'id' => 1,
            'group_name' => 'Lớp A',
            'subject_id' => 1,
        ]);
        DB::table('course_group_students')->insert([
            ['course_group_id' => 1, 'student_id' => 1],
            ['course_group_id' => 1, 'student_id' => 2],
            ['course_group_id' => 1, 'student_id' => 3],
            ['course_group_id' => 1, 'student_id' => 4],
        ]);
        DB::table('exams')->insert([
            'id' => 1,
            'exam_name' => 'Bài thi A',
            'start_time' => '2026-12-04 09:00:00',
            'end_time' => '2026-12-04 11:00:00',
        ]);
        DB::table('exam_assignments')->insert([
            'exam_id' => 1,
            'course_group_id' => 1,
            'start_time' => '2026-12-04 09:15:00',
            'end_time' => '2026-12-04 11:00:00',
        ]);
        DB::table('exam_attempts')->insert([
            ['id' => 1, 'exam_id' => 1, 'student_id' => 1, 'start_time' => '2026-12-04 09:00:00', 'status' => 'SUBMITTED', 'total_score' => 6, 'deadline_at' => null],
            ['id' => 2, 'exam_id' => 1, 'student_id' => 1, 'start_time' => '2026-12-04 09:30:00', 'status' => 'SUBMITTED', 'total_score' => 8, 'deadline_at' => null],
            ['id' => 3, 'exam_id' => 1, 'student_id' => 2, 'start_time' => '2026-12-04 09:45:00', 'status' => 'IN_PROGRESS', 'total_score' => null, 'deadline_at' => '2026-12-04 10:30:00'],
            ['id' => 4, 'exam_id' => 1, 'student_id' => 4, 'start_time' => '2026-12-04 09:15:00', 'status' => 'SUBMITTED', 'total_score' => 10, 'deadline_at' => null],
            ['id' => 5, 'exam_id' => 1, 'student_id' => 3, 'start_time' => '2026-12-04 09:15:00', 'status' => 'CANCELLED', 'total_score' => null, 'deadline_at' => null],
            ['id' => 6, 'exam_id' => 1, 'student_id' => 3, 'start_time' => '2026-12-04 08:59:59', 'status' => 'SUBMITTED', 'total_score' => 10, 'deadline_at' => null],
            ['id' => 7, 'exam_id' => 1, 'student_id' => 3, 'start_time' => '2026-12-04 09:10:00', 'status' => 'SUBMITTED', 'total_score' => 10, 'deadline_at' => null],
            ['id' => 8, 'exam_id' => 1, 'student_id' => 3, 'start_time' => '2026-12-04 11:00:00', 'status' => 'SUBMITTED', 'total_score' => 10, 'deadline_at' => null],
        ]);

        $method = new ReflectionMethod(DashboardService::class, 'assignmentStatistics');
        $method->setAccessible(true);
        $rows = $method->invoke(
            app(DashboardService::class),
            Carbon::parse('2026-12-01'),
            Carbon::parse('2027-01-01'),
            collect([1]),
            false,
            Carbon::parse('2026-12-04 10:00:00')
        );

        $this->assertCount(1, $rows);
        $this->assertSame('open', $rows[0]['phase']);
        $this->assertSame(3, $rows[0]['eligible_students']);
        $this->assertSame(2, $rows[0]['started_students']);
        $this->assertSame(1, $rows[0]['submitted_students']);
        $this->assertSame(1, $rows[0]['in_progress_students']);
        $this->assertSame(1, $rows[0]['not_started_students']);
        $this->assertSame(8.0, $rows[0]['average_score']);

        $closedRows = $method->invoke(
            app(DashboardService::class),
            Carbon::parse('2026-12-01'),
            Carbon::parse('2027-01-01'),
            collect([1]),
            false,
            Carbon::parse('2026-12-04 12:00:00')
        );
        $this->assertSame('closed', $closedRows[0]['phase']);
        $this->assertSame(0, $closedRows[0]['in_progress_students']);
    }
}
