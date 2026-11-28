<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\PublicApi\V1;

/**
 * Read-only Projektion der Sprechstunden seit einem Stichtag für den
 * Sprechstundenbericht in der folgenden BR-Sitzung (Cross-App-Vertrag zu
 * brtop, read-only). Es werden nur Metadaten (Datum, Mitglied, Anzahlen)
 * geliefert, keine Freitextinhalte.
 */
final class SprechstundenberichtSnapshot
{
    /**
     * @param list<array{date: string, member_uid: string, eintraege: int, wichtige: int, faelle: int}> $sprechstunden
     */
    public function __construct(
        private string $sinceDate,
        private array $sprechstunden,
    )
    {
    }

    public function sinceDate(): string
    {
        return $this->sinceDate;
    }

    /** @return list<array{date: string, member_uid: string, eintraege: int, wichtige: int, faelle: int}> */
    public function sprechstunden(): array
    {
        return $this->sprechstunden;
    }

    public function isEmpty(): bool
    {
        return $this->sprechstunden === [];
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'since_date' => $this->sinceDate,
            'sprechstunden' => $this->sprechstunden,
        ];
    }
}
