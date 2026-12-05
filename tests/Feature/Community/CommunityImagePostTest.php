<?php

declare(strict_types=1);

namespace Tests\Feature\Community;

use App\Enums\CommunityPostKind;
use App\Enums\CommunityRole;
use App\Livewire\Communities\Actions\DeletePost;
use App\Livewire\Communities\Submit;
use App\Livewire\Communities\Submit as CommunitySubmit;
use App\Models\Community;
use App\Models\CommunityMember;
use App\Models\CommunityPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\PersonaTest;
use Tests\TestCase;

/**
 * Tests for image-kind community posts. Pins the
 * end-to-end contract for the image upload flow:
 *
 *   1. A JPEG / PNG image can be uploaded via the
 *      Submit form. The file lands on the public
 *      disk at `community-post-images/{post_id}.{ext}`.
 *   2. Non-image uploads (e.g. an .mp3) are rejected
 *      by the per-kind validation in the Submit
 *      component. The row is NOT created (the form
 *      exits before the create).
 *   3. The "image required" check pins that an
 *      image-kind post with a missing file is
 *      rejected (so we never end up with an image
 *      post that has no image).
 *   4. The image is rendered on the post show page
 *      (with the `data-test="community-post-show-image"`
 *      marker so the test can assert without
 *      scraping the page for an `<img>` tag).
 *   5. The image is rendered as a thumbnail in the
 *      feed card.
 *   6. The image file is deleted from the public
 *      disk when the post is deleted (both author
 *      hard-delete and mod soft-remove paths).
 *   7. The image URL has a `?v=` cache-buster that
 *      uses the row's `updated_at`.
 */
class CommunityImagePostTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_an_image_post_with_a_jpeg_upload(): void
    {
        Storage::fake('public');

        $community = Community::factory()->create();
        $user = User::factory()->create();
        $this->actingAs($user);

        $file = UploadedFile::fake()->image('photo.jpg', 800, 600);

        Livewire::test(CommunitySubmit::class, ['community' => $community])
            ->set('kind', 'image')
            ->set('title', 'Sunset from the balcony')
            ->set('image', $file)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $post = CommunityPost::query()->firstOrFail();
        $this->assertSame(CommunityPostKind::Image, $post->kind);
        $this->assertSame('Sunset from the balcony', $post->title);
        $this->assertNotNull($post->image_path);
        $this->assertStringStartsWith('community-post-images/', $post->image_path);
        $this->assertTrue(
            Storage::disk('public')->exists($post->image_path),
            'The uploaded image must be on the public disk after save.',
        );
    }

    public function test_creates_an_image_post_with_a_png_upload(): void
    {
        Storage::fake('public');

        $community = Community::factory()->create();
        $user = User::factory()->create();
        $this->actingAs($user);

        // UploadedFile::fake()->image() defaults to
        // JPEG. We force PNG so the path's `.png`
        // extension is exercised.
        $file = UploadedFile::fake()->image('photo.png', 400, 300)->mimeType('image/png');

        Livewire::test(CommunitySubmit::class, ['community' => $community])
            ->set('kind', 'image')
            ->set('image', $file)
            ->call('save')
            ->assertHasNoErrors();

        $post = CommunityPost::query()->firstOrFail();
        $this->assertStringEndsWith('.png', (string) $post->image_path);
        $this->assertTrue(Storage::disk('public')->exists($post->image_path));
    }

    public function test_image_post_works_without_a_caption(): void
    {
        // The caption is OPTIONAL for image posts --
        // the user can post a photo with no text.
        Storage::fake('public');

        $community = Community::factory()->create();
        $user = User::factory()->create();
        $this->actingAs($user);

        $file = UploadedFile::fake()->image('cat.jpg');

        Livewire::test(CommunitySubmit::class, ['community' => $community])
            ->set('kind', 'image')
            ->set('image', $file)
            ->set('body', '') // no caption
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('community_posts', [
            'community_id' => $community->id,
            'kind' => 'image',
            'body' => null,
        ]);
    }

    public function test_image_post_requires_an_image(): void
    {
        // An image-kind post with a missing
        // file is rejected by the per-kind
        // validation in Submit. No row is
        // created.
        $community = Community::factory()->create();
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(CommunitySubmit::class, ['community' => $community])
            ->set('kind', 'image')
            ->set('title', 'Image-less image post')
            ->set('body', 'No image attached')
            ->call('save')
            ->assertHasErrors(['image']);

        $this->assertDatabaseCount('community_posts', 0);
    }

    public function test_non_image_upload_is_rejected(): void
    {
        // The `image` validation rule whitelists
        // jpeg/png. An .mp3 (or any other file
        // type) is rejected before the row is
        // created.
        Storage::fake('public');

        $community = Community::factory()->create();
        $user = User::factory()->create();
        $this->actingAs($user);

        $file = UploadedFile::fake()->create('song.mp3', 100, 'audio/mpeg');

        Livewire::test(CommunitySubmit::class, ['community' => $community])
            ->set('kind', 'image')
            ->set('image', $file)
            ->call('save')
            ->assertHasErrors(['image']);

        $this->assertDatabaseCount('community_posts', 0);
    }

    public function test_oversized_image_upload_is_rejected(): void
    {
        // 10 MB cap. An 11 MB file is rejected
        // by the `max:10240` rule.
        Storage::fake('public');

        $community = Community::factory()->create();
        $user = User::factory()->create();
        $this->actingAs($user);

        // 11 MB = 11 * 1024 KB
        $file = UploadedFile::fake()->create('huge.jpg', 11 * 1024, 'image/jpeg');

        Livewire::test(CommunitySubmit::class, ['community' => $community])
            ->set('kind', 'image')
            ->set('image', $file)
            ->call('save')
            ->assertHasErrors(['image']);

        $this->assertDatabaseCount('community_posts', 0);
    }

    public function test_post_show_page_renders_the_image(): void
    {
        // The image is rendered on the post show
        // page as a <figure> with a <figcaption>
        // (when a caption is present). The test
        // uses the data-test marker
        // `community-post-show-image` so we
        // can assert against the <img> tag
        // without scraping.
        Storage::fake('public');

        $community = Community::factory()->create();
        $user = User::factory()->create();
        $post = CommunityPost::factory()
            ->for($community)
            ->for(PersonaTest::personaOf($user))
            ->withImage('community-post-images/99.jpg')
            ->create([
                'body' => 'A photo of the lake.',
            ]);

        // Plant the file on the fake disk so
        // the on-disk check (if any) would
        // pass. We don't strictly need this
        // for the show-page render check
        // because we only assert against
        // the rendered HTML, not the file
        // content.
        Storage::disk('public')->put('community-post-images/99.jpg', 'fake-jpeg-bytes');

        $html = $this->get(route('community_posts.show', [
            'community' => $community->slug,
            'post' => $post->id,
        ]))->getContent();

        $this->assertStringContainsString('data-test="community-post-show-image"', $html);
        $this->assertStringContainsString('community-post-images/99.jpg', $html);
        $this->assertStringContainsString('A photo of the lake.', $html);
    }

    public function test_post_show_page_handles_missing_image_file_gracefully(): void
    {
        // A post with an `image_path` set but
        // the file missing on disk (e.g. after
        // a manual disk cleanup) should still
        // render the page without crashing.
        // The browser will show a broken-image
        // icon for the `<img>` tag, but the
        // server-side render is fine -- the
        // page is 200 OK with the rest of the
        // post intact (title, caption, vote
        // buttons, etc.).
        Storage::fake('public');

        $community = Community::factory()->create();
        $user = User::factory()->create();
        $post = CommunityPost::factory()
            ->for($community)
            ->for(PersonaTest::personaOf($user))
            ->withImage('community-post-images/does-not-exist.jpg')
            ->create();

        $response = $this->get(route('community_posts.show', [
            'community' => $community->slug,
            'post' => $post->id,
        ]));

        $response->assertOk();
        // The `<img>` IS still rendered (the
        // view doesn't check `Storage::exists`
        // because the file's presence is not
        // the show view's job -- a missing
        // image is a data layer concern, not
        // a render concern). The `<img>` will
        // produce a broken-image icon in the
        // browser, but the rest of the page
        // (caption, vote controls, comments)
        // is rendered normally.
        $html = (string) $response->getContent();
        $this->assertStringContainsString('community-post-images/does-not-exist.jpg', $html);
    }

    public function test_feed_card_renders_image_thumbnail(): void
    {
        Storage::fake('public');

        $community = Community::factory()->create();
        $user = User::factory()->create();
        $post = CommunityPost::factory()
            ->for($community)
            ->for(PersonaTest::personaOf($user))
            ->withImage('community-post-images/42.jpg')
            ->create();

        Storage::disk('public')->put('community-post-images/42.jpg', 'fake-jpeg-bytes');

        $html = $this->get(route('communities.show', ['community' => $community->slug]))
            ->getContent();

        $this->assertStringContainsString('data-test="community-post-image"', $html);
        $this->assertStringContainsString('community-post-images/42.jpg', $html);
    }

    public function test_image_url_includes_a_cache_busting_query_string(): void
    {
        // The imageUrl() helper appends a
        // `?v=` query string set to the
        // row's `updated_at` unix timestamp
        // so the browser cache invalidates
        // when the post is updated (e.g. the
        // image is replaced in a future
        // edit flow).
        $post = CommunityPost::factory()
            ->withImage('community-post-images/7.jpg')
            ->create(['updated_at' => now()]);

        $url = $post->imageUrl();
        $this->assertStringContainsString('community-post-images/7.jpg', $url);
        $this->assertStringContainsString('?v=', $url);
        $this->assertSame((string) $post->updated_at->timestamp, explode('?v=', $url)[1] ?? '');
    }

    public function test_image_url_is_empty_when_no_image_is_attached(): void
    {
        $post = CommunityPost::factory()->create([
            'kind' => CommunityPostKind::Text,
            'image_path' => null,
        ]);

        $this->assertSame('', $post->imageUrl());
    }

    public function test_has_image_returns_true_when_image_path_is_set(): void
    {
        $post = CommunityPost::factory()->withImage('community-post-images/3.jpg')->create();
        $this->assertTrue($post->hasImage());
    }

    public function test_has_image_returns_false_when_image_path_is_null(): void
    {
        $post = CommunityPost::factory()->create(['image_path' => null]);
        $this->assertFalse($post->hasImage());
    }

    public function test_has_image_returns_false_when_image_path_is_empty_string(): void
    {
        $post = CommunityPost::factory()->create(['image_path' => '']);
        $this->assertFalse($post->hasImage());
    }

    public function test_author_delete_removes_the_image_file(): void
    {
        // Author hard-delete path: the row
        // goes away AND the image file on
        // disk is removed (no orphan file
        // pointing at nothing).
        Storage::fake('public');

        $community = Community::factory()->create();
        $user = User::factory()->create();
        $post = CommunityPost::factory()
            ->for($community)
            ->for(PersonaTest::personaOf($user))
            ->withImage('community-post-images/11.jpg')
            ->create();
        Storage::disk('public')->put('community-post-images/11.jpg', 'fake');

        $this->actingAs($user);

        $result = (new DeletePost)->delete($post);
        $this->assertTrue($result);
        $this->assertDatabaseMissing('community_posts', ['id' => $post->id]);
        $this->assertFalse(
            Storage::disk('public')->exists('community-post-images/11.jpg'),
            'The image file must be deleted when the author deletes the post.',
        );
    }

    public function test_mod_remove_removes_the_image_file(): void
    {
        // Mod soft-remove path: the row is
        // marked removed_at (NOT hard-deleted)
        // but the image file is still removed
        // from disk. A removed post is not
        // restorable in the MVP, so the file
        // would otherwise sit on disk forever
        // as an orphan.
        Storage::fake('public');

        $community = Community::factory()->create();
        $mod = User::factory()->create();
        CommunityMember::create([
            'community_id' => $community->id,
            'user_id' => $mod->id,
            'role' => CommunityRole::Moderator->value,
            'joined_at' => now(),
        ]);
        $author = User::factory()->create();
        $post = CommunityPost::factory()
            ->for($community)
            ->for(PersonaTest::personaOf($author))
            ->withImage('community-post-images/22.jpg')
            ->create();
        Storage::disk('public')->put('community-post-images/22.jpg', 'fake');

        $this->actingAs($mod);

        $result = (new DeletePost)->delete($post);
        $this->assertTrue($result);

        $post->refresh();
        $this->assertNotNull($post->removed_at);
        $this->assertSame($mod->id, $post->removed_by);
        $this->assertFalse(
            Storage::disk('public')->exists('community-post-images/22.jpg'),
            'The image file must be deleted when a mod removes the post.',
        );
    }

    public function test_delete_is_a_noop_for_a_post_with_no_image(): void
    {
        // A text post (no image) should
        // be deleteable without any disk
        // operations. Guards against a
        // `Storage::delete(null)` exception.
        Storage::fake('public');

        $community = Community::factory()->create();
        $user = User::factory()->create();
        $post = CommunityPost::factory()
            ->for($community)
            ->for(PersonaTest::personaOf($user))
            ->text()
            ->create(['image_path' => null]);

        $this->actingAs($user);
        $result = (new DeletePost)->delete($post);
        $this->assertTrue($result);
        $this->assertDatabaseMissing('community_posts', ['id' => $post->id]);
    }

    public function test_image_path_uses_post_id_in_the_path(): void
    {
        // The image path is deterministic
        // per post id: `community-post-images/{id}.{ext}`.
        // Same id -> same path. This keeps
        // the model in sync with the file
        // and prevents orphan files.
        Storage::fake('public');

        $community = Community::factory()->create();
        $user = User::factory()->create();
        $this->actingAs($user);
        $file = UploadedFile::fake()->image('photo.jpg');

        Livewire::test(CommunitySubmit::class, ['community' => $community])
            ->set('kind', 'image')
            ->set('image', $file)
            ->call('save')
            ->assertHasNoErrors();

        $post = CommunityPost::query()->firstOrFail();
        $this->assertSame(
            "community-post-images/{$post->id}.jpg",
            $post->image_path,
        );
    }

    public function test_image_kind_post_renders_caption_when_present(): void
    {
        // The caption is rendered as a
        // <figcaption> below the image
        // when the user provided one.
        Storage::fake('public');

        $community = Community::factory()->create();
        $user = User::factory()->create();
        $post = CommunityPost::factory()
            ->for($community)
            ->for(PersonaTest::personaOf($user))
            ->withImage('community-post-images/55.jpg')
            ->create(['body' => 'My caption here.']);

        $html = $this->get(route('community_posts.show', [
            'community' => $community->slug,
            'post' => $post->id,
        ]))->getContent();

        $this->assertStringContainsString('data-test="community-post-show-image-caption"', $html);
        $this->assertStringContainsString('My caption here.', $html);
    }

    public function test_image_kind_post_omits_caption_when_absent(): void
    {
        // The <figcaption> is omitted when
        // the user posted a photo with no
        // caption.
        Storage::fake('public');

        $community = Community::factory()->create();
        $user = User::factory()->create();
        $post = CommunityPost::factory()
            ->for($community)
            ->for(PersonaTest::personaOf($user))
            ->withImage('community-post-images/66.jpg')
            ->create(['body' => null]);

        $html = $this->get(route('community_posts.show', [
            'community' => $community->slug,
            'post' => $post->id,
        ]))->getContent();

        $this->assertStringNotContainsString('data-test="community-post-show-image-caption"', $html);
    }

    public function test_image_input_button_uses_dark_zinc_styling(): void
    {
        // Regression: the file input button on the
        // community post submit form must look the
        // same as the file input on the community
        // edit page (e.g. /c/pop-music uses it for
        // the avatar / banner upload). Both use the
        // zinc-900 / white "Choose file" button
        // style -- a solid black button in light
        // mode, white button in dark mode, with
        // a 4px gap between the button and the
        // selected filename.
        //
        // The earlier version used `bg-rose-500`
        // (a pink button) which was inconsistent
        // with the rest of the form. This test
        // pins the zinc-900 contract so a future
        // refactor doesn't accidentally revert
        // to the rose color.
        $community = Community::factory()->create();
        $user = User::factory()->create();
        $this->actingAs($user);

        $html = (string) Livewire::test(Submit::class, ['community' => $community])
            ->set('kind', 'image')
            ->html();

        $this->assertStringContainsString('community-submit-image-input', $html);
        $this->assertStringContainsString('file:bg-zinc-900', $html);
        $this->assertStringContainsString('hover:file:bg-zinc-800', $html);
        $this->assertStringContainsString('file:px-3', $html);
        $this->assertStringContainsString('file:py-2', $html);
        $this->assertStringContainsString('dark:file:bg-white', $html);
        $this->assertStringContainsString('dark:hover:file:bg-zinc-200', $html);
        $this->assertStringNotContainsString(
            'file:bg-rose-500',
            $html,
            'The file input button must use the zinc-900 styling, not the rose-500 button color.',
        );
    }
}
