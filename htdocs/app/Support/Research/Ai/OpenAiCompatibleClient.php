<?php

declare(strict_types=1);

namespace App\Support\Research\Ai;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The client for an OpenAI-COMPATIBLE chat-completions endpoint.
 *
 * "OpenAI-compatible" is the de-facto standard of the self-hosted
 * model world: OpenAI itself, OpenRouter, Together, Groq, Ollama,
 * vLLM, llama.cpp -- all of them answer the same
 * `POST /chat/completions` with the same body. A deployment
 * therefore only has to set the base URL and the key:
 *
 *   RESEARCH_AI_BASE_URL=https://api.openai.com/v1
 *   RESEARCH_AI_API_KEY=sk-...
 *   RESEARCH_AI_MODEL=gpt-4o-mini
 *
 * and point the base URL at its own machine for a local model.
 *
 * The structured answer is asked for with the `response_format`
 * of the JSON MODE: the model is told to answer with JSON and
 * nothing else. The answer is then parsed and -- when it is not
 * the expected shape -- discarded: a review that is not the
 * shape the rubric expects is worse than no review at all.
 */
final class OpenAiCompatibleClient implements AiClientInterface
{
    /**
     * Whether the client is usable.
     */
    public function isAvailable(): bool
    {
        return trim((string) config('research.ai.api_key')) !== ''
            && trim((string) config('research.ai.base_url')) !== '';
    }

    /**
     * The model the client talks to.
     */
    public function model(): string
    {
        return (string) config('research.ai.model', 'gpt-4o-mini');
    }

    /**
     * Ask the model for a structured answer.
     *
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>|null
     */
    public function structured(string $system, string $user, array $schema): ?array
    {
        if (! $this->isAvailable()) {
            return null;
        }

        $base = rtrim((string) config('research.ai.base_url'), '/');

        try {
            $response = Http::withToken((string) config('research.ai.api_key'))
                ->acceptJson()
                ->asJson()
                ->timeout((int) config('research.ai.timeout', 90))
                ->post($base.'/chat/completions', [
                    'model' => $this->model(),
                    'messages' => [
                        ['role' => 'system', 'content' => $system],
                        ['role' => 'user', 'content' => $user],
                    ],
                    'temperature' => 0.2,
                    'max_tokens' => (int) config('research.ai.max_tokens', 2000),
                    'response_format' => ['type' => 'json_object'],
                ]);
        } catch (Throwable $exception) {
            Log::warning('The AI provider could not be reached.', [
                'model' => $this->model(),
                'exception' => $exception->getMessage(),
            ]);

            return null;
        }

        if (! $response->successful()) {
            Log::warning('The AI provider answered with a non-success status.', [
                'model' => $this->model(),
                'status' => $response->status(),
                'body' => mb_substr((string) $response->body(), 0, 500),
            ]);

            return null;
        }

        $content = $response->json('choices.0.message.content');

        if (! is_string($content) || $content === '') {
            return null;
        }

        $decoded = json_decode($content, true);

        if (! is_array($decoded)) {
            Log::warning('The AI provider answered with something that is not JSON.', [
                'model' => $this->model(),
                'body' => mb_substr($content, 0, 500),
            ]);

            return null;
        }

        return $decoded;
    }
}
