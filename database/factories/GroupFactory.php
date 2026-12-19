<?php

namespace Database\Factories;

use App\Models\Group;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Group>
 */
class GroupFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => $this->faker->unique()->words(2, true),
            'description' => $this->faker->sentence(),
            'color' => $this->faker->hexColor(),
            'is_public' => true,
        ];
    }

    public function withCalendar(string $url = 'https://cloud.example.org/remote.php/dav/calendars/user/test/'): static
    {
        return $this->state(fn () => [
            'caldav_url' => $url,
            'caldav_username' => 'user',
            'caldav_password' => 'secret',
        ]);
    }
}
