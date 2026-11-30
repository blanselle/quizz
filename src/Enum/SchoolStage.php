<?php

namespace App\Enum;

/**
 * How demanding the language of a quiz can be. The limits are checked in code on the written questions.
 */
enum SchoolStage: string
{
    case Primary = 'primary';
    case Middle = 'middle';
    case High = 'high';

    public function label(): string
    {
        return match ($this) {
            self::Primary => 'école primaire',
            self::Middle => 'collège',
            self::High => 'lycée',
        };
    }

    /** Longest question, in words, before it is judged too heavy for the pupils. */
    public function maxQuestionWords(): int
    {
        return match ($this) {
            self::Primary => 20,
            self::Middle => 30,
            self::High => 45,
        };
    }

    /** Longest answer, in words. */
    public function maxAnswerWords(): int
    {
        return match ($this) {
            self::Primary => 12,
            self::Middle => 18,
            self::High => 25,
        };
    }

    /** Whether the adult-sounding words and connectors of the formal word list are refused. */
    public function refusesFormalWording(): bool
    {
        return self::High !== $this;
    }

    /** Extra words a question may use when it has to carry data copied from a table or a graph. */
    public function dataAllowanceWords(): int
    {
        return 25;
    }
}
