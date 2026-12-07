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

    public function test_appends_version_query_string_when_provided(): void
    {
        // The version parameter is the fix for the browser
        // caching the old avatar / banner after the user
        // uploads a new one. The file lives at the same path
        // on disk so without a different query string the
        // browser reuses the cached payload and the user
        // has to hit refresh to see the new image.
        $url = StorageUrl::public('avatars/5.jpg', 1_700_000_000);

        $this->assertSame('/storage/avatars/5.jpg?v=1700000000', $url);
    }

    public function test_omits_version_query_string_when_null(): void
    {
        // Assets that don't change (audio peaks, track covers
        // at a stable path) shouldn't pay the cost of a
        // unique URL per render. When the caller passes null
        // (the default), the URL is unchanged.
        $url = StorageUrl::public('avatars/5.jpg');

        $this->assertSame('/storage/avatars/5.jpg', $url);
        $this->assertStringNotContainsString('?', $url);
    }

    public function test_omits_version_query_string_for_falsy_values(): void
    {
        // 0, '', and null should all be treated as "no
        // version" -- 0 is the file's mtime for the unix
        // epoch, which would always be wrong, and an empty
        // string is an accidental default.
        $this->assertSame('/storage/x/y.jpg', StorageUrl::public('x/y.jpg', 0));
        $this->assertSame('/storage/x/y.jpg', StorageUrl::public('x/y.jpg', ''));
        $this->assertSame('/storage/x/y.jpg', StorageUrl::public('x/y.jpg', null));
    }

    public function test_url_encodes_version_value(): void
    {
        // A future caller might pass a non-numeric version
        // (uuid, hash, model attribute with special chars).
        // rawurlencode the value so the query string stays
        // well-formed even with those edge cases.
        $url = StorageUrl::public('avatars/5.jpg', 'abc def&ghi=1');

        $this->assertSame('/storage/avatars/5.jpg?v=abc%20def%26ghi%3D1', $url);
    }
}
