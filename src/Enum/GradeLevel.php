<?php

namespace App\Enum;

/**
 * The school year the lesson is taught in, given by the client. It drives the language of the quiz.
 */
enum GradeLevel: string
{
    /** The values the API accepts, usable in attributes (which cannot call functions). */
    public const array VALUES = ['cp', 'ce1', 'ce2', 'cm1', 'cm2', '6e', '5e', '4e', '3e', '2nde', '1ere', 'terminale'];

    case Cp = 'cp';
    case Ce1 = 'ce1';
    case Ce2 = 'ce2';
    case Cm1 = 'cm1';
    case Cm2 = 'cm2';
    case Sixieme = '6e';
    case Cinquieme = '5e';
    case Quatrieme = '4e';
    case Troisieme = '3e';
    case Seconde = '2nde';
    case Premiere = '1ere';
    case Terminale = 'terminale';

    /**
     * Reads what a client sent, tolerating case, accents and the usual spellings ("6ème", "1ère").
     */
    public static function fromInput(mixed $input): ?self
    {
        if (!\is_string($input)) {
            return null;
        }

        $value = mb_strtolower(trim($input));
        $value = strtr($value, ['è' => 'e', 'é' => 'e', 'ê' => 'e']);
        $value = preg_replace('/^(\d)(?:eme|e)$/', '$1e', $value) ?? $value;
        $value = preg_replace('/^1(?:ere|re)$/', '1ere', $value) ?? $value;
        $value = 'seconde' === $value ? '2nde' : $value;
        $value = 'premiere' === $value ? '1ere' : $value;

        return self::tryFrom($value);
    }

    public function label(): string
    {
        return match ($this) {
            self::Cp => 'CP',
            self::Ce1 => 'CE1',
            self::Ce2 => 'CE2',
            self::Cm1 => 'CM1',
            self::Cm2 => 'CM2',
            self::Sixieme => '6e',
            self::Cinquieme => '5e',
            self::Quatrieme => '4e',
            self::Troisieme => '3e',
            self::Seconde => '2nde',
            self::Premiere => '1ère',
            self::Terminale => 'Terminale',
        };
    }

    public function stage(): SchoolStage
    {
        return match ($this) {
            self::Cp, self::Ce1, self::Ce2, self::Cm1, self::Cm2 => SchoolStage::Primary,
            self::Sixieme, self::Cinquieme, self::Quatrieme, self::Troisieme => SchoolStage::Middle,
            self::Seconde, self::Premiere, self::Terminale => SchoolStage::High,
        };
    }
}
