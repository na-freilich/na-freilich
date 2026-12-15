<?php declare(strict_types=1);

namespace NaFreilich\Blog\Route;

use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\Request;

abstract class AbstractPostListRoute
{
    abstract public function getDecorated(): AbstractPostListRoute;

    abstract public function load(Request $request, SalesChannelContext $context, Criteria $criteria): PostListRouteResponse;
}
