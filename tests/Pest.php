<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature', 'Unit');

/**
 * Meldet einen Admin-Benutzer an.
 */
function actingAsAdmin(): User
{
    $user = User::factory()->create();
    test()->actingAs($user);

    return $user;
}
