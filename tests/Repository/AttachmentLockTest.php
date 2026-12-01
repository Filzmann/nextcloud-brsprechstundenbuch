<?php

declare(strict_types=1);

namespace OCP
{
    interface IDBConnection {}
}

namespace OCP\DB\QueryBuilder
{
    interface IQueryBuilder
    {
        public const PARAM_INT = 1;
    }
}

namespace
{
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\Repository\DbSprechstundenStore;
    use OCP\IDBConnection;

    $db = new class implements IDBConnection
    {
        public array $events = [];
        public bool $failLock = false;
        public bool $failCommit = false;

        public function beginTransaction(): void { $this->events[] = 'begin'; }
        public function commit(): void
        {
            $this->events[] = 'commit';
            if ($this->failCommit) throw new RuntimeException('Synthetic commit failure.');
        }
        public function rollBack(): void { $this->events[] = 'rollback'; }
        public function getQueryBuilder(): object
        {
            return new class($this)
            {
                public function __construct(private object $db) {}
                public function update(string $table): self
                {
                    if ($table !== 'brsprech_sp') throw new RuntimeException('Falscher Sperrscope.');
                    return $this;
                }
                public function createNamedParameter(mixed $value, int $type): string
                {
                    if ($value !== 42 || $type !== 1) throw new RuntimeException('Sperr-ID muss gebunden und typisiert sein.');
                    return ':bound';
                }
                public function set(string $column, string $value): self { return $this; }
                public function where(mixed $value): self { return $this; }
                public function expr(): self { return $this; }
                public function eq(string $column, string $value): string { return 'bound-id'; }
                public function executeStatement(): int
                {
                    $this->db->events[] = 'lock';
                    if ($this->db->failLock) throw new RuntimeException('Synthetic lock failure.');
                    return 1;
                }
            };
        }
    };
    $store = new DbSprechstundenStore($db);
    $value = $store->withSprechstundeLock(42, static function () use ($db): string
    {
        $db->events[] = 'mutation';
        return 'result';
    });
    if ($value !== 'result' || $db->events !== ['begin', 'lock', 'mutation', 'commit'])
    {
        throw new RuntimeException('Anhangmutation muss erst nach Sperrerwerb und vor Commit laufen.');
    }
    $db->events = [];
    try
    {
        $store->withSprechstundeLock(42, static function () use ($db): void
        {
            $db->events[] = 'mutation';
            throw new RuntimeException('Synthetic mutation failure.');
        });
    }
    catch (RuntimeException $error)
    {
        if ($error->getMessage() !== 'Synthetic mutation failure.') throw $error;
    }
    if ($db->events !== ['begin', 'lock', 'mutation', 'rollback'])
    {
        throw new RuntimeException('Fehlgeschlagene Mutation muss zurückrollen.');
    }
    $db->events = [];
    $db->failLock = true;
    try
    {
        $store->withSprechstundeLock(42, static function () use ($db): void { $db->events[] = 'forbidden'; });
    }
    catch (RuntimeException $error)
    {
        if ($error->getMessage() !== 'Synthetic lock failure.') throw $error;
    }
    if ($db->events !== ['begin', 'lock', 'rollback'])
    {
        throw new RuntimeException('Verweigerter Sperrerwerb darf keine Mutation ausführen.');
    }
    $db->events = [];
    $db->failLock = false;
    $db->failCommit = true;
    try
    {
        $store->withSprechstundeLock(42, static function () use ($db): void
        {
            $db->events[] = 'file';
        }, static function () use ($db): void
        {
            $db->events[] = 'cleanup';
        });
    }
    catch (RuntimeException $error)
    {
        if ($error->getMessage() !== 'Synthetic commit failure.') throw $error;
    }
    if ($db->events !== ['begin', 'lock', 'file', 'commit', 'cleanup', 'rollback'])
    {
        throw new RuntimeException('Dateikompensation muss vor Rollback und Sperrfreigabe laufen.');
    }
    $db->events = [];
    try
    {
        $store->withSprechstundeLock(42, static function () use ($db): void
        {
            $db->events[] = 'file';
        }, static function () use ($db): void
        {
            $db->events[] = 'cleanup';
            throw new RuntimeException('Synthetic cleanup failure.');
        });
    }
    catch (RuntimeException $error)
    {
        if ($error->getMessage() !== 'Synthetic cleanup failure.') throw $error;
    }
    if ($db->events !== ['begin', 'lock', 'file', 'commit', 'cleanup', 'rollback'])
    {
        throw new RuntimeException('Auch fehlgeschlagene Kompensation muss DB-Rollback auslösen.');
    }
    echo "AttachmentLockTest: OK\n";
}
