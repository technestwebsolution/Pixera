<?php

namespace App\Modules\Bookings\Services;

use Illuminate\Validation\Rule;

final class BookingRules
{
    public static function shoot(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'], 'event_type' => ['nullable', 'string', 'max:150'],
            'starts_at' => ['required', 'date'], 'ends_at' => ['required', 'date', 'after:starts_at'],
            'timezone' => ['required', 'timezone:all'], 'venue' => ['nullable', 'string', 'max:250'],
            'address' => ['nullable', 'string', 'max:2000'], 'instructions' => ['nullable', 'string', 'max:5000'],
            'requirements' => ['sometimes', 'array', 'max:30'], 'requirements.*' => ['array:role,quantity,instructions'],
            'requirements.*.role' => ['required', 'string', 'max:150'], 'requirements.*.quantity' => ['required', 'integer', 'between:1,100'],
            'requirements.*.instructions' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public static function deliverable(): array
    {
        return ['title' => ['required', 'string', 'max:200'], 'type' => ['nullable', 'string', 'max:150'],
            'event_id' => ['nullable', 'uuid'], 'responsible_id' => ['nullable', 'uuid'], 'due_date' => ['nullable', 'date_format:Y-m-d'],
            'description' => ['nullable', 'string', 'max:5000'], 'notes' => ['nullable', 'string', 'max:5000'],
            'status' => ['sometimes', Rule::in(['pending', 'in_progress', 'in_review', 'completed', 'delivered', 'cancelled'])]];
    }
}
