<?php

declare(strict_types=1);

namespace App\Support\Research\Ai;

/**
 * The factory that resolves the AI client.
 *
 * The client is resolved from the CONFIGURATION, so a deployment
 * chooses one with an environment variable:
 *
 *   RESEARCH_AI_DRIVER=openai-compatible
 *
 * A deployment that wants a client of its own may either name a
 * class that implements `AiClientInterface` or BIND the contract
 * in a service provider of its own -- the binding wins over the
 * configuration, and the engine never looks the contract up in
 * the container itself (that would make the resolution recurse).
 *
 * When there is no client -- no key, no driver -- the NULL
 * client is used: the engine still runs, and the peer-review job
 * leaves the manuscript waiting for a reviewer.
 */
final class AiClientFactory
{
    /**
     * The drivers the engine ships with.
     *
     * @var array<string, class-string<AiClientInterface>>
     */
    private const DRIVERS = [
        'openai-compatible' => OpenAiCompatibleClient::class,
        'null' => NullAiClient::class,
    ];

    /**
     * The client the engine talks to.
     */
    public static function make(): AiClientInterface
    {
        $driver = trim((string) config('research.ai.driver', 'openai-compatible'));

        $client = self::resolve($driver);

        // A client that cannot be reached is no client at all:
        // the engine falls back to the null client rather than
        // failing every review.
        return $client->isAvailable() ? $client : new NullAiClient;
    }

    /**
     * The client the driver names.
     */
    private static function resolve(string $driver): AiClientInterface
    {
        $known = self::DRIVERS[$driver] ?? null;

        if ($known !== null) {
            return new $known;
        }

        // A deployment that named a class of its own gets it --
        // but only when the class really implements the contract.
        if (class_exists($driver) && is_subclass_of($driver, AiClientInterface::class)) {
            return new $driver;
        }

        return new NullAiClient;
    }
}
