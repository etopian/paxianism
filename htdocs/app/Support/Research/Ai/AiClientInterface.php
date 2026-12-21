<?php

declare(strict_types=1);

namespace App\Support\Research\Ai;

/**
 * The contract the AI client fulfils.
 *
 * The engine talks to an LLM through this interface, so the
 * provider is swappable: a deployment may point it at OpenAI, at
 * a gateway, or at a model running on its own machine, and a
 * test may replace it with a fake that answers from a fixture.
 *
 * The interface is deliberately TINY: one method that asks for
 * structured JSON and gets structured JSON back.
 */
interface AiClientInterface
{
    /**
     * Whether the client is usable right now.
     *
     * A deployment without an API key has a client that answers
     * false: the peer-review job then leaves the manuscript
     * waiting for a reviewer instead of failing.
     */
    public function isAvailable(): bool;

    /**
     * The name of the model the client talks to.
     *
     * It is stored WITH every review report: a review without the
     * model that wrote it is not reproducible, and the whole
     * promise of the engine is that the reader can see how the
     * scores were produced.
     */
    public function model(): string;

    /**
     * Ask the model for a structured answer.
     *
     * @param  string  $system  The system prompt.
     * @param  string  $user  The user prompt.
     * @param  array<string, mixed>  $schema  The JSON schema the
     *                                        answer must have.
     * @return array<string, mixed>|null null when the model could
     *                                   not be reached or answered
     *                                   with something that is not
     *                                   the requested shape.
     */
    public function structured(string $system, string $user, array $schema): ?array;
}
