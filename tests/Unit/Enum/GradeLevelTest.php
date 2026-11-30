<?php

namespace App\Tests\Unit\Enum;

use App\Enum\GradeLevel;
use App\Enum\SchoolStage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GradeLevelTest extends TestCase
{
    public function testTheListOfAcceptedValuesMatchesTheCases(): void
    {
        $this->assertSame(array_map(static fn (GradeLevel $g) => $g->value, GradeLevel::cases()), GradeLevel::VALUES);
        $this->assertCount(12, GradeLevel::VALUES);
    }

    /**
     * @return iterable<string, array{mixed, ?GradeLevel}>
     */
    public static function inputs(): iterable
    {
        yield 'exact' => ['cm2', GradeLevel::Cm2];
        yield 'upper case' => ['CM2', GradeLevel::Cm2];
        yield 'spaces' => ['  Ce1 ', GradeLevel::Ce1];
        yield 'sixieme' => ['6e', GradeLevel::Sixieme];
        yield 'sixieme eme' => ['6ème', GradeLevel::Sixieme];
        yield 'sixieme eme no accent' => ['6EME', GradeLevel::Sixieme];
        yield 'premiere accent' => ['1ère', GradeLevel::Premiere];
        yield 'premiere short' => ['1re', GradeLevel::Premiere];
        yield 'premiere word' => ['Première', GradeLevel::Premiere];
        yield 'seconde word' => ['seconde', GradeLevel::Seconde];
        yield 'terminale' => ['Terminale', GradeLevel::Terminale];
        yield 'unknown' => ['ce9', null];
        yield 'above the baccalaureat' => ['licence', null];
        yield 'empty' => ['', null];
        yield 'null' => [null, null];
        yield 'array' => [['cm2'], null];
        yield 'int' => [6, null];
    }

    #[DataProvider('inputs')]
    public function testReadsWhatClientsSend(mixed $input, ?GradeLevel $expected): void
    {
        $this->assertSame($expected, GradeLevel::fromInput($input));
    }

    public function testEveryLevelBelongsToAStage(): void
    {
        $this->assertSame(SchoolStage::Primary, GradeLevel::Cp->stage());
        $this->assertSame(SchoolStage::Primary, GradeLevel::Cm2->stage());
        $this->assertSame(SchoolStage::Middle, GradeLevel::Sixieme->stage());
        $this->assertSame(SchoolStage::Middle, GradeLevel::Troisieme->stage());
        $this->assertSame(SchoolStage::High, GradeLevel::Seconde->stage());
        $this->assertSame(SchoolStage::High, GradeLevel::Terminale->stage());

        $counts = array_count_values(array_map(static fn (GradeLevel $g) => $g->stage()->value, GradeLevel::cases()));
        $this->assertSame(['primary' => 5, 'middle' => 4, 'high' => 3], $counts);
    }

    public function testLabelsAreReadableByHumans(): void
    {
        $this->assertSame('CM2', GradeLevel::Cm2->label());
        $this->assertSame('1ère', GradeLevel::Premiere->label());
        $this->assertSame('école primaire', GradeLevel::Cm2->stage()->label());
    }

    public function testLanguageLimitsGetLooserWithTheStage(): void
    {
        $this->assertLessThan(SchoolStage::Middle->maxQuestionWords(), SchoolStage::Primary->maxQuestionWords());
        $this->assertLessThan(SchoolStage::High->maxQuestionWords(), SchoolStage::Middle->maxQuestionWords());
        $this->assertLessThan(SchoolStage::High->maxAnswerWords(), SchoolStage::Primary->maxAnswerWords());
        $this->assertTrue(SchoolStage::Primary->refusesFormalWording());
        $this->assertTrue(SchoolStage::Middle->refusesFormalWording());
        $this->assertFalse(SchoolStage::High->refusesFormalWording());
    }
}
