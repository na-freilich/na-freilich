<?php declare(strict_types=1);

namespace NaFreilich\VariantenListing\Subscriber;

use NaFreilich\VariantenListing\NfVariantenListing;
use NaFreilich\VariantenListing\Service\ConfigResolver;
use NaFreilich\VariantenListing\Service\VariantListingLoader;
use NaFreilich\VariantenListing\Struct\LoadOptions;
use Shopware\Core\Content\Cms\CmsPageEntity;
use Shopware\Core\Content\Cms\Events\CmsPageLoadedEvent;
use Shopware\Core\Content\Product\Cms\ProductListingStruct;
use Shopware\Core\Content\Product\Events\ProductListingResultEvent;
use Shopware\Core\Content\Product\Events\ProductSearchResultEvent;
use Shopware\Core\Content\Product\SalesChannel\CrossSelling\CrossSellingElement;
use Shopware\Core\Content\Product\SalesChannel\SalesChannelProductEntity;
use Shopware\Core\Framework\Struct\Struct;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\PlatformRequest;
use Shopware\Storefront\Event\StorefrontRenderEvent;
use Shopware\Storefront\Page\Product\ProductPageLoadedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Hooks the loader into all places where product boxes are rendered.
 */
class ListingSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly VariantListingLoader $loader,
        private readonly ConfigResolver $configResolver,
        private readonly RequestStack $requestStack
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            StorefrontRenderEvent::class => 'onStorefrontRender',
            ProductListingResultEvent::class => ['onListingResult', -10],
            ProductSearchResultEvent::class => ['onSearchResult', -10],
            CmsPageLoadedEvent::class => ['onCmsPageLoaded', -10],
            ProductPageLoadedEvent::class => ['onProductPageLoaded', -10],
        ];
    }

    public function onStorefrontRender(StorefrontRenderEvent $event): void
    {
        $context = $event->getSalesChannelContext();
        $context->addExtension(NfVariantenListing::EXTENSION, $this->configResolver->getConfig($context));
    }

    public function onListingResult(ProductListingResultEvent $event): void
    {
        if ($event instanceof ProductSearchResultEvent || !$this->isStorefront($event->getRequest())) {
            return;
        }

        $this->loader->load(
            $event->getResult()->getEntities(),
            $event->getSalesChannelContext(),
            new LoadOptions(navigationId: $this->getNavigationId($event->getRequest(), $event->getSalesChannelContext()))
        );
    }

    public function onSearchResult(ProductSearchResultEvent $event): void
    {
        $context = $event->getSalesChannelContext();
        $config = $this->configResolver->getConfig($context);

        if (!$config->isShowInSearch() || !$this->isStorefront($event->getRequest())) {
            return;
        }

        $this->loader->load(
            $event->getResult()->getEntities(),
            $context,
            new LoadOptions(preselection: !$config->isDisablePreselectionInSearch())
        );
    }

    public function onCmsPageLoaded(CmsPageLoadedEvent $event): void
    {
        $context = $event->getSalesChannelContext();
        if (!$this->isStorefront($event->getRequest())) {
            return;
        }

        $config = $this->configResolver->getConfig($context);
        $navigationId = $this->getNavigationId($event->getRequest(), $context);
        $products = [];

        foreach ($event->getResult() as $page) {
            if (!$page instanceof CmsPageEntity || $page->getSections() === null) {
                continue;
            }
            foreach ($page->getSections()->getBlocks()->getSlots() as $slot) {
                $data = $slot->getData();
                if ($data === null) {
                    continue;
                }

                if ($data instanceof ProductListingStruct) {
                    // normally already handled by ProductListingResultEvent, loader skips loaded products
                    $listing = $data->getListing();
                    if ($listing !== null) {
                        array_push($products, ...array_values($listing->getEntities()->getElements()));
                    }
                    continue;
                }

                if (!$config->isShowInSliders()) {
                    continue;
                }

                array_push($products, ...$this->collectProducts($data));
            }
        }

        if ($products !== []) {
            $this->loader->load($products, $context, new LoadOptions(navigationId: $navigationId));
        }
    }

    public function onProductPageLoaded(ProductPageLoadedEvent $event): void
    {
        $context = $event->getSalesChannelContext();
        if (!$this->configResolver->getConfig($context)->isShowInSliders()) {
            return;
        }

        $page = $event->getPage();
        // pages with a shopping experience layout are handled in onCmsPageLoaded
        $crossSellings = method_exists($page, 'getCrossSellings') ? $page->getCrossSellings() : null;
        if (!is_iterable($crossSellings)) {
            return;
        }

        $products = [];
        foreach ($crossSellings as $element) {
            if ($element instanceof CrossSellingElement) {
                array_push($products, ...array_values($element->getProducts()->getElements()));
            }
        }

        if ($products !== []) {
            $this->loader->load($products, $context);
        }
    }

    /**
     * Products from product slider, product box and cross selling slot data.
     *
     * @return list<SalesChannelProductEntity>
     */
    private function collectProducts(Struct $data): array
    {
        $products = [];

        if (method_exists($data, 'getProduct')) {
            $product = $data->getProduct();
            if ($product instanceof SalesChannelProductEntity) {
                $products[] = $product;
            }
        }

        if (method_exists($data, 'getProducts')) {
            $collection = $data->getProducts();
            if (is_iterable($collection)) {
                foreach ($collection as $product) {
                    if ($product instanceof SalesChannelProductEntity) {
                        $products[] = $product;
                    }
                }
            }
        }

        if (method_exists($data, 'getCrossSellings')) {
            $crossSellings = $data->getCrossSellings();
            if (is_iterable($crossSellings)) {
                foreach ($crossSellings as $element) {
                    if ($element instanceof CrossSellingElement) {
                        array_push($products, ...array_values($element->getProducts()->getElements()));
                    }
                }
            }
        }

        return $products;
    }

    private function isStorefront(?Request $request): bool
    {
        $request ??= $this->requestStack->getMainRequest();
        if ($request === null) {
            return false;
        }

        $scope = $request->attributes->get(PlatformRequest::ATTRIBUTE_ROUTE_SCOPE, []);

        return \is_array($scope) && \in_array('storefront', $scope, true);
    }

    private function getNavigationId(?Request $request, SalesChannelContext $context): ?string
    {
        $main = $this->requestStack->getMainRequest() ?? $request;
        if ($main === null) {
            return null;
        }

        $navigationId = $main->attributes->get('navigationId')
            ?? $main->query->get('nav')
            ?? $main->attributes->get('_route_params')['navigationId'] ?? null;

        if (\is_string($navigationId) && $navigationId !== '') {
            return $navigationId;
        }

        // listing AJAX (filter/pagination) on the root category or the home page
        $route = (string) $main->attributes->get('_route');

        return \in_array($route, ['frontend.home.page', 'frontend.cms.navigation.page'], true)
            ? $context->getSalesChannel()->getNavigationCategoryId()
            : null;
    }
}
