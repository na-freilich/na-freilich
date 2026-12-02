<?php declare(strict_types=1);

namespace NfGoogleTagManager\Subscriber;

use Shopware\Core\Content\Cookie\Event\CookieGroupCollectEvent;
use Shopware\Core\Content\Cookie\Service\CookieProvider;
use Shopware\Core\Content\Cookie\Struct\CookieEntry;
use Shopware\Core\Content\Cookie\Struct\CookieEntryCollection;
use Shopware\Core\Content\Cookie\Struct\CookieGroup;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class CookieSubscriber implements EventSubscriberInterface
{
    public const COOKIE_NAME = 'nf-gtm-analytics';

    public const MARKETING_COOKIE_NAME = 'nf-gtm-marketing';

    public function __construct(
        private readonly SystemConfigService $systemConfigService
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            CookieGroupCollectEvent::class => 'onCookieGroupCollect',
        ];
    }

    public function onCookieGroupCollect(CookieGroupCollectEvent $event): void
    {
        $salesChannelId = $event->getSalesChannelContext()->getSalesChannelId();

        if ($this->systemConfigService->getBool('NfGoogleTagManager.config.externalConsent', $salesChannelId)) {
            return;
        }

        if (!$this->systemConfigService->getBool('NfGoogleTagManager.config.active', $salesChannelId)) {
            return;
        }

        $gtmId = trim($this->systemConfigService->getString('NfGoogleTagManager.config.gtmId', $salesChannelId));
        if ($gtmId === '') {
            return;
        }

        $this->addEntry(
            $event,
            CookieProvider::SNIPPET_NAME_COOKIE_GROUP_STATISTICAL,
            'cookie.groupStatisticalDescription',
            self::COOKIE_NAME,
            'nfGoogleTagManager.cookie.statistics',
            'nfGoogleTagManager.cookie.statisticsDescription'
        );

        if ($this->systemConfigService->getBool('NfGoogleTagManager.config.marketingConsent', $salesChannelId)) {
            $this->addEntry(
                $event,
                CookieProvider::SNIPPET_NAME_COOKIE_GROUP_MARKETING,
                'cookie.groupMarketingDescription',
                self::MARKETING_COOKIE_NAME,
                'nfGoogleTagManager.cookie.marketing',
                'nfGoogleTagManager.cookie.marketingDescription'
            );
        }
    }

    private function addEntry(
        CookieGroupCollectEvent $event,
        string $groupName,
        string $groupDescription,
        string $cookieName,
        string $entryName,
        string $entryDescription
    ): void {
        $group = $event->cookieGroupCollection->get($groupName);
        if (!$group instanceof CookieGroup) {
            $group = new CookieGroup($groupName);
            $group->description = $groupDescription;
            $group->setEntries(new CookieEntryCollection());
            $event->cookieGroupCollection->add($group);
        }

        if ($group->getCookie() !== null) {
            return;
        }

        $entries = $group->getEntries();
        if ($entries === null) {
            $entries = new CookieEntryCollection();
            $group->setEntries($entries);
        }

        foreach ($entries as $entry) {
            if ($entry->cookie === $cookieName) {
                return;
            }
        }

        $cookieEntry = new CookieEntry($cookieName);
        $cookieEntry->name = $entryName;
        $cookieEntry->description = $entryDescription;
        $cookieEntry->value = '1';
        $cookieEntry->expiration = 30;

        $entries->add($cookieEntry);
    }
}
