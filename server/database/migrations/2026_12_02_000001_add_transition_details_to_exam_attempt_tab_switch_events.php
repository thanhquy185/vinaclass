<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exam_attempt_tab_switch_events', function (Blueprint $table) {
            // Keep existing rows recognizable; these were recorded by the old counter flow.
            $table->string('event_type', 32)->default('TAB_SWITCH')->after('event_id');
            $table->unsignedInteger('duration_seconds')->nullable()->after('event_type');
            $table->index(
                ['exam_attempt_id', 'event_type', 'id'],
                'exam_tab_switch_event_type_attempt_index'
            );
        });
    }

    public function down(): void
    {
        Schema::table('exam_attempt_tab_switch_events', function (Blueprint $table) {
            $table->dropIndex('exam_tab_switch_event_type_attempt_index');
            $table->dropColumn(['event_type', 'duration_seconds']);
        });
    }
};
