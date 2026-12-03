<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ExamAttemptTabSwitchEvent extends Model
{
    use HasFactory;

    protected $table = 'exam_attempt_tab_switch_events';

    protected $fillable = [
        'exam_attempt_id',
        'event_id',
        'event_type',
        'duration_seconds',
    ];

    protected $hidden = [
        'exam_attempt_id',
        'event_id',
        'updated_at',
    ];

    protected $casts = [
        'duration_seconds' => 'integer',
    ];

    public function examAttempt()
    {
        return $this->belongsTo(ExamAttempt::class, 'exam_attempt_id');
    }

}
