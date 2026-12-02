<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Service;

use OCP\IAppConfig;
use OCP\Lock\ILockingProvider;
use UnexpectedValueException;

/**
 * Serialisiert app-eigene Konfigurationsänderungen und leert den Requestcache.
 * Die Sperre umschließt keine native Gruppenbackendlöschung; sie allein ist
 * deshalb kein Freigabenachweis für automatische Retention oder Wiederaufnahme.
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
            if (!$this->locking->isLocked(self::LOCK_KEY, ILockingProvider::LOCK_EXCLUSIVE))
            {
                throw new UnexpectedValueException('Membership retention lock is not effective.');
            }
            $this->config->clearCache();
            return $critical();
        }
        finally
        {
            $this->locking->releaseLock(self::LOCK_KEY, ILockingProvider::LOCK_EXCLUSIVE);
        }
    }
}
