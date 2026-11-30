<?php

namespace App\Service;

use App\Dto\Ai\ImageBatch;
use App\Dto\Ai\StructuredRequest;
use App\Dto\Analysis\Concept;
use App\Dto\Analysis\ExtractionWarning;
use App\Dto\Analysis\LessonAnalysis;
use App\Dto\Analysis\PageAnalysis;
use App\Dto\Analysis\TableData;
use App\Dto\Analysis\VisualDocument;
use App\Entity\QuizGeneration;
use App\Exception\AiInvalidOutputException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Stage 1: reads the photos and extracts a faithful, structured view of the lesson.
 */
final readonly class LessonAnalyzer
{
    private const STAGE = 'analysis';

    public function __construct(
        private StageRunner $runner,
        private PromptLibrary $prompts,
        private AiOutputMapper $mapper,
        #[Autowire('%env(AI_MODEL_ANALYZE)%')]
        private string $model,
    ) {
    }

    public function analyze(QuizGeneration $generation, ImageBatch $images): LessonAnalysis
    {
        $request = new StructuredRequest(
            self::STAGE,
            $this->model,
            $this->prompts->system(self::STAGE),
            \sprintf('Voici %d photo(s) de pages de cours, dans l\'ordre. Analyse-les selon tes consignes.', \count($images->images)),
            $this->prompts->schema(self::STAGE),
            $images,
            0.1,
            16384,
        );

        return $this->runner->run($generation, $request, $this->prompts->version(self::STAGE), function (array $data, bool $isLastAttempt) use ($images): LessonAnalysis {
            $lesson = $this->mapper->map($data, LessonAnalysis::class);

            return $this->check($lesson, \count($images->images), $isLastAttempt);
        });
    }

    /**
     * Cross-checks the analysis against the photos that were sent. A page that yielded nothing means
     * something was skipped: the model is asked again once, then the gap is reported to the user.
     */
    private function check(LessonAnalysis $lesson, int $pageCount, bool $isLastAttempt): LessonAnalysis
    {
        $errors = [];

        $conceptIds = array_map(static fn (Concept $c) => $c->id, $lesson->concepts);
        if (\count($conceptIds) !== \count(array_unique($conceptIds))) {
            $errors[] = 'concepts : les identifiants (c1, c2...) doivent être uniques.';
        }

        $documentIds = array_map(static fn (VisualDocument $d) => $d->id, $lesson->visualDocuments);
        if (\count($documentIds) !== \count(array_unique($documentIds))) {
            $errors[] = 'visualDocuments : les identifiants (v1, v2...) doivent être uniques.';
        }

        if ($lesson->containsLessonContent && [] === $lesson->concepts && [] === $lesson->visualDocuments) {
            $errors[] = 'containsLessonContent vaut true mais aucune notion ni aucun document visuel n\'a été extrait.';
        }

        if ([] !== $errors) {
            throw new AiInvalidOutputException('The lesson analysis is inconsistent.', $errors);
        }

        if (!$lesson->containsLessonContent) {
            return $lesson;
        }

        $described = array_map(static fn (PageAnalysis $p) => $p->page, $lesson->pages);
        $missing = [];
        foreach (range(1, $pageCount) as $page) {
            if (!\in_array($page, $described, true)) {
                $missing[$page] = \sprintf('pages : la page %d n\'est pas décrite (il y a %d photos).', $page, $pageCount);
            }
        }

        $covered = [];
        foreach ($lesson->concepts as $concept) {
            foreach ($concept->pages as $page) {
                $covered[$page] = true;
            }
        }
        foreach ($lesson->visualDocuments as $document) {
            $covered[$document->page] = true;
        }
        foreach ($lesson->pages as $page) {
            if ('other' !== $page->kind && !isset($covered[$page->page])) {
                $missing[$page->page] = \sprintf('La page %d (%s) ne donne aucune notion ni aucun document visuel. Relis-la entièrement : tous ses paragraphes, tableaux, graphiques et schémas, même si la photo est à l\'envers.', $page->page, [] !== $page->topics ? implode(' ; ', $page->topics) : $page->kind);
            }
        }

        $malformed = $this->malformedTables($lesson);
        if ([] === $missing && [] === $malformed) {
            return $lesson;
        }

        $repaired = $this->repair($lesson, array_keys($missing), array_keys($malformed));
        if (!$isLastAttempt) {
            throw new AiInvalidOutputException('The lesson analysis has gaps.', [...array_values($malformed), ...array_values($missing)], partial: $repaired);
        }

        return $repaired;
    }

    /**
     * A row with more or fewer cells than the table has headers means a column was dropped or shifted:
     * the values would then be attached to the wrong labels.
     *
     * @return array<string, string> document id => what is wrong
     */
    private function malformedTables(LessonAnalysis $lesson): array
    {
        $errors = [];
        foreach ($lesson->visualDocuments as $document) {
            $columns = \count($document->table->headers);
            foreach ($document->table->rows as $index => $row) {
                if (\count($row->cells) !== $columns) {
                    $errors[$document->id] = \sprintf('%s : la ligne %d a %d cellules pour %d en-têtes. Recopie toutes les colonnes, y compris la première (libellés de lignes) : chaque ligne doit avoir autant de cellules que d\'en-têtes.', $document->id, $index + 1, \count($row->cells), $columns);
                    break;
                }
            }
        }

        return $errors;
    }

    /**
     * Makes the analysis safe to use as is: a malformed table is dropped (its values would be attached to
     * the wrong labels), and every gap is reported to the user.
     *
     * @param list<int>    $pages       pages that yielded nothing
     * @param list<string> $documentIds documents whose table is malformed
     */
    private function repair(LessonAnalysis $lesson, array $pages, array $documentIds): LessonAnalysis
    {
        $warnings = array_map(
            static fn (int $page) => new ExtractionWarning($page, 'Le contenu de cette page n\'a pas pu être extrait. Photographiez-la à nouveau, bien à plat, dans le bon sens et en pleine lumière.'),
            $pages,
        );

        $documents = [];
        foreach ($lesson->visualDocuments as $document) {
            if (!\in_array($document->id, $documentIds, true)) {
                $documents[] = $document;
                continue;
            }

            $warnings[] = new ExtractionWarning($document->page, \sprintf('Le tableau « %s » n\'a pas pu être recopié correctement : il n\'est pas utilisé pour les questions.', $document->title));
            $documents[] = new VisualDocument($document->id, $document->kind, $document->title, $document->page, $document->description, false, new TableData([], []), $document->keyInformation);
        }

        return $lesson->withVisualDocuments($documents)->withExtraWarnings($warnings);
    }
}
