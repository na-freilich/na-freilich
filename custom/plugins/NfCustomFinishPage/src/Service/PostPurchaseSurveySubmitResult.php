<?php declare(strict_types=1);

namespace Nf\CustomFinishPage\Service;

use Symfony\Component\HttpFoundation\Response;

final class PostPurchaseSurveySubmitResult
{
    private function __construct(
        public readonly int $httpStatus,
        public readonly string $messageKey,
    ) {
    }

    public static function ok(): self
    {
        return new self(Response::HTTP_OK, 'success');
    }

    public static function fail(int $httpStatus, string $messageKey): self
    {
        return new self($httpStatus, $messageKey);
    }

    public function isSuccess(): bool
    {
        return $this->httpStatus === Response::HTTP_OK;
    }
}
