<?php declare(strict_types=1);

namespace NaFreilich\VariantenListing;

use NaFreilich\VariantenListing\Setup\CustomFieldInstaller;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Plugin;
use Shopware\Core\Framework\Plugin\Context\ActivateContext;
use Shopware\Core\Framework\Plugin\Context\InstallContext;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;
use Shopware\Core\Framework\Plugin\Context\UpdateContext;

class NfVariantenListing extends Plugin
{
    public const CONFIG_DOMAIN = 'NfVariantenListing.config';
    public const EXTENSION = 'nfVariantenListing';
    public const FIELD_PREFIX = 'nf_vl';

    public function install(InstallContext $installContext): void
    {
        parent::install($installContext);
        $this->customFieldInstaller()->install($installContext->getContext());
    }

    public function update(UpdateContext $updateContext): void
    {
        parent::update($updateContext);
        $this->customFieldInstaller()->install($updateContext->getContext());
    }

    public function activate(ActivateContext $activateContext): void
    {
        parent::activate($activateContext);
        $this->customFieldInstaller()->install($activateContext->getContext());
    }

    public function uninstall(UninstallContext $uninstallContext): void
    {
        parent::uninstall($uninstallContext);

        if ($uninstallContext->keepUserData()) {
            return;
        }

        $this->customFieldInstaller()->uninstall($uninstallContext->getContext());
    }

    private function customFieldInstaller(): CustomFieldInstaller
    {
        /** @var EntityRepository $setRepository */
        $setRepository = $this->container->get('custom_field_set.repository');

        return new CustomFieldInstaller($setRepository);
    }
}
