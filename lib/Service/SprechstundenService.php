<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Service;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use OCA\BrSprechstundenbuch\Repository\SprechstundenStore;

/**
 * Fachlogik der Sprechstunden: Anlegen und Auflisten eigener Sprechstunden,
 * serverseitig auf BR-Mitglieder beschränkt (deny by default, fail-closed).
 */
final class SprechstundenService
{
    public function __construct(
        private SprechstundenAccessService $access,
        private SprechstundenStore $store,
    )
    {
    }

    /** @return array<string, mixed> */
    public function create(string $memberUid, string $date): array
    {
        $this->assertBrMember($memberUid);
        $normalized = self::normalizeDate($date);
        if ($this->store->existsForMemberDate($memberUid, $normalized))
        {
            throw new SprechstundenDuplicateException('Für dieses Datum existiert bereits eine Sprechstunde.');
        }
        return $this->store->insert([
            'member_uid' => $memberUid,
            'sprechstunde_date' => $normalized,
            'created_at' => new DateTimeImmutable('now', new DateTimeZone('UTC')),
        ]);
    }

    /** @return list<array<string, mixed>> */
    public function listOwn(string $memberUid): array
    {
        $this->assertBrMember($memberUid);
        return $this->store->listForMember($memberUid);
    }

    private function assertBrMember(string $memberUid): void
    {
        if (!$this->access->isBrMember($memberUid))
        {
            throw new SprechstundenAccessDeniedException('Nur BR-Mitglieder dürfen Sprechstunden erfassen.');
        }
    }

    private static function normalizeDate(string $date): string
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($parsed === false || $parsed->format('Y-m-d') !== $date)
        {
            throw new InvalidArgumentException('Das Datum muss im Format JJJJ-MM-TT angegeben werden.');
        }
        return $date;
    }
}
