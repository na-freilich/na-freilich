<?php declare(strict_types=1);

namespace NfGoogleTagManager\Tests\Components;

use NfGoogleTagManager\Components\ListingVariantResolver;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Content\Product\SalesChannel\SalesChannelProductCollection;
use Shopware\Core\Content\Product\SalesChannel\SalesChannelProductEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\IdSearchResult;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\System\SalesChannel\Entity\SalesChannelRepository;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

class ListingVariantResolverTest extends TestCase
{
    public function testBestVariantLookupUsesCoreProductFields(): void
    {
        $captured = null;
        $repo = $this->createMock(SalesChannelRepository::class);
        $repo->expects(static::once())
            ->method('searchIds')
            ->willReturnCallback(function (Criteria $criteria) use (&$captured): IdSearchResult {
                $captured = $criteria;

                return new IdSearchResult(
                    1,
                    [['primaryKey' => 'variant-id', 'data' => []]],
                    $criteria,
                    Context::createDefaultContext()
                );
            });
        $repo->method('search')->willReturn($this->emptySearchResult());

        $parent = new SalesChannelProductEntity();
        $parent->setId('parent-id');
        $parent->setUniqueIdentifier('parent-id');
        $parent->setProductNumber('PARENT');
        $parent->setChildCount(2);

        $resolver = new ListingVariantResolver($repo);
        $resolver->enrich([$parent], $this->createMock(SalesChannelContext::class));

        static::assertInstanceOf(Criteria::class, $captured);
        $filters = $captured->getFilters();
        static::assertNotEmpty($filters);
        $filter = $filters[0];
        static::assertInstanceOf(EqualsFilter::class, $filter);
        static::assertSame('product.parentId', $filter->getField());

        $sortings = $captured->getSorting();
        static::assertSame('product.available', $sortings[0]->getField());
        static::assertSame(FieldSorting::DESCENDING, $sortings[0]->getDirection());
        static::assertSame('product.price', $sortings[1]->getField());
    }

    private function emptySearchResult(): EntitySearchResult
    {
        $criteria = new Criteria();

        return new EntitySearchResult(
            'product',
            0,
            new SalesChannelProductCollection(),
            null,
            $criteria,
            Context::createDefaultContext()
        );
    }
}
