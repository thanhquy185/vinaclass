<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class GrantExamRetakeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();

        return $actor instanceof User
            && !$actor->is_locked
            && !$actor->is_deleted
            && $actor->hasRoleCode('ADMIN', 'TEACHER');
    }

    public function rules(): array
    {
        return [
            'course_group_id' => ['required', 'integer', 'exists:course_groups,id'],
            'exam_id' => ['required', 'integer', 'exists:exams,id'],
            'student_id' => ['required', 'integer', 'exists:users,id'],
        ];
    }
}
