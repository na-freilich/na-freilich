<?php declare(strict_types=1);

namespace Nf\PriceOnRequest\Cart;

use Shopware\Core\Checkout\Cart\Error\Error;

class PriceOnRequestCartError extends Error
{
    public function __construct(
        private readonly string $itemId,
        private readonly string $name,
    ) {
        $this->message = \sprintf('The product %s is only available on request', $name);

        parent::__construct($this->message);
    }

    public function getParameters(): array
    {
        return ['name' => $this->name];
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getId(): string
    {
        return $this->getMessageKey() . $this->itemId;
    }

    public function getMessageKey(): string
    {
        return 'price-on-request';
    }

    public function getLevel(): int
    {
        return self::LEVEL_ERROR;
    }

    public function blockOrder(): bool
    {
        return true;
    }
}
