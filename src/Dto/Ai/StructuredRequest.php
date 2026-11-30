<?php

namespace App\Dto\Ai;

final readonly class StructuredRequest
{
    /**
     * @param array<string, mixed> $schema JSON Schema the answer must conform to
     */
    public function __construct(
        public string $stage,
        public string $model,
        public string $systemInstruction,
        public string $prompt,
        public array $schema,
        public ?ImageBatch $images = null,
        public ?float $temperature = null,
        public ?int $maxOutputTokens = null,
    ) {
    }

    public function withPrompt(string $prompt): self
    {
        return new self($this->stage, $this->model, $this->systemInstruction, $prompt, $this->schema, $this->images, $this->temperature, $this->maxOutputTokens);
    }
}
