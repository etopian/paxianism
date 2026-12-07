<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * Validates that an uploaded file's MIME type is one of the audio formats
 * accepted by `config/media.php`. The MIME comes from the file's actual
 * content (not the client-supplied extension), so a `.txt` renamed to
 * `.mp3` will be rejected.
 */
class SupportedAudioMime implements ValidationRule
{
    /**
     * @param  Closure(string): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile) {
            $fail('The :attribute must be an uploaded file.');

            return;
        }

        $mime = $value->getMimeType();
        $allowed = (array) config('media.audio.mimes', []);

        if ($mime === null || $mime === '' || ! in_array($mime, $allowed, true)) {
            $fail(sprintf(
                'The :attribute must be one of: %s. Detected MIME: %s.',
                implode(', ', $allowed),
                $mime ?? '(none)',
            ));
        }
    }
}
