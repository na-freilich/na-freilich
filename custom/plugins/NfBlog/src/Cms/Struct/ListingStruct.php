<?php declare(strict_types=1);

namespace NaFreilich\Blog\Cms\Struct;

use NaFreilich\Blog\Core\Content\Author\AuthorCollection;
use NaFreilich\Blog\Core\Content\Category\CategoryCollection;
use NaFreilich\Blog\Core\Content\Post\PostCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;
use Shopware\Core\Framework\Struct\Struct;
use Shopware\Core\System\Tag\TagCollection;

class ListingStruct extends Struct
{
    /**
     * @param EntitySearchResult<PostCollection> $posts
     * @param list<string> $activeCategoryIds
     * @param list<string> $activeTagIds
     * @param list<string> $activeAuthorIds
     */
    public function __construct(
        protected EntitySearchResult $posts,
        protected int $currentPage,
        protected int $totalPages,
        protected CategoryCollection $categories,
        protected TagCollection $tags,
        protected AuthorCollection $authors,
        protected array $activeCategoryIds,
        protected array $activeTagIds,
        protected array $activeAuthorIds,
        protected string $pageParam,
    ) {
    }

    /**
     * @return EntitySearchResult<PostCollection>
     */
    public function getPosts(): EntitySearchResult
    {
        return $this->posts;
    }

    public function getTotal(): int
    {
        return $this->posts->getTotal();
    }

    public function getCurrentPage(): int
    {
        return $this->currentPage;
    }

    public function getTotalPages(): int
    {
        return $this->totalPages;
    }

    public function getCategories(): CategoryCollection
    {
        return $this->categories;
    }

    public function getTags(): TagCollection
    {
        return $this->tags;
    }

    public function getAuthors(): AuthorCollection
    {
        return $this->authors;
    }

    /**
     * @return list<string>
     */
    public function getActiveCategoryIds(): array
    {
        return $this->activeCategoryIds;
    }

    /**
     * @return list<string>
     */
    public function getActiveTagIds(): array
    {
        return $this->activeTagIds;
    }

    /**
     * @return list<string>
     */
    public function getActiveAuthorIds(): array
    {
        return $this->activeAuthorIds;
    }

    public function getPageParam(): string
    {
        return $this->pageParam;
    }

    public function getApiAlias(): string
    {
        return 'nf_blog_listing';
    }
}
