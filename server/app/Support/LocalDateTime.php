<?php

namespace App\Support;

use Carbon\Carbon;

class LocalDateTime
{
    public static function normalizeFields(array $data, array $fields): array
    {
        foreach ($fields as $field) {
            if (!isset($data[$field])) {
                continue;
            }

            $data[$field] = Carbon::parse($data[$field], config('app.timezone'))
                ->setTimezone(config('app.timezone'))
                ->format('Y-m-d H:i:s');
        }

        return $data;
    }
}
