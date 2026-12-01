<?php

declare(strict_types=1);

namespace
{
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\Service\MembershipLock;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeAppConfig;
    use OCA\BrSprechstundenbuch\Tests\Support\FakeLockingProvider;
    use OCP\Lock\ILockingProvider;

    class_exists(FakeAppConfig::class); // deklariert den OCP\IAppConfig-Teststub

    // Zähl-Config, um clearCache-Aufrufe zu belegen
    $config = new class implements \OCP\IAppConfig {
        public int $clearCacheCalls = 0;
        public function getValueString(string $app, string $key, string $default = ''): string { return $default; }
        public function setValueString(string $app, string $key, string $value): void {}
        public function deleteKey(string $app, string $key): void {}
        public function clearCache(bool $reload = false): void
        {
            $this->clearCacheCalls++;
        }
    };
    $locking = new FakeLockingProvider();
    $lock = new MembershipLock($locking, $config);

    // withLock: exklusiver Lock auf dem gemeinsamen Schlüssel, clearCache nach
    // Sperrerwerb, Callback-Ergebnis wird durchgereicht, Lock wird freigegeben
    $result = $lock->withLock(static function () use ($locking, $config): string {
        if (!$locking->isLocked(MembershipLock::LOCK_KEY, ILockingProvider::LOCK_EXCLUSIVE))
        {
            throw new RuntimeException('Innerhalb des Callbacks muss der exklusive Lock gehalten sein.');
        }
        if ($config->clearCacheCalls !== 1)
        {
            throw new RuntimeException('Nach dem Sperrerwerb muss der AppConfig-Cache geleert werden.');
        }
        return 'ok';
    });
    if ($result !== 'ok'
        || $locking->events !== [
            ['acquire', MembershipLock::LOCK_KEY, ILockingProvider::LOCK_EXCLUSIVE],
            ['release', MembershipLock::LOCK_KEY, ILockingProvider::LOCK_EXCLUSIVE],
        ])
    {
        throw new RuntimeException('withLock muss acquire -> clearCache -> callback -> release in dieser Reihenfolge ausführen.');
    }

    // Fehler im Callback: Lock wird trotzdem freigegeben, Fehler wandert nach außen
    $locking->events = [];
    try
    {
        $lock->withLock(static function (): void {
            throw new RuntimeException('simulierter Fachfehler');
        });
        throw new RuntimeException('Fehler aus dem Callback muss durchgereicht werden.');
    }
    catch (RuntimeException $e)
    {
        if ($e->getMessage() !== 'simulierter Fachfehler')
        {
            throw $e;
        }
    }
    if ($locking->events !== [
        ['acquire', MembershipLock::LOCK_KEY, ILockingProvider::LOCK_EXCLUSIVE],
        ['release', MembershipLock::LOCK_KEY, ILockingProvider::LOCK_EXCLUSIVE],
    ] || $locking->isLocked(MembershipLock::LOCK_KEY, ILockingProvider::LOCK_EXCLUSIVE))
    {
        throw new RuntimeException('Der Lock muss auch im Fehlerfall freigegeben werden.');
    }

    echo "MembershipLockTest: OK\n";
}
