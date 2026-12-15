<?php declare(strict_types=1);

namespace NaFreilich\Blog\Route;

use NaFreilich\Blog\Core\Content\Post\PostEntity;
use Shopware\Core\System\SalesChannel\StoreApiResponse;

/**
 * @extends StoreApiResponse<PostEntity>
 */
class PostDetailRouteResponse extends StoreApiResponse
{
    public function __construct(PostEntity $post)
    {
        parent::__construct($post);
    }

    public function getPost(): PostEntity
    {
        return $this->object;
    }
}
