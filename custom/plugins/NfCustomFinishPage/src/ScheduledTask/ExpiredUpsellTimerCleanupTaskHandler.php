<?php declare(strict_types=1);

namespace Nf\CustomFinishPage\ScheduledTask;

use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\RangeFilter;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskCollection;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskHandler;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(handles: ExpiredUpsellTimerCleanupTask::class)]
class ExpiredUpsellTimerCleanupTaskHandler extends ScheduledTaskHandler
{
    /**
     * @param EntityRepository<ScheduledTaskCollection> $scheduledTaskRepository
     */
    public function __construct(
        EntityRepository $scheduledTaskRepository,
        LoggerInterface $logger,
        private readonly EntityRepository $nfTimerRepository,
    ) {
        parent::__construct($scheduledTaskRepository, $logger);
    }

    public function run(): void
    {
        $context = Context::createCLIContext();
        $criteria = new Criteria();
        $criteria->addFilter(new EqualsFilter('active', true));
        $criteria->addFilter(new RangeFilter('endedAt', [
            RangeFilter::LT => (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT),
        ]));
        $criteria->setLimit(100);

        $expiredTimers = $this->nfTimerRepository->search($criteria, $context);
        if ($expiredTimers->count() === 0) {
            return;
        }

        $updatePayload = [];
        foreach ($expiredTimers->getEntities() as $timer) {
            $updatePayload[] = [
                'id' => $timer->getId(),
                'active' => false,
            ];
        }

        $this->nfTimerRepository->update($updatePayload, $context);
    }
}
