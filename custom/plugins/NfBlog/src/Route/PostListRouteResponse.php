<?php declare(strict_types=1);

namespace NaFreilich\Blog\Route;

use NaFreilich\Blog\Core\Content\Post\PostCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;
use Shopware\Core\System\SalesChannel\StoreApiResponse;

/**
 * @extends StoreApiResponse<EntitySearchResult<PostCollection>>
 */
class PostListRouteResponse extends StoreApiResponse
{
    /**
     * @param EntitySearchResult<PostCollection> $result
     */
    public function __construct(EntitySearchResult $result)
    {
        parent::__construct($result);
    }

    /**
     * @return EntitySearchResult<PostCollection>
     */
    public function getResult(): EntitySearchResult
    {
        return $this->object;
    }

    public function getPosts(): PostCollection
    {
        /** @var PostCollection $posts */
        $posts = $this->object->getEntities();

        return $posts;
    }
}
