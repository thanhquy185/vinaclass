<?php

namespace Tests\Unit;

use App\Support\LocalDateTime;
use Tests\TestCase;

class LocalDateTimeTest extends TestCase
{
    public function test_normalizes_offset_timestamps_and_preserves_local_dates_and_nulls(): void
    {
        $this->assertSame([
            'start_time' => '2026-03-01 08:00:00',
            'end_time' => '2026-03-01 09:00:00',
            'sent_at' => null,
            'name' => 'Exam',
        ], LocalDateTime::normalizeFields([
            'start_time' => '2026-03-01T01:00:00Z',
            'end_time' => '2026-03-01 09:00:00',
            'sent_at' => null,
            'name' => 'Exam',
        ], ['start_time', 'end_time', 'sent_at']));
    }
}
