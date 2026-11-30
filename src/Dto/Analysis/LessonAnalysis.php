<?php

namespace App\Dto\Analysis;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * What the analysis stage extracted from the photos.
 */
final readonly class LessonAnalysis
{
    /**
     * @param list<PageAnalysis>     $pages
     * @param list<Section>          $sections
     * @param list<Concept>          $concepts
     * @param list<VisualDocument>   $visualDocuments
     * @param list<StudentAnswer>    $studentAnswers
     * @param list<ExtractionWarning> $extractionWarnings
     */
    public function __construct(
        public bool $containsLessonContent,
        #[Assert\Length(max: 255)]
        public string $title,
        #[Assert\Length(max: 255)]
        public string $subject,
        #[Assert\Length(max: 4000)]
        public string $summary,
        #[Assert\Valid]
        public array $pages,
        #[Assert\Valid]
        public array $sections,
        #[Assert\Valid]
        public array $concepts,
        #[Assert\Valid]
        public array $visualDocuments,
        public array $studentAnswers,
        public array $extractionWarnings,
    ) {
    }

    /**
     * @param list<VisualDocument> $visualDocuments
     */
    public function withVisualDocuments(array $visualDocuments): self
    {
        return new self(
            $this->containsLessonContent,
            $this->title,
            $this->subject,
            $this->summary,
            $this->pages,
            $this->sections,
            $this->concepts,
            $visualDocuments,
            $this->studentAnswers,
            $this->extractionWarnings,
        );
    }

    /**
     * @param list<ExtractionWarning> $warnings
     */
    public function withExtraWarnings(array $warnings): self
    {
        return new self(
            $this->containsLessonContent,
            $this->title,
            $this->subject,
            $this->summary,
            $this->pages,
            $this->sections,
            $this->concepts,
            $this->visualDocuments,
            $this->studentAnswers,
            [...$this->extractionWarnings, ...$warnings],
        );
    }

    /**
     * The only view of the lesson the next stages get. Student answers are left out on purpose:
     * they are not knowledge.
     *
     * @return array<string, mixed>
     */
    public function sourceDocument(): array
    {
        return [
            'title' => $this->title,
            'subject' => $this->subject,
            'summary' => $this->summary,
            'sections' => array_map(static fn (Section $s) => ['title' => $s->title, 'summary' => $s->summary], $this->sections),
            'concepts' => array_map(static fn (Concept $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'description' => $c->description,
                'importance' => $c->importance,
                'keyFacts' => array_map(static fn (KeyFact $f) => ['text' => $f->text, 'highlighted' => $f->highlighted], $c->keyFacts),
                'examples' => $c->examples,
                'relatedConceptIds' => $c->relatedConceptIds,
            ], $this->concepts),
            'visualDocuments' => array_map(static fn (VisualDocument $d) => [
                'id' => $d->id,
                'kind' => $d->kind,
                'title' => $d->title,
                'description' => $d->description,
                'dataComplete' => $d->dataComplete,
                'table' => [
                    'headers' => $d->table->headers,
                    'rows' => array_map(static fn (TableRow $r) => $r->cells, $d->table->rows),
                ],
                'keyInformation' => $d->keyInformation,
            ], $this->visualDocuments),
        ];
    }

    /**
     * Every piece of text a plan quote may legitimately come from.
     */
    public function searchableText(): string
    {
        return (string) json_encode($this->sourceDocument(), \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
    }

    /**
     * @return list<string>
     */
    public function sourceIds(): array
    {
        return [
            ...array_map(static fn (Concept $c) => $c->id, $this->concepts),
            ...array_map(static fn (VisualDocument $d) => $d->id, $this->visualDocuments),
        ];
    }
}
