<?php declare(strict_types=1);

namespace Nf\PriceOnRequest\Controller;

use Nf\PriceOnRequest\Service\InquiryMailSender;
use Nf\PriceOnRequest\Service\PriceOnRequestDetector;
use Psr\Log\LoggerInterface;
use Shopware\Core\Content\Product\ProductCollection;
use Shopware\Core\Content\Product\SalesChannel\SalesChannelProductEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
use Shopware\Core\Framework\Validation\DataValidationDefinition;
use Shopware\Core\Framework\Validation\DataValidator;
use Shopware\Core\Framework\Validation\Exception\ConstraintViolationException;
use Shopware\Core\PlatformRequest;
use Shopware\Core\System\SalesChannel\Entity\SalesChannelRepository;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Controller\StorefrontController;
use Shopware\Storefront\Framework\Routing\StorefrontRouteScope;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints\Blank;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\IsTrue;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

#[Route(defaults: [PlatformRequest::ATTRIBUTE_ROUTE_SCOPE => [StorefrontRouteScope::ID]])]
class PriceOnRequestFormController extends StorefrontController
{
    public const SESSION_FORM = 'nfPriceOnRequest.form';

    /**
     * @param SalesChannelRepository<ProductCollection> $productRepository
     */
    public function __construct(
        private readonly SalesChannelRepository $productRepository,
        private readonly PriceOnRequestDetector $detector,
        private readonly InquiryMailSender $mailSender,
        private readonly DataValidator $validator,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[Route(
        path: '/price-on-request/inquiry',
        name: 'frontend.nf.price-on-request.send',
        defaults: [PlatformRequest::ATTRIBUTE_CAPTCHA => true],
        methods: ['POST'],
    )]
    public function send(Request $request, RequestDataBag $data, SalesChannelContext $context): Response
    {
        $productId = (string) $data->get('productId', '');
        $redirect = $this->redirectToRoute('frontend.home.page');

        if (!Uuid::isValid($productId)) {
            $this->addFlash(self::DANGER, $this->trans('nfPriceOnRequest.error'));

            return $redirect;
        }

        $redirect = $this->redirectToRoute('frontend.detail.page', ['productId' => $productId]);

        $product = $this->productRepository->search(new Criteria([$productId]), $context)->first();
        if (!$product instanceof SalesChannelProductEntity || !$this->detector->isProductOnRequest($product, $context)) {
            $this->addFlash(self::DANGER, $this->trans('nfPriceOnRequest.error'));

            return $redirect;
        }

        $inquiry = $this->inquiryFromBag($data);
        $inquiry['productName'] = (string) ($product->getTranslation('name') ?? $product->getName() ?? '');
        $inquiry['productNumber'] = (string) $product->getProductNumber();

        try {
            $this->validator->validate($data->all(), $this->validationDefinition());
        } catch (ConstraintViolationException $exception) {
            $this->storeFormData($request, $productId, $inquiry);
            $this->addFlash(self::DANGER, $this->trans('nfPriceOnRequest.validationError'));

            return $redirect;
        }

        try {
            $this->mailSender->send($product, $inquiry, $context);
        } catch (\Throwable $exception) {
            $this->logger->error('Price on request inquiry could not be sent.', [
                'exception' => $exception,
                'productId' => $productId,
            ]);
            $this->storeFormData($request, $productId, $inquiry);
            $this->addFlash(self::DANGER, $this->trans('nfPriceOnRequest.error'));

            return $redirect;
        }

        $request->getSession()->remove(self::SESSION_FORM);
        $this->addFlash(self::SUCCESS, $this->trans('nfPriceOnRequest.success'));

        return $redirect;
    }

    /**
     * @return array<string, string>
     */
    private function inquiryFromBag(RequestDataBag $data): array
    {
        return [
            'firstName' => (string) $data->get('firstName'),
            'lastName' => (string) $data->get('lastName'),
            'email' => (string) $data->get('email'),
            'company' => (string) $data->get('company', ''),
            'phone' => (string) $data->get('phone', ''),
            'comment' => (string) $data->get('comment', ''),
        ];
    }

    /**
     * @param array<string, string> $inquiry
     */
    private function storeFormData(Request $request, string $productId, array $inquiry): void
    {
        $request->getSession()->set(self::SESSION_FORM, array_merge($inquiry, [
            'productId' => $productId,
        ]));
    }

    private function validationDefinition(): DataValidationDefinition
    {
        $definition = new DataValidationDefinition('nf.price_on_request.inquiry');
        $definition->add('firstName', new NotBlank(), new Length(max: 255));
        $definition->add('lastName', new NotBlank(), new Length(max: 255));
        $definition->add('email', new NotBlank(), new Email());
        $definition->add('company', new Length(max: 255));
        $definition->add('phone', new Length(max: 64));
        $definition->add('comment', new Length(max: 5000));
        $definition->add('privacy', new NotBlank(), new IsTrue());
        $definition->add('nfHp', new Blank());

        return $definition;
    }
}
