<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_attempt_tab_switch_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_attempt_id')
                ->constrained('exam_attempts')
                ->cascadeOnDelete();
            $table->uuid('event_id');
            $table->timestamps();
            $table->unique(
                ['exam_attempt_id', 'event_id'],
                'exam_tab_switch_event_attempt_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_attempt_tab_switch_events');
    }
};
