<?php

namespace App\Service;

use App\Client\StructuredOutputClient;
use App\Dto\Ai\StructuredRequest;
use App\Dto\Ai\TokenUsage;
use App\Entity\AiCall;
use App\Entity\QuizGeneration;
use App\Exception\AiException;
use App\Exception\AiInvalidOutputException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Runs one pipeline stage: calls the provider, stores every attempt (answer, tokens, timing, error)
 * and, when the answer is unusable, asks the model once more with the reasons it was rejected.
 */
final readonly class StageRunner
{
    public const MAX_ATTEMPTS = 2;

    public function __construct(
        private StructuredOutputClient $client,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @template T
     *
     * @param callable(array<string, mixed>, bool): T $parse receives the model JSON and whether this is the last attempt;
     *                                                       throws AiInvalidOutputException when it cannot be used
     *
     * @return T
     */
    public function run(QuizGeneration $generation, StructuredRequest $request, string $promptVersion, callable $parse): mixed
    {
        $current = $request;
        $lastError = null;
        $fallback = null;

        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; ++$attempt) {
            $call = new AiCall($generation, $request->stage, $attempt, $this->client->name(), $request->model, $promptVersion);
            $call->setPrompt($current->prompt);
            $this->entityManager->persist($call);
            $startedAt = hrtime(true);

            try {
                $response = $this->client->generate($current);
            } catch (AiException $e) {
                if (null !== $e->raw) {
                    $usage = $e->usage ?? new TokenUsage();
                    $call->recordResponse($e->raw, [], '', $e->finishReason, $usage->promptTokens, $usage->completionTokens, $usage->thoughtTokens, $usage->imageTokens, $usage->totalTokens);
                }
                $this->close($call, $startedAt, $e->getMessage());

                // The provider's anti-copy filter cut the answer: it is not deterministic, so another try can pass.
                if ('RECITATION' === $e->finishReason && $attempt < self::MAX_ATTEMPTS) {
                    $lastError = $e;
                    $current = $request->withPrompt($current->prompt."\n\nATTENTION : ta réponse précédente a été bloquée parce qu'elle recopiait trop fidèlement un texte existant. Reformule chaque fait avec tes propres mots, en gardant les termes techniques, les noms et les valeurs, sans recopier de phrases entières.");
                    continue;
                }

                if (null !== $fallback) {
                    return $fallback;
                }

                throw $e;
            }

            $usage = $response->usage;
            $call->recordResponse($response->raw, $response->data, $response->model, $response->finishReason, $usage->promptTokens, $usage->completionTokens, $usage->thoughtTokens, $usage->imageTokens, $usage->totalTokens);

            try {
                $result = $parse($response->data, $attempt === self::MAX_ATTEMPTS);
                $this->close($call, $startedAt);

                return $result;
            } catch (AiInvalidOutputException $e) {
                $this->close($call, $startedAt, \sprintf('Invalid output: %s', implode(' | ', $e->errors) ?: $e->getMessage()));
                $lastError = $e;
                $fallback = $e->partial ?? $fallback;
                $current = $request->withPrompt($this->withFeedback($request->prompt, $e));
            }
        }

        return $fallback ?? throw ($lastError ?? new AiInvalidOutputException('The AI output could not be used.'));
    }

    private function close(AiCall $call, int $startedAt, ?string $error = null): void
    {
        if (null !== $error) {
            $call->recordError($error);
        }
        $call->finish((int) round((hrtime(true) - $startedAt) / 1_000_000));
        $this->entityManager->flush();
    }

    private function withFeedback(string $prompt, AiInvalidOutputException $error): string
    {
        $reasons = array_slice($error->errors ?: [$error->getMessage()], 0, 20);

        return $prompt."\n\nATTENTION : ta réponse précédente a été rejetée pour les raisons suivantes. Corrige-les et renvoie le JSON complet.\n- ".implode("\n- ", $reasons);
    }
}
