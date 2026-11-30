<?php

namespace App\Tests\Unit\Service;

use App\Enum\GradeLevel;
use App\Enum\SchoolStage;
use App\Service\PromptLibrary;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class PromptLibraryTest extends KernelTestCase
{
    private PromptLibrary $prompts;

    protected function setUp(): void
    {
        $this->prompts = static::getContainer()->get(PromptLibrary::class);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function stages(): iterable
    {
        yield 'analysis' => ['analysis'];
        yield 'plan' => ['plan'];
        yield 'write' => ['write'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('stages')]
    public function testEveryStageHasAPromptAndAValidObjectSchema(string $stage): void
    {
        $this->assertNotSame('', trim($this->prompts->system($stage, ['maxQuestions' => 15], GradeLevel::Cm2)));

        $schema = $this->prompts->schema($stage);
        $this->assertSame('object', $schema['type']);
        $this->assertSame(array_keys($schema['properties']), $schema['required'], 'every property must be required');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('stages')]
    public function testNoPlaceholderIsLeftOnceVariablesAreProvided(string $stage): void
    {
        foreach (GradeLevel::cases() as $grade) {
            $this->assertStringNotContainsString('{{', $this->prompts->system($stage, ['maxQuestions' => 15], $grade));
        }
    }

    public function testReplacesPlaceholders(): void
    {
        $this->assertStringContainsString('Maximum 7 questions', $this->prompts->system('plan', ['maxQuestions' => 7], GradeLevel::Cm2));
    }

    public function testThePlanAndTheWriterAreToldWhoTheyWriteFor(): void
    {
        foreach (['plan', 'write'] as $stage) {
            $prompt = $this->prompts->system($stage, ['maxQuestions' => 15], GradeLevel::Cm2);
            $this->assertStringContainsString('élèves de CM2 (école primaire)', $prompt, $stage);

            $prompt = $this->prompts->system($stage, ['maxQuestions' => 15], GradeLevel::Terminale);
            $this->assertStringContainsString('élèves de Terminale (lycée)', $prompt, $stage);
        }
    }

    public function testTheAnalysisDoesNotKnowTheLevel(): void
    {
        $prompt = $this->prompts->system('analysis', [], GradeLevel::Cm2);

        $this->assertStringNotContainsString('CM2', $prompt);
        $this->assertSame($this->prompts->system('analysis'), $prompt, 'the level must not leak into the reading of the photos');
    }

    public function testTheWriterGetsTheLanguageRulesOfTheStage(): void
    {
        $primary = $this->prompts->system('write', [], GradeLevel::Cm2);
        $middle = $this->prompts->system('write', [], GradeLevel::Troisieme);
        $high = $this->prompts->system('write', [], GradeLevel::Seconde);

        $this->assertStringContainsString('environ 15 mots', $primary);
        $this->assertStringContainsString('Interdit : « se caractériser »', $primary);
        $this->assertStringContainsString('« tu »', $primary);
        $this->assertStringContainsString('environ 20 mots', $middle);
        $this->assertStringContainsString('terminologie du cours', $high);
        $this->assertStringNotContainsString('environ 15 mots', $high);
        $this->assertStringNotContainsString('Interdit : « se caractériser »', $high);
        $this->assertStringNotContainsString($this->prompts->style(SchoolStage::High), $primary);
    }

    public function testThePlanDoesNotCarryTheWritingRules(): void
    {
        $this->assertSame(
            str_replace('CP', 'CM2', $this->prompts->system('plan', ['maxQuestions' => 15], GradeLevel::Cp)),
            $this->prompts->system('plan', ['maxQuestions' => 15], GradeLevel::Cm2),
            'only the name of the level differs inside the same stage',
        );
        $this->assertStringNotContainsString('Langage adapté à l\'élève', $this->prompts->system('plan', ['maxQuestions' => 15], GradeLevel::Cm2));
    }

    public function testTheVersionChangesWithTheContentAndIsStable(): void
    {
        $this->assertSame($this->prompts->version('plan'), $this->prompts->version('plan'));
        $this->assertMatchesRegularExpression('/^plan@[0-9a-f]{8}$/', $this->prompts->version('plan'));
        $this->assertNotSame($this->prompts->version('plan'), $this->prompts->version('write'));
    }

    public function testTheWriterVersionCoversTheLanguageRulesOfTheStage(): void
    {
        $this->assertSame($this->prompts->version('write', GradeLevel::Cm1), $this->prompts->version('write', GradeLevel::Cm2), 'same stage, same rules');
        $this->assertNotSame($this->prompts->version('write', GradeLevel::Cm2), $this->prompts->version('write', GradeLevel::Seconde));
        $this->assertSame($this->prompts->version('plan', GradeLevel::Cm2), $this->prompts->version('plan', GradeLevel::Seconde), 'the plan prompt has no stage-specific rules');
    }

    public function testPromptsAskForFrenchWithAccents(): void
    {
        foreach (['analysis', 'plan', 'write'] as $stage) {
            $this->assertStringContainsString('accents', $this->prompts->system($stage, ['maxQuestions' => 1], GradeLevel::Cm2));
        }
    }
}
