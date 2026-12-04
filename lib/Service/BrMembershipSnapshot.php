<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Service;

/** Aufgelöste app-eigene Gruppenwahl; keine fremde App ist Rechtequelle. */
final readonly class BrMembershipSnapshot
{
    public function __construct(
        private string $memberGroupId,
        private bool $retentionPaused = false,
    )
    {
    }

    public function memberGroupId(): string
    {
        return $this->memberGroupId;
    }

    public function allowsRetention(): bool
    {
        return !$this->retentionPaused;
    }
}
