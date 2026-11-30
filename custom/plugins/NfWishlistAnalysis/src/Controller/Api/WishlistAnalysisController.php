<?php declare(strict_types=1);

namespace Nf\WishlistAnalysis\Controller\Api;

use Nf\WishlistAnalysis\Service\WishlistAnalysisService;
use Nf\WishlistAnalysis\Service\WishlistReportView;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Routing\ApiRouteScope;
use Shopware\Core\PlatformRequest;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: [PlatformRequest::ATTRIBUTE_ROUTE_SCOPE => [ApiRouteScope::ID]])]
final class WishlistAnalysisController extends AbstractController
{
    public function __construct(
        private readonly WishlistAnalysisService $analysisService,
        private readonly WishlistReportView $reportView,
    ) {
    }

    /**
     * Access: any logged-in administration user. No extra ACL privilege by design.
     */
    #[Route(
        path: '/api/_action/nf-wishlist-analysis/overview',
        name: 'api.action.nf_wishlist_analysis.overview',
        methods: ['GET'],
    )]
    public function overview(Request $request, Context $context): JsonResponse
    {
        $page = $this->page($request);
        $limit = $this->limit($request);
        if ($page === null || $limit === null) {
            return $this->invalidPaging();
        }

        return new JsonResponse(
            $this->reportView->overview($this->analysisService->createReport($context), $page, $limit),
        );
    }

    /**
     * Access: any logged-in administration user. No extra ACL privilege by design.
     */
    #[Route(
        path: '/api/_action/nf-wishlist-analysis/customers',
        name: 'api.action.nf_wishlist_analysis.customers',
        methods: ['GET'],
    )]
    public function customers(Request $request, Context $context): JsonResponse
    {
        $page = $this->page($request);
        $limit = $this->limit($request);
        if ($page === null || $limit === null) {
            return $this->invalidPaging();
        }

        $term = trim((string) $request->query->get('term', ''));
        if (mb_strlen($term) > 100) {
            return new JsonResponse(['message' => 'term must be at most 100 characters.'], Response::HTTP_BAD_REQUEST);
        }

        return new JsonResponse(
            $this->reportView->customers($this->analysisService->createReport($context), $page, $limit, $term),
        );
    }

    private function page(Request $request): ?int
    {
        $raw = $request->query->get('page', '1');
        if (!is_numeric($raw)) {
            return null;
        }

        $page = (int) $raw;

        return $page >= 1 ? $page : null;
    }

    private function limit(Request $request): ?int
    {
        $raw = $request->query->get('limit', (string) WishlistReportView::DEFAULT_LIMIT);
        if (!is_numeric($raw)) {
            return null;
        }

        $limit = (int) $raw;
        if ($limit < 1 || $limit > WishlistReportView::MAX_LIMIT) {
            return null;
        }

        return $limit;
    }

    private function invalidPaging(): JsonResponse
    {
        return new JsonResponse(
            ['message' => sprintf('page must be >= 1 and limit must be between 1 and %d.', WishlistReportView::MAX_LIMIT)],
            Response::HTTP_BAD_REQUEST,
        );
    }
}
