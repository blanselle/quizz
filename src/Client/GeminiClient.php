<?php

namespace App\Client;

use App\Dto\Ai\ImageBatch;
use App\Dto\Ai\ImageData;
use App\Dto\Ai\ProviderImage;
use App\Dto\Ai\StructuredRequest;
use App\Dto\Ai\StructuredResponse;
use App\Dto\Ai\TokenUsage;
use App\Exception\AiContentBlockedException;
use App\Exception\AiException;
use App\Exception\AiNotConfiguredException;
use App\Exception\AiQuotaExceededException;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\Part\Multipart\FormDataPart;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientException;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Gemini API adapter. Images go through the Files API (upload before, delete after).
 */
#[AsTaggedItem('gemini')]
#[Autoconfigure(tags: ['app.ai.provider'])]
final class GeminiClient implements StructuredOutputClient
{
    private const BLOCKING_FINISH_REASONS = ['SAFETY', 'PROHIBITED_CONTENT', 'SPII', 'IMAGE_SAFETY', 'IMAGE_PROHIBITED_CONTENT', 'BLOCKLIST'];
    private const FILE_READY_TIMEOUT_SECONDS = 30;

    public function __construct(
        #[Target('gemini.client')]
        private readonly HttpClientInterface $client,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(GEMINI_API_KEY)%')]
        private readonly string $apiKey,
    ) {
    }

    public function name(): string
    {
        return 'gemini';
    }

    public function uploadImages(array $images): ImageBatch
    {
        $this->assertConfigured();

        $pending = [];
        foreach (array_values($images) as $index => $image) {
            $label = \sprintf('Page %d', $index + 1);
            $form = new FormDataPart([
                'metadata' => json_encode(['file' => ['display_name' => \sprintf('lesson-page-%d', $index + 1)]], \JSON_THROW_ON_ERROR),
                'file' => new DataPart($image->content, \sprintf('page-%d.jpg', $index + 1), $image->mimeType),
            ]);

            try {
                $pending[$index] = $this->client->request('POST', 'upload/v1beta/files', [
                    'headers' => [...$form->getPreparedHeaders()->toArray(), 'X-Goog-Upload-Protocol: multipart'],
                    'body' => $form->bodyToIterable(),
                ]);
            } catch (HttpClientException $e) {
                $this->logger->error('Gemini file upload could not be started.', ['exception' => $e]);
                $pending[$index] = null;
            }
        }

        $uploaded = [];
        $failure = null;
        foreach ($pending as $index => $response) {
            try {
                if (null === $response) {
                    throw new AiException('The AI provider is unreachable.');
                }
                $uploaded[] = $this->toProviderImage($this->decode($response)['file'] ?? [], $images[$index], \sprintf('Page %d', $index + 1));
            } catch (\Throwable $e) {
                $failure ??= $e;
            }
        }

        if (null !== $failure) {
            $this->releaseImages(new ImageBatch($this->name(), $uploaded));

            throw $failure instanceof AiException ? $failure : new AiException('The photos could not be sent to the AI provider.', previous: $failure);
        }

        return new ImageBatch($this->name(), $uploaded);
    }

    public function releaseImages(ImageBatch $batch): array
    {
        $failed = [];
        foreach ($batch->images as $image) {
            if (null === $image->remoteName) {
                continue;
            }

            try {
                $status = $this->client->request('DELETE', \sprintf('v1beta/%s', $image->remoteName))->getStatusCode();
                if ($status >= 400 && 404 !== $status) {
                    $this->logger->error('Gemini file deletion failed.', ['file' => $image->remoteName, 'status' => $status]);
                    $failed[] = $image->remoteName;
                }
            } catch (HttpClientException $e) {
                $this->logger->error('Gemini file deletion failed.', ['file' => $image->remoteName, 'exception' => $e]);
                $failed[] = $image->remoteName;
            }
        }

        return $failed;
    }

    public function generate(StructuredRequest $request): StructuredResponse
    {
        $this->assertConfigured();
        if (1 !== preg_match('/^[a-z0-9][a-z0-9.\-]*$/', $request->model)) {
            throw new AiNotConfiguredException('The Gemini model name is invalid.');
        }

        $parts = [['text' => $request->prompt]];
        foreach ($request->images?->images ?? [] as $image) {
            $parts[] = ['text' => $image->label.' :'];
            $parts[] = null !== $image->uri
                ? ['file_data' => ['mime_type' => $image->mimeType, 'file_uri' => $image->uri]]
                : ['inline_data' => ['mime_type' => $image->mimeType, 'data' => base64_encode((string) $image->content)]];
        }

        $generationConfig = [
            'responseMimeType' => 'application/json',
            'responseJsonSchema' => $request->schema,
        ];
        if (null !== $request->temperature) {
            $generationConfig['temperature'] = $request->temperature;
        }
        if (null !== $request->maxOutputTokens) {
            $generationConfig['maxOutputTokens'] = $request->maxOutputTokens;
        }

        try {
            $response = $this->client->request('POST', \sprintf('v1beta/models/%s:generateContent', $request->model), [
                'json' => [
                    'systemInstruction' => ['parts' => [['text' => $request->systemInstruction]]],
                    'contents' => [['role' => 'user', 'parts' => $parts]],
                    'generationConfig' => $generationConfig,
                ],
            ]);
            $raw = $this->decode($response);
        } catch (HttpClientException $e) {
            $this->logger->error('Gemini request failed.', ['exception' => $e]);

            throw new AiException('The AI provider is unreachable.', previous: $e);
        }

        $usage = $this->extractUsage($raw);

        return new StructuredResponse(
            $this->extractJson($raw, $usage),
            $raw,
            $this->name(),
            \is_string($raw['modelVersion'] ?? null) ? $raw['modelVersion'] : $request->model,
            $raw['candidates'][0]['finishReason'] ?? null,
            $usage,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(ResponseInterface $response): array
    {
        $status = $response->getStatusCode();
        $data = $response->toArray(false);

        if ($status >= 400) {
            $error = \is_array($data['error'] ?? null) ? $data['error'] : [];
            $this->logger->error('Gemini returned an error.', [
                'status' => $status,
                'error' => $error['status'] ?? null,
                'message' => $error['message'] ?? null,
            ]);

            throw match (true) {
                429 === $status => new AiQuotaExceededException('The AI provider quota is exhausted, retry later.'),
                \in_array($status, [401, 403], true),
                400 === $status && str_contains((string) ($error['message'] ?? ''), 'API key') => new AiNotConfiguredException('The AI provider rejected the credentials.'),
                default => new AiException(\sprintf('The AI provider returned an error (HTTP %d).', $status)),
            };
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $file
     */
    private function toProviderImage(array $file, ImageData $image, string $label): ProviderImage
    {
        $name = $file['name'] ?? null;
        if (!\is_string($name) || 1 !== preg_match('#^files/[a-z0-9\-]+$#', $name)) {
            throw new AiException('The AI provider returned an unexpected file reference.');
        }

        // From here on the file exists at the provider: any failure must still allow deleting it.
        $uri = \is_string($file['uri'] ?? null) ? $file['uri'] : \sprintf('https://generativelanguage.googleapis.com/v1beta/%s', $name);
        $expires = \is_string($file['expirationTime'] ?? null) ? new \DateTimeImmutable($file['expirationTime']) : null;
        $providerImage = new ProviderImage($label, $image->mimeType, $image->size(), $image->sha256, $uri, $name, $expires);

        $state = $file['state'] ?? 'ACTIVE';
        if ('ACTIVE' !== $state) {
            try {
                $this->waitUntilActive($name, (string) $state);
            } catch (\Throwable $e) {
                $this->releaseImages(new ImageBatch($this->name(), [$providerImage]));

                throw $e;
            }
        }

        return $providerImage;
    }

    private function waitUntilActive(string $name, string $state): void
    {
        $deadline = time() + self::FILE_READY_TIMEOUT_SECONDS;
        while ('PROCESSING' === $state) {
            if (time() > $deadline) {
                throw new AiException('The AI provider took too long to process a photo.');
            }
            sleep(1);
            try {
                $state = (string) ($this->decode($this->client->request('GET', \sprintf('v1beta/%s', $name)))['state'] ?? 'FAILED');
            } catch (HttpClientException $e) {
                throw new AiException('The AI provider is unreachable.', previous: $e);
            }
        }

        if ('ACTIVE' !== $state) {
            throw new AiException('The AI provider could not process a photo.');
        }
    }

    /**
     * @param array<string, mixed> $raw
     *
     * @return array<string, mixed>
     */
    private function extractJson(array $raw, TokenUsage $usage): array
    {
        $candidate = $raw['candidates'][0] ?? null;
        $finishReason = \is_string($candidate['finishReason'] ?? null) ? $candidate['finishReason'] : null;

        if (isset($raw['promptFeedback']['blockReason'])) {
            throw new AiContentBlockedException('The photos were rejected by the AI safety filters.', raw: $raw, usage: $usage, finishReason: $finishReason);
        }

        if (null === $candidate || \in_array($finishReason, self::BLOCKING_FINISH_REASONS, true)) {
            throw new AiContentBlockedException('The photos were rejected by the AI safety filters.', raw: $raw, usage: $usage, finishReason: $finishReason);
        }
        if ('STOP' !== $finishReason) {
            throw new AiException(\sprintf('The AI response is incomplete (%s).', $finishReason ?? 'unknown'), raw: $raw, usage: $usage, finishReason: $finishReason);
        }

        $text = '';
        foreach ($candidate['content']['parts'] ?? [] as $part) {
            if (isset($part['text']) && true !== ($part['thought'] ?? false)) {
                $text .= $part['text'];
            }
        }

        try {
            $json = json_decode($text, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new AiException('The AI response is not valid JSON.', previous: $e, raw: $raw, usage: $usage, finishReason: $finishReason);
        }

        if (!\is_array($json)) {
            throw new AiException('The AI response is not a JSON object.', raw: $raw, usage: $usage, finishReason: $finishReason);
        }

        return $json;
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function extractUsage(array $raw): TokenUsage
    {
        $usage = \is_array($raw['usageMetadata'] ?? null) ? $raw['usageMetadata'] : [];

        $imageTokens = 0;
        foreach ($usage['promptTokensDetails'] ?? [] as $detail) {
            if ('IMAGE' === ($detail['modality'] ?? null)) {
                $imageTokens += (int) ($detail['tokenCount'] ?? 0);
            }
        }

        return new TokenUsage(
            (int) ($usage['promptTokenCount'] ?? 0),
            (int) ($usage['candidatesTokenCount'] ?? 0),
            (int) ($usage['thoughtsTokenCount'] ?? 0),
            $imageTokens,
            (int) ($usage['totalTokenCount'] ?? 0),
        );
    }

    private function assertConfigured(): void
    {
        if ('' === $this->apiKey) {
            throw new AiNotConfiguredException('The AI provider API key is not configured (GEMINI_API_KEY).');
        }
    }
}
