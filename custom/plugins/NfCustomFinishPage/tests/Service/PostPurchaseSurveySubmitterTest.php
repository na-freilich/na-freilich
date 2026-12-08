<?php declare(strict_types=1);

namespace Nf\CustomFinishPage\Tests\Service;

use Nf\CustomFinishPage\Core\Content\PostPurchaseAnswer\PostPurchaseAnswerCollection;
use Nf\CustomFinishPage\Service\PostPurchaseSurveySubmitter;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Customer\CustomerEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderCustomer\OrderCustomerEntity;
use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Checkout\Order\OrderDefinition;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;
use Shopware\Core\Framework\DataAbstractionLayer\Search\IdSearchResult;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class PostPurchaseSurveySubmitterTest extends TestCase
{
    public function testInvalidOrderIdIsRejected(): void
    {
        $orderRepository = $this->createMock(EntityRepository::class);
        $answerRepository = $this->createMock(EntityRepository::class);
        $orderRepository->expects($this->never())->method('search');
        $answerRepository->expects($this->never())->method('create');

        $result = $this->submitter($orderRepository, $answerRepository)->submit(
            $this->request(['orderId' => 'not-a-uuid', 'answers' => [$this->answer()]]),
            $this->salesChannelContext(),
        );

        $this->assertSame(Response::HTTP_BAD_REQUEST, $result->httpStatus);
        $this->assertSame('invalid', $result->messageKey);
    }

    public function testEmptyAnswersAreRejected(): void
    {
        $orderRepository = $this->createMock(EntityRepository::class);
        $answerRepository = $this->createMock(EntityRepository::class);
        $orderRepository->expects($this->never())->method('search');
        $answerRepository->expects($this->never())->method('create');

        $result = $this->submitter($orderRepository, $answerRepository)->submit(
            $this->request(['orderId' => Uuid::randomHex(), 'answers' => [['id' => Uuid::randomHex(), 'question' => 'Q', 'answer' => '  ']]]),
            $this->salesChannelContext(),
        );

        $this->assertSame(Response::HTTP_BAD_REQUEST, $result->httpStatus);
    }

    public function testUnknownOrderReturnsNotFound(): void
    {
        $context = Context::createDefaultContext();
        $orderId = Uuid::randomHex();
        $orderRepository = $this->createMock(EntityRepository::class);
        $orderRepository->expects($this->once())
            ->method('search')
            ->willReturn($this->emptyOrderResult($context));
        $answerRepository = $this->createMock(EntityRepository::class);
        $answerRepository->expects($this->never())->method('create');

        $result = $this->submitter($orderRepository, $answerRepository)->submit(
            $this->request(['orderId' => $orderId, 'answers' => [$this->answer()]]),
            $this->salesChannelContext(context: $context),
        );

        $this->assertSame(Response::HTTP_NOT_FOUND, $result->httpStatus);
    }

    public function testWrongSalesChannelIsForbidden(): void
    {
        $context = Context::createDefaultContext();
        $orderId = Uuid::randomHex();
        $order = $this->order($orderId, Uuid::randomHex(), Uuid::randomHex());
        $orderRepository = $this->orderRepositoryWith($order, $context);
        $answerRepository = $this->createMock(EntityRepository::class);
        $answerRepository->expects($this->never())->method('create');

        $result = $this->submitter($orderRepository, $answerRepository)->submit(
            $this->request(['orderId' => $orderId, 'answers' => [$this->answer()]]),
            $this->salesChannelContext(salesChannelId: Uuid::randomHex(), context: $context),
        );

        $this->assertSame(Response::HTTP_FORBIDDEN, $result->httpStatus);
    }

    public function testGuestWithoutDeepLinkIsForbidden(): void
    {
        $context = Context::createDefaultContext();
        $salesChannelId = Uuid::randomHex();
        $orderId = Uuid::randomHex();
        $order = $this->order($orderId, $salesChannelId, null, 'secret-code');
        $orderRepository = $this->orderRepositoryWith($order, $context);
        $answerRepository = $this->createMock(EntityRepository::class);
        $answerRepository->expects($this->never())->method('create');

        $result = $this->submitter($orderRepository, $answerRepository)->submit(
            $this->request(['orderId' => $orderId, 'answers' => [$this->answer()]]),
            $this->salesChannelContext(salesChannelId: $salesChannelId, context: $context),
        );

        $this->assertSame(Response::HTTP_FORBIDDEN, $result->httpStatus);
    }

    public function testDuplicateSubmissionIsRejected(): void
    {
        $context = Context::createDefaultContext();
        $salesChannelId = Uuid::randomHex();
        $customerId = Uuid::randomHex();
        $orderId = Uuid::randomHex();
        $order = $this->order($orderId, $salesChannelId, $customerId);
        $orderRepository = $this->orderRepositoryWith($order, $context);

        $answerRepository = $this->createMock(EntityRepository::class);
        $answerRepository->expects($this->once())
            ->method('searchIds')
            ->willReturn(new IdSearchResult(1, [['primaryKey' => Uuid::randomHex(), 'data' => []]], new Criteria(), $context));
        $answerRepository->expects($this->never())->method('create');

        $customer = new CustomerEntity();
        $customer->setId($customerId);

        $result = $this->submitter($orderRepository, $answerRepository)->submit(
            $this->request(['orderId' => $orderId, 'answers' => [$this->answer()]]),
            $this->salesChannelContext($salesChannelId, $customer, $context),
        );

        $this->assertSame(Response::HTTP_CONFLICT, $result->httpStatus);
        $this->assertSame('duplicate', $result->messageKey);
    }

    public function testLoggedInCustomerCanSubmit(): void
    {
        $context = Context::createDefaultContext();
        $salesChannelId = Uuid::randomHex();
        $customerId = Uuid::randomHex();
        $orderId = Uuid::randomHex();
        $order = $this->order($orderId, $salesChannelId, $customerId);
        $orderRepository = $this->orderRepositoryWith($order, $context);

        $answerRepository = $this->createMock(EntityRepository::class);
        $answerRepository->expects($this->once())
            ->method('searchIds')
            ->willReturn(new IdSearchResult(0, [], new Criteria(), $context));
        $answerRepository->expects($this->once())
            ->method('create')
            ->with($this->callback(function (array $payload) use ($orderId, $customerId, $salesChannelId): bool {
                $this->assertSame($orderId, $payload[0]['orderId']);
                $this->assertSame(Defaults::LIVE_VERSION, $payload[0]['orderVersionId']);
                $this->assertSame($customerId, $payload[0]['customerId']);
                $this->assertSame($salesChannelId, $payload[0]['salesChannelId']);
                $this->assertCount(1, $payload[0]['answers']);
                $this->assertSame('Why?', $payload[0]['answers'][0]['question']);
                $this->assertSame('Because', $payload[0]['answers'][0]['answer']);

                return true;
            }));

        $customer = new CustomerEntity();
        $customer->setId($customerId);

        $result = $this->submitter($orderRepository, $answerRepository)->submit(
            $this->request(['orderId' => $orderId, 'answers' => [$this->answer()]]),
            $this->salesChannelContext($salesChannelId, $customer, $context),
        );

        $this->assertTrue($result->isSuccess());
    }

    public function testGuestWithDeepLinkCanSubmit(): void
    {
        $context = Context::createDefaultContext();
        $salesChannelId = Uuid::randomHex();
        $orderId = Uuid::randomHex();
        $order = $this->order($orderId, $salesChannelId, null, 'deep-link');
        $orderRepository = $this->orderRepositoryWith($order, $context);

        $answerRepository = $this->createMock(EntityRepository::class);
        $answerRepository->expects($this->once())
            ->method('searchIds')
            ->willReturn(new IdSearchResult(0, [], new Criteria(), $context));
        $answerRepository->expects($this->once())->method('create');

        $result = $this->submitter($orderRepository, $answerRepository)->submit(
            $this->request([
                'orderId' => $orderId,
                'deepLinkCode' => 'deep-link',
                'answers' => [$this->answer()],
            ]),
            $this->salesChannelContext(salesChannelId: $salesChannelId, context: $context),
        );

        $this->assertTrue($result->isSuccess());
    }

    public function testTooManyQuestionsAreRejected(): void
    {
        $answers = [];
        for ($i = 0; $i < PostPurchaseSurveySubmitter::MAX_QUESTIONS + 1; ++$i) {
            $answers[] = $this->answer();
        }

        $orderRepository = $this->createMock(EntityRepository::class);
        $answerRepository = $this->createMock(EntityRepository::class);
        $orderRepository->expects($this->never())->method('search');

        $result = $this->submitter($orderRepository, $answerRepository)->submit(
            $this->request(['orderId' => Uuid::randomHex(), 'answers' => $answers]),
            $this->salesChannelContext(),
        );

        $this->assertSame(Response::HTTP_BAD_REQUEST, $result->httpStatus);
    }

    /**
     * @param EntityRepository<OrderCollection> $orderRepository
     * @param EntityRepository<PostPurchaseAnswerCollection> $answerRepository
     */
    private function submitter(EntityRepository $orderRepository, EntityRepository $answerRepository): PostPurchaseSurveySubmitter
    {
        return new PostPurchaseSurveySubmitter($orderRepository, $answerRepository);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function request(array $payload): Request
    {
        return Request::create(
            '/nf-custom-finish-page/post-purchase-survey',
            'POST',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode($payload, \JSON_THROW_ON_ERROR),
        );
    }

    /**
     * @return array{id: string, question: string, answer: string}
     */
    private function answer(): array
    {
        return [
            'id' => Uuid::randomHex(),
            'question' => 'Why?',
            'answer' => 'Because',
        ];
    }

    private function order(string $orderId, string $salesChannelId, ?string $customerId, string $deepLink = 'code'): OrderEntity
    {
        $order = new OrderEntity();
        $order->setId($orderId);
        $order->setVersionId(Defaults::LIVE_VERSION);
        $order->setSalesChannelId($salesChannelId);
        $order->setDeepLinkCode($deepLink);

        $orderCustomer = new OrderCustomerEntity();
        $orderCustomer->setUniqueIdentifier(Uuid::randomHex());
        if ($customerId !== null) {
            $orderCustomer->setCustomerId($customerId);
        }
        $order->setOrderCustomer($orderCustomer);

        return $order;
    }

    /**
     * @return EntityRepository<OrderCollection>
     */
    private function orderRepositoryWith(OrderEntity $order, Context $context): EntityRepository
    {
        $repository = $this->createMock(EntityRepository::class);
        $repository->expects($this->once())
            ->method('search')
            ->willReturn(new EntitySearchResult(
                OrderDefinition::ENTITY_NAME,
                1,
                new OrderCollection([$order]),
                null,
                new Criteria([$order->getId()]),
                $context,
            ));

        return $repository;
    }

    /**
     * @return EntitySearchResult<OrderCollection>
     */
    private function emptyOrderResult(Context $context): EntitySearchResult
    {
        return new EntitySearchResult(
            OrderDefinition::ENTITY_NAME,
            0,
            new OrderCollection(),
            null,
            new Criteria(),
            $context,
        );
    }

    private function salesChannelContext(
        string $salesChannelId = 'sales-channel',
        ?CustomerEntity $customer = null,
        ?Context $context = null,
    ): SalesChannelContext {
        $salesChannelContext = $this->createMock(SalesChannelContext::class);
        $salesChannelContext->method('getSalesChannelId')->willReturn($salesChannelId);
        $salesChannelContext->method('getCustomer')->willReturn($customer);
        $salesChannelContext->method('getContext')->willReturn($context ?? Context::createDefaultContext());

        return $salesChannelContext;
    }
}
