<?php declare(strict_types=1);

namespace Nf\Monitoring\Core\Content\MonitoredSiteCheck;

use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class MonitoredSiteCheckEntity extends Entity
{
    use EntityIdTrait;

    protected string $monitoredSiteId = '';

    protected ?\DateTimeInterface $checkedAt = null;

    protected bool $healthy = false;

    protected ?int $httpStatus = null;

    protected ?int $durationMs = null;

    protected ?string $message = null;

    /**
     * @var array<string, mixed>|null
     */
    protected ?array $details = null;

    public function getMonitoredSiteId(): string
    {
        return $this->monitoredSiteId;
    }

    public function setMonitoredSiteId(string $monitoredSiteId): void
    {
        $this->monitoredSiteId = $monitoredSiteId;
    }

    public function getCheckedAt(): ?\DateTimeInterface
    {
        return $this->checkedAt;
    }

    public function setCheckedAt(\DateTimeInterface $checkedAt): void
    {
        $this->checkedAt = $checkedAt;
    }

    public function isHealthy(): bool
    {
        return $this->healthy;
    }

    public function setHealthy(bool $healthy): void
    {
        $this->healthy = $healthy;
    }

    public function getHttpStatus(): ?int
    {
        return $this->httpStatus;
    }

    public function setHttpStatus(?int $httpStatus): void
    {
        $this->httpStatus = $httpStatus;
    }

    public function getDurationMs(): ?int
    {
        return $this->durationMs;
    }

    public function setDurationMs(?int $durationMs): void
    {
        $this->durationMs = $durationMs;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    public function setMessage(?string $message): void
    {
        $this->message = $message;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getDetails(): ?array
    {
        return $this->details;
    }

    /**
     * @param array<string, mixed>|null $details
     */
    public function setDetails(?array $details): void
    {
        $this->details = $details;
    }
}
