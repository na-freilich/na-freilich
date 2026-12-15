<?php declare(strict_types=1);

namespace NaFreilich\Blog\Core\Content\Post\Aggregate\PostSection;

use NaFreilich\Blog\Core\Content\Post\PostEntity;
use Shopware\Core\Content\Media\MediaEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class PostSectionEntity extends Entity
{
    use EntityIdTrait;

    protected string $postId;

    protected ?PostEntity $post = null;

    protected ?string $mediaId = null;

    protected ?MediaEntity $media = null;

    protected int $position = 0;

    protected ?string $title = null;

    protected ?string $content = null;

    public function getPostId(): string
    {
        return $this->postId;
    }

    public function setPostId(string $postId): void
    {
        $this->postId = $postId;
    }

    public function getPost(): ?PostEntity
    {
        return $this->post;
    }

    public function setPost(?PostEntity $post): void
    {
        $this->post = $post;
    }

    public function getMediaId(): ?string
    {
        return $this->mediaId;
    }

    public function setMediaId(?string $mediaId): void
    {
        $this->mediaId = $mediaId;
    }

    public function getMedia(): ?MediaEntity
    {
        return $this->media;
    }

    public function setMedia(?MediaEntity $media): void
    {
        $this->media = $media;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): void
    {
        $this->position = $position;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(?string $title): void
    {
        $this->title = $title;
    }

    public function getContent(): ?string
    {
        return $this->content;
    }

    public function setContent(?string $content): void
    {
        $this->content = $content;
    }

    public function getApiAlias(): string
    {
        return 'nf_blog_post_section';
    }
}
