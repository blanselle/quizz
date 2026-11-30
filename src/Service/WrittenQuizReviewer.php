<?php

namespace App\Service;

use App\Dto\Plan\PlannedQuestion;
use App\Dto\Plan\QuizPlan;
use App\Dto\Writing\WrittenQuestion;
use App\Dto\Writing\WrittenQuiz;
use App\Dto\Writing\WrittenQuizReview;
use App\Enum\SchoolStage;
use App\Exception\AiInvalidOutputException;
use App\Util\TextNormalizer;

/**
 * Checks written questions in code. The rules a model keeps breaking despite the prompt live here.
 *
 * Two kinds of problem: a "hard" one makes a question unusable (it is dropped on the last attempt),
 * a "style" one (too long, too formal) only makes it heavier for the pupils (it is kept, but the model
 * is asked once to fix it).
 */
final class WrittenQuizReviewer
{
    private const SUPPORT_NOUNS = 'document|documents|carte|cartes|tableau|tableaux|schema|schemas|graphique|graphiques|diagramme|diagrammes|image|images|photo|photos|illustration|illustrations|frise';

    /** Questions or explanations that point to something the pupil does not have in front of them. */
    private const SUPPORT_REFERENCE = '/\b(?:d apres|selon|sur|dans|avec|en observant|en regardant) (?:le|la|les|l|ce|cette|ces|un|une) (?:\w+ )?(?:'.self::SUPPORT_NOUNS.')\b(?! periodique)|\ba partir (?:du|de la|des|de l|d un|d une) (?:\w+ )?(?:'.self::SUPPORT_NOUNS.')\b(?! periodique)|\bci (?:dessus|dessous)\b|\b(?:regarde|observe|observez|observons)\b/';

    /** "Which one does the course mention": it tests what was read, not what is known. */
    private const META_QUESTION = '/\b(?:mentionn\w+|cite[es]?|evoque[es]?) dans\b|\blequel est (?:explicitement )?(?:mentionn|cite)/';

    private const VAGUE_OPTION = '/\btoutes les reponses\b|\baucune de ces reponses\b|\bles deux premieres\b|\bles deux dernieres\b|\btoutes ces reponses\b/';

    /** Adult-sounding words and connectors, refused for primary and middle school. */
    private const FORMAL_WORDING = '/\b(?:caracteris\w*|specifique\w*|concernant|principalement|notamment|explicitement|exclusivement|essentiellement|particularites?|traits? principa\w*|en raison de|au niveau de|afin de|tandis que|ainsi que|se distingu\w*|relatifs?|relatives?|toutefois|cependant|neanmoins)\b/';

    private const TWO_QUESTIONS = '/\bet (?:quel|quelle|quels|quelles|comment|pourquoi|combien)\b/';

    /**
     * @param bool $isLastAttempt when false, any problem is reported so that the model can fix it;
     *                            when true, unusable questions are dropped and the rest is kept
     */
    public function review(WrittenQuiz $written, QuizPlan $plan, SchoolStage $stage, bool $isLastAttempt): WrittenQuizReview
    {
        $problems = [];
        $styleProblems = [];
        $warnings = [];

        $skipped = [];
        foreach ($written->skipped as $item) {
            $skipped[$item->planId] = $item->reason;
        }

        $seen = [];
        $valid = [];
        foreach ($written->questions as $question) {
            $planned = $plan->question($question->planId);
            if (null === $planned) {
                $problems[] = \sprintf('%s : planId absent du plan.', $question->planId);
                continue;
            }
            if (isset($seen[$question->planId])) {
                $problems[] = \sprintf('%s : question écrite plusieurs fois.', $question->planId);
                continue;
            }
            $seen[$question->planId] = true;

            if (isset($skipped[$question->planId])) {
                $problems[] = \sprintf('%s : présent à la fois dans questions et dans skipped.', $question->planId);
                continue;
            }

            foreach ($this->styleProblemsOf($question, $planned, $stage) as $problem) {
                $styleProblems[] = \sprintf('%s : %s', $question->planId, $problem);
            }

            $hard = $this->hardProblemsOf($question);
            if ([] !== $hard) {
                foreach ($hard as $problem) {
                    $problems[] = \sprintf('%s : %s', $question->planId, $problem);
                }
                continue;
            }

            $valid[$question->planId] = $question;
        }

        foreach ($plan->questions as $planned) {
            if (!isset($seen[$planned->id]) && !isset($skipped[$planned->id])) {
                $problems[] = \sprintf('%s : ni dans questions ni dans skipped.', $planned->id);
            }
        }

        if ([] !== [...$problems, ...$styleProblems] && !$isLastAttempt) {
            throw new AiInvalidOutputException('The written quiz does not satisfy the rules.', [...$problems, ...$styleProblems]);
        }

        $notes = [...$problems, ...$styleProblems];
        foreach ($skipped as $planId => $reason) {
            if (null !== $plan->question($planId)) {
                $notes[] = \sprintf('%s non écrite : %s', $planId, $reason);
                $warnings[] = \sprintf('Une question sur « %s » n\'a pas pu être écrite de façon fiable : %s', $plan->question($planId)->theme, $reason);
            }
        }

        $ordered = [];
        foreach ($plan->questions as $planned) {
            if (isset($valid[$planned->id])) {
                $ordered[] = $valid[$planned->id];
            } elseif (!isset($skipped[$planned->id])) {
                $warnings[] = \sprintf('Une question sur « %s » n\'a pas pu être écrite de façon fiable.', $planned->theme);
            }
        }

        if ([] === $ordered) {
            throw new AiInvalidOutputException('The written quiz has no usable question.', ['questions : aucune question exploitable.']);
        }

        return new WrittenQuizReview($ordered, $notes, $warnings);
    }

    /**
     * What makes a question unusable.
     *
     * @return list<string>
     */
    private function hardProblemsOf(WrittenQuestion $question): array
    {
        $problems = [];
        $options = [$question->correctAnswer, ...$question->distractors];

        $normalized = array_map(TextNormalizer::normalize(...), $options);
        if (\count(array_unique($normalized)) !== \count($normalized)) {
            $problems[] = 'deux propositions sont identiques.';
        }

        foreach ($options as $option) {
            if (1 === preg_match(self::VAGUE_OPTION, TextNormalizer::normalize($option))) {
                $problems[] = \sprintf('proposition interdite (« %s »).', $option);
            }
        }

        foreach (['l\'énoncé' => $question->text, 'l\'explication' => $question->explanation] as $where => $text) {
            if (1 === preg_match(self::SUPPORT_REFERENCE, TextNormalizer::normalize($text))) {
                $problems[] = \sprintf('%s renvoie à un support (document, carte, schéma, tableau...) que l\'élève n\'a pas : recopie les données dans l\'énoncé, et n\'y fais pas référence dans l\'explication.', $where);
            }
        }

        if (1 === preg_match(self::META_QUESTION, TextNormalizer::normalize($question->text))) {
            $problems[] = 'l\'énoncé demande ce que le cours « mentionne » ou « cite » : teste une connaissance, pas la lecture du cours.';
        }

        return $problems;
    }

    /**
     * What makes a question heavier than the pupils can read.
     *
     * @return list<string>
     */
    private function styleProblemsOf(WrittenQuestion $question, PlannedQuestion $planned, SchoolStage $stage): array
    {
        $problems = [];

        $allowed = $stage->maxQuestionWords() + ('dataInterpretation' === $planned->evaluationType ? $stage->dataAllowanceWords() : 0);
        $words = $this->wordCount($question->text);
        if ($words > $allowed) {
            $problems[] = \sprintf('énoncé trop long (%d mots, %d au maximum pour %s) : raccourcis-le.', $words, $allowed, $stage->label());
        }

        foreach ([$question->correctAnswer, ...$question->distractors] as $option) {
            if ($this->wordCount($option) > $stage->maxAnswerWords()) {
                $problems[] = \sprintf('proposition trop longue (« %s », %d mots au maximum pour %s).', $option, $stage->maxAnswerWords(), $stage->label());
            }
        }

        if (substr_count($question->text, '?') > 1 || 1 === preg_match(self::TWO_QUESTIONS, TextNormalizer::normalize($question->text))) {
            $problems[] = 'l\'énoncé pose deux questions en une : une seule idée par question.';
        }

        if ($stage->refusesFormalWording()) {
            $text = implode(' ', [$question->text, $question->explanation, $question->correctAnswer, ...$question->distractors]);
            if (1 === preg_match(self::FORMAL_WORDING, TextNormalizer::normalize($text), $match)) {
                $problems[] = \sprintf('mot trop soutenu pour %s (« %s ») : utilise des mots de tous les jours.', $stage->label(), $match[0]);
            }
        }

        return $problems;
    }

    private function wordCount(string $text): int
    {
        return \count(preg_split('/\s+/u', trim($text), -1, \PREG_SPLIT_NO_EMPTY) ?: []);
    }
}
