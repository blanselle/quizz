<?php

namespace App\Client;

use App\Dto\Ai\ImageBatch;
use App\Dto\Ai\ProviderImage;
use App\Dto\Ai\StructuredRequest;
use App\Dto\Ai\StructuredResponse;
use App\Exception\AiNotConfiguredException;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;

/**
 * The client the application depends on: it forwards to the provider selected by AI_PROVIDER.
 * Image batches are routed back to the provider that created them.
 */
#[AsAlias(StructuredOutputClient::class)]
final class ConfiguredStructuredOutputClient implements StructuredOutputClient
{
    public function __construct(
        #[AutowireLocator('app.ai.provider')]
        private readonly ContainerInterface $providers,
        #[Autowire('%env(AI_PROVIDER)%')]
        private readonly string $providerName,
    ) {
    }

    public function name(): string
    {
        return $this->providerName;
    }

    public function uploadImages(array $images): ImageBatch
    {
        return $this->provider($this->providerName)->uploadImages($images);
    }

    public function releaseImages(ImageBatch $batch): array
    {
        try {
            return $this->provider($batch->provider)->releaseImages($batch);
        } catch (\Throwable) {
            return array_values(array_filter(array_map(static fn (ProviderImage $i) => $i->remoteName, $batch->images)));
        }
    }

    public function generate(StructuredRequest $request): StructuredResponse
    {
        return $this->provider($this->providerName)->generate($request);
    }

    private function provider(string $name): StructuredOutputClient
    {
        if (!$this->providers->has($name)) {
            throw new AiNotConfiguredException(\sprintf('Unknown AI provider "%s".', $name));
        }

        return $this->providers->get($name);
    }
}
