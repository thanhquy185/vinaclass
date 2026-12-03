<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ExamAttemptRetakeGrant extends Model
{
    use HasFactory;

    protected $fillable = [
        'exam_id',
        'student_id',
        'granted_by',
        'consumed_attempt_id',
        'consumed_at',
    ];

    protected $casts = [
        'consumed_at' => 'datetime',
    ];
}
