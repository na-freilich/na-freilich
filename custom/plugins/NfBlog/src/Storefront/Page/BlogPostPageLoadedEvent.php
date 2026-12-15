<?php declare(strict_types=1);

namespace NaFreilich\Blog\Storefront\Page;

use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Page\PageLoadedEvent;
use Symfony\Component\HttpFoundation\Request;

class BlogPostPageLoadedEvent extends PageLoadedEvent
{
    public function __construct(
        protected BlogPostPage $page,
        SalesChannelContext $salesChannelContext,
        Request $request,
    ) {
        parent::__construct($salesChannelContext, $request);
    }

    public function getPage(): BlogPostPage
    {
        return $this->page;
    }
}
