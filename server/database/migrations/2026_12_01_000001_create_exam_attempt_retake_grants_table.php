<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_attempt_retake_grants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('granted_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('consumed_attempt_id')
                ->nullable()
                ->unique()
                ->constrained('exam_attempts')
                ->nullOnDelete();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();

            $table->index(['exam_id', 'student_id', 'consumed_attempt_id'], 'exam_retake_grants_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_attempt_retake_grants');
    }
};
