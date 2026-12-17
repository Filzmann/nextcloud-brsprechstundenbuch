<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Privacy;

use DomainException;
use InvalidArgumentException;
use OCA\BrSprechstundenbuch\Repository\SprechstundenStore;
use OCA\FlzDataProtection\PublicApi\V1\PersonalDataEntry;
use OCA\FlzDataProtection\PublicApi\V1\PersonalDataPage;
use OCA\FlzDataProtection\PublicApi\V1\PersonalDataProvider;
use OCA\FlzDataProtection\PublicApi\V1\PersonalDataRequest;
use OCA\FlzDataProtection\PublicApi\V1\ProviderDescriptor;

/**
 * Auskunft (Art. 15) über die eigenen Sprechstunden des anfragenden
 * Nextcloud-Nutzers. Freitextfelder (Absender, Kurzinhalt, Aktion, Fallfelder)
 * werden nicht ausgegeben, weil sie Drittpersonen betreffen können; der
 * Status bleibt daher immer 'partial' mit entsprechendem Hinweis.
 */
final class BrSprechstundenbuchPersonalDataProvider implements PersonalDataProvider
{
    private const CONTENT_RESTRICTIONS = [
        'Freitextfelder (Absender/Beteiligte, Kurzinhalt, Aktion/Ablage, Notiz, Thema, Maßnahmen usw.) werden nicht ausgegeben, weil sie Drittpersonen betreffen können.',
        'Inhalte angehängter Dokumente werden nicht ausgegeben; nur deren Anzahl je Sprechstunde erscheint in den Attributen.',
        'Termine und Kalender-Event-UIDs werden als Metadaten nicht einzeln ausgegeben; nur die Anzahl der Einträge ist sichtbar.',
    ];

    public function __construct(
        private SprechstundenStore $store,
        private ?BrSprechstundenbuchProcessingMetadataProvider $processingMetadata = null,
    )
    {
    }

    public function descriptor(): ProviderDescriptor
    {
        return new ProviderDescriptor('brsprechstundenbuch', 'BR-Sprechstundenbuch', '1.0', ['nextcloud-user'], ['personal-data'], 500);
    }

    public function collect(PersonalDataRequest $request): PersonalDataPage
    {
        if ($request->subject()->subjectType() !== 'nextcloud-user')
        {
            return new PersonalDataPage('not_applicable');
        }
        if ($request->cursor() !== null)
        {
            throw new InvalidArgumentException('BR-Sprechstundenbuch unterstützt kein Cursor-Paging.');
        }
        $uid = $request->subject()->subjectId();
        $rows = array_slice($this->store->listForMember($uid), 0, $request->pageLimit() + 1);
        $limited = count($this->store->listForMember($uid)) > $request->pageLimit();
        $restrictions = self::CONTENT_RESTRICTIONS;
        if ($limited)
        {
            $restrictions[] = 'Ausgabelimit erreicht; weitere eigene Sprechstunden können vorhanden sein.';
        }
        $policy = $this->entryPolicy();
        $recipientCategories = array_column($policy['recipients'], 'category');
        $items = [];
        foreach (array_slice($rows, 0, $request->pageLimit()) as $row)
        {
            $spId = (int)$row['id'];
            $items[] = new PersonalDataEntry(
                'sprechstunde',
                'Eigene Sprechstunde',
                'sprechstunde:' . $spId,
                'Sprechstunde vom ' . $this->date($row['sprechstunde_date'] ?? ''),
                'Dokumentation der BR-Sprechstunde (Art. 6 Abs. 1 lit. c DSGVO, BetrVG)',
                'Gremiendaten mit Erfassungsbezug zum anfragenden Nutzer',
                $recipientCategories,
                $policy['retention']['duration_or_deadline'],
                'Keine Drittlandübermittlung vorgesehen.',
                'Es findet keine automatisierte Entscheidung mit rechtlicher oder vergleichbar erheblicher Wirkung statt.',
                'Freitextfelder der Einträge und Fälle werden wegen möglichen Drittpersonenbezugs nicht ausgegeben.',
                [
                    'Datum' => $this->date($row['sprechstunde_date'] ?? ''),
                    'Anzahl Einträge' => count($this->store->listEntriesForSprechstunde($spId)),
                    'Anzahl Einzelfälle' => count($this->store->listFaelleForSprechstunde($spId)),
                    'Anzahl Anhänge' => array_sum(array_map(
                        fn(array $e): int => count($this->store->listAnhaengeForEintrag((int)$e['id'])),
                        $this->store->listEntriesForSprechstunde($spId),
                    )),
                    'Erfasst am' => $this->dateTime($row['created_at'] ?? ''),
                ],
            );
        }
        return new PersonalDataPage('partial', $items, $restrictions);
    }

    /** @return array<string, mixed> */
    private function entryPolicy(): array
    {
        $catalog = ($this->processingMetadata ?? new BrSprechstundenbuchProcessingMetadataProvider())->catalog()->toArray();
        foreach ($catalog['processings'] as $processing)
        {
            if ($processing['processing_id'] === 'sprechstundenbuch_eintraege')
            {
                return $processing;
            }
        }
        throw new DomainException('Der Verarbeitungsmetadaten-Katalog ist ungültig.');
    }

    private function date(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface)
        {
            return $value->format('d.m.Y');
        }
        $timestamp = strtotime((string)$value);
        return $timestamp === false ? (string)$value : date('d.m.Y', $timestamp);
    }

    private function dateTime(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface)
        {
            return $value->format('d.m.Y, H:i') . ' Uhr';
        }
        $timestamp = strtotime((string)$value);
        return $timestamp === false ? (string)$value : date('d.m.Y, H:i', $timestamp) . ' Uhr';
    }
}
