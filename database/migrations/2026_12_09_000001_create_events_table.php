<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the `events` table: the gigs, shows and releases an
     * artist announces.
     *
     * An event belongs to a User (the artist) and describes one
     * date:
     *
     *  - `title` -- the name of the show ("Midnight Drive Tour").
     *  - `venue` / `city` / `country` -- where it happens. They
     *    are separate columns so a list can be filtered or sorted
     *    by place later; all of them are optional, because a
     *    "release party" has no venue.
     *  - `starts_at` -- when it starts (the only required field
     *    besides the title).
     *  - `ends_at` -- when it ends. Optional: most shows have no
     *    fixed end time.
     *  - `description` -- the free text (the lineup, the door
     *    time, the support acts).
     *  - `ticket_url` -- where the tickets are sold. Optional:
     *    a free gig has none.
     *  - `is_public` -- a private event is a reminder for the
     *    artist, not an announcement.
     *
     * The listing query is "this user's events, soonest first",
     * which the `(user_id, starts_at)` index covers.
     */
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('venue')->nullable();
            $table->string('city')->nullable();
            $table->string('country')->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable();
            $table->text('description')->nullable();
            $table->string('ticket_url')->nullable();
            $table->boolean('is_public')->default(true);
            $table->timestamps();

            // "This user's events, soonest first" -- the profile's
            // Events tab and the upcoming/past split.
            $table->index(['user_id', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('events');
    }
};
