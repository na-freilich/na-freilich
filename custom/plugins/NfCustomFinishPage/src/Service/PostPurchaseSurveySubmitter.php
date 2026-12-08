<?php declare(strict_types=1);

namespace Nf\CustomFinishPage\Service;

use Nf\CustomFinishPage\Core\Content\PostPurchaseAnswer\PostPurchaseAnswerCollection;
use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class PostPurchaseSurveySubmitter
{
    public const MAX_QUESTIONS = 30;

    public const MAX_QUESTION_LENGTH = 500;

    public const MAX_ANSWER_LENGTH = 4000;

    /**
     * @param EntityRepository<OrderCollection> $orderRepository
     * @param EntityRepository<PostPurchaseAnswerCollection> $answerRepository
     */
    public function __construct(
        private readonly EntityRepository $orderRepository,
        private readonly EntityRepository $answerRepository,
    ) {
    }

    public function submit(Request $request, SalesChannelContext $context): PostPurchaseSurveySubmitResult
    {
        $payload = $this->payload($request);
        $orderId = $payload['orderId'];
        if (!\is_string($orderId) || !Uuid::isValid($orderId)) {
            return PostPurchaseSurveySubmitResult::fail(Response::HTTP_BAD_REQUEST, 'invalid');
        }

        $answers = $this->normalizeAnswers($payload['answers'] ?? null);
        if ($answers === null) {
            return PostPurchaseSurveySubmitResult::fail(Response::HTTP_BAD_REQUEST, 'invalid');
        }

        $order = $this->loadOrder($orderId, $context);
        if (!$order instanceof OrderEntity) {
            return PostPurchaseSurveySubmitResult::fail(Response::HTTP_NOT_FOUND, 'notFound');
        }

        if ($order->getSalesChannelId() !== $context->getSalesChannelId()) {
            return PostPurchaseSurveySubmitResult::fail(Response::HTTP_FORBIDDEN, 'forbidden');
        }

        if (!$this->mayAnswer($order, $payload['deepLinkCode'] ?? null, $context)) {
            return PostPurchaseSurveySubmitResult::fail(Response::HTTP_FORBIDDEN, 'forbidden');
        }

        $existing = new Criteria();
        $existing->addFilter(new EqualsFilter('orderId', $orderId));
        if ($this->answerRepository->searchIds($existing, $context->getContext())->getTotal() > 0) {
            return PostPurchaseSurveySubmitResult::fail(Response::HTTP_CONFLICT, 'duplicate');
        }

        $customerId = $context->getCustomer()?->getId();
        if ($customerId === null) {
            $customerId = $order->getOrderCustomer()?->getCustomerId();
        }

        $this->answerRepository->create([[
            'id' => Uuid::randomHex(),
            'orderId' => $orderId,
            'orderVersionId' => $order->getVersionId() ?: Defaults::LIVE_VERSION,
            'customerId' => $customerId,
            'salesChannelId' => $context->getSalesChannelId(),
            'answers' => $answers,
        ]], $context->getContext());

        return PostPurchaseSurveySubmitResult::ok();
    }

    /**
     * @return array{orderId: mixed, deepLinkCode: mixed, answers: mixed}
     */
    private function payload(Request $request): array
    {
        $content = $request->getContent();
        if (\is_string($content) && $content !== '') {
            try {
                $decoded = json_decode($content, true, 512, \JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                $decoded = [];
            }
            if (\is_array($decoded)) {
                return [
                    'orderId' => $decoded['orderId'] ?? $request->request->get('orderId'),
                    'deepLinkCode' => $decoded['deepLinkCode'] ?? $request->request->get('deepLinkCode'),
                    'answers' => $decoded['answers'] ?? $request->request->all('answers'),
                ];
            }
        }

        return [
            'orderId' => $request->request->get('orderId'),
            'deepLinkCode' => $request->request->get('deepLinkCode'),
            'answers' => $request->request->all('answers'),
        ];
    }

    /**
     * @return list<array{id: string, question: string, answer: string}>|null
     */
    private function normalizeAnswers(mixed $raw): ?array
    {
        if (!\is_array($raw) || $raw === []) {
            return null;
        }

        if (\count($raw) > self::MAX_QUESTIONS) {
            return null;
        }

        $normalized = [];
        $ids = [];
        foreach ($raw as $row) {
            if (!\is_array($row)) {
                return null;
            }

            $id = isset($row['id']) && \is_string($row['id']) ? trim($row['id']) : '';
            $question = isset($row['question']) && \is_string($row['question']) ? trim($row['question']) : '';
            $answer = isset($row['answer']) && \is_string($row['answer']) ? trim($row['answer']) : '';

            if ($answer === '') {
                continue;
            }

            if ($id === '' || !Uuid::isValid($id) || $question === '') {
                return null;
            }

            if (isset($ids[$id])) {
                return null;
            }
            $ids[$id] = true;

            if (mb_strlen($question) > self::MAX_QUESTION_LENGTH || mb_strlen($answer) > self::MAX_ANSWER_LENGTH) {
                return null;
            }

            $normalized[] = [
                'id' => $id,
                'question' => $question,
                'answer' => $answer,
            ];
        }

        return $normalized === [] ? null : $normalized;
    }

    private function loadOrder(string $orderId, SalesChannelContext $context): ?OrderEntity
    {
        $criteria = new Criteria([$orderId]);
        $criteria->addAssociation('orderCustomer');

        $order = $this->orderRepository->search($criteria, $context->getContext())->first();

        return $order instanceof OrderEntity ? $order : null;
    }

    private function mayAnswer(OrderEntity $order, mixed $deepLinkCode, SalesChannelContext $context): bool
    {
        $customer = $context->getCustomer();
        $orderCustomerId = $order->getOrderCustomer()?->getCustomerId();
        if ($customer !== null && $orderCustomerId !== null && $customer->getId() === $orderCustomerId) {
            return true;
        }

        if (!\is_string($deepLinkCode) || $deepLinkCode === '') {
            return false;
        }

        $expected = $order->getDeepLinkCode();
        if (!\is_string($expected) || $expected === '') {
            return false;
        }

        return hash_equals($expected, $deepLinkCode);
    }
}
