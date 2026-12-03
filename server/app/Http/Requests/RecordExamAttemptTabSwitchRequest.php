<?php

namespace App\Http\Requests;

use App\Models\ExamAttempt;
use App\Models\User;
use App\Policies\ExamAttemptPolicy;
use Illuminate\Foundation\Http\FormRequest;

class RecordExamAttemptTabSwitchRequest extends FormRequest
{
    public function authorize(ExamAttemptPolicy $policy): bool
    {
        $actor = $this->user();
        $examAttempt = $this->route('examAttempt');

        return $actor instanceof User
            && $examAttempt instanceof ExamAttempt
            && $policy->updateOwnLog($actor, $examAttempt);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'event_id' => ['required', 'uuid'],
            'event_type' => ['required', 'in:TAB_BLUR,FOCUS,FULLSCREEN_EXIT'],
        ];
    }
}
