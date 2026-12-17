<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\PublicApi\V1;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\BrSprechstundenbuch\Repository\SprechstundenStore;
use OCA\BrSprechstundenbuch\Service\SprechstundenAccessDeniedException;
use OCA\BrSprechstundenbuch\Service\SprechstundenAccessService;
use OCP\IUserSession;

/**
 * Öffentlicher V1-Vertrag für die Protokollvorlage einer BR-Sitzung: Liefert
 * alle Sprechstunden in einem Sitzungszeitraum (untere Grenze exklusive,
 * obere inklusive) samt der als wichtig markierten Kurztexte. Zugriff nur
 * für das eigene BR-Mitgliedskonto (fail-closed); read-only.
 */
final class SprechstundenprotokollService
{
    public function __construct(
        private IUserSession $session,
        private SprechstundenAccessService $access,
        private SprechstundenStore $store,
    )
    {
    }

    /**
     * @param string $requesterUid anfragendes BR-Mitglied (Nextcloud-UID); muss der Session-UID entsprechen
     * @param string $sinceDate untere Grenze im Format JJJJ-MM-TT (exklusive, z. B. Datum der letzten Sitzung)
     * @param string $throughDate obere Grenze im Format JJJJ-MM-TT (inklusive, z. B. Sitzungstag)
     */
    public function templatesBetween(string $requesterUid, string $sinceDate, string $throughDate): SprechstundenprotokollSnapshot
    {
        $actor = $this->session->getUser()?->getUID() ?? '';
        if ($actor === '' || $actor !== $requesterUid || !$this->access->isBrMember($requesterUid))
        {
            throw new SprechstundenAccessDeniedException('Nur das eigene BR-Mitgliedskonto darf die Protokollvorlage abrufen.');
        }
        $since = $this->parseDate($sinceDate);
        $through = $this->parseDate($throughDate);
        if ($since >= $through)
        {
            throw new InvalidArgumentException('Der Sitzungszeitraum ist ungueltig.');
        }

        $items = [];
        foreach ($this->store->listAll() as $row)
        {
            $date = (string)$row['sprechstunde_date'];
            if ($date <= $since || $date > $through)
            {
                continue;
            }
            $eintraege = [];
            foreach ($this->store->listEntriesForSprechstunde((int)$row['id']) as $entry)
            {
                if ((bool)($entry['wichtig'] ?? false))
                {
                    $eintraege[] = ['kurzinhalt' => (string)($entry['kurzinhalt'] ?? '')];
                }
            }
            $items[] = [
                'date' => $date,
                'member_uid' => (string)$row['member_uid'],
                'eintraege' => $eintraege,
            ];
        }
        usort($items, static fn (array $a, array $b): int => strcmp($a['date'], $b['date']) ?: strcmp($a['member_uid'], $b['member_uid']));

        return new SprechstundenprotokollSnapshot($items);
    }

    private function parseDate(string $date): string
    {
        if (str_contains($date, "\0"))
        {
            throw new InvalidArgumentException('Das Datum muss im Format JJJJ-MM-TT angegeben werden.');
        }
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($parsed === false || $parsed->format('Y-m-d') !== $date)
        {
            throw new InvalidArgumentException('Das Datum muss im Format JJJJ-MM-TT angegeben werden.');
        }
        return $date;
    }
}
