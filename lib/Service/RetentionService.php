<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Service;

use OCA\BrSprechstundenbuch\Repository\SprechstundenStore;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * Gremiendaten bleiben beim Gremium, auch wenn ein erfassendes Mitglied ausscheidet.
 * Der frühere UID-weite Löschpfad ist gesperrt. Persönliche Nextcloud-Ablagen,
 * Kalender und Notizen gehören nicht zum Aufbewahrungsumfang dieser App.
 */
final class RetentionService
{
    // Frühere Marker bleiben für die Bestandsklärung unverändert erhalten.
    public const MARKER_PREFIX = 'amtszeit_ende_';
    public const RETENTION_SECONDS = 365 * 86400;

    public function __construct(
        SprechstundenAccessService $access,
        SprechstundenStore $store,
        IAppConfig $config,
        MembershipLock $lock,
        ITimeFactory $time,
        LoggerInterface $logger,
        AnhangLifecycleService $anhaenge,
    )
    {
    }

    /** @return array{marked: list<string>, deleted: list<string>} */
    public function run(): array
    {
        return ['marked' => [], 'deleted' => []];
    }
}
