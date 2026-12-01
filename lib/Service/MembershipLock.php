<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Service;

use OCP\IAppConfig;
use OCP\Lock\ILockingProvider;

/**
 * Gemeinsame Sperrgrenze für Konfigurationsänderungen (Gruppenwahl, Gruppenlöschung,
 * Wiederaufnahme) und Retentionläufe: beide Pfade acquire'n denselben exklusiven
 * Lock und leeren danach den requestlokalen AppConfig-Cache, sodass innerhalb des
 * Locks immer der committete Stand gelesen wird. Schließt die Lücke zwischen
 * Prüfung und destruktiver Aktion (freigegebenes Verfahren, Simon 2026-12).
 */
final class MembershipLock
{
    public const LOCK_KEY = 'brsprechstundenbuch:membership-retention';

    public function __construct(
        private ILockingProvider $locking,
        private IAppConfig $config,
    )
    {
    }

    /**
     * @template T
     * @param callable(): T $critical
     * @return T
     */
    public function withLock(callable $critical): mixed
    {
        $this->locking->acquireLock(self::LOCK_KEY, ILockingProvider::LOCK_EXCLUSIVE);
        try
        {
            $this->config->clearCache();
            return $critical();
        }
        finally
        {
            $this->locking->releaseLock(self::LOCK_KEY, ILockingProvider::LOCK_EXCLUSIVE);
        }
    }
}
