<?php declare(strict_types=1);

namespace NaFreilich\Blog\Exception;

use Shopware\Core\Framework\HttpException;
use Symfony\Component\HttpFoundation\Response;

class NfBlogException extends HttpException
{
    public const POST_NOT_FOUND = 'NF_BLOG__POST_NOT_FOUND';
    public const PAGE_OUT_OF_RANGE = 'NF_BLOG__PAGE_OUT_OF_RANGE';
    public const FEED_DISABLED = 'NF_BLOG__FEED_DISABLED';
    public const MIGRATION_SOURCE_NOT_FOUND = 'NF_BLOG__MIGRATION_SOURCE_NOT_FOUND';
    public const MIGRATION_SOURCE_UNAVAILABLE = 'NF_BLOG__MIGRATION_SOURCE_UNAVAILABLE';

    public static function postNotFound(string $postId): self
    {
        return new self(
            Response::HTTP_NOT_FOUND,
            self::POST_NOT_FOUND,
            'Blog post "{{ postId }}" was not found or is not visible.',
            ['postId' => $postId]
        );
    }

    public static function pageOutOfRange(int $page, int $lastPage): self
    {
        return new self(
            Response::HTTP_NOT_FOUND,
            self::PAGE_OUT_OF_RANGE,
            'Blog listing page {{ page }} does not exist, last page is {{ lastPage }}.',
            ['page' => $page, 'lastPage' => $lastPage]
        );
    }

    public static function feedDisabled(): self
    {
        return new self(
            Response::HTTP_NOT_FOUND,
            self::FEED_DISABLED,
            'The blog feed is disabled for this sales channel.'
        );
    }

    public static function migrationSourceNotFound(string $source): self
    {
        return new self(
            Response::HTTP_NOT_FOUND,
            self::MIGRATION_SOURCE_NOT_FOUND,
            'Migration source "{{ source }}" does not exist.',
            ['source' => $source]
        );
    }

    public static function migrationSourceUnavailable(string $source): self
    {
        return new self(
            Response::HTTP_BAD_REQUEST,
            self::MIGRATION_SOURCE_UNAVAILABLE,
            'Migration source "{{ source }}" was not found in this shop, there is nothing to import.',
            ['source' => $source]
        );
    }
}
