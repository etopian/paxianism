<?php

namespace Tests\Feature\Music;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserNameTest extends TestCase
{
    use RefreshDatabase;

    public function test_username_is_auto_generated_from_name_on_create(): void
    {
        $user = User::factory()->create(['name' => 'Ibrahim Al Sayed']);

        $this->assertSame('ibrahim-al-sayed', $user->username);
    }

    public function test_username_falls_back_to_user_when_name_slugifies_to_empty(): void
    {
        $user = User::factory()->create(['name' => '🦀']);

        // Str::slug on a crab emoji is empty -> we fall back to "user".
        $this->assertSame('user', $user->username);
    }

    public function test_username_uniqueness_appends_numeric_suffix_on_collision(): void
    {
        User::factory()->create(['name' => 'Alex Smith']);
        $second = User::factory()->create(['name' => 'Alex Smith']);
        $third = User::factory()->create(['name' => 'Alex Smith']);

        $this->assertSame('alex-smith', User::query()->where('name', 'Alex Smith')->orderBy('id')->first()->username);
        $this->assertSame('alex-smith-1', $second->username);
        $this->assertSame('alex-smith-2', $third->username);
    }

    public function test_explicit_username_is_preserved(): void
    {
        $user = User::factory()->create([
            'name' => 'Ibrahim Al Sayed',
            'username' => 'custom-handle',
        ]);

        $this->assertSame('custom-handle', $user->username);
    }

    public function test_username_is_unique_across_users(): void
    {
        User::factory()->create(['username' => 'taken']);

        $this->expectException(QueryException::class);

        User::factory()->create(['username' => 'taken']);
    }
}
