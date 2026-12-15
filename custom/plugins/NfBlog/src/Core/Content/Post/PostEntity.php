<?php declare(strict_types=1);

namespace NaFreilich\Blog\Core\Content\Post;

use NaFreilich\Blog\Core\Content\Author\AuthorEntity;
use NaFreilich\Blog\Core\Content\Category\CategoryCollection;
use NaFreilich\Blog\Core\Content\Category\CategoryEntity;
use NaFreilich\Blog\Core\Content\Post\Aggregate\PostMedia\PostMediaCollection;
use NaFreilich\Blog\Core\Content\Post\Aggregate\PostSection\PostSectionCollection;
use Shopware\Core\Content\Media\MediaEntity;
use Shopware\Core\Content\Product\ProductCollection;
use Shopware\Core\Content\ProductStream\ProductStreamEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityCustomFieldsTrait;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;
use Shopware\Core\System\Tag\TagCollection;

class PostEntity extends Entity
{
    use EntityCustomFieldsTrait;
    use EntityIdTrait;

    protected bool $active = true;

    protected ?\DateTimeInterface $publishedAt = null;

    protected ?\DateTimeInterface $visibleFrom = null;

    protected ?\DateTimeInterface $visibleUntil = null;

    protected bool $sticky = false;

    protected bool $noIndex = false;

    protected ?string $canonicalUrl = null;

    protected ?string $productAssignmentType = PostDefinition::PRODUCTS_MANUAL;

    protected ?string $coverMediaId = null;

    protected ?MediaEntity $cover = null;

    protected ?string $teaserMediaId = null;

    protected ?MediaEntity $teaserMedia = null;

    protected ?string $mainCategoryId = null;

    protected ?CategoryEntity $mainCategory = null;

    protected ?CategoryCollection $categories = null;

    protected ?string $authorId = null;

    protected ?AuthorEntity $author = null;

    protected ?string $productStreamId = null;

    protected ?ProductStreamEntity $productStream = null;

    protected ?ProductCollection $products = null;

    protected ?TagCollection $tags = null;

    protected ?PostSectionCollection $sections = null;

    protected ?PostMediaCollection $gallery = null;

    protected ?string $title = null;

    protected ?string $slug = null;

    protected ?string $teaser = null;

    protected ?string $content = null;

    protected ?string $extraContent = null;

    protected ?string $metaTitle = null;

    protected ?string $metaDescription = null;

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): void
    {
        $this->active = $active;
    }

    public function getPublishedAt(): ?\DateTimeInterface
    {
        return $this->publishedAt;
    }

    public function setPublishedAt(?\DateTimeInterface $publishedAt): void
    {
        $this->publishedAt = $publishedAt;
    }

    public function getVisibleFrom(): ?\DateTimeInterface
    {
        return $this->visibleFrom;
    }

    public function setVisibleFrom(?\DateTimeInterface $visibleFrom): void
    {
        $this->visibleFrom = $visibleFrom;
    }

    public function getVisibleUntil(): ?\DateTimeInterface
    {
        return $this->visibleUntil;
    }

    public function setVisibleUntil(?\DateTimeInterface $visibleUntil): void
    {
        $this->visibleUntil = $visibleUntil;
    }

    public function isSticky(): bool
    {
        return $this->sticky;
    }

    public function setSticky(bool $sticky): void
    {
        $this->sticky = $sticky;
    }

    public function isNoIndex(): bool
    {
        return $this->noIndex;
    }

    public function setNoIndex(bool $noIndex): void
    {
        $this->noIndex = $noIndex;
    }

    public function getCanonicalUrl(): ?string
    {
        return $this->canonicalUrl;
    }

    public function setCanonicalUrl(?string $canonicalUrl): void
    {
        $this->canonicalUrl = $canonicalUrl;
    }

    public function getProductAssignmentType(): string
    {
        return $this->productAssignmentType ?? PostDefinition::PRODUCTS_MANUAL;
    }

    public function setProductAssignmentType(?string $productAssignmentType): void
    {
        $this->productAssignmentType = $productAssignmentType;
    }

    public function usesProductStream(): bool
    {
        return $this->getProductAssignmentType() === PostDefinition::PRODUCTS_STREAM
            && $this->productStreamId !== null;
    }

    public function getCoverMediaId(): ?string
    {
        return $this->coverMediaId;
    }

    public function setCoverMediaId(?string $coverMediaId): void
    {
        $this->coverMediaId = $coverMediaId;
    }

    public function getCover(): ?MediaEntity
    {
        return $this->cover;
    }

    public function setCover(?MediaEntity $cover): void
    {
        $this->cover = $cover;
    }

    public function getTeaserMediaId(): ?string
    {
        return $this->teaserMediaId;
    }

    public function setTeaserMediaId(?string $teaserMediaId): void
    {
        $this->teaserMediaId = $teaserMediaId;
    }

    public function getTeaserMedia(): ?MediaEntity
    {
        return $this->teaserMedia;
    }

    public function setTeaserMedia(?MediaEntity $teaserMedia): void
    {
        $this->teaserMedia = $teaserMedia;
    }

    /**
     * Listing image: dedicated teaser image, falls back to the cover.
     */
    public function getListingMedia(): ?MediaEntity
    {
        return $this->teaserMedia ?? $this->cover;
    }

    public function getMainCategoryId(): ?string
    {
        return $this->mainCategoryId;
    }

    public function setMainCategoryId(?string $mainCategoryId): void
    {
        $this->mainCategoryId = $mainCategoryId;
    }

    public function getMainCategory(): ?CategoryEntity
    {
        return $this->mainCategory;
    }

    public function setMainCategory(?CategoryEntity $mainCategory): void
    {
        $this->mainCategory = $mainCategory;
    }

    public function getCategories(): ?CategoryCollection
    {
        return $this->categories;
    }

    public function setCategories(CategoryCollection $categories): void
    {
        $this->categories = $categories;
    }

    /**
     * Main category first, followed by all additional categories (without duplicates).
     */
    public function getAllCategories(): CategoryCollection
    {
        $all = new CategoryCollection();
        if ($this->mainCategory !== null) {
            $all->add($this->mainCategory);
        }
        foreach ($this->categories ?? [] as $category) {
            $all->add($category);
        }

        return $all;
    }

    public function getAuthorId(): ?string
    {
        return $this->authorId;
    }

    public function setAuthorId(?string $authorId): void
    {
        $this->authorId = $authorId;
    }

    public function getAuthor(): ?AuthorEntity
    {
        return $this->author;
    }

    public function setAuthor(?AuthorEntity $author): void
    {
        $this->author = $author;
    }

    public function getProductStreamId(): ?string
    {
        return $this->productStreamId;
    }

    public function setProductStreamId(?string $productStreamId): void
    {
        $this->productStreamId = $productStreamId;
    }

    public function getProductStream(): ?ProductStreamEntity
    {
        return $this->productStream;
    }

    public function setProductStream(?ProductStreamEntity $productStream): void
    {
        $this->productStream = $productStream;
    }

    public function getProducts(): ?ProductCollection
    {
        return $this->products;
    }

    public function setProducts(ProductCollection $products): void
    {
        $this->products = $products;
    }

    public function getTags(): ?TagCollection
    {
        return $this->tags;
    }

    public function setTags(TagCollection $tags): void
    {
        $this->tags = $tags;
    }

    public function getSections(): ?PostSectionCollection
    {
        return $this->sections;
    }

    public function setSections(PostSectionCollection $sections): void
    {
        $this->sections = $sections;
    }

    public function getGallery(): ?PostMediaCollection
    {
        return $this->gallery;
    }

    public function setGallery(PostMediaCollection $gallery): void
    {
        $this->gallery = $gallery;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(?string $title): void
    {
        $this->title = $title;
    }

    public function getSlug(): ?string
    {
        return $this->slug;
    }

    public function setSlug(?string $slug): void
    {
        $this->slug = $slug;
    }

    public function getTeaser(): ?string
    {
        return $this->teaser;
    }

    public function setTeaser(?string $teaser): void
    {
        $this->teaser = $teaser;
    }

    public function getContent(): ?string
    {
        return $this->content;
    }

    public function setContent(?string $content): void
    {
        $this->content = $content;
    }

    public function getExtraContent(): ?string
    {
        return $this->extraContent;
    }

    public function setExtraContent(?string $extraContent): void
    {
        $this->extraContent = $extraContent;
    }

    public function getMetaTitle(): ?string
    {
        return $this->metaTitle;
    }

    public function setMetaTitle(?string $metaTitle): void
    {
        $this->metaTitle = $metaTitle;
    }

    public function getMetaDescription(): ?string
    {
        return $this->metaDescription;
    }

    public function setMetaDescription(?string $metaDescription): void
    {
        $this->metaDescription = $metaDescription;
    }

    public function getApiAlias(): string
    {
        return 'nf_blog_post';
    }
}
