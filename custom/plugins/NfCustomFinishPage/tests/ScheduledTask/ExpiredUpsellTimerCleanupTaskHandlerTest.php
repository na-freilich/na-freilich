<?php declare(strict_types=1);

namespace Nf\CustomFinishPage\Tests\ScheduledTask;

use Nf\CustomFinishPage\ScheduledTask\ExpiredUpsellTimerCleanupTaskHandler;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;
use Shopware\Core\Framework\Struct\ArrayEntity;
use Shopware\Core\Framework\Uuid\Uuid;

class ExpiredUpsellTimerCleanupTaskHandlerTest extends TestCase
{
    public function testExpiredTimersAreDeactivated(): void
    {
        $timerId = Uuid::randomHex();
        $timer = new ArrayEntity(['id' => $timerId, 'active' => true]);
        $timer->setUniqueIdentifier($timerId);

        $updated = null;
        $timerRepo = $this->createMock(EntityRepository::class);
        $timerRepo->method('search')->willReturn(new EntitySearchResult(
            'nf_upselling_order_timer',
            1,
            new EntityCollection([$timer]),
            null,
            new Criteria(),
            Context::createDefaultContext()
        ));
        $timerRepo->expects($this->once())
            ->method('update')
            ->willReturnCallback(function (array $payload) use (&$updated, $timerId) {
                $updated = $payload;
                $this->assertSame($timerId, $payload[0]['id']);
                $this->assertFalse($payload[0]['active']);

                return $this->createStub(\Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenContainerEvent::class);
            });

        $handler = new ExpiredUpsellTimerCleanupTaskHandler(
            $this->createMock(EntityRepository::class),
            $this->createMock(LoggerInterface::class),
            $timerRepo,
        );
        $handler->run();
        $this->assertIsArray($updated);
    }
}
