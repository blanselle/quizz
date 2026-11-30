<?php

namespace App\Service;

use App\Enum\GradeLevel;
use App\Enum\SchoolStage;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Loads the versioned prompts and JSON schemas stored in prompts/.
 */
final class PromptLibrary
{
    public function __construct(
        #[Autowire('%kernel.project_dir%/prompts')]
        private readonly string $directory,
    ) {
    }

    /**
     * @param array<string, scalar> $variables replaces {{name}} placeholders
     * @param GradeLevel|null       $grade     fills {{gradeLevel}}, {{stage}} and {{style}}: the language rules of its school stage
     */
    public function system(string $name, array $variables = [], ?GradeLevel $grade = null): string
    {
        $prompt = $this->read(\sprintf('%s.system.md', $name));

        if (null !== $grade) {
            $variables += [
                'gradeLevel' => $grade->label(),
                'stage' => $grade->stage()->label(),
                'style' => str_contains($prompt, '{{style}}') ? trim($this->style($grade->stage())) : '',
            ];
        }

        foreach ($variables as $key => $value) {
            $prompt = str_replace('{{'.$key.'}}', (string) $value, $prompt);
        }

        return $prompt;
    }

    /**
     * The language rules for a school stage (vocabulary, length, tone).
     */
    public function style(SchoolStage $stage): string
    {
        return $this->read(\sprintf('style.%s.md', $stage->value));
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(string $name): array
    {
        return json_decode($this->read(\sprintf('%s.schema.json', $name)), true, 512, \JSON_THROW_ON_ERROR);
    }

    /**
     * Identifies the exact prompt (+ language rules when the prompt uses them) + schema used,
     * so that every stored call can be traced back to it.
     */
    public function version(string $name, ?GradeLevel $grade = null): string
    {
        $system = $this->read($name.'.system.md');
        $style = null !== $grade && str_contains($system, '{{style}}') ? $this->style($grade->stage()) : '';

        return \sprintf('%s@%s', $name, substr(hash('sha256', $system.$style.$this->read($name.'.schema.json')), 0, 8));
    }

    private function read(string $file): string
    {
        $content = file_get_contents($this->directory.'/'.$file);
        if (false === $content) {
            throw new \RuntimeException(\sprintf('Prompt file "%s" is missing.', $file));
        }

        return $content;
    }
}
