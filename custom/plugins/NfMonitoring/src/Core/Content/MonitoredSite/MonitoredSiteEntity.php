<?php declare(strict_types=1);

namespace Nf\Monitoring\Core\Content\MonitoredSite;

use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class MonitoredSiteEntity extends Entity
{
    use EntityIdTrait;

    protected bool $active = true;

    protected string $name = '';

    protected string $baseUrl = '';

    protected string $authType = MonitoredSiteDefinition::AUTH_INTEGRATION;

    protected string $accessKey = '';

    protected ?string $secretAccessKey = null;

    protected ?string $lastStatus = null;

    protected ?int $lastHttpStatus = null;

    protected ?string $lastMessage = null;

    protected ?\DateTimeInterface $lastCheckedAt = null;

    protected bool $alertSent = false;

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): void
    {
        $this->active = $active;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }

    public function setBaseUrl(string $baseUrl): void
    {
        $this->baseUrl = $baseUrl;
    }

    public function getAuthType(): string
    {
        return $this->authType;
    }

    public function setAuthType(string $authType): void
    {
        $this->authType = $authType;
    }

    public function getAccessKey(): string
    {
        return $this->accessKey;
    }

    public function setAccessKey(string $accessKey): void
    {
        $this->accessKey = $accessKey;
    }

    public function getSecretAccessKey(): ?string
    {
        return $this->secretAccessKey;
    }

    public function setSecretAccessKey(?string $secretAccessKey): void
    {
        $this->secretAccessKey = $secretAccessKey;
    }

    public function getLastStatus(): ?string
    {
        return $this->lastStatus;
    }

    public function setLastStatus(?string $lastStatus): void
    {
        $this->lastStatus = $lastStatus;
    }

    public function getLastHttpStatus(): ?int
    {
        return $this->lastHttpStatus;
    }

    public function setLastHttpStatus(?int $lastHttpStatus): void
    {
        $this->lastHttpStatus = $lastHttpStatus;
    }

    public function getLastMessage(): ?string
    {
        return $this->lastMessage;
    }

    public function setLastMessage(?string $lastMessage): void
    {
        $this->lastMessage = $lastMessage;
    }

    public function getLastCheckedAt(): ?\DateTimeInterface
    {
        return $this->lastCheckedAt;
    }

    public function setLastCheckedAt(?\DateTimeInterface $lastCheckedAt): void
    {
        $this->lastCheckedAt = $lastCheckedAt;
    }

    public function isAlertSent(): bool
    {
        return $this->alertSent;
    }

    public function setAlertSent(bool $alertSent): void
    {
        $this->alertSent = $alertSent;
    }
}
