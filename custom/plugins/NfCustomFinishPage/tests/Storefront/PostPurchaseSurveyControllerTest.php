<?php declare(strict_types=1);

namespace Nf\CustomFinishPage\Tests\Storefront;

use Nf\CustomFinishPage\Service\PostPurchaseSurveySubmitResult;
use Nf\CustomFinishPage\Service\PostPurchaseSurveySubmitter;
use Nf\CustomFinishPage\Storefront\Controller\PostPurchaseSurveyController;
use PHPUnit\Framework\TestCase;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class PostPurchaseSurveyControllerTest extends TestCase
{
    public function testSubmitReturnsSubmitterPayload(): void
    {
        $submitter = $this->createMock(PostPurchaseSurveySubmitter::class);
        $submitter->expects($this->once())
            ->method('submit')
            ->willReturn(PostPurchaseSurveySubmitResult::fail(Response::HTTP_BAD_REQUEST, 'invalid'));

        $controller = new PostPurchaseSurveyController($submitter);
        $response = $controller->submit(new Request(), $this->createMock(SalesChannelContext::class));
        $payload = json_decode((string) $response->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        $this->assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
        $this->assertFalse($payload['success']);
        $this->assertSame('invalid', $payload['message']);
    }
}
