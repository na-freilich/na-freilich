<?php declare(strict_types=1);

namespace Nf\CustomFinishPage\Core\Content\PostPurchaseAnswer;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<PostPurchaseAnswerEntity>
 */
class PostPurchaseAnswerCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return PostPurchaseAnswerEntity::class;
    }
}
