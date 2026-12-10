<?php declare(strict_types=1);

namespace Nf\PriceOnRequest\Service;

use Nf\PriceOnRequest\Installer\MailTemplateInstaller;
use Shopware\Core\Content\Mail\Service\AbstractMailService;
use Shopware\Core\Content\MailTemplate\MailTemplateCollection;
use Shopware\Core\Content\MailTemplate\MailTemplateEntity;
use Shopware\Core\Content\Product\SalesChannel\SalesChannelProductEntity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\SystemConfig\SystemConfigService;

class InquiryMailSender
{
    /**
     * @param EntityRepository<MailTemplateCollection> $mailTemplateRepository
     */
    public function __construct(
        private readonly AbstractMailService $mailService,
        private readonly EntityRepository $mailTemplateRepository,
        private readonly SystemConfigService $systemConfigService,
    ) {
    }

    /**
     * @param array<string, mixed> $inquiry
     */
    public function send(SalesChannelProductEntity $product, array $inquiry, SalesChannelContext $context): void
    {
        $salesChannelId = $context->getSalesChannelId();
        $recipients = $this->parseEmails(
            $this->systemConfigService->getString('NfPriceOnRequest.config.recipients', $salesChannelId),
        );

        if ($recipients === []) {
            $fallback = $this->systemConfigService->getString('core.basicInformation.email', $salesChannelId);
            $recipients = $this->parseEmails($fallback);
        }

        if ($recipients === []) {
            throw new \RuntimeException('No recipient configured for price on request emails.');
        }

        $bcc = $this->parseEmails(
            $this->systemConfigService->getString('NfPriceOnRequest.config.bccRecipients', $salesChannelId),
        );

        $inquiry['productName'] = (string) ($inquiry['productName'] ?? $product->getTranslation('name') ?? $product->getName() ?? '');
        $inquiry['productNumber'] = (string) ($inquiry['productNumber'] ?? $product->getProductNumber());
        $inquiry['productId'] = $product->getId();

        $templateData = [
            'product' => $product,
            'inquiry' => $inquiry,
            'salesChannel' => $context->getSalesChannel(),
        ];

        $this->sendTemplate(
            MailTemplateInstaller::TYPE_SHOP,
            $recipients,
            $bcc,
            $templateData,
            $context,
        );

        if (!$this->systemConfigService->getBool('NfPriceOnRequest.config.sendCustomerConfirmation', $salesChannelId)) {
            return;
        }

        $customerEmail = (string) ($inquiry['email'] ?? '');
        $customerRecipients = $this->parseEmails($customerEmail);
        if ($customerRecipients === []) {
            return;
        }

        $this->sendTemplate(
            MailTemplateInstaller::TYPE_CUSTOMER,
            $customerRecipients,
            [],
            $templateData,
            $context,
        );
    }

    /**
     * @param array<string, string> $recipients
     * @param array<string, string> $bcc
     * @param array<string, mixed> $templateData
     */
    private function sendTemplate(
        string $technicalName,
        array $recipients,
        array $bcc,
        array $templateData,
        SalesChannelContext $context,
    ): void {
        $template = $this->loadTemplate($technicalName, $context);
        if ($template === null) {
            throw new \RuntimeException(\sprintf('Mail template "%s" is missing.', $technicalName));
        }

        $data = [
            'recipients' => $recipients,
            'salesChannelId' => $context->getSalesChannelId(),
            'subject' => (string) $template->getTranslation('subject'),
            'contentHtml' => (string) $template->getTranslation('contentHtml'),
            'contentPlain' => (string) $template->getTranslation('contentPlain'),
            'senderName' => (string) ($template->getTranslation('senderName') ?? $context->getSalesChannel()->getName()),
        ];

        if ($bcc !== []) {
            $data['recipientsBcc'] = $bcc;
        }

        $this->mailService->send($data, $context->getContext(), $templateData);
    }

    private function loadTemplate(string $technicalName, SalesChannelContext $context): ?MailTemplateEntity
    {
        $criteria = new Criteria();
        $criteria->addFilter(new EqualsFilter('mailTemplateType.technicalName', $technicalName));
        $criteria->addAssociation('mailTemplateType');
        $criteria->setLimit(1);

        $result = $this->mailTemplateRepository->search($criteria, $context->getContext());
        $entity = $result->first();

        return $entity instanceof MailTemplateEntity ? $entity : null;
    }

    /**
     * @return array<string, string>
     */
    private function parseEmails(string $raw): array
    {
        $emails = [];
        foreach (preg_split('/[\s,;]+/', $raw) ?: [] as $email) {
            $email = trim($email);
            if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                continue;
            }
            $emails[$email] = $email;
        }

        return $emails;
    }
}
