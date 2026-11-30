<?php

namespace App\Service;

use App\Exception\AiInvalidOutputException;
use Symfony\Component\Serializer\Exception\ExceptionInterface as SerializerException;
use Symfony\Component\Serializer\Exception\PartialDenormalizationException;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Turns what a model produced into a validated DTO, or says precisely what is wrong with it.
 */
final readonly class AiOutputMapper
{
    public function __construct(
        private DenormalizerInterface $denormalizer,
        private ValidatorInterface $validator,
    ) {
    }

    /**
     * @template T of object
     *
     * @param array<string, mixed> $data
     * @param class-string<T>      $class
     *
     * @return T
     */
    public function map(array $data, string $class): object
    {
        try {
            $object = $this->denormalizer->denormalize($data, $class, 'json', ['collect_denormalization_errors' => true]);
        } catch (PartialDenormalizationException $e) {
            $errors = [];
            foreach ($e->getNotNormalizableValueErrors() as $error) {
                $errors[] = \sprintf('%s : %s', $error->getPath() ?? '(racine)', $error->getMessage());
            }

            throw new AiInvalidOutputException('The AI output has the wrong structure.', $errors, $e);
        } catch (SerializerException $e) {
            throw new AiInvalidOutputException('The AI output has the wrong structure.', [$e->getMessage()], $e);
        }

        $violations = $this->validator->validate($object);
        if (\count($violations) > 0) {
            $errors = [];
            foreach ($violations as $violation) {
                $errors[] = \sprintf('%s : %s', $violation->getPropertyPath(), $violation->getMessage());
            }

            throw new AiInvalidOutputException('The AI output is invalid.', $errors);
        }

        return $object;
    }
}
