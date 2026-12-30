<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Repository;

use DateTimeImmutable;

interface SprechstundenStore
{
    /**
     * Führt eine Mutation unter exklusiver Sprechstunden-Zeilensperre aus.
     * Optionale Dateikompensation läuft bei Fehler vor Rollback und Sperrfreigabe.
     */
    public function withSprechstundeLock(int $id, callable $operation, ?callable $onFailure = null): mixed;

    /** @param array<string, mixed> $row @return array<string, mixed> */
    public function insert(array $row): array;

    public function existsForMemberDate(string $memberUid, string $date): bool;

    /** @return list<array<string, mixed>> */
    public function listForMember(string $memberUid): array;

    /** @return list<array<string, mixed>> */
    public function listAll(): array;

    /** @return array<string, mixed>|null */
    public function getById(int $id): ?array;

    /** @return list<string> member_uid der eingeladenen Bearbeiter */
    public function listEditorsForSprechstunde(int $sprechstundenId): array;

    public function isEditor(int $sprechstundenId, string $memberUid): bool;

    /** @return array<string, mixed> die neue Bearbeiter-Zeile */
    public function addEditor(int $sprechstundenId, string $memberUid, string $invitedBy, DateTimeImmutable $invitedAt): array;

    public function removeEditor(int $sprechstundenId, string $memberUid): bool;

    /** @param array<string, mixed> $entry @return array<string, mixed> */
    public function insertEntry(int $sprechstundenId, array $entry): array;

    /** @return array<string, mixed>|null */
    public function getEntryById(int $eintragId): ?array;

    /** @param array<string, mixed> $changes @return array<string, mixed>|null */
    public function updateEntry(int $eintragId, array $changes): ?array;

    /** @return list<array<string, mixed>> */
    public function listEntriesForSprechstunde(int $sprechstundenId): array;

    /**
     * Volltextsuche über alle Einträge (Kurzinhalt, Aktion, Absender, Beteiligte,
     * Tags; case-insensitive). Liefert die Einträge angereichert um die
     * Sprechstunden-Metadaten sprechstunde_date/member_uid/anlass, sortiert nach
     * Sprechstunden-Datum und Eintrags-ID absteigend.
     * @return list<array<string, mixed>>
     */
    public function searchEntries(string $q): array;

    /** @return array<string, int> Anzahl Einträge je Bereichs-Key */
    public function countEntriesByBereich(): array;

    /** Ordnet alle Einträge eines Bereichs einem Zielbereich zu. @return int Anzahl umgebuchter Einträge */
    public function reassignBereich(string $alt, string $ziel): int;

    /** @return list<string> alle bekannten Tags über alle Einträge (Vorschläge) */
    public function listAllTags(): array;

    /** @return list<string> alle bekannten Tags über alle Fallakten (Vorschläge) */
    public function listAllFallTags(): array;

    /**
     * Entfernt einen Tag zentral aus den Tags aller Einträge und Fallakten
     * aller Sprechstunden (zentrale Tag-Löschung aus den Einstellungen),
     * einschließlich entkoppelter Fälle ohne Sprechstunden-Bezug.
     * @return int Anzahl der geänderten Datensätze (Einträge + Fälle)
     */
    public function removeTagGlobal(string $tag): int;

    /** @return list<string> alle bekannten Beteiligten über alle Einträge (Vorschläge) */
    public function listAllBeteiligte(): array;

    /** @return list<string> alle bekannten Aktions-Werte über alle Einträge (Vorschläge für das Aktions-Kombifeld) */
    public function listAllAktionen(): array;

    /** Setzt die Kalender-Event-UID eines Eintrags; @return array<string, mixed>|null */
    public function setEntryKalenderEventUid(int $eintragId, ?string $eventUid): ?array;

    /** Setzt den Termin-Titel (Betreff) eines Eintrags; @return array<string, mixed>|null */
    public function setEntryTerminTitel(int $eintragId, ?string $titel): ?array;

    /** @param array<string, mixed> $meta @return array<string, mixed> */
    public function insertAnhang(int $eintragId, array $meta): array;

    /** @return list<array<string, mixed>> */
    public function listAnhaengeForEintrag(int $eintragId): array;

    /** @return array<string, mixed>|null */
    public function getAnhangById(int $anhangId): ?array;

    public function deleteAnhang(int $anhangId): bool;

    /** @return list<int> Anhang-IDs aller Einträge einer Sprechstunde (Kaskadenlöschung) */
    public function listAnhangIdsForSprechstunde(int $sprechstundenId): array;

    /** @param array<string, mixed> $fall @return array<string, mixed> */
    public function insertFall(int $sprechstundenId, array $fall): array;

    /** @return array<string, mixed>|null */
    public function getFallById(int $id): ?array;

    /** @param array<string, mixed> $changes @return array<string, mixed> */
    public function updateFall(int $id, array $changes): array;

    /** @return list<array<string, mixed>> */
    public function listFaelleForSprechstunde(int $sprechstundenId): array;

    /** @return list<array<string, mixed>> */
    public function listAllFaelle(): array;

    /**
     * Alle mit MoG (Monatsgespräch) markierten Einträge, angereichert um die
     * Sprechstunden-Metadaten sprechstunde_date/member_uid.
     * @return list<array<string, mixed>>
     */
    public function listMogEntries(): array;

    /**
     * Alle mit MoG (Monatsgespräch) markierten Einzelfälle, angereichert um
     * sprechstunde_date (null bei entkoppelten Fällen).
     * @return list<array<string, mixed>>
     */
    public function listMogFaelle(): array;

    /** @return list<string> distinct member_uid aller Sprechstunden */
    public function listMemberUids(): array;

    /** Löscht alle Sprechstunden samt Einträgen und Fällen eines Mitglieds; @return int Anzahl gelöschter Sprechstunden */
    public function deleteForMember(string $memberUid): int;

    /** Löscht eine Sprechstunde samt Einträgen und Fällen; @return bool true bei Erfolg */
    public function deleteSprechstunde(int $id): bool;

    /**
     * Entkoppelt Fallakten von einer Sprechstunde, bevor diese gelöscht wird:
     * sprechstunden_id/eintrag_id werden NULL, verknüpfte eintrag_ids der
     * gelöschten Einträge werden entfernt. @return int Anzahl entkoppelter Fälle
     */
    public function detachFaelleFromSprechstunde(int $sprechstundenId): int;

    /**
     * Entkoppelt Fallakten von einem einzelnen Eintrag, bevor dieser gelöscht
     * wird: eintrag_id wird NULL, der Eintrag aus eintrag_ids entfernt und im
     * eintrag_verlauf mit removed=true samt Text erhalten.
     * @return int Anzahl entkoppelter Fälle
     */
    public function detachFaelleFromEntry(int $eintragId): int;

    /** Löscht einen Eintrag samt Anhang-Metadaten; @return bool true bei Erfolg */
    public function deleteEntry(int $eintragId): bool;

    /** Setzt den Abschlussstatus einer Sprechstunde; @return array<string, mixed>|null die aktualisierte Sprechstunde */
    public function closeSprechstunde(int $sprechstundenId, string $abgeschlossenAm): ?array;

    /**
     * Ersetzt alle persönlichen Referenzen (Mitglieds-UIDs, Absender, Kontaktdaten)
     * deterministisch durch Pseudonyme. Bereits pseudonymisierte Werte bleiben durch
     * das Pseudonym-Callback unverändert (idempotent). Fachliche Freitextfelder und
     * Dateinamen bleiben als Gremiumdatensatz erhalten.
     * @param callable(string): string $pseudonym
     * @return array<string, int> Anzahl geänderter Zeilen je Tabelle
     */
    public function pseudonymizePersonalReferences(callable $pseudonym): array;
}
