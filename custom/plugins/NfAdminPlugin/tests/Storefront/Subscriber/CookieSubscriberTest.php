<?php declare(strict_types=1);

namespace Nf\AdminPlugin\Tests\Storefront\Subscriber;

use Nf\AdminPlugin\Storefront\Subscriber\CookieSubscriber;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Content\Cookie\Event\CookieGroupCollectEvent;
use Shopware\Core\Content\Cookie\Service\CookieProvider;
use Shopware\Core\Content\Cookie\Struct\CookieEntryCollection;
use Shopware\Core\Content\Cookie\Struct\CookieGroup;
use Shopware\Core\Content\Cookie\Struct\CookieGroupCollection;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\HttpFoundation\Request;

class CookieSubscriberTest extends TestCase
{
    public function testAddsClarityCookieWhenProjectIdIsSet(): void
    {
        $group = $this->marketingGroup();
        $collection = new CookieGroupCollection([$group]);

        $this->subscriber(clarityEnabled: true, clarityId: 'claritytestid')->onCookieGroupCollect($this->event($collection));

        $entries = $group->getEntries();
        $this->assertNotNull($entries);
        $this->assertNotNull($entries->get(CookieSubscriber::CLARITY_COOKIE));
        $this->assertSame('1', $entries->get(CookieSubscriber::CLARITY_COOKIE)->value);
        $this->assertSame('nfAdmin.cookie.microsoftClarity', $entries->get(CookieSubscriber::CLARITY_COOKIE)->name);
    }

    public function testSkipsClarityCookieWhenDisabled(): void
    {
        $group = $this->marketingGroup();
        $collection = new CookieGroupCollection([$group]);

        $this->subscriber(clarityEnabled: false, clarityId: 'claritytestid')->onCookieGroupCollect($this->event($collection));

        $this->assertNull($group->getEntries()?->get(CookieSubscriber::CLARITY_COOKIE));
    }

    public function testSkipsClarityCookieWhenProjectIdIsEmpty(): void
    {
        $group = $this->marketingGroup();
        $collection = new CookieGroupCollection([$group]);

        $this->subscriber(clarityEnabled: true, clarityId: '  ')->onCookieGroupCollect($this->event($collection));

        $this->assertNull($group->getEntries()?->get(CookieSubscriber::CLARITY_COOKIE));
    }

    public function testSkipsClarityCookieWhenConsentIsManagedExternally(): void
    {
        $group = $this->marketingGroup();
        $collection = new CookieGroupCollection([$group]);

        $this->subscriber(clarityEnabled: true, clarityId: 'claritytestid', externalConsent: true)
            ->onCookieGroupCollect($this->event($collection));

        $this->assertNull($group->getEntries()?->get(CookieSubscriber::CLARITY_COOKIE));
    }

    public function testDoesNotRegisterWhenTheMarketingGroupIsACookieItself(): void
    {
        $group = new CookieGroup(CookieProvider::SNIPPET_NAME_COOKIE_GROUP_MARKETING);
        $group->setCookie('marketing-group');
        $collection = new CookieGroupCollection([$group]);

        $this->subscriber(clarityEnabled: true, clarityId: 'claritytestid')->onCookieGroupCollect($this->event($collection));

        $this->assertNull($group->getEntries());
        $this->assertSame('marketing-group', $group->getCookie());
    }

    public function testDoesNotAddTheClarityCookieTwice(): void
    {
        $group = $this->marketingGroup();
        $collection = new CookieGroupCollection([$group]);
        $subscriber = $this->subscriber(clarityEnabled: true, clarityId: 'claritytestid');
        $event = $this->event($collection);

        $subscriber->onCookieGroupCollect($event);
        $subscriber->onCookieGroupCollect($event);

        $this->assertCount(1, $group->getEntries() ?? []);
    }

    public function testCreatesEntriesWhenTheGroupHasNone(): void
    {
        $group = new CookieGroup(CookieProvider::SNIPPET_NAME_COOKIE_GROUP_MARKETING);
        $collection = new CookieGroupCollection([$group]);

        $this->subscriber(clarityEnabled: true, clarityId: 'claritytestid')->onCookieGroupCollect($this->event($collection));

        $this->assertNotNull($group->getEntries()?->get(CookieSubscriber::CLARITY_COOKIE));
    }

    private function marketingGroup(): CookieGroup
    {
        $group = new CookieGroup(CookieProvider::SNIPPET_NAME_COOKIE_GROUP_MARKETING);
        $group->setEntries(new CookieEntryCollection());

        return $group;
    }

    private function subscriber(
        bool $clarityEnabled = false,
        string $clarityId = '',
        bool $externalConsent = false,
        string $gtmId = '',
        bool $markerEnabled = false,
        string $markerProject = ''
    ): CookieSubscriber {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('getBool')->willReturnCallback(
            static function (string $key) use ($externalConsent, $markerEnabled, $clarityEnabled): bool {
                return match ($key) {
                    'AdminPlugin.config.externalConsent' => $externalConsent,
                    'AdminPlugin.config.markerIoEnabled' => $markerEnabled,
                    'AdminPlugin.config.clarityEnabled' => $clarityEnabled,
                    default => false,
                };
            }
        );
        $config->method('getString')->willReturnCallback(
            static function (string $key) use ($clarityId, $gtmId, $markerProject): string {
                return match ($key) {
                    'AdminPlugin.config.clarityId' => $clarityId,
                    'AdminPlugin.config.gtmId' => $gtmId,
                    'AdminPlugin.config.markerIoProject' => $markerProject,
                    default => '',
                };
            }
        );

        return new CookieSubscriber($config);
    }

    private function event(CookieGroupCollection $collection): CookieGroupCollectEvent
    {
        $context = $this->createMock(SalesChannelContext::class);
        $context->method('getSalesChannelId')->willReturn('sales-channel-id');

        return new CookieGroupCollectEvent($collection, new Request(), $context);
    }
}
