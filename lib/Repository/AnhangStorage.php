<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Repository;

/**
 * Ablage für Anhang-Binärdaten. Pfade werden app-intern aus numerischen IDs
 * und sanitizten Dateinamen gebaut; '..' und leere Segmente sind verboten.
 */
interface AnhangStorage
{
    public function put(string $path, string $content): void;

    /** @return string|null Dateiinhalt oder null, wenn nicht vorhanden */
    public function get(string $path): ?string;

    public function delete(string $path): void;

    /** Entfernt ausschließlich die app-eigene Ablage eines Eintrags, inklusive Uploadfragmenten. */
    public function deleteForEntry(int $entryId): void;
}
