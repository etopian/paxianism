<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CommunityRole;
use App\Models\Community;
use App\Models\CommunityMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Community>
 */
class CommunityFactory extends Factory
{
    protected $model = Community::class;

    /**
     * The default state. The owner's
     * CommunityMember row with role=Owner is
     * created in `configure()` -- the after-
     * creating hook runs every time a factory
     * is invoked, so any test that builds a
     * community has the owner in subscribers.
     */
    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);
        $nameString = is_array($name) ? implode(' ', $name) : $name;

        return [
            'slug' => Str::slug($nameString).'-'.fake()->unique()->numberBetween(1000, 999999),
            'name' => ucwords($nameString),
            'description' => fake()->sentence(),
            'owner_id' => User::factory(),
            'is_private' => false,
            'settings' => Community::defaultSettings(),
            'subscribers_count' => 0,
            'avatar_path' => null,
            'banner_path' => null,
        ];
    }

    /**
     * Wire up the after-creating hook so the
     * owner's CommunityMember row is created
     * in lockstep with the community. Without
     * this, the owner is in the `owner_id`
     * column but has no row in the pivot, and
     * `Community::userRole($owner)` returns
     * null.
     */
    public function configure(): self
    {
        return $this->afterCreating(function (Community $community): void {
            CommunityMember::create([
                'community_id' => $community->id,
                'user_id' => $community->owner_id,
                'role' => CommunityRole::Owner->value,
                'joined_at' => now(),
            ]);
        });
    }

    public function private(): self
    {
        return $this->state(fn () => ['is_private' => true]);
    }

    /**
     * @param  array<string, bool|int>  $overrides
     */
    public function withSettings(array $overrides): self
    {
        return $this->state(fn () => [
            'settings' => array_merge(Community::defaultSettings(), $overrides),
        ]);
    }
}
