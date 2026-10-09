<?php

declare(strict_types=1);

namespace Tests\Feature\Music;

use App\Livewire\Tracks\Upload;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * When Livewire's temp-upload endpoint rejects a file, the default
 * `_uploadErrored` displays a generic "The audio failed to upload."
 * The Upload component overrides it to surface the actual cause so
 * the user has something actionable.
 */
class UploadErrorMessageTest extends TestCase
{
    use RefreshDatabase;

    public function test_override_surfaces_php_ini_size_error(): void
    {
        $user = User::factory()->create();

        $component = Livewire::actingAs($user)->test(Upload::class);

        // Simulate the case where the file exceeded PHP's
        // upload_max_filesize: no validator messages, just the
        // empty/null errors payload that Livewire's JS sends in
        // that case.
        $this->expectException(ValidationException::class);

        try {
            $component->instance()->_uploadErrored('audio', null, false);
        } catch (ValidationException $e) {
            $msg = $e->validator->errors()->first('audio');
            $this->assertStringContainsString('upload_max_filesize', $msg);
            $this->assertStringContainsString('post_max_size', $msg);
            throw $e;
        }
    }

    public function test_override_surfaces_size_validator_error(): void
    {
        $user = User::factory()->create();

        $component = Livewire::actingAs($user)->test(Upload::class);

        // Livewire sends a JSON payload of validator errors when the
        // server-side rule (e.g. our `max:` in config/livewire.php)
        // rejects the file. We verify the override picks up the
        // size-related message and turns it into a php.ini hint.
        $errorsJson = json_encode([
            'errors' => [
                'files.0' => ['The files.0 must not be greater than 51200 kilobytes.'],
            ],
        ]);

        $this->expectException(ValidationException::class);

        try {
            $component->instance()->_uploadErrored('audio', $errorsJson, false);
        } catch (ValidationException $e) {
            $msg = $e->validator->errors()->first('audio');
            $this->assertStringContainsString('too large', $msg);
            $this->assertStringContainsString('upload_max_filesize', $msg);
            throw $e;
        }
    }

    public function test_override_passes_through_unrelated_validator_error(): void
    {
        $user = User::factory()->create();

        $component = Livewire::actingAs($user)->test(Upload::class);

        // When the validator's message is something else entirely
        // (e.g. a mime rule), we pass it through verbatim.
        $errorsJson = json_encode([
            'errors' => [
                'files.0' => ['The files.0 must be a file.'],
            ],
        ]);

        $this->expectException(ValidationException::class);

        try {
            $component->instance()->_uploadErrored('audio', $errorsJson, false);
        } catch (ValidationException $e) {
            $this->assertStringContainsString('must be a file', $e->validator->errors()->first('audio'));
            throw $e;
        }
    }
}
