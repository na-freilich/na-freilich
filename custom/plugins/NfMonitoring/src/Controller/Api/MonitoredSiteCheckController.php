<?php declare(strict_types=1);

namespace Nf\Monitoring\Controller\Api;

use Nf\Monitoring\Core\Content\MonitoredSite\MonitoredSiteCollection;
use Nf\Monitoring\Core\Content\MonitoredSite\MonitoredSiteEntity;
use Nf\Monitoring\Service\SiteMonitoringService;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Framework\Routing\ApiRouteScope;
use Shopware\Core\PlatformRequest;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: [PlatformRequest::ATTRIBUTE_ROUTE_SCOPE => [ApiRouteScope::ID]])]
final class MonitoredSiteCheckController extends AbstractController
{
    /**
     * @param EntityRepository<MonitoredSiteCollection> $siteRepository
     */
    public function __construct(
        private readonly EntityRepository $siteRepository,
        private readonly SiteMonitoringService $monitoringService,
    ) {
    }

    #[Route(
        path: '/api/_action/nf-monitoring/site/{siteId}/check',
        name: 'api.action.nf_monitoring.site_check',
        defaults: [PlatformRequest::ATTRIBUTE_ACL => ['nf_monitored_site:update']],
        methods: ['POST'],
    )]
    public function check(string $siteId, Context $context): JsonResponse
    {
        if (!Uuid::isValid($siteId)) {
            return new JsonResponse(['message' => 'The site id is not a valid UUID.'], Response::HTTP_BAD_REQUEST);
        }

        $site = $this->siteRepository->search(new Criteria([$siteId]), $context)->first();
        if (!$site instanceof MonitoredSiteEntity) {
            return new JsonResponse(['message' => 'Monitored site not found.'], Response::HTTP_NOT_FOUND);
        }

        $this->monitoringService->checkSite($site, $context, true);

        $fresh = $this->siteRepository->search(new Criteria([$siteId]), $context)->first();
        if (!$fresh instanceof MonitoredSiteEntity) {
            return new JsonResponse(['message' => 'Monitored site not found.'], Response::HTTP_NOT_FOUND);
        }

        return new JsonResponse([
            'id' => $fresh->getId(),
            'lastStatus' => $fresh->getLastStatus(),
            'lastHttpStatus' => $fresh->getLastHttpStatus(),
            'lastMessage' => $fresh->getLastMessage(),
            'lastCheckedAt' => $fresh->getLastCheckedAt()?->format(\DATE_ATOM),
            'alertSent' => $fresh->isAlertSent(),
        ]);
    }
}
