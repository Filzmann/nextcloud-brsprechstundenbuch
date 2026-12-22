<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\PublicApi\V1;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\BrSprechstundenbuch\Repository\SprechstundenStore;
use OCA\BrSprechstundenbuch\Service\SprechstundenAccessDeniedException;
use OCA\BrSprechstundenbuch\Service\SprechstundenAccessService;
use OCA\BrSprechstundenbuch\Service\SprechstundenService;

/**
 * Öffentlicher V1-Vertrag für den Sprechstundenbericht: Liefert alle
 * Sprechstunden nach einem Stichtag (z. B. Datum der letzten Sitzung) als
 * Metadaten-Snapshot für die (Sub-)TOPs „Bericht aus den Sprechstunden" in
 * brtop. Zugriff nur für BR-Mitglieder (fail-closed); keine Freitextinhalte.
 *
 * Zusätzlich die explizit beauftragte MoG-Schreibmethode: Das Entmarkieren
 * während des Monatsgesprächs (BR/GF) in brtop läuft über setMogMarkierung().
 */
final class SprechstundenberichtService
{
    public function __construct(
        private SprechstundenAccessService $access,
        private SprechstundenStore $store,
        private SprechstundenService $sprechstunden,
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

    /**
     * Öffentliche MoG-Liste (Monatsgespräch zwischen BR und GF): alle mit MoG
     * markierten Sprechstundeneinträge und Einzelfälle als Vorbereitung auf das
     * Monatsgespräch (Cross-App-Vertrag zu brtop, read-only, nur BR-Mitglieder).
     * @return array{eintraege: list<array<string, mixed>>, faelle: list<array<string, mixed>>}
     */
    public function monatsgespraechListe(string $requesterUid): array
    {
        if (!$this->access->isBrMember($requesterUid))
        {
            throw new SprechstundenAccessDeniedException('Nur BR-Mitglieder dürfen die MoG-Liste abrufen.');
        }
        $eintraege = [];
        foreach ($this->store->listMogEntries() as $entry)
        {
            $eintraege[] = [
                'id' => (int)$entry['id'],
                'sprechstunden_id' => (int)$entry['sprechstunden_id'],
                'date' => (string)($entry['sprechstunde_date'] ?? ''),
                'member_uid' => (string)($entry['member_uid'] ?? ''),
                'bereich' => (string)$entry['bereich'],
                'kurzinhalt' => (string)($entry['kurzinhalt'] ?? ''),
                'wichtig' => (bool)($entry['wichtig'] ?? false),
            ];
        }
        $faelle = [];
        foreach ($this->store->listMogFaelle() as $fall)
        {
            $faelle[] = [
                'id' => (int)$fall['id'],
                'sprechstunden_id' => $fall['sprechstunden_id'] !== null ? (int)$fall['sprechstunden_id'] : null,
                'date' => (string)($fall['sprechstunde_date'] ?? ''),
                'status' => (string)$fall['status'],
                'thema' => (string)($fall['thema'] ?? ''),
                'kontakt_name' => (string)($fall['kontakt_name'] ?? ''),
            ];
        }
        return ['eintraege' => $eintraege, 'faelle' => $faelle];
    }

    /**
     * Setzt oder entfernt die MoG-Markierung (Monatsgespräch BR/GF) an einem
     * Eintrag oder Einzelfall — gedacht für das Entmarkieren in der Sitzung
     * (brtop, TOP „Bericht aus den Sprechstunden"). Nur BR-Mitglieder mit
     * Bearbeitungsrecht am jeweiligen Objekt (Ersteller/Bearbeiter).
     *
     * @param string $requesterUid anfragendes BR-Mitglied (Nextcloud-UID)
     * @param string $typ 'eintrag' oder 'fall'
     * @return array{typ: string, id: int, mog: bool}
     */
    public function setMogMarkierung(string $requesterUid, string $typ, int $id, bool $mog): array
    {
        if (!$this->access->isBrMember($requesterUid))
        {
            throw new SprechstundenAccessDeniedException('Nur BR-Mitglieder dürfen MoG-Markierungen ändern.');
        }
        if ($typ === 'eintrag')
        {
            $this->sprechstunden->setEntryMog($requesterUid, $id, $mog);
        }
        elseif ($typ === 'fall')
        {
            $this->sprechstunden->setFallMog($requesterUid, $id, $mog);
        }
        else
        {
            throw new InvalidArgumentException('MoG-Typ muss "eintrag" oder "fall" sein.');
        }
        return ['typ' => $typ, 'id' => $id, 'mog' => $mog];
    }
}
