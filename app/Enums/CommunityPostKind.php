<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The shape of a post inside a community.
 *
 * A post is one of three kinds, determined by the form
 * fields the user filled in at submit time:
 *
 *  - `Text`  -- title (optional), markdown body (required).
 *               Rendered with the existing
 *               App\Support\ArticleMarkdownRenderer.
 *  - `Image` -- title (optional), one image attachment
 *               (required, single image; multi-image galleries
 *               are not supported in the MVP).
 *  - `Link`  -- title (optional), URL (required, validated
 *               as http/https).
 *
 * The DB column is a string with this enum's values, so
 * renumbering or reordering cases here would be a breaking
 * change. Add new cases at the end only.
 */
enum CommunityPostKind: string
{
    case Text = 'text';
    case Image = 'image';
    case Link = 'link';

    public function label(): string
    {
        return match ($this) {
            self::Text => 'Text',
            self::Image => 'Image',
            self::Link => 'Link',
        };
    }

    /**
     * The settings JSON key that controls whether this kind
     * is allowed in a given community. Used by the submit
     * form to decide which kind radio buttons to show.
     */
    public function settingsKey(): string
    {
        return match ($this) {
            self::Text => 'allow_text_posts',
            self::Image => 'allow_image_posts',
            self::Link => 'allow_link_posts',
        };
    }

    /**
     * The validation rule for the URL field when this kind
     * is selected. `Text` and `Image` posts have no URL
     * requirement (the link_url column is nullable for
     * those).
     */
    public function urlRule(): string
    {
        return match ($this) {
            self::Text => 'nullable',
            self::Image => 'nullable',
            self::Link => 'required|url',
        };
    }
}
