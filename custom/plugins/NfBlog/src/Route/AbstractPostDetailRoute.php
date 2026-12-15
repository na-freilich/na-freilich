<?php declare(strict_types=1);

namespace NaFreilich\Blog\Route;

use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\Request;

abstract class AbstractPostDetailRoute
{
    abstract public function getDecorated(): AbstractPostDetailRoute;

    abstract public function load(string $postId, Request $request, SalesChannelContext $context, Criteria $criteria): PostDetailRouteResponse;
}
