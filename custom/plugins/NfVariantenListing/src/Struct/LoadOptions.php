<?php declare(strict_types=1);

namespace NaFreilich\VariantenListing\Struct;

/**
 * Parameters of one loader run.
 */
final class LoadOptions
{
    /**
     * @param list<string> $pinnedOptions option ids that must stay visible although they exceed maxEntries
     */
    public function __construct(
        public readonly bool $expanded = false,
        public readonly bool $preselection = true,
        public readonly ?string $navigationId = null,
        public readonly array $pinnedOptions = [],
        public readonly bool $popup = false
    ) {
    }
}
