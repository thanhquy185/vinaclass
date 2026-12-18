<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Subject;
use App\Models\CourseGroup;
use App\Models\User;
use App\Policies\NotificationPolicy;
use App\Policies\QuestionPolicy;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherPublishPermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_defaults_allow_publishing_questions_and_notifications(): void
    {
        config(['authorization.driver' => 'v2']);

        $teacherRole = Role::query()->where('code', 'TEACHER')->firstOrFail();
        $teacher = User::query()->create([
            'username' => 'teacher-publisher',
            'email' => 'teacher-publisher@example.edu',
            'password' => 'TeacherPass123',
            'role_id' => $teacherRole->id,
        ]);

        $this->assertTrue(app(QuestionPolicy::class)->publish($teacher));
        $this->assertTrue(app(NotificationPolicy::class)->publish($teacher));
    }

    public function test_notification_times_from_utc_are_saved_as_vietnam_local_time(): void
    {
        $adminRole = Role::query()->where('code', 'ADMIN')->firstOrFail();
        $admin = User::query()->create([
            'username' => 'notification-time-admin',
            'email' => 'notification-time-admin@example.edu',
            'password' => 'AdminPass123',
            'role_id' => $adminRole->id,
        ]);
        $subject = Subject::query()->create([
            'subject_code' => 'NTF101',
            'subject_name' => 'Notifications',
            'credit_count' => 3,
        ]);
        $group = CourseGroup::query()->create([
            'subject_id' => $subject->id,
            'group_name' => 'Notification group',
            'join_code' => 'NOTIFY-01',
            'semester' => 1,
            'academic_year' => 2026,
            'teacher_id' => $admin->id,
        ]);

        $service = app(NotificationService::class);
        $notification = $service->add([
            'title' => 'Schedule',
            'content' => 'Exam schedule',
            'sent_at' => '2026-03-01T01:00:00Z',
            'course_group_ids' => [$group->id],
        ], $admin)['notification'];
        $this->assertDatabaseHas('notifications', [
            'id' => $notification->id,
            'sent_at' => '2026-03-01 08:00:00',
        ]);

        $service->update(['sent_at' => '2026-03-01T02:00:00Z'], $notification, $admin);
        $this->assertDatabaseHas('notifications', [
            'id' => $notification->id,
            'sent_at' => '2026-03-01 09:00:00',
        ]);
    }
}
