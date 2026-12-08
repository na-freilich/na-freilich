<?php declare(strict_types=1);

namespace Nf\CustomFinishPage\Service;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

final class UniqueConstraint
{
    public static function isViolation(\Throwable $exception): bool
    {
        $current = $exception;
        while ($current instanceof \Throwable) {
            if ($current instanceof UniqueConstraintViolationException) {
                return true;
            }
            $current = $current->getPrevious();
        }

        $message = $exception->getMessage();

        return str_contains($message, 'Duplicate entry') || str_contains($message, 'UNIQUE');
    }
}
