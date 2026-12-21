<?php

declare(strict_types=1);

namespace App\Support\Research\Ai;

/**
 * The client that is always there.
 *
 * A deployment WITHOUT an AI key still runs the engine: the
 * citation verification does not need a model, and the
 * peer-review job leaves the manuscript waiting for a reviewer
 * instead of failing.
 *
 * This client is what the peer-review job gets when no key is
 * configured. It answers "not available" to everything, and the
 * job reads that as "there is no reviewer today" -- which is the
 * truth.
 */
final class NullAiClient implements AiClientInterface
{
    /**
     * Whether the client is usable.
     */
    public function isAvailable(): bool
    {
        return false;
    }

    /**
     * The model the client talks to.
     *
     * There is none -- the model is only recorded with a review
     * that was actually written.
     */
    public function model(): string
    {
        return 'none';
    }

    /**
     * Ask the model for a structured answer.
     *
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>|null
     */
    public function structured(string $system, string $user, array $schema): ?array
    {
        return null;
    }
}
