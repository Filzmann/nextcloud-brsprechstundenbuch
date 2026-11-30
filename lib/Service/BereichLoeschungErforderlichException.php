<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Service;

use InvalidArgumentException;

/**
 * Bereich soll gelöscht werden, hat aber noch Einträge, und es wurde kein
 * Verfahren (behalten/zuordnen) übergeben. Der Controller bildet das auf 422
 * mit key/label/anzahl_eintraege ab, damit die UI nachfragen kann.
 */
final class BereichLoeschungErforderlichException extends InvalidArgumentException
{
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly int $anzahlEintraege,
    )
    {
        parent::__construct('Der Bereich „' . $label . '“ hat noch ' . $anzahlEintraege . ' Einträge. Bitte Verfahren wählen (behalten oder zuordnen).');
    }
}
