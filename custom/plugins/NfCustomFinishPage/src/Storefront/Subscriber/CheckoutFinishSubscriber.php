<?php declare(strict_types=1);

namespace Nf\CustomFinishPage\Storefront\Subscriber;

use Nf\CustomFinishPage\Service\ReferralCodeIssuer;
use Nf\CustomFinishPage\Service\UpsellingTimerIssuer;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Content\Cms\Aggregate\CmsSlot\CmsSlotEntity;
use Shopware\Core\Content\Cms\CmsPageEntity;
use Shopware\Core\Content\Cms\SalesChannel\SalesChannelCmsPageLoaderInterface;
use Shopware\Core\Content\Newsletter\SalesChannel\NewsletterSubscribeRoute;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsAnyFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Shopware\Storefront\Page\Checkout\Finish\CheckoutFinishPageLoadedEvent;
use Shopware\Storefront\Page\Checkout\Finish\CheckoutFinishPageOrderCriteriaEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\PropertyAccess\PropertyAccess;

readonly class CheckoutFinishSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private SystemConfigService $systemConfigService,
        private SalesChannelCmsPageLoaderInterface $cmsPageLoader,
        private EntityRepository $newsletterRecipientRepository,
        private EntityRepository $cmsSlotRepository,
        private ReferralCodeIssuer $referralCodeIssuer,
        private UpsellingTimerIssuer $upsellingTimerIssuer,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            CheckoutFinishPageOrderCriteriaEvent::class => 'onFinishPageOrderCriteria',
            CheckoutFinishPageLoadedEvent::class => 'onFinishPageLoaded',
        ];
    }

    public function onFinishPageOrderCriteria(CheckoutFinishPageOrderCriteriaEvent $event): void
    {
        $event->getCriteria()->addAssociation('orderCustomer');
    }

    public function onFinishPageLoaded(CheckoutFinishPageLoadedEvent $event): void
    {
        $salesChannelContext = $event->getSalesChannelContext();
        $cmsPageId = $this->systemConfigService->get(
            'NfCustomFinishPage.config.cmsPageId',
            $salesChannelContext->getSalesChannelId()
        );

        $order = $event->getPage()->getOrder();
        if ($order instanceof OrderEntity && \is_string($cmsPageId) && $cmsPageId !== '') {
            try {
                $this->persistFinishPageOffers($order, $cmsPageId, $salesChannelContext);
            } catch (\Throwable) {
            }
        }

        if (!$cmsPageId) {
            $this->assignNewsletterFlag($event);

            return;
        }

        $request = $event->getRequest();
        $criteria = new Criteria([$cmsPageId]);
        $pages = $this->cmsPageLoader->load(
            $request,
            $criteria,
            $salesChannelContext
        );

        $cmsPage = $pages->first();
        if ($cmsPage instanceof CmsPageEntity) {
            $variables = [
                'order' => $order,
                'context' => $event->getContext(),
            ];
            $this->replacePlaceholders($cmsPage, $variables);
            $event->getPage()->addExtension('customCmsPage', $cmsPage);
        }

        $this->assignNewsletterFlag($event);
    }

    private function persistFinishPageOffers(
        OrderEntity $order,
        string $cmsPageId,
        SalesChannelContext $salesChannelContext,
    ): void {
        $criteria = new Criteria();
        $criteria->addFilter(new EqualsFilter('block.section.pageId', $cmsPageId));
        $criteria->addFilter(new EqualsAnyFilter('type', ['order-promotion', 'order-upselling-timer']));

        $slots = $this->cmsSlotRepository->search($criteria, $salesChannelContext->getContext());

        $hasPromotion = false;
        $timerConfig = null;
        foreach ($slots as $slot) {
            if (!$slot instanceof CmsSlotEntity) {
                continue;
            }
            if ($slot->getType() === 'order-promotion') {
                $hasPromotion = true;
            }
            if ($slot->getType() === 'order-upselling-timer' && $timerConfig === null) {
                $timerConfig = $slot->getConfig() ?? [];
            }
        }

        if ($hasPromotion) {
            $this->referralCodeIssuer->ensureForOrder($order, $salesChannelContext);
        }

        if (\is_array($timerConfig)) {
            $this->upsellingTimerIssuer->ensureForOrder($order, $timerConfig, $salesChannelContext);
        }
    }

    private function assignNewsletterFlag(CheckoutFinishPageLoadedEvent $event): void
    {
        $context = $event->getSalesChannelContext();
        $customer = $context->getCustomer();
        $isSubscribed = false;
        if ($customer) {
            $isSubscribed = $this->isNewsletterSubscribed($customer->getEmail(), $context->getContext());
        }

        $event->getPage()->assign(['isNewsletterSubscribed' => $isSubscribed]);
    }

    private function replacePlaceholders(CmsPageEntity $cmsPage, array $variables): void
    {
        $propertyAccessor = PropertyAccess::createPropertyAccessorBuilder()
            ->enableExceptionOnInvalidIndex()
            ->getPropertyAccessor();

        foreach ($cmsPage->getSections() as $section) {
            foreach ($section->getBlocks() as $block) {
                foreach ($block->getSlots() as $slot) {
                    $config = $slot->getConfig();
                    if (!isset($config['content']['value'])) {
                        continue;
                    }

                    $content = $config['content']['value'];
                    $newContent = preg_replace_callback('/{{\s*(.*?)\s*}}/', function ($matches) use ($propertyAccessor, $variables) {
                        $path = $matches[1];

                        try {
                            if (str_contains($path, '.')) {
                                $parts = explode('.', $path);
                                $root = array_shift($parts);
                                $rest = implode('.', $parts);
                                $formattedPath = '[' . $root . '].' . $rest;
                            } else {
                                $formattedPath = '[' . $path . ']';
                            }
                            $value = $propertyAccessor->getValue($variables, $formattedPath);

                            if ($value instanceof \DateTimeInterface) {
                                $value = $value->format('d.m.Y H:i');
                            }

                            return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                        } catch (\Exception $e) {
                            return $matches[0];
                        }
                    }, $content);

                    $data = $slot->getData();
                    if ($data && method_exists($data, 'setContent')) {
                        $data->setContent($newContent);
                    }
                }
            }
        }
    }

    public function isNewsletterSubscribed(?string $email, Context $context): bool
    {
        if ($email === null || $email === '') {
            return false;
        }

        $criteria = new Criteria();
        $criteria->addFilter(new EqualsFilter('email', $email));
        $criteria->addFilter(new EqualsAnyFilter('status', [
            NewsletterSubscribeRoute::STATUS_DIRECT,
            NewsletterSubscribeRoute::STATUS_OPT_IN,
        ]));

        return $this->newsletterRecipientRepository
                ->searchIds($criteria, $context)
                ->getTotal() > 0;
    }
}
