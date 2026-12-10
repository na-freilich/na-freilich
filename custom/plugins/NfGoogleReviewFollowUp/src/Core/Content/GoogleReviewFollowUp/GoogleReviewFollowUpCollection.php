<?php declare(strict_types=1);

namespace Nf\GoogleReviewFollowUp\Core\Content\GoogleReviewFollowUp;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<GoogleReviewFollowUpEntity>
 */
class GoogleReviewFollowUpCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return GoogleReviewFollowUpEntity::class;
    }
}
