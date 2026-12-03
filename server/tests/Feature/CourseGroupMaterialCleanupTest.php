<?php

namespace Tests\Feature;

use App\Models\CourseGroup;
use App\Models\CourseGroupMaterial;
use App\Models\Role;
use App\Models\Subject;
use App\Models\User;
use App\Policies\CourseGroupMaterialPolicy;
use App\Services\CourseGroupMaterialFileService;
use App\Services\CourseGroupMaterialService;
use App\Services\UserProfileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class CourseGroupMaterialCleanupTest extends TestCase
{
    use RefreshDatabase;

    public function test_replacement_succeeds_when_old_file_cleanup_fails(): void
    {
        [$material, $actor] = $this->createMaterial();
        $file = UploadedFile::fake()->create('replacement.pdf', 10, 'application/pdf');
        $files = Mockery::mock(CourseGroupMaterialFileService::class);
        $files->shouldReceive('storeOnCloudinary')->once()->andReturn('course-materials/new.pdf');
        $files->shouldReceive('delete')->once()->with('cloudinary', 'course-materials/old.pdf')
            ->andThrow(new RuntimeException('Cloudinary unavailable'));

        $updated = $this->service($files, 'update')->update($material, ['file' => $file], $actor);

        $this->assertSame('course-materials/new.pdf', $updated->storage_path);
        $this->assertDatabaseHas('course_group_materials', [
            'id' => $material->id,
            'storage_path' => 'course-materials/new.pdf',
            'is_deleted' => false,
        ]);
    }

    public function test_delete_succeeds_when_file_cleanup_fails(): void
    {
        [$material, $actor] = $this->createMaterial();
        $files = Mockery::mock(CourseGroupMaterialFileService::class);
        $files->shouldReceive('delete')->once()->with('cloudinary', 'course-materials/old.pdf')
            ->andThrow(new RuntimeException('Cloudinary unavailable'));

        $this->service($files, 'delete')->delete($material, $actor);

        $this->assertDatabaseHas('course_group_materials', [
            'id' => $material->id,
            'is_deleted' => true,
        ]);
    }

    private function service(CourseGroupMaterialFileService $files, string $action): CourseGroupMaterialService
    {
        $policy = Mockery::mock(CourseGroupMaterialPolicy::class);
        $policy->shouldReceive($action)->once()->andReturn(true);
        $profiles = Mockery::mock(UserProfileService::class);
        if ($action === 'update') {
            $profiles->shouldReceive('loadPersonalProfiles')->once();
        }

        return new CourseGroupMaterialService($policy, $profiles, $files);
    }

    private function createMaterial(): array
    {
        $role = Role::query()->firstOrCreate(['code' => 'ADMIN'], ['role_name' => 'admin']);
        $actor = User::query()->create([
            'username' => 'material-admin',
            'email' => 'material-admin@example.edu',
            'password' => 'AdminPass123',
            'role_id' => $role->id,
        ]);
        $subject = Subject::query()->create([
            'subject_code' => 'MAT101',
            'subject_name' => 'Material subject',
            'credit_count' => 3,
        ]);
        $group = CourseGroup::query()->create([
            'subject_id' => $subject->id,
            'group_name' => 'Material group',
            'join_code' => 'MATERIAL-01',
            'semester' => 1,
            'academic_year' => 2026,
            'teacher_id' => $actor->id,
        ]);
        $material = CourseGroupMaterial::query()->create([
            'course_group_id' => $group->id,
            'creator_id' => $actor->id,
            'title' => 'Old material',
            'storage_disk' => 'cloudinary',
            'storage_path' => 'course-materials/old.pdf',
            'original_file_name' => 'old.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 100,
        ]);

        return [$material, $actor];
    }
}
