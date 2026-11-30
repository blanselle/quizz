<?php

namespace App\Tests\Unit\Util;

use App\Util\TextNormalizer;
use PHPUnit\Framework\TestCase;

final class TextNormalizerTest extends TestCase
{
    public function testIgnoresCaseAccentsPunctuationAndSpacing(): void
    {
        $this->assertSame('etes tres chauds et tres secs', TextNormalizer::normalize("  Étés  très chauds, et très SECS ! "));
        $this->assertSame('l ocean adoucit', TextNormalizer::normalize("L'océan adoucit"));
    }

    public function testFindsAQuoteInsideALongerText(): void
    {
        $document = 'Il fait chaud toute l\'année. Les rayons du soleil frappent la terre perpendiculairement.';

        $this->assertTrue(TextNormalizer::contains($document, 'RAYONS du soleil frappent la terre perpendiculairement'));
        $this->assertTrue(TextNormalizer::contains($document, 'Il fait chaud toute l\'annee'));
    }

    public function testDoesNotMatchPartialWordsNorInventedQuotes(): void
    {
        $this->assertFalse(TextNormalizer::contains('Les climats océaniques', 'climat'));
        $this->assertFalse(TextNormalizer::contains('Il fait chaud', 'Il fait très chaud'));
        $this->assertFalse(TextNormalizer::contains('Il fait chaud', '  ...  '));
    }
}
