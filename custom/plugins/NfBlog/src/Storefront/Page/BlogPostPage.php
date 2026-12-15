<?php declare(strict_types=1);

namespace NaFreilich\Blog\Storefront\Page;

use NaFreilich\Blog\Core\Content\Post\PostCollection;
use NaFreilich\Blog\Core\Content\Post\PostEntity;
use Shopware\Core\Content\Category\CategoryEntity;
use Shopware\Core\Content\Cms\CmsPageEntity;
use Shopware\Storefront\Page\Page;

class BlogPostPage extends Page
{
    protected PostEntity $post;

    protected ?CmsPageEntity $cmsPage = null;

    protected ?CategoryEntity $navigationCategory = null;

    protected ?PostCollection $relatedPosts = null;

    public function getPost(): PostEntity
    {
        return $this->post;
    }

    public function setPost(PostEntity $post): void
    {
        $this->post = $post;
    }

    public function getCmsPage(): ?CmsPageEntity
    {
        return $this->cmsPage;
    }

    public function setCmsPage(?CmsPageEntity $cmsPage): void
    {
        $this->cmsPage = $cmsPage;
    }

    public function getNavigationCategory(): ?CategoryEntity
    {
        return $this->navigationCategory;
    }

    public function setNavigationCategory(?CategoryEntity $navigationCategory): void
    {
        $this->navigationCategory = $navigationCategory;
    }

    public function getRelatedPosts(): PostCollection
    {
        return $this->relatedPosts ?? new PostCollection();
    }

    public function setRelatedPosts(PostCollection $relatedPosts): void
    {
        $this->relatedPosts = $relatedPosts;
    }
}
