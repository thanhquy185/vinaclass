<?php

namespace Tests\Feature;

use App\Models\CourseGroup;
use App\Models\Role;
use App\Models\Subject;
use App\Models\User;
use App\Services\CourseGroupRosterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

class CourseGroupRosterImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_preview_does_not_write_and_confirm_creates_and_enrolls_valid_students(): void
    {
        $adminRole = Role::query()->firstOrCreate(['code' => 'ADMIN'], ['role_name' => 'admin']);
        $studentRole = Role::query()->firstOrCreate(['code' => 'STUDENT'], ['role_name' => 'student']);
        $actor = User::query()->create([
            'username' => 'roster-admin',
            'email' => 'admin@example.edu',
            'password' => 'Secret123!',
            'role_id' => $adminRole->id,
        ]);
        $existingStudent = User::query()->create([
            'username' => 'S002',
            'email' => 'existing@example.edu',
            'password' => 'Secret123!',
            'role_id' => $studentRole->id,
        ]);
        $subject = Subject::query()->create([
            'subject_code' => 'ROS101',
            'subject_name' => 'Roster test subject',
            'credit_count' => 3,
        ]);
        $group = CourseGroup::query()->create([
            'subject_id' => $subject->id,
            'group_name' => 'Roster test group',
            'join_code' => 'ROSTER01',
            'semester' => 1,
            'academic_year' => 2026,
            'teacher_id' => $actor->id,
        ]);
        $sheet = [
            [],
            [],
            ['STT', 'Mã sinh viên', 'Họ lót', 'Tên', 'Mã lớp', 'Tên lớp', 'ĐT liên lạc', 'Email'],
            [1, 'S001', 'Nguyễn Minh', 'Anh', '', '', '', 'new@example.edu'],
            [2, 'S099', 'Trần Gia', 'Bảo', '', '', '', 'existing@example.edu'],
            [3, 'S001', 'Nguyễn Minh', 'Anh', '', '', '', 'new@example.edu'],
            [4, 'S003', 'Lê Hoàng', 'Châu', '', '', '', 'invalid-email'],
            [5, 'S004', 'Lê Hoàng', 'Dũng', '', '', '', 'admin@example.edu'],
            [6, 'S005', 'Lê Hoàng', 'Em', '', '', '', 'new@example.edu'],
        ];
        Excel::shouldReceive('toArray')->times(3)->andReturn([$sheet]);
        $file = UploadedFile::fake()->create('roster.xlsx');
        $service = app(CourseGroupRosterService::class);

        $preview = $service->previewStudentsFromFile($group, $file, $actor);
        $this->assertSame(1, $preview['create_count']);
        $this->assertSame(0, $preview['enroll_count']);
        $this->assertSame(1, $preview['skipped']);
        $this->assertSame(4, $preview['errors']);
        $this->assertSame('error', $preview['rows'][1]['status']);
        $this->assertStringContainsString('S002', $preview['rows'][1]['reason']);
        $this->assertSame(4, $preview['rows'][0]['row']);
        $this->assertSame('Nguyễn Minh Anh', $preview['rows'][0]['full_name']);
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('course_group_students', 0);

        $result = $service->importStudentsFromFile($group, $file, $actor);
        $this->assertSame(1, $result['count']);
        $this->assertSame(['S001'], $result['created']);
        $this->assertSame(4, $result['errors']);
        $created = User::query()->where('username', 'S001')->firstOrFail();
        $this->assertSame('new@example.edu', $created->email);
        $this->assertNull($created->email_verified_at);
        $this->assertNotSame('Secret123!', $created->password);
        $this->assertTrue(Hash::info($created->password)['algoName'] !== 'unknown');
        $this->assertSame('Nguyễn Minh Anh', $created->profile->full_name);
        $this->assertDatabaseHas('course_group_students', [
            'course_group_id' => $group->id,
            'student_id' => $created->id,
        ]);
        $this->assertDatabaseMissing('course_group_students', [
            'course_group_id' => $group->id,
            'student_id' => $existingStudent->id,
        ]);

        $repeat = $service->importStudentsFromFile($group, $file, $actor);
        $this->assertSame(0, $repeat['count']);
        $this->assertDatabaseCount('users', 3);
        $this->assertDatabaseCount('course_group_students', 1);

        $matching = $service->importStudentsToGroup($group, [[
            'row' => 10,
            'username' => 'S002',
            'full_name' => 'Trần Gia Bảo',
            'email' => 'existing@example.edu',
        ]], $actor);
        $this->assertSame(1, $matching['count']);
        $this->assertDatabaseHas('course_group_students', [
            'course_group_id' => $group->id,
            'student_id' => $existingStudent->id,
        ]);
    }
}
