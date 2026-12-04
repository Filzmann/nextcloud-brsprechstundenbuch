<?php

declare(strict_types=1);

namespace OCP\Lock {
    if (!interface_exists(ILockingProvider::class)) {
        interface ILockingProvider {
            public const LOCK_SHARED = 1;
            public const LOCK_EXCLUSIVE = 2;
            public function isLocked(string $path, int $type): bool;
            public function acquireLock(string $path, int $type, ?string $readablePath = null): void;
            public function releaseLock(string $path, int $type): void;
            public function changeLock(string $path, int $targetType): void;
            public function releaseAll(): void;
        }
    }
}

namespace OCA\BrSprechstundenbuch\Tests\Support {
    use OCP\Lock\ILockingProvider;

    /** In-Memory-Lock-Provider; protokolliert acquire/release für Sperrreihenfolgen. */
    final class FakeLockingProvider implements ILockingProvider
    {
        /** @var list<array{0: string, 1: string, 2: int}> */
        public array $events = [];
        public bool $failOnAcquire = false;
        /** @var array<string, int> */
        public array $held = [];

        public function isLocked(string $path, int $type): bool
        {
            return ($this->held[$path] ?? 0) !== 0;
        }

        public function acquireLock(string $path, int $type, ?string $readablePath = null): void
        {
            $this->events[] = ['acquire', $path, $type];
            if ($this->failOnAcquire)
            {
                throw new \RuntimeException('simulierter Lock-Fehler');
            }
            $this->held[$path] = $type;
        }

        public function releaseLock(string $path, int $type): void
        {
            $this->events[] = ['release', $path, $type];
            unset($this->held[$path]);
        }

        public function changeLock(string $path, int $targetType): void
        {
            $this->held[$path] = $targetType;
        }

        public function releaseAll(): void
        {
            $this->held = [];
        }
    }
}
