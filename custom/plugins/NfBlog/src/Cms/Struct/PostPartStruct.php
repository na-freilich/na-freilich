<?php declare(strict_types=1);

namespace NaFreilich\Blog\Cms\Struct;

use NaFreilich\Blog\Core\Content\Post\PostCollection;
use NaFreilich\Blog\Core\Content\Post\PostEntity;
use Shopware\Core\Framework\Struct\Struct;

class PostPartStruct extends Struct
{
    public function __construct(
        protected ?PostEntity $post,
        protected ?PostCollection $related = null,
    ) {
    }

    public function getPost(): ?PostEntity
    {
        return $this->post;
    }

    public function getRelated(): PostCollection
    {
        return $this->related ?? new PostCollection();
    }

    public function getApiAlias(): string
    {
        return 'nf_blog_post_part';
    }
}
