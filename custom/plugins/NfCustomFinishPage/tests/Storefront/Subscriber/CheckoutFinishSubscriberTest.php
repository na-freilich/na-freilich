<?php declare(strict_types=1);

namespace Nf\CustomFinishPage\Tests\Storefront\Subscriber;

use Nf\CustomFinishPage\Service\ReferralCodeIssuer;
use Nf\CustomFinishPage\Service\UpsellingTimerIssuer;
use Nf\CustomFinishPage\Storefront\Subscriber\CheckoutFinishSubscriber;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Content\Cms\SalesChannel\SalesChannelCmsPageLoaderInterface;
use Shopware\Core\Content\Newsletter\SalesChannel\NewsletterSubscribeRoute;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\IdSearchResult;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Content\Cms\CmsPageCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Page\Checkout\Finish\CheckoutFinishPage;
use Shopware\Storefront\Page\Checkout\Finish\CheckoutFinishPageLoadedEvent;
use Shopware\Storefront\Page\Checkout\Finish\CheckoutFinishPageOrderCriteriaEvent;
use Symfony\Component\HttpFoundation\Request;

class CheckoutFinishSubscriberTest extends TestCase
{

    public function testFinishPageCriteriaLoadsOrderCustomer(): void
    {
        $criteria = new Criteria();
        $event = new CheckoutFinishPageOrderCriteriaEvent(
            $criteria,
            $this->createMock(SalesChannelContext::class)
        );
        $this->subscriber($this->createMock(EntityRepository::class))->onFinishPageOrderCriteria($event);
        $this->assertTrue($criteria->hasAssociation('orderCustomer'));
    }

    public function testPersistFailureDoesNotAbortFinishPage(): void
    {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('get')->willReturn(Uuid::randomHex());

        $cmsLoader = $this->createMock(SalesChannelCmsPageLoaderInterface::class);
        $cmsLoader->expects($this->once())->method('load')->willReturn(new EntitySearchResult(
            'cms_page',
            0,
            new CmsPageCollection(),
            null,
            new Criteria(),
            Context::createDefaultContext()
        ));

        $slots = $this->createMock(EntityRepository::class);
        $slots->method('search')->willThrowException(new \RuntimeException('db down'));

        $order = new OrderEntity();
        $order->setId(Uuid::randomHex());
        $page = $this->createMock(CheckoutFinishPage::class);
        $page->method('getOrder')->willReturn($order);
        $page->expects($this->once())->method('assign');

        $salesChannel = $this->createMock(SalesChannelContext::class);
        $salesChannel->method('getSalesChannelId')->willReturn(Uuid::randomHex());
        $salesChannel->method('getContext')->willReturn(Context::createDefaultContext());
        $salesChannel->method('getCustomer')->willReturn(null);

        $subscriber = new CheckoutFinishSubscriber(
            $config,
            $cmsLoader,
            $this->createMock(EntityRepository::class),
            $slots,
            $this->createMock(ReferralCodeIssuer::class),
            $this->createMock(UpsellingTimerIssuer::class),
        );
        $subscriber->onFinishPageLoaded(new CheckoutFinishPageLoadedEvent($page, $salesChannel, new Request()));
    }

    public function testOptOutRecipientIsNotTreatedAsSubscribed(): void
    {
        $captured = null;
        $repository = $this->createMock(EntityRepository::class);
        $repository->expects($this->once())
            ->method('searchIds')
            ->willReturnCallback(function (Criteria $criteria) use (&$captured): IdSearchResult {
                $captured = $criteria;
                $context = Context::createDefaultContext();

                return new IdSearchResult(0, [], $criteria, $context);
            });

        $subscriber = $this->subscriber($repository);
        $this->assertFalse($subscriber->isNewsletterSubscribed('optout@example.com', Context::createDefaultContext()));

        $this->assertInstanceOf(Criteria::class, $captured);
        $filters = $captured->getFilters();
        $this->assertTrue($this->hasEquals($filters, 'email', 'optout@example.com'));
        $this->assertTrue($this->hasEqualsAny($filters, 'status', [
            NewsletterSubscribeRoute::STATUS_DIRECT,
            NewsletterSubscribeRoute::STATUS_OPT_IN,
        ]));
    }

    public function testDirectStatusIsSubscribed(): void
    {
        $repository = $this->createMock(EntityRepository::class);
        $repository->method('searchIds')->willReturn(
            new IdSearchResult(1, [['primaryKey' => 'id', 'data' => []]], new Criteria(), Context::createDefaultContext())
        );

        $this->assertTrue($this->subscriber($repository)->isNewsletterSubscribed('in@example.com', Context::createDefaultContext()));
    }

    public function testEmptyEmailIsNotSubscribed(): void
    {
        $repository = $this->createMock(EntityRepository::class);
        $repository->expects($this->never())->method('searchIds');

        $this->assertFalse($this->subscriber($repository)->isNewsletterSubscribed('', Context::createDefaultContext()));
    }

    /**
     * @param list<\Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\Filter> $filters
     */
    private function hasEquals(array $filters, string $field, string $value): bool
    {
        foreach ($filters as $filter) {
            if ($filter instanceof EqualsFilter && $filter->getField() === $field && $filter->getValue() === $value) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<\Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\Filter> $filters
     * @param list<string> $values
     */
    private function hasEqualsAny(array $filters, string $field, array $values): bool
    {
        foreach ($filters as $filter) {
            if ($filter instanceof EqualsAnyFilter && $filter->getField() === $field) {
                return $filter->getValue() === $values || array_values((array) $filter->getValue()) === $values;
            }
        }

        return false;
    }

    private function subscriber(EntityRepository $repository): CheckoutFinishSubscriber
    {
        return new CheckoutFinishSubscriber(
            $this->createMock(SystemConfigService::class),
            $this->createMock(SalesChannelCmsPageLoaderInterface::class),
            $repository,
            $this->createMock(EntityRepository::class),
            $this->createMock(ReferralCodeIssuer::class),
            $this->createMock(UpsellingTimerIssuer::class),
        );
    }
}
