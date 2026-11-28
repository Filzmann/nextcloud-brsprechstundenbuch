<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\PublicApi\V1;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\BrSprechstundenbuch\Repository\SprechstundenStore;
use OCA\BrSprechstundenbuch\Service\SprechstundenAccessDeniedException;
use OCA\BrSprechstundenbuch\Service\SprechstundenAccessService;

/**
 * Öffentlicher V1-Vertrag für den Sprechstundenbericht: Liefert alle
 * Sprechstunden nach einem Stichtag (z. B. Datum der letzten Sitzung) als
 * Metadaten-Snapshot für die (Sub-)TOPs „Bericht aus den Sprechstunden" in
 * brtop. Zugriff nur für BR-Mitglieder (fail-closed); keine Freitextinhalte.
 */
final class SprechstundenberichtService
{
    public function __construct(
        private SprechstundenAccessService $access,
        private SprechstundenStore $store,
    )
    {
    }

    /**
     * @param string $requesterUid anfragendes BR-Mitglied (Nextcloud-UID)
     * @param string $sinceDate Stichtag im Format JJJJ-MM-TT (exklusive)
     * @return SprechstundenberichtSnapshot
     */
    public function snapshotSince(string $requesterUid, string $sinceDate): SprechstundenberichtSnapshot
    {
        if (!$this->access->isBrMember($requesterUid))
        {
            throw new SprechstundenAccessDeniedException('Nur BR-Mitglieder dürfen Sprechstundenberichte abrufen.');
        }
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $sinceDate);
        if ($parsed === false || $parsed->format('Y-m-d') !== $sinceDate)
        {
            throw new InvalidArgumentException('Das Datum muss im Format JJJJ-MM-TT angegeben werden.');
        }
        $items = [];
        foreach ($this->store->listAll() as $row)
        {
            $date = (string)$row['sprechstunde_date'];
            if ($date <= $sinceDate)
            {
                continue;
            }
            $spId = (int)$row['id'];
            $entries = $this->store->listEntriesForSprechstunde($spId);
            $items[] = [
                'date' => $date,
                'member_uid' => (string)$row['member_uid'],
                'eintraege' => count($entries),
                'wichtige' => count(array_filter($entries, static fn (array $e): bool => (bool)($e['wichtig'] ?? false))),
                'faelle' => count($this->store->listFaelleForSprechstunde($spId)),
            ];
        }
        usort($items, static fn (array $a, array $b): int => strcmp($a['date'], $b['date']) ?: strcmp($a['member_uid'], $b['member_uid']));
        return new SprechstundenberichtSnapshot($sinceDate, $items);
    }
}
