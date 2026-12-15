<?php declare(strict_types=1);

namespace NaFreilich\Blog\Core\Content\Category;

use Shopware\Core\Checkout\Customer\Aggregate\CustomerGroup\CustomerGroupEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityCustomFieldsTrait;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;
use Shopware\Core\System\SalesChannel\SalesChannelEntity;

class CategoryEntity extends Entity
{
    use EntityCustomFieldsTrait;
    use EntityIdTrait;

    protected int $position = 0;

    protected ?string $salesChannelId = null;

    protected ?SalesChannelEntity $salesChannel = null;

    protected ?string $customerGroupId = null;

    protected ?CustomerGroupEntity $customerGroup = null;

    protected bool $onlyLoggedIn = false;

    protected bool $inFeed = true;

    protected ?string $cmsPageId = null;

    protected ?string $navigationCategoryId = null;

    protected ?string $name = null;

    protected ?string $description = null;

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): void
    {
        $this->position = $position;
    }

    public function getSalesChannelId(): ?string
    {
        return $this->salesChannelId;
    }

    public function setSalesChannelId(?string $salesChannelId): void
    {
        $this->salesChannelId = $salesChannelId;
    }

    public function getSalesChannel(): ?SalesChannelEntity
    {
        return $this->salesChannel;
    }

    public function setSalesChannel(?SalesChannelEntity $salesChannel): void
    {
        $this->salesChannel = $salesChannel;
    }

    public function getCustomerGroupId(): ?string
    {
        return $this->customerGroupId;
    }

    public function setCustomerGroupId(?string $customerGroupId): void
    {
        $this->customerGroupId = $customerGroupId;
    }

    public function getCustomerGroup(): ?CustomerGroupEntity
    {
        return $this->customerGroup;
    }

    public function setCustomerGroup(?CustomerGroupEntity $customerGroup): void
    {
        $this->customerGroup = $customerGroup;
    }

    public function isOnlyLoggedIn(): bool
    {
        return $this->onlyLoggedIn;
    }

    public function setOnlyLoggedIn(bool $onlyLoggedIn): void
    {
        $this->onlyLoggedIn = $onlyLoggedIn;
    }

    public function isInFeed(): bool
    {
        return $this->inFeed;
    }

    public function setInFeed(bool $inFeed): void
    {
        $this->inFeed = $inFeed;
    }

    public function getCmsPageId(): ?string
    {
        return $this->cmsPageId;
    }

    public function setCmsPageId(?string $cmsPageId): void
    {
        $this->cmsPageId = $cmsPageId;
    }

    public function getNavigationCategoryId(): ?string
    {
        return $this->navigationCategoryId;
    }

    public function setNavigationCategoryId(?string $navigationCategoryId): void
    {
        $this->navigationCategoryId = $navigationCategoryId;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): void
    {
        $this->name = $name;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): void
    {
        $this->description = $description;
    }

    public function getApiAlias(): string
    {
        return 'nf_blog_category';
    }
}
