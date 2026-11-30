<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Quiz;
use App\Entity\User;
use App\Enum\GradeLevel;
use App\Service\ImagePreprocessor;
use App\Service\QuizGenerationPipeline;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * POST /api/quizzes: photos of a lesson (multipart "photos[]") and its school year ("gradeLevel"), quiz out.
 *
 * @implements ProcessorInterface<null, Quiz>
 */
final readonly class GenerateQuizProcessor implements ProcessorInterface
{
    public const MAX_PHOTOS = 10;

    public function __construct(
        private Security $security,
        private ValidatorInterface $validator,
        private QuizGenerationPipeline $pipeline,
        private ImagePreprocessor $imagePreprocessor,
        #[Target('quiz_generation.limiter')]
        private RateLimiterFactoryInterface $limiterFactory,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Quiz
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new AccessDeniedHttpException();
        }

        $request = $context['request'];
        $gradeLevel = GradeLevel::fromInput($request->request->all()['gradeLevel'] ?? null);
        if (null === $gradeLevel) {
            throw new UnprocessableEntityHttpException(\sprintf('The "gradeLevel" field is required. Accepted values: %s.', implode(', ', GradeLevel::VALUES)));
        }

        $photos = $this->photos($request->files->get('photos'));

        $limit = $this->limiterFactory->create((string) $user->getId())->consume();
        if (!$limit->isAccepted()) {
            throw new TooManyRequestsHttpException(max(1, $limit->getRetryAfter()->getTimestamp() - time()), 'Too many quiz generations, retry later.');
        }

        $images = array_map(
            fn (UploadedFile $photo) => $this->imagePreprocessor->prepare((string) file_get_contents($photo->getPathname())),
            $photos,
        );

        return $this->pipeline->generate($user, $images, $gradeLevel);
    }

    /**
     * @return list<UploadedFile>
     */
    private function photos(mixed $files): array
    {
        $files = \is_array($files) ? array_values($files) : (null === $files ? [] : [$files]);

        if ([] === $files || \count($files) > self::MAX_PHOTOS) {
            throw new UnprocessableEntityHttpException(\sprintf('Send between 1 and %d photos in the "photos[]" field.', self::MAX_PHOTOS));
        }

        foreach ($files as $file) {
            if (!$file instanceof UploadedFile) {
                throw new UnprocessableEntityHttpException('The "photos[]" field must contain files.');
            }

            $violations = $this->validator->validate($file, new Assert\File(maxSize: '10M', mimeTypes: ['image/jpeg', 'image/png', 'image/webp']));
            if (\count($violations) > 0) {
                throw new UnprocessableEntityHttpException((string) $violations->get(0)->getMessage());
            }
        }

        return $files;
    }
}
