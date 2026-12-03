<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\CourseGroup;
use App\Models\CourseGroupStudent;
use App\Models\User;
use App\Policies\CourseGroupPolicy;
use Illuminate\Http\UploadedFile;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

class CourseGroupRosterService
{
    public function __construct(
        private CourseGroupPolicy $courseGroupPolicy,
        private UserProfileService $userProfileService,
        private CourseGroupMembershipService $membershipService,
        private StudentRegistrationService $studentRegistrationService
    ) {
    }

    public function importStudentsFromFile(
        CourseGroup $courseGroup,
        UploadedFile $file,
        User $actor
    ): array {
        return $this->importStudentsToGroup($courseGroup, $this->readRows($file), $actor);
    }

    public function previewStudentsFromFile(CourseGroup $courseGroup, UploadedFile $file, User $actor): array
    {
        $this->assertCanManage($courseGroup, $actor, 'update');
        return $this->summarizePlan($this->planRows($courseGroup, $this->readRows($file)));
    }

    public function importStudentsToGroup(CourseGroup $courseGroup, array $rows, User $actor): array
    {
        return DB::transaction(function () use ($courseGroup, $rows, $actor): array {
            $actor = User::query()->with('role')->lockForUpdate()->findOrFail($actor->id);
            $courseGroup = CourseGroup::query()->lockForUpdate()->findOrFail($courseGroup->id);
            $this->assertCanManage($courseGroup, $actor, 'update');
            $plan = $this->planRows($courseGroup, $rows);
            $addedUsers = [];
            $created = [];

            foreach ($plan as $item) {
                if (!in_array($item['status'], ['create', 'enroll'], true)) {
                    continue;
                }

                $user = $item['status'] === 'create'
                    ? $this->studentRegistrationService->createTemporaryFromRoster(
                        $item['username'], $item['email'], $item['full_name']
                    )
                    : User::query()->findOrFail($item['user_id']);
                $this->membershipService->addStudentToGroup($user->username, $courseGroup, $actor);
                $addedUsers[] = $user;
                if ($item['status'] === 'create') {
                    $created[] = $user->username;
                }
            }

            $this->loadPersonalProfiles($addedUsers);
            $added = collect($addedUsers)->map(fn (User $user) => [
                'id' => $user->id,
                'username' => $user->username,
                'full_name' => $this->userProfileService->personalValue($user, 'full_name'),
            ])->all();
            $summary = $this->summarizePlan($plan);

            return [
                'added' => $added,
                'created' => $created,
                'rows' => $summary['rows'],
                'missing' => [],
                'skipped' => $summary['skipped'],
                'errors' => $summary['errors'],
                'count' => count($added),
            ];
        });
    }

    private function readRows(UploadedFile $file): array
    {
        $sheets = Excel::toArray(null, $file);
        $sheet = $sheets[0] ?? [];
        $headerIndex = null;
        $columns = [];
        foreach (array_slice($sheet, 0, 20, true) as $index => $row) {
            foreach ($row as $column => $value) {
                $label = mb_strtolower(trim((string) $value));
                if (in_array($label, ['mã sinh viên', 'mssv', 'student id', 'username', 'tên đăng nhập'], true)) {
                    $headerIndex = $index;
                    break 2;
                }
            }
        }
        if ($headerIndex === null) {
            throw ValidationException::withMessages(['file' => ['Không tìm thấy cột Mã sinh viên/MSSV trong tệp.']]);
        }
        foreach ($sheet[$headerIndex] as $column => $value) {
            $label = mb_strtolower(trim((string) $value));
            if (in_array($label, ['mã sinh viên', 'mssv', 'student id', 'username', 'tên đăng nhập'], true)) {
                $columns['username'] = $column;
            }
            if (in_array($label, ['họ và tên', 'họ tên', 'full name'], true)) {
                $columns['full_name'] = $column;
            }
            if (in_array($label, ['họ lót', 'họ đệm', 'family name', 'last name'], true)) {
                $columns['family_name'] = $column;
            }
            if (in_array($label, ['tên', 'first name', 'given name'], true)) {
                $columns['given_name'] = $column;
            }
            if ($label === 'email') {
                $columns['email'] = $column;
            }
        }
        if (!isset($columns['email']) || (!isset($columns['full_name']) && !isset($columns['given_name']))) {
            throw ValidationException::withMessages(['file' => ['Tệp cần có cột Họ và tên (hoặc Họ lót, Tên) và Email.']]);
        }

        $parsed = [];
        foreach (array_slice($sheet, $headerIndex + 1, null, true) as $index => $row) {
            if (count(array_filter($row, fn ($value) => trim((string) $value) !== '')) === 0) {
                continue;
            }
            $fullName = isset($columns['full_name'])
                ? trim((string) ($row[$columns['full_name']] ?? ''))
                : trim(implode(' ', array_filter([
                    trim((string) ($row[$columns['family_name'] ?? -1] ?? '')),
                    trim((string) ($row[$columns['given_name']] ?? '')),
                ])));
            $parsed[] = [
                'row' => $index + 1,
                'username' => trim((string) ($row[$columns['username']] ?? '')),
                'full_name' => $fullName,
                'email' => mb_strtolower(trim((string) ($row[$columns['email']] ?? ''))),
            ];
        }
        if ($parsed === []) {
            throw ValidationException::withMessages(['file' => ['Tệp không có dòng sinh viên nào.']]);
        }
        return $parsed;
    }

    private function planRows(CourseGroup $courseGroup, array $rows): array
    {
        $seenCodes = [];
        $seenEmails = [];
        $plan = [];
        foreach ($rows as $item) {
            $code = $item['username'];
            $email = $item['email'];
            $reason = null;
            $status = 'error';
            $user = null;
            if ($code === '') {
                $reason = 'Thiếu mã sinh viên.';
            } elseif (isset($seenCodes[$code])) {
                $status = 'skip';
                $reason = 'Trùng dòng trong tệp.';
            } elseif ($email !== '' && isset($seenEmails[$email])) {
                $reason = 'Email trùng trong tệp với mã sinh viên khác.';
            } elseif (mb_strlen($code) > 255 || mb_strlen($email) > 255 || mb_strlen($item['full_name']) > 255) {
                $reason = 'Mã sinh viên, họ tên hoặc email quá dài.';
            } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $reason = 'Email không hợp lệ.';
            } else {
                $byCode = User::query()->with('role')->where('username', $code)->first();
                $byEmail = $email !== '' ? User::query()->with('role')->where('email', $email)->first() : null;
                if ($byEmail && $byEmail->username !== $code) {
                    $reason = 'Email đã thuộc tài khoản có mã sinh viên khác (' . $byEmail->username . ').';
                } else {
                    $user = $byCode ?? $byEmail;
                    if ($user && (!$user->hasRoleCode('STUDENT') || $user->is_locked || $user->is_deleted)) {
                        $reason = 'Tài khoản không phải sinh viên đang hoạt động.';
                    } elseif ($user) {
                        $alreadyJoined = CourseGroupStudent::query()
                            ->where('student_id', $user->id)
                            ->where('course_group_id', $courseGroup->id)->exists();
                        $status = $alreadyJoined ? 'skip' : 'enroll';
                        $reason = $alreadyJoined ? 'Đã có trong lớp.' : null;
                    } elseif ($email === '' || $item['full_name'] === '') {
                        $reason = 'Tài khoản mới cần Họ và tên và Email.';
                    } else {
                        $status = 'create';
                    }
                }
            }
            if ($code !== '') {
                $seenCodes[$code] = true;
            }
            if ($email !== '') {
                $seenEmails[$email] = true;
            }
            $plan[] = array_merge($item, ['status' => $status, 'reason' => $reason, 'user_id' => $user?->id]);
        }
        return $plan;
    }

    private function summarizePlan(array $plan): array
    {
        return [
            'rows' => array_map(fn ($item) => array_diff_key($item, ['user_id' => true]), $plan),
            'create_count' => count(array_filter($plan, fn ($item) => $item['status'] === 'create')),
            'enroll_count' => count(array_filter($plan, fn ($item) => $item['status'] === 'enroll')),
            'skipped' => count(array_filter($plan, fn ($item) => $item['status'] === 'skip')),
            'errors' => count(array_filter($plan, fn ($item) => $item['status'] === 'error')),
        ];
    }

    private function assertCanManage(
        CourseGroup $courseGroup,
        User $actor,
        string $action
    ): void {
        if (!$this->courseGroupPolicy->manage($actor, $courseGroup, $action)) {
            throw new BusinessException('Không có quyền quản lý nhóm học phần này', 403);
        }
    }

    private function loadPersonalProfiles(iterable $users): void
    {
        $users = collect($users)
            ->filter(fn ($user) => $user instanceof User)
            ->unique('id')
            ->values();

        if ($users->isEmpty()) {
            return;
        }

        $this->userProfileService->loadPersonalProfiles(
            new EloquentCollection($users->all())
        );
    }
}
