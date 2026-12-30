<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Service;

use OCA\BrSprechstundenbuch\Repository\AnhangStorage;
use OCA\BrSprechstundenbuch\Repository\SprechstundenStore;

/** Entfernt Binärdateien vor ihren letzten abrufbaren Metadaten. */
final class AnhangLifecycleService
{
    public function __construct(
        private SprechstundenStore $store,
        private AnhangStorage $storage,
    )
    {
    }

    public function deleteSprechstunde(int $id): bool
    {
        return $this->store->withSprechstundeLock($id, function () use ($id): bool
        {
            if ($this->store->getById($id) === null)
            {
                return false;
            }
            foreach ($this->store->listEntriesForSprechstunde($id) as $entry)
            {
                $this->storage->deleteForEntry((int)$entry['id']);
            }
            // Gremiendaten gehören dem Gremium: Fallakten werden vor dem
            // Löschen der Ursprungssprechstunde entkoppelt (NULL-Referenzen),
            // statt mitgelöscht zu werden.
            $this->store->detachFaelleFromSprechstunde($id);
            // Nach Fehlern bleiben Metadaten für einen wiederholbaren
            // Löschversuch erhalten; bereits entfernte Dateien dürfen fehlen.
            return $this->store->deleteSprechstunde($id);
        });
    }

    /**
     * Löscht einen einzelnen Eintrag: Binärdateien der Anhänge zuerst, dann
     * Fall-Entkopplung (Text bleibt im Verlauf), dann Metadaten + Eintrag.
     */
    public function deleteEntry(int $eintragId): bool
    {
        $entry = $this->store->getEntryById($eintragId);
        if ($entry === null)
        {
            return false;
        }
        return $this->store->withSprechstundeLock((int)$entry['sprechstunden_id'], function () use ($eintragId): bool
        {
            if ($this->store->getEntryById($eintragId) === null)
            {
                return false;
            }
            $this->storage->deleteForEntry($eintragId);
            $this->store->detachFaelleFromEntry($eintragId);
            return $this->store->deleteEntry($eintragId);
        });
    }

    public function deleteForMember(string $memberUid): int
    {
        $count = 0;
        foreach ($this->store->listForMember($memberUid) as $row)
        {
            if ($this->deleteSprechstunde((int)$row['id']))
            {
                $count++;
            }
        }
        return $count;
    }
}
