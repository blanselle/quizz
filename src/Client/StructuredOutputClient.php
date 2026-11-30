<?php

namespace App\Client;

use App\Dto\Ai\ImageBatch;
use App\Dto\Ai\ImageData;
use App\Dto\Ai\StructuredRequest;
use App\Dto\Ai\StructuredResponse;

/**
 * What a provider has to implement to generate schema-constrained JSON, possibly from images.
 * Everything provider-specific (file upload, wire format, error codes) stays behind it.
 */
interface StructuredOutputClient
{
    public function name(): string;

    /**
     * Makes the images available to the provider. The batch must be released with releaseImages().
     *
     * @param list<ImageData> $images
     */
    public function uploadImages(array $images): ImageBatch;

    /**
     * Deletes what uploadImages() left at the provider. A file that is already gone counts as deleted.
     * Never throws: it returns the remote names it could NOT delete, so that they can be purged later.
     *
     * @return list<string>
     */
    public function releaseImages(ImageBatch $batch): array;

    /**
     * @throws Exception\AiException
     */
    public function generate(StructuredRequest $request): StructuredResponse;
}
