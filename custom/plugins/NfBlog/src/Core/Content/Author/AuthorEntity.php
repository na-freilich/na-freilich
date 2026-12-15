<?php declare(strict_types=1);

namespace NaFreilich\Blog\Core\Content\Author;

use Shopware\Core\Content\Media\MediaEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityCustomFieldsTrait;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class AuthorEntity extends Entity
{
    use EntityCustomFieldsTrait;
    use EntityIdTrait;

    protected ?string $avatarMediaId = null;

    protected ?MediaEntity $avatar = null;

    protected ?string $name = null;

    protected ?string $jobTitle = null;

    protected ?string $bio = null;

    protected ?string $websiteUrl = null;

    public function getAvatarMediaId(): ?string
    {
        return $this->avatarMediaId;
    }

    public function setAvatarMediaId(?string $avatarMediaId): void
    {
        $this->avatarMediaId = $avatarMediaId;
    }

    public function getAvatar(): ?MediaEntity
    {
        return $this->avatar;
    }

    public function setAvatar(?MediaEntity $avatar): void
    {
        $this->avatar = $avatar;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): void
    {
        $this->name = $name;
    }

    public function getJobTitle(): ?string
    {
        return $this->jobTitle;
    }

    public function setJobTitle(?string $jobTitle): void
    {
        $this->jobTitle = $jobTitle;
    }

    public function getBio(): ?string
    {
        return $this->bio;
    }

    public function setBio(?string $bio): void
    {
        $this->bio = $bio;
    }

    public function getWebsiteUrl(): ?string
    {
        return $this->websiteUrl;
    }

    public function setWebsiteUrl(?string $websiteUrl): void
    {
        $this->websiteUrl = $websiteUrl;
    }

    public function getApiAlias(): string
    {
        return 'nf_blog_author';
    }
}
