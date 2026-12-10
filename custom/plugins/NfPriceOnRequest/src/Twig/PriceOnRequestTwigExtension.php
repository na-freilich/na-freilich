<?php declare(strict_types=1);

namespace Nf\PriceOnRequest\Twig;

use Nf\PriceOnRequest\Service\PriceOnRequestDetector;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class PriceOnRequestTwigExtension extends AbstractExtension
{
    public function __construct(
        private readonly PriceOnRequestDetector $detector,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('is_price_on_request', $this->isPriceOnRequest(...), ['needs_context' => true]),
        ];
    }

    public function isPriceOnRequest(array $twigContext, mixed $product): bool
    {
        if (!\is_object($product)) {
            return false;
        }

        $context = $twigContext['context'] ?? null;
        $salesChannelContext = $context instanceof SalesChannelContext ? $context : null;

        return $this->detector->isProductOnRequest($product, $salesChannelContext);
    }
}
