<?php declare(strict_types=1);

namespace NaFreilich\Blog\Service;

use Shopware\Core\Defaults;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\OrFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\RangeFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

/**
 * Central place for "which posts may this visitor see" and the shared association/sorting setup.
 */
class PostCriteriaBuilder
{
    public const SORT_NEWEST = 'newest';
    public const SORT_OLDEST = 'oldest';
    public const SORT_TITLE = 'title';

    public function addVisibilityFilters(Criteria $criteria, SalesChannelContext $context): Criteria
    {
        $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(Defaults::STORAGE_DATE_TIME_FORMAT);

        $criteria->addFilter(
            new EqualsFilter('active', true),
            new OrFilter([
                new EqualsFilter('visibleFrom', null),
                new RangeFilter('visibleFrom', [RangeFilter::LTE => $now]),
            ]),
            new OrFilter([
                new EqualsFilter('visibleUntil', null),
                new RangeFilter('visibleUntil', [RangeFilter::GTE => $now]),
            ]),
            // restrictions are defined on the main category; posts without one are public
            new OrFilter([
                new EqualsFilter('mainCategory.salesChannelId', null),
                new EqualsFilter('mainCategory.salesChannelId', $context->getSalesChannelId()),
            ]),
            new OrFilter([
                new EqualsFilter('mainCategory.customerGroupId', null),
                new EqualsFilter('mainCategory.customerGroupId', $context->getCurrentCustomerGroup()->getId()),
            ]),
        );

        if ($context->getCustomer() === null) {
            $criteria->addFilter(new OrFilter([
                new EqualsFilter('mainCategoryId', null),
                new EqualsFilter('mainCategory.onlyLoggedIn', false),
            ]));
        }

        return $criteria;
    }

    /**
     * Visible and meant to be found: excludes noindex posts (sitemap, feed).
     */
    public function addPublicFilters(Criteria $criteria, SalesChannelContext $context): Criteria
    {
        $this->addVisibilityFilters($criteria, $context);
        $criteria->addFilter(new EqualsFilter('noIndex', false));

        return $criteria;
    }

    public function addSorting(Criteria $criteria, ?string $sorting = self::SORT_NEWEST): Criteria
    {
        if ($sorting === self::SORT_TITLE) {
            $criteria->addSorting(new FieldSorting('title', FieldSorting::ASCENDING));

            return $criteria;
        }

        $criteria->addSorting(
            new FieldSorting('sticky', FieldSorting::DESCENDING),
            new FieldSorting('publishedAt', $sorting === self::SORT_OLDEST ? FieldSorting::ASCENDING : FieldSorting::DESCENDING),
            new FieldSorting('title', FieldSorting::ASCENDING),
        );

        return $criteria;
    }

    public function addListingAssociations(Criteria $criteria): Criteria
    {
        $criteria->addAssociations(['cover.thumbnails', 'teaserMedia.thumbnails', 'mainCategory', 'categories', 'author.avatar.thumbnails', 'tags']);

        return $criteria;
    }

    public function addDetailAssociations(Criteria $criteria): Criteria
    {
        $this->addListingAssociations($criteria);
        $criteria->addAssociation('sections.media.thumbnails');
        $criteria->getAssociation('sections')->addSorting(new FieldSorting('position', FieldSorting::ASCENDING));
        $criteria->addAssociation('gallery.media.thumbnails');
        $criteria->getAssociation('gallery')->addSorting(new FieldSorting('position', FieldSorting::ASCENDING));

        return $criteria;
    }
}
