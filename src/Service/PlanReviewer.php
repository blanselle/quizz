<?php

namespace App\Service;

use App\Dto\Analysis\LessonAnalysis;
use App\Dto\Plan\PlannedQuestion;
use App\Dto\Plan\PlanReview;
use App\Dto\Plan\QuizPlan;
use App\Exception\AiInvalidOutputException;
use App\Util\TextNormalizer;

/**
 * Checks a quiz plan against the lesson it was built from, in code: a model's own claim that it
 * "verified" something is worth nothing.
 */
final class PlanReviewer
{
    public function review(QuizPlan $plan, LessonAnalysis $lesson, int $maxQuestions): PlanReview
    {
        $ids = array_map(static fn (PlannedQuestion $q) => $q->id, $plan->questions);
        $duplicates = array_keys(array_filter(array_count_values($ids), static fn (int $n) => $n > 1));
        if ([] !== $duplicates) {
            throw new AiInvalidOutputException('The quiz plan is inconsistent.', [\sprintf('questions : identifiants en double (%s).', implode(', ', $duplicates))]);
        }

        $knownSources = $lesson->sourceIds();
        $searchable = $lesson->searchableText();
        $notes = [];
        $kept = [];

        foreach ($plan->questions as $question) {
            $sourceIds = array_values(array_intersect($question->sourceIds, $knownSources));
            if ([] === $sourceIds) {
                $notes[] = \sprintf('%s retirée : aucune source connue.', $question->id);
                continue;
            }

            $evidence = [];
            foreach ($question->evidence as $item) {
                if (TextNormalizer::contains($searchable, $item->quote)) {
                    $evidence[] = $item;
                } else {
                    $notes[] = \sprintf('%s : extrait introuvable dans le cours, ignoré (« %s »).', $question->id, mb_substr($item->quote, 0, 80));
                }
            }
            if ([] === $evidence) {
                $notes[] = \sprintf('%s retirée : aucun extrait vérifiable.', $question->id);
                continue;
            }

            $kept[] = new PlannedQuestion($question->id, $question->priority, $question->theme, $question->objective, $question->evaluationType, $sourceIds, $evidence);
        }

        if (\count($kept) > $maxQuestions) {
            $kept = $this->trim($kept, $maxQuestions, $notes);
        }

        if ([] === $kept) {
            throw new AiInvalidOutputException('The quiz plan has no usable question.', ['questions : aucune question exploitable (sources inconnues ou extraits introuvables dans l\'analyse).']);
        }

        $reviewed = new QuizPlan($plan->inventory, $kept, $plan->skippedSources);

        return new PlanReview($reviewed, $notes, $this->warnings($reviewed, $lesson));
    }

    /**
     * Keeps the "core" questions first, then fills with extensions, and restores the pedagogical order.
     *
     * @param list<PlannedQuestion> $questions
     * @param list<string>          $notes
     *
     * @return list<PlannedQuestion>
     */
    private function trim(array $questions, int $max, array &$notes): array
    {
        $ranked = $questions;
        usort($ranked, static fn (PlannedQuestion $a, PlannedQuestion $b) => ('core' === $a->priority ? 0 : 1) <=> ('core' === $b->priority ? 0 : 1));
        $keptIds = array_map(static fn (PlannedQuestion $q) => $q->id, \array_slice($ranked, 0, $max));

        foreach ($questions as $question) {
            if (!\in_array($question->id, $keptIds, true)) {
                $notes[] = \sprintf('%s retirée : au-delà du maximum de %d questions.', $question->id, $max);
            }
        }

        return array_values(array_filter($questions, static fn (PlannedQuestion $q) => \in_array($q->id, $keptIds, true)));
    }

    /**
     * @return list<string>
     */
    private function warnings(QuizPlan $plan, LessonAnalysis $lesson): array
    {
        $covered = [];
        foreach ($plan->questions as $question) {
            foreach ($question->sourceIds as $sourceId) {
                $covered[$sourceId] = true;
            }
        }

        $skipped = [];
        foreach ($plan->skippedSources as $source) {
            $skipped[$source->sourceId] = $source->reason;
        }

        $warnings = [];
        foreach ($lesson->concepts as $concept) {
            if ('essential' === $concept->importance && !isset($covered[$concept->id]) && !isset($skipped[$concept->id])) {
                $warnings[] = \sprintf('La notion « %s » n\'est évaluée par aucune question.', $concept->name);
            }
        }

        $titles = [];
        foreach ($lesson->concepts as $concept) {
            $titles[$concept->id] = $concept->name;
        }
        foreach ($lesson->visualDocuments as $document) {
            $titles[$document->id] = '' !== $document->title ? $document->title : $document->description;
        }
        foreach ($skipped as $sourceId => $reason) {
            if (isset($titles[$sourceId])) {
                $warnings[] = \sprintf('« %s » n\'a pas pu servir de base à une question : %s', $titles[$sourceId], $reason);
            }
        }

        return $warnings;
    }
}
