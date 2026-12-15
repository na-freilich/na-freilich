<?php declare(strict_types=1);

namespace NaFreilich\Blog\Exception;

use Shopware\Core\Framework\HttpException;
use Symfony\Component\HttpFoundation\Response;

class NfBlogException extends HttpException
{
    public const POST_NOT_FOUND = 'NF_BLOG__POST_NOT_FOUND';
    public const PAGE_OUT_OF_RANGE = 'NF_BLOG__PAGE_OUT_OF_RANGE';
    public const FEED_DISABLED = 'NF_BLOG__FEED_DISABLED';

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
}
