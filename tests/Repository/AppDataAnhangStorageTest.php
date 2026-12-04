<?php

declare(strict_types=1);

namespace OCP\Files
{
    class NotFoundException extends \RuntimeException {}
}

namespace OCP\Files\SimpleFS
{
    interface ISimpleFolder {}
}

namespace OCP\Files\AppData
{
    interface IAppDataFactory
    {
        public function get(string $appId): mixed;
    }
}

namespace
{
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\Repository\AppDataAnhangStorage;
    use OCP\Files\AppData\IAppDataFactory;
    use OCP\Files\NotFoundException;
    use OCP\Files\SimpleFS\ISimpleFolder;

    $folder = new class implements ISimpleFolder
    {
        public bool $missing = false;
        public bool $fail = false;
        public int $created = 0;
        public array $files = [];

        public function getFolder(string $name): self
        {
            if ($this->fail)
            {
                throw new RuntimeException('Synthetic storage unavailable.');
            }
            if ($this->missing)
            {
                throw new NotFoundException('Synthetic missing folder.');
            }
            return $this;
        }

        public function newFolder(string $name): self
        {
            $this->created++;
            return $this;
        }

        public function delete(): void
        {
            $this->files = [];
        }

        public function fileExists(string $name): bool
        {
            return isset($this->files[$name]);
        }

        public function getFile(string $name): object
        {
            return new class($this, $name)
            {
                public function __construct(private object $folder, private string $name) {}
                public function delete(): void
                {
                    unset($this->folder->files[$this->name]);
                }
                public function getContent(): string
                {
                    return $this->folder->files[$this->name];
                }
            };
        }
    };
    $factory = new class($folder) implements IAppDataFactory
    {
        public function __construct(private ISimpleFolder $folder) {}
        public function get(string $appId): mixed
        {
            return $this->folder;
        }
    };
    $storage = new AppDataAnhangStorage($factory);
    $folder->files['1-test.txt'] = 'synthetic';
    if ($storage->get('anhaenge/1/1-test.txt') !== 'synthetic')
    {
        throw new RuntimeException('Native Ablage muss vorhandene Datei lesen.');
    }
    $storage->delete('anhaenge/1/1-test.txt');
    $storage->delete('anhaenge/1/1-test.txt');
    if ($folder->files !== [])
    {
        throw new RuntimeException('Löschen muss idempotent sein.');
    }
    $folder->files['999-fragment.txt'] = 'synthetic';
    $storage->deleteForEntry(1);
    if ($folder->files !== [])
    {
        throw new RuntimeException('Eintragablage muss auch unindizierte Uploadfragmente entfernen.');
    }
    $folder->missing = true;
    $storage->delete('anhaenge/1/1-test.txt');
    $storage->deleteForEntry(1);
    if ($storage->get('anhaenge/1/1-test.txt') !== null || $folder->created !== 0)
    {
        throw new RuntimeException('Fehlende Ablage darf beim Löschen/Lesen nicht angelegt werden.');
    }
    $folder->fail = true;
    foreach (['delete', 'get'] as $method)
    {
        try
        {
            $storage->{$method}('anhaenge/1/1-test.txt');
            throw new RuntimeException('Ablagefehler darf nicht als fehlende Datei verschluckt werden.');
        }
        catch (RuntimeException $error)
        {
            if ($error->getMessage() !== 'Synthetic storage unavailable.')
            {
                throw $error;
            }
        }
    }
    foreach (['../file', 'anhaenge//file', '/file'] as $invalid)
    {
        try
        {
            $storage->delete($invalid);
            throw new RuntimeException('Ungültiger Ablagepfad muss abgewiesen werden.');
        }
        catch (RuntimeException $error)
        {
            if ($error->getMessage() !== 'Ungültiger Ablagepfad.')
            {
                throw $error;
            }
        }
    }
    echo "AppDataAnhangStorageTest: OK\n";
}
