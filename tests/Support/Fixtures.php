<?php

namespace App\Tests\Support;

/**
 * Valid stage outputs, shaped like what the models return, for a small geography lesson.
 */
final class Fixtures
{
    /**
     * @return array<string, mixed>
     */
    public static function lesson(): array
    {
        return [
            'containsLessonContent' => true,
            'title' => 'Les zones climatiques',
            'subject' => 'Géographie',
            'summary' => 'La leçon présente les zones climatiques et les climats.',
            'pages' => [
                ['page' => 1, 'kind' => 'lesson', 'legibility' => 'good', 'topics' => ['Zone chaude', 'Climat méditerranéen']],
                ['page' => 2, 'kind' => 'exercise', 'legibility' => 'good', 'topics' => ['Diagramme de Marseille']],
            ],
            'sections' => [['title' => 'Les zones', 'summary' => 'Trois grandes zones.']],
            'concepts' => [
                [
                    'id' => 'c1', 'name' => 'Zone chaude', 'importance' => 'essential', 'pages' => [1],
                    'description' => 'Zone autour de l\'équateur, entre les tropiques du Cancer et du Capricorne.',
                    'keyFacts' => [
                        ['text' => 'Les rayons du soleil frappent la terre perpendiculairement', 'highlighted' => true],
                        ['text' => 'Il fait chaud toute l\'année', 'highlighted' => false],
                    ],
                    'examples' => [], 'relatedConceptIds' => ['c2'],
                ],
                [
                    'id' => 'c2', 'name' => 'Climat méditerranéen', 'importance' => 'essential', 'pages' => [1],
                    'description' => 'Climat situé surtout autour de la mer Méditerranée.',
                    'keyFacts' => [
                        ['text' => 'Étés très chauds et très secs', 'highlighted' => true],
                        ['text' => 'Hivers doux', 'highlighted' => false],
                    ],
                    'examples' => ['Marseille'], 'relatedConceptIds' => ['c1'],
                ],
            ],
            'visualDocuments' => [[
                'id' => 'v1', 'kind' => 'table', 'title' => 'Diagramme ombrothermique de Marseille', 'page' => 2,
                'description' => 'Températures et précipitations mensuelles de Marseille', 'dataComplete' => true,
                'table' => ['headers' => ['Mois', 'T (°C)', 'P (mm)'], 'rows' => [['cells' => ['Juillet', '23', '11']], ['cells' => ['Octobre', '15', '76']]]],
                'keyInformation' => ['Juillet : 23 °C et 11 mm'],
            ]],
            'studentAnswers' => [['page' => 2, 'text' => 'méditerranéen']],
            'extractionWarnings' => [['page' => 2, 'message' => 'La carte est coloriée, sa légende est coupée.']],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function plan(): array
    {
        return [
            'inventory' => [
                ['sourceId' => 'c1', 'importance' => 'essential', 'questionIds' => ['q1']],
                ['sourceId' => 'c2', 'importance' => 'essential', 'questionIds' => ['q2']],
                ['sourceId' => 'v1', 'importance' => 'secondary', 'questionIds' => ['q3']],
            ],
            'questions' => [
                [
                    'id' => 'q1', 'priority' => 'core', 'theme' => 'Zone chaude', 'objective' => 'Connaître l\'orientation des rayons du soleil dans la zone chaude.',
                    'evaluationType' => 'recall', 'sourceIds' => ['c1'],
                    'evidence' => [['sourceId' => 'c1', 'quote' => 'Les rayons du soleil frappent la terre perpendiculairement']],
                ],
                [
                    'id' => 'q2', 'priority' => 'core', 'theme' => 'Climat méditerranéen', 'objective' => 'Caractériser les étés du climat méditerranéen.',
                    'evaluationType' => 'understanding', 'sourceIds' => ['c2'],
                    'evidence' => [['sourceId' => 'c2', 'quote' => 'Étés très chauds et très secs']],
                ],
                [
                    'id' => 'q3', 'priority' => 'extension', 'theme' => 'Diagramme de Marseille', 'objective' => 'Reconnaître le climat à partir de relevés.',
                    'evaluationType' => 'dataInterpretation', 'sourceIds' => ['v1', 'c2'],
                    'evidence' => [['sourceId' => 'v1', 'quote' => 'Juillet : 23 °C et 11 mm']],
                ],
            ],
            'skippedSources' => [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function written(): array
    {
        return [
            'questions' => [
                [
                    'planId' => 'q1', 'text' => 'Dans la zone chaude, comment les rayons du soleil frappent-ils la Terre ?',
                    'correctAnswer' => 'Perpendiculairement', 'distractors' => ['Très obliquement', 'Seulement en été', 'Une seule fois par an'],
                    'explanation' => 'Dans la zone chaude, les rayons arrivent bien droit : il fait chaud toute l\'année.',
                ],
                [
                    'planId' => 'q2', 'text' => 'Comment sont les étés dans le climat méditerranéen ?',
                    'correctAnswer' => 'Très chauds et très secs', 'distractors' => ['Frais et humides', 'Froids et neigeux', 'Doux avec beaucoup de pluie'],
                    'explanation' => 'Le climat méditerranéen a des étés très chauds et très secs.',
                ],
                [
                    'planId' => 'q3', 'text' => 'À Marseille, en juillet, il fait 23 °C et il tombe 11 mm de pluie. Quel climat cela illustre-t-il ?',
                    'correctAnswer' => 'Méditerranéen', 'distractors' => ['Océanique', 'Continental', 'Polaire'],
                    'explanation' => 'Chaud et sec en été : c\'est le climat méditerranéen.',
                ],
            ],
            'skipped' => [],
        ];
    }
}
