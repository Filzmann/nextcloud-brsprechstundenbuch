<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Service;

use RuntimeException;

/** Der Termin konnte nicht im Nextcloud-Kalender des Nutzers angelegt werden. */
final class KalenderEventException extends RuntimeException
{
}
