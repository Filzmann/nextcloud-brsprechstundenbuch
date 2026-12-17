<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\PublicApi\V1;

/**
 * Read-only Projektion der wichtigen Sprechstundeneinträge in einem
 * Sitzungszeitraum für die Protokollvorlage der BR-Sitzung (Cross-App-Vertrag
 * zu brtop, read-only). Werte sind bei Erstellung eingefroren; ein neuer Abruf
 * liest den aktuellen Stand.
 */
final class SprechstundenprotokollSnapshot
{
    /**
     * @param list<array{date: string, member_uid: string, eintraege: list<array{kurzinhalt: string}>}> $sprechstunden
     */
    public function __construct(
        private array $sprechstunden,
    )
    {
    }

    /** @return list<array{date: string, member_uid: string, eintraege: list<array{kurzinhalt: string}>}> */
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
            'sprechstunden' => $this->sprechstunden,
        ];
    }
}
