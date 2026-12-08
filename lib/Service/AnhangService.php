<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Service;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use OCA\BrSprechstundenbuch\Repository\AnhangStorage;
use OCA\BrSprechstundenbuch\Repository\SprechstundenStore;
use RuntimeException;

/**
 * Anhänge an Sprechstunden-Einträgen: Metadaten in brsprech_anhaenge,
 * Binärdaten in der AppData-Ablage. Lesen: jedes BR-Mitglied; Schreiben: nur
 * Ersteller oder eingeladene Bearbeiter der Sprechstunde.
 * Rechtsgrundlage Lesen: BR-Mitglieder haben nach BetrVG Anspruch auf Einsicht
 * in alle Unterlagen des Betriebsrats — der lesende Zugriff ist daher für die
 * gesamte BR-Gruppe geöffnet und nicht pro Eintrag eingeschränkt.
 */
final class AnhangService
{
    public const MAX_SIZE = 25 * 1024 * 1024;
    public const MAX_PER_ENTRY = 10;
    public const MAX_NAME = 255;
    public const MAX_MIME = 128;

    public function __construct(
        private SprechstundenAccessService $access,
        private SprechstundenService $sprechstunden,
        private SprechstundenStore $store,
        private AnhangStorage $storage,
    )
    {
    }

    /** @return array<string, mixed> die Anhang-Metadaten */
    public function addAnhang(string $memberUid, int $eintragId, string $fileName, string $mimeType, string $content): array
    {
        $entry = $this->assertCanEditEntry($memberUid, $eintragId);
        $createdPath = null;
        return $this->store->withSprechstundeLock((int)$entry['sprechstunden_id'], function () use ($memberUid, $eintragId, $fileName, $mimeType, $content, &$createdPath): array
        {
            return $this->addLocked($memberUid, $eintragId, $fileName, $mimeType, $content, $createdPath);
        }, function () use (&$createdPath): void
        {
            if ($createdPath === null)
            {
                return;
            }
            // Die Sperre bleibt bis nach der Dateikompensation bestehen: eine
            // zurückgerollte ID darf erst danach erneut verwendet werden.
            try
            {
                $this->storage->delete($createdPath);
            }
            catch (\Throwable $cleanupError)
            {
                throw new RuntimeException('Der Anhang konnte nach einem Speicherfehler nicht bereinigt werden.', 0, $cleanupError);
            }
        });
    }

    /** @return array<string, mixed> */
    private function addLocked(string $memberUid, int $eintragId, string $fileName, string $mimeType, string $content, ?string &$createdPath): array
    {
        $this->assertCanEditEntry($memberUid, $eintragId);
        $name = self::sanitizeFileName($fileName);
        $size = strlen($content);
        if ($size === 0)
        {
            throw new InvalidArgumentException('Die Datei ist leer.');
        }
        if ($size > self::MAX_SIZE)
        {
            throw new InvalidArgumentException('Die Datei ist zu groß (maximal 25 MB).');
        }
        if (count($this->store->listAnhaengeForEintrag($eintragId)) >= self::MAX_PER_ENTRY)
        {
            throw new InvalidArgumentException('Pro Eintrag sind maximal 10 Anhänge möglich.');
        }
        // Der MIME-Typ wird serverseitig aus dem Inhalt erkannt (finfo); die
        // Client-Angabe ist nur Fallback und wird nie ungeprüft gespeichert.
        $detected = (new \finfo(FILEINFO_MIME_TYPE))->buffer($content);
        if (is_string($detected) && $detected !== '' && strlen($detected) <= self::MAX_MIME)
        {
            $mimeType = $detected;
        }
        elseif (!is_string($mimeType) || $mimeType === '' || strlen($mimeType) > self::MAX_MIME)
        {
            $mimeType = 'application/octet-stream';
        }
        $meta = $this->store->insertAnhang($eintragId, [
            'file_name' => $name,
            'mime_type' => $mimeType,
            'size' => $size,
            'uploaded_by' => $memberUid,
            'created_at' => new DateTimeImmutable('now', new DateTimeZone('UTC')),
        ]);
        $path = self::storagePath($eintragId, (int)$meta['id'], $name);
        $createdPath = $path;
        try
        {
            $this->storage->put($path, $content);
        }
        catch (\Throwable $error)
        {
            $this->store->deleteAnhang((int)$meta['id']);
            throw $error;
        }
        return $meta;
    }

    /** @return list<array<string, mixed>> */
    public function listAnhaenge(string $memberUid, int $eintragId): array
    {
        $entry = $this->store->getEntryById($eintragId);
        if ($entry === null || !$this->access->isBrMember($memberUid))
        {
            throw new SprechstundenAccessDeniedException('Nur BR-Mitglieder dürfen Anhänge lesen.');
        }
        return $this->store->listAnhaengeForEintrag($eintragId);
    }

    /** @return array{meta: array<string, mixed>, content: string} */
    public function getAnhang(string $memberUid, int $anhangId): array
    {
        if (!$this->access->isBrMember($memberUid))
        {
            throw new SprechstundenAccessDeniedException('Nur BR-Mitglieder dürfen Anhänge lesen.');
        }
        $meta = $this->store->getAnhangById($anhangId);
        if ($meta === null)
        {
            throw new SprechstundenAccessDeniedException('Nur BR-Mitglieder dürfen Anhänge lesen.');
        }
        $path = self::storagePath((int)$meta['eintrag_id'], $anhangId, (string)$meta['file_name']);
        $content = $this->storage->get($path);
        if ($content === null)
        {
            throw new RuntimeException('Der Anhang fehlt in der Ablage.');
        }
        return ['meta' => $meta, 'content' => $content];
    }

    public function removeAnhang(string $memberUid, int $anhangId): void
    {
        $meta = $this->store->getAnhangById($anhangId);
        if ($meta === null)
        {
            throw new SprechstundenAccessDeniedException('Nur der Ersteller oder eingeladene Bearbeiter dürfen diese Sprechstunde bearbeiten.');
        }
        $entry = $this->assertCanEditEntry($memberUid, (int)$meta['eintrag_id']);
        $this->store->withSprechstundeLock((int)$entry['sprechstunden_id'], function () use ($memberUid, $anhangId): void
        {
            $meta = $this->store->getAnhangById($anhangId);
            if ($meta === null)
            {
                throw new SprechstundenAccessDeniedException('Nur der Ersteller oder eingeladene Bearbeiter dürfen diese Sprechstunde bearbeiten.');
            }
            $this->assertCanEditEntry($memberUid, (int)$meta['eintrag_id']);
            $path = self::storagePath((int)$meta['eintrag_id'], $anhangId, (string)$meta['file_name']);
            $this->storage->delete($path);
            $this->store->deleteAnhang($anhangId);
        });
    }

    /** @return array<string, mixed> */
    private function assertCanEditEntry(string $memberUid, int $eintragId): array
    {
        if (!$this->access->isBrMember($memberUid))
        {
            throw new SprechstundenAccessDeniedException('Nur BR-Mitglieder dürfen Anhänge verwalten.');
        }
        $entry = $this->store->getEntryById($eintragId);
        if ($entry === null)
        {
            throw new SprechstundenAccessDeniedException('Nur der Ersteller oder eingeladene Bearbeiter dürfen diese Sprechstunde bearbeiten.');
        }
        $this->sprechstunden->assertCanEdit($memberUid, (int)$entry['sprechstunden_id']);
        return $entry;
    }

    /** Dateiname ohne Pfadanteile und Steuerzeichen, auf MAX_NAME Zeichen gekürzt. */
    public static function sanitizeFileName(string $fileName): string
    {
        $name = $fileName;
        $slash = max(strrpos($name, '/'), strrpos($name, '\\'));
        if ($slash !== false)
        {
            $name = substr($name, $slash + 1);
        }
        $name = (string)preg_replace('/[\x00-\x1F\x7F]/u', '', $name);
        $name = trim($name);
        if ($name === '' || $name === '.' || $name === '..')
        {
            throw new InvalidArgumentException('Der Dateiname ist ungültig.');
        }
        if (strlen($name) > self::MAX_NAME)
        {
            $name = substr($name, -self::MAX_NAME);
        }
        return $name;
    }

    /** Ablagepfad aus numerischen IDs und sanitiztem Namen (kein ungeprüfter Pfad aus Eingaben). */
    public static function storagePath(int $eintragId, int $anhangId, string $fileName): string
    {
        return 'anhaenge/' . $eintragId . '/' . $anhangId . '-' . self::sanitizeFileName($fileName);
    }
}
