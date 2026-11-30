<?php

namespace App\Tests\Unit\Client;

use App\Client\GeminiClient;
use App\Dto\Ai\ImageBatch;
use App\Dto\Ai\ImageData;
use App\Dto\Ai\ProviderImage;
use App\Dto\Ai\StructuredRequest;
use App\Exception\AiContentBlockedException;
use App\Exception\AiException;
use App\Exception\AiNotConfiguredException;
use App\Exception\AiQuotaExceededException;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class GeminiClientTest extends TestCase
{
    private const SCHEMA = ['type' => 'object', 'properties' => ['ok' => ['type' => 'boolean']], 'required' => ['ok']];

    /** @var list<array{method: string, url: string, headers: string, body: string}> */
    private array $calls = [];

    /**
     * @param list<MockResponse|callable> $responses
     */
    private function client(array $responses, string $apiKey = 'test-key'): GeminiClient
    {
        $this->calls = [];
        $queue = $responses;

        $http = new MockHttpClient(function (string $method, string $url, array $options) use (&$queue) {
            $this->calls[] = ['method' => $method, 'url' => $url, 'headers' => strtolower(implode("\n", $options['headers'] ?? [])), 'body' => $this->readBody($options['body'] ?? '')];

            return array_shift($queue) ?? throw new \LogicException('Unexpected extra HTTP call to '.$url);
        }, 'https://generativelanguage.googleapis.com/');

        return new GeminiClient($http, new NullLogger(), $apiKey);
    }

    private function readBody(mixed $body): string
    {
        if (\is_callable($body)) {
            $content = '';
            while ('' !== ($chunk = $body(16372))) {
                $content .= $chunk;
            }

            return $content;
        }

        return (string) $body;
    }

    private function json(array $data, int $status = 200): MockResponse
    {
        return new MockResponse(json_encode($data, \JSON_THROW_ON_ERROR), ['http_code' => $status, 'response_headers' => ['content-type: application/json']]);
    }

    private function file(string $id, ?string $uri = 'default', string $state = 'ACTIVE'): MockResponse
    {
        $file = ['name' => 'files/'.$id, 'mimeType' => 'image/jpeg', 'state' => $state, 'expirationTime' => '2026-12-02T10:00:00Z'];
        if (null !== $uri) {
            $file['uri'] = 'default' === $uri ? 'https://generativelanguage.googleapis.com/v1beta/files/'.$id : $uri;
        }

        return $this->json(['file' => $file]);
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function answer(string $text, string $finishReason = 'STOP', array $extra = []): MockResponse
    {
        return $this->json($extra + [
            'candidates' => [['content' => ['parts' => [['text' => 'thinking...', 'thought' => true], ['text' => $text]]], 'finishReason' => $finishReason]],
            'usageMetadata' => [
                'promptTokenCount' => 8435, 'candidatesTokenCount' => 2068, 'thoughtsTokenCount' => 12, 'totalTokenCount' => 10515,
                'promptTokensDetails' => [['modality' => 'IMAGE', 'tokenCount' => 7568], ['modality' => 'TEXT', 'tokenCount' => 867]],
            ],
            'modelVersion' => 'gemini-test-1',
        ]);
    }

    private function request(?ImageBatch $images = null): StructuredRequest
    {
        return new StructuredRequest('analysis', 'gemini-test', 'SYSTEM', 'PROMPT', self::SCHEMA, $images, 0.1, 4096);
    }

    private function image(string $content = 'JPEGDATA'): ImageData
    {
        return new ImageData('image/jpeg', $content, 10, 10);
    }

    public function testUploadsEachImageAsMultipart(): void
    {
        $client = $this->client([$this->file('aaa'), $this->file('bbb')]);

        $batch = $client->uploadImages([$this->image('FIRST-IMAGE'), $this->image('SECOND-IMAGE')]);

        $this->assertSame('gemini', $batch->provider);
        $this->assertCount(2, $batch->images);
        $this->assertSame('files/aaa', $batch->images[0]->remoteName);
        $this->assertSame('https://generativelanguage.googleapis.com/v1beta/files/bbb', $batch->images[1]->uri);
        $this->assertSame('Page 2', $batch->images[1]->label);
        $this->assertEquals(new \DateTimeImmutable('2026-12-02T10:00:00Z'), $batch->images[0]->expiresAt);

        $this->assertCount(2, $this->calls);
        $this->assertSame('POST', $this->calls[0]['method']);
        $this->assertSame('https://generativelanguage.googleapis.com/upload/v1beta/files', $this->calls[0]['url']);
        $this->assertStringContainsString('x-goog-upload-protocol: multipart', $this->calls[0]['headers']);
        $this->assertStringContainsString('multipart/form-data', $this->calls[0]['headers']);
        $this->assertStringContainsString('"display_name":"lesson-page-1"', $this->calls[0]['body']);
        $this->assertStringContainsString('FIRST-IMAGE', $this->calls[0]['body']);
        $this->assertStringContainsString('SECOND-IMAGE', $this->calls[1]['body']);
    }

    public function testBuildsTheFileUriWhenTheProviderDoesNotReturnOne(): void
    {
        $client = $this->client([$this->file('aaa', null)]);

        $batch = $client->uploadImages([$this->image()]);

        $this->assertSame('https://generativelanguage.googleapis.com/v1beta/files/aaa', $batch->images[0]->uri);
    }

    public function testWaitsForAFileThatIsStillProcessing(): void
    {
        $client = $this->client([$this->file('aaa', 'default', 'PROCESSING'), $this->json(['name' => 'files/aaa', 'state' => 'ACTIVE'])]);

        $batch = $client->uploadImages([$this->image()]);

        $this->assertCount(1, $batch->images);
        $this->assertSame('GET', $this->calls[1]['method']);
        $this->assertStringEndsWith('/v1beta/files/aaa', $this->calls[1]['url']);
    }

    public function testDeletesTheFilesAlreadyUploadedWhenAnUploadFails(): void
    {
        $client = $this->client([$this->file('aaa'), $this->json(['error' => ['message' => 'boom']], 500), new MockResponse('', ['http_code' => 200])]);

        try {
            $client->uploadImages([$this->image(), $this->image()]);
            $this->fail('An exception was expected.');
        } catch (AiException) {
        }

        $deletions = array_values(array_filter($this->calls, static fn (array $c) => 'DELETE' === $c['method']));
        $this->assertCount(1, $deletions);
        $this->assertStringEndsWith('/v1beta/files/aaa', $deletions[0]['url']);
    }

    public function testGenerateSendsTheStructuredRequest(): void
    {
        $client = $this->client([$this->answer('{"ok": true}')]);
        $batch = new ImageBatch('gemini', [
            new ProviderImage('Page 1', 'image/jpeg', 10, 'h', 'https://generativelanguage.googleapis.com/v1beta/files/aaa', 'files/aaa'),
        ]);

        $response = $client->generate($this->request($batch));

        $this->assertSame(['ok' => true], $response->data);
        $this->assertSame('gemini-test-1', $response->model);
        $this->assertSame('STOP', $response->finishReason);
        $this->assertSame(8435, $response->usage->promptTokens);
        $this->assertSame(2068, $response->usage->completionTokens);
        $this->assertSame(12, $response->usage->thoughtTokens);
        $this->assertSame(7568, $response->usage->imageTokens);
        $this->assertSame(10515, $response->usage->totalTokens);
        $this->assertArrayHasKey('candidates', $response->raw);

        $call = $this->calls[0];
        $this->assertSame('https://generativelanguage.googleapis.com/v1beta/models/gemini-test:generateContent', $call['url']);
        $body = json_decode($call['body'], true);
        $this->assertSame('SYSTEM', $body['systemInstruction']['parts'][0]['text']);
        $parts = $body['contents'][0]['parts'];
        $this->assertSame('PROMPT', $parts[0]['text']);
        $this->assertSame('Page 1 :', $parts[1]['text']);
        $this->assertSame(['mime_type' => 'image/jpeg', 'file_uri' => 'https://generativelanguage.googleapis.com/v1beta/files/aaa'], $parts[2]['file_data']);
        $this->assertSame('application/json', $body['generationConfig']['responseMimeType']);
        $this->assertSame(self::SCHEMA, $body['generationConfig']['responseJsonSchema']);
        $this->assertSame(0.1, $body['generationConfig']['temperature']);
        $this->assertSame(4096, $body['generationConfig']['maxOutputTokens']);
    }

    public function testGenerateSendsInlineImagesWhenThereIsNoRemoteFile(): void
    {
        $client = $this->client([$this->answer('{"ok": true}')]);

        $client->generate($this->request(new ImageBatch('gemini', [new ProviderImage('Page 1', 'image/jpeg', 3, 'h', content: 'abc')])));

        $part = json_decode($this->calls[0]['body'], true)['contents'][0]['parts'][2];
        $this->assertSame(['mime_type' => 'image/jpeg', 'data' => base64_encode('abc')], $part['inline_data']);
    }

    public function testQuotaErrorsBecomeAQuotaException(): void
    {
        $client = $this->client([$this->json(['error' => ['status' => 'RESOURCE_EXHAUSTED', 'message' => 'quota']], 429)]);

        $this->expectException(AiQuotaExceededException::class);
        $client->generate($this->request());
    }

    public function testRejectedCredentialsBecomeANotConfiguredException(): void
    {
        $client = $this->client([$this->json(['error' => ['message' => 'API key not valid']], 400)]);

        $this->expectException(AiNotConfiguredException::class);
        $client->generate($this->request());
    }

    public function testOtherHttpErrorsBecomeAGenericException(): void
    {
        $client = $this->client([$this->json(['error' => ['message' => 'Internal']], 500)]);

        $this->expectException(AiException::class);
        $this->expectExceptionMessage('HTTP 500');
        $client->generate($this->request());
    }

    public function testAnUnreadableErrorBodyDoesNotLeakAndIsAGenericException(): void
    {
        $client = $this->client([new MockResponse('<html>bad gateway</html>', ['http_code' => 502])]);

        $this->expectException(AiException::class);
        $client->generate($this->request());
    }

    public function testAnIncompleteAnswerKeepsTheRawPayloadForAudit(): void
    {
        $client = $this->client([$this->answer('', 'RECITATION')]);

        try {
            $client->generate($this->request());
            $this->fail('An exception was expected.');
        } catch (AiException $e) {
            $this->assertSame('RECITATION', $e->finishReason);
            $this->assertArrayHasKey('candidates', $e->raw ?? []);
            $this->assertSame(8435, $e->usage?->promptTokens);
        }
    }

    public function testSafetyFiltersBecomeAContentBlockedException(): void
    {
        $client = $this->client([$this->answer('', 'SAFETY')]);

        $this->expectException(AiContentBlockedException::class);
        $client->generate($this->request());
    }

    public function testABlockedPromptBecomesAContentBlockedException(): void
    {
        $client = $this->client([$this->json(['promptFeedback' => ['blockReason' => 'OTHER']])]);

        $this->expectException(AiContentBlockedException::class);
        $client->generate($this->request());
    }

    public function testInvalidJsonIsAnError(): void
    {
        $client = $this->client([$this->answer('not json at all')]);

        $this->expectException(AiException::class);
        $this->expectExceptionMessage('not valid JSON');
        $client->generate($this->request());
    }

    public function testAMissingApiKeyIsReportedBeforeAnyCall(): void
    {
        $client = $this->client([], '');

        try {
            $client->generate($this->request());
            $this->fail('An exception was expected.');
        } catch (AiNotConfiguredException) {
        }

        $this->expectException(AiNotConfiguredException::class);
        $client->uploadImages([$this->image()]);
    }

    public function testRefusesAModelNameThatCouldAlterTheUrl(): void
    {
        $client = $this->client([]);
        $request = new StructuredRequest('analysis', '../admin?x=', 'S', 'P', self::SCHEMA);

        $this->expectException(AiNotConfiguredException::class);
        $client->generate($request);
    }

    public function testReleasesFilesAndToleratesAlreadyDeletedOnes(): void
    {
        $client = $this->client([new MockResponse('{}'), new MockResponse('', ['http_code' => 404]), new MockResponse('', ['http_code' => 500])]);
        $batch = new ImageBatch('gemini', [
            new ProviderImage('Page 1', 'image/jpeg', 1, 'h', null, 'files/aaa'),
            new ProviderImage('Page 2', 'image/jpeg', 1, 'h', null, 'files/bbb'),
            new ProviderImage('Page 3', 'image/jpeg', 1, 'h', null, 'files/ccc'),
        ]);

        $failed = $client->releaseImages($batch);

        $this->assertSame(['files/ccc'], $failed);
        $this->assertSame(['DELETE', 'DELETE', 'DELETE'], array_column($this->calls, 'method'));
        $this->assertStringEndsWith('/v1beta/files/aaa', $this->calls[0]['url']);
    }
}
