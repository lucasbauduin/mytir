<?php

namespace Database\Factories;

use App\Enums\AttendanceStatus;
use App\Enums\RegistrationStatus;
use App\Models\Registration;
use App\Models\Series;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Registration> */
class RegistrationFactory extends Factory
{
    protected $model = Registration::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'series_id' => Series::factory(),
            'status' => RegistrationStatus::Confirmed,
            'attendance_status' => AttendanceStatus::NotRecorded,
            'created_by' => fn (array $attributes) => $attributes['user_id'],
        ];
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => RegistrationStatus::Cancelled,
            'cancelled_by' => $attributes['created_by'],
            'cancelled_at' => now(),
            'cancellation_reason' => 'USER_REQUEST',
        ]);
    }
}
