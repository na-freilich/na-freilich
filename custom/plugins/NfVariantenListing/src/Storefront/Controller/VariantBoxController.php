<?php declare(strict_types=1);

namespace NaFreilich\VariantenListing\Storefront\Controller;

use NaFreilich\VariantenListing\Service\VariantIndexLoader;
use NaFreilich\VariantenListing\Service\VariantListingLoader;
use NaFreilich\VariantenListing\Struct\LoadOptions;
use Shopware\Core\Content\Product\Aggregate\ProductVisibility\ProductVisibilityDefinition;
use Shopware\Core\Content\Product\SalesChannel\ProductAvailableFilter;
use Shopware\Core\Content\Product\SalesChannel\SalesChannelProductEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\Entity\SalesChannelRepository;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Controller\StorefrontController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Renders a single product box for another variant (switching in the listing / quick buy popup).
 */
#[Route(defaults: ['_routeScope' => ['storefront']])]
class VariantBoxController extends StorefrontController
{
    private const LAYOUTS = ['standard', 'image', 'minimal'];
    private const DISPLAY_MODES = ['standard', 'cover', 'contain'];

    public function __construct(
        private readonly SalesChannelRepository $productRepository,
        private readonly VariantIndexLoader $indexLoader,
        private readonly VariantListingLoader $loader
    ) {
    }

    #[Route(
        path: '/nf-varianten-listing/box',
        name: 'frontend.nf_varianten_listing.box',
        defaults: ['XmlHttpRequest' => true, '_httpCache' => false],
        options: ['seo' => false],
        methods: ['GET']
    )]
    public function box(Request $request, SalesChannelContext $context): Response
    {
        $productId = $this->uuid($request->query->get('productId'));
        if ($productId === null) {
            throw new NotFoundHttpException('Missing productId');
        }

        $parentId = $this->uuid($request->query->get('parentId'));
        $switched = $this->uuid($request->query->get('switched'));
        $expanded = $request->query->getBoolean('expanded');
        $selection = $this->uuidMap($request->query->get('options'));
        $pinned = array_values($this->uuidMap($request->query->get('pinned')));

        $targetId = $productId;
        if ($parentId !== null && $selection !== []) {
            $index = $this->indexLoader->load([$parentId], $context);
            $optionIds = array_values($selection);

            if ($switched !== null && isset($selection[$switched])) {
                $wished = $selection[$switched];
                $targetId = $index->findClosest($parentId, $wished, $optionIds, true)
                    ?? $index->findClosest($parentId, $wished, $optionIds, false)
                    ?? $productId;
            } else {
                $targetId = $index->find($parentId, $optionIds, true)
                    ?? $index->find($parentId, $optionIds, false)
                    ?? $productId;
            }
        }

        $criteria = new Criteria([$targetId]);
        $criteria->setTitle('nf-varianten-listing::box');
        $criteria->addAssociation('cover');
        $criteria->addAssociation('options.group');
        $criteria->addAssociation('properties.group');
        $criteria->addFilter(new ProductAvailableFilter($context->getSalesChannelId(), ProductVisibilityDefinition::VISIBILITY_LINK));

        $product = $this->productRepository->search($criteria, $context)->getEntities()->first();
        if (!$product instanceof SalesChannelProductEntity) {
            throw new NotFoundHttpException('Product not found');
        }

        $this->loader->load([$product], $context, new LoadOptions(
            expanded: $expanded,
            preselection: $expanded,
            navigationId: $this->uuid($request->query->get('nav')),
            pinnedOptions: $pinned,
            popup: $expanded
        ));

        $layout = (string) $request->query->get('layout', 'standard');
        $displayMode = (string) $request->query->get('displayMode', 'standard');

        $response = $this->renderStorefront('@Storefront/storefront/component/product/card/box.html.twig', [
            'product' => $product,
            'layout' => \in_array($layout, self::LAYOUTS, true) ? $layout : 'standard',
            'displayMode' => \in_array($displayMode, self::DISPLAY_MODES, true) ? $displayMode : 'standard',
        ]);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }

    private function uuid(mixed $value): ?string
    {
        return \is_string($value) && Uuid::isValid(strtolower($value)) ? strtolower($value) : null;
    }

    /**
     * Decodes a JSON object/array of ids, keeps only valid UUIDs (keys and values).
     *
     * @return array<string|int, string>
     */
    private function uuidMap(mixed $json): array
    {
        if (!\is_string($json) || $json === '' || \strlen($json) > 10000) {
            return [];
        }

        try {
            $data = json_decode($json, true, 3, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }

        if (!\is_array($data)) {
            return [];
        }

        $result = [];
        foreach ($data as $key => $value) {
            $value = $this->uuid($value);
            if ($value === null) {
                continue;
            }
            if (\is_string($key)) {
                $key = $this->uuid($key);
                if ($key === null) {
                    continue;
                }
            }
            $result[$key] = $value;
        }

        return \is_int(array_key_first($result)) ? array_values($result) : $result;
    }
}
