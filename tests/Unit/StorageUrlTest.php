<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\StorageUrl;
use Tests\TestCase;

class StorageUrlTest extends TestCase
{
    public function test_returns_path_relative_url(): void
    {
        $url = StorageUrl::public('audio/3/peaks.json');

        // Path-relative: starts with `/storage/`, no scheme, no host.
        $this->assertStringStartsWith('/storage/', $url);
        $this->assertStringNotContainsString('://', $url);
    }

    public function test_strips_leading_slash_from_input_path(): void
    {
        $this->assertSame(
            StorageUrl::public('covers/avatar.jpg'),
            StorageUrl::public('/covers/avatar.jpg'),
        );
    }

    public function test_returns_empty_string_for_empty_path(): void
    {
        $this->assertSame('', StorageUrl::public(''));
    }

    public function test_path_uses_the_public_disk(): void
    {
        // APP_URL is http://localhost in tests; the helper should
        // return the path-relative version, not the absolute URL.
        $url = StorageUrl::public('covers/abc.jpg');

        $this->assertSame('/storage/covers/abc.jpg', $url);
    }
}
