<?php declare(strict_types=1);

namespace Nf\CustomFinishPage\Storefront\Controller;

use Nf\CustomFinishPage\Service\PostPurchaseSurveySubmitter;
use Shopware\Storefront\Framework\Routing\StorefrontRouteScope;
use Shopware\Core\PlatformRequest;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Controller\StorefrontController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: [PlatformRequest::ATTRIBUTE_ROUTE_SCOPE => [StorefrontRouteScope::ID]])]
class PostPurchaseSurveyController extends StorefrontController
{
    public function __construct(
        private readonly PostPurchaseSurveySubmitter $submitter,
    ) {
    }

    #[Route(
        path: '/nf-custom-finish-page/post-purchase-survey',
        name: 'frontend.nf.custom_finish_page.post_purchase_survey',
        defaults: ['XmlHttpRequest' => true],
        methods: ['POST'],
    )]
    public function submit(Request $request, SalesChannelContext $context): JsonResponse
    {
        $result = $this->submitter->submit($request, $context);

        return new JsonResponse(
            [
                'success' => $result->isSuccess(),
                'message' => $result->messageKey,
            ],
            $result->httpStatus,
        );
    }
}
