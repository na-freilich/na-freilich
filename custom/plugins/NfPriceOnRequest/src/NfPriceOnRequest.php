<?php declare(strict_types=1);

namespace Nf\PriceOnRequest;

use Nf\PriceOnRequest\Installer\CustomFieldInstaller;
use Nf\PriceOnRequest\Installer\MailTemplateInstaller;
use Shopware\Core\Framework\Plugin;
use Shopware\Core\Framework\Plugin\Context\InstallContext;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;
use Shopware\Core\Framework\Plugin\Context\UpdateContext;

class NfPriceOnRequest extends Plugin
{
    public function install(InstallContext $installContext): void
    {
        $this->customFieldInstaller()->install($installContext->getContext());
        $this->mailTemplateInstaller()->install($installContext->getContext());
    }

    public function update(UpdateContext $updateContext): void
    {
        $this->customFieldInstaller()->install($updateContext->getContext());
        $this->mailTemplateInstaller()->installMissing($updateContext->getContext());
    }

    public function uninstall(UninstallContext $uninstallContext): void
    {
        if ($uninstallContext->keepUserData()) {
            return;
        }

        $this->mailTemplateInstaller()->uninstall($uninstallContext->getContext());
        $this->customFieldInstaller()->uninstall($uninstallContext->getContext());
    }

    private function customFieldInstaller(): CustomFieldInstaller
    {
        return new CustomFieldInstaller(
            $this->container->get('custom_field_set.repository'),
        );
    }

    private function mailTemplateInstaller(): MailTemplateInstaller
    {
        return new MailTemplateInstaller(
            $this->container->get('mail_template_type.repository'),
            $this->container->get('mail_template.repository'),
            $this->container->get('language.repository'),
        );
    }
}
