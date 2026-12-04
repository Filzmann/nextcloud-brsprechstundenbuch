<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Repository;

use OCA\BrSprechstundenbuch\AppInfo\Application;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\SimpleFS\ISimpleFolder;
use RuntimeException;
use OCP\Files\NotFoundException;

/** Anhang-Ablage in der Nextcloud-AppData der App (native Dateiablage, kein Fremdzugriff). */
final class AppDataAnhangStorage implements AnhangStorage
{
    public function __construct(
        private IAppDataFactory $appDataFactory,
    )
    {
    }

    public function put(string $path, string $content): void
    {
        $segments = $this->segments($path);
        $fileName = array_pop($segments);
        $folder = $this->folder($segments);
        if ($folder->fileExists($fileName))
        {
            $folder->getFile($fileName)->putContent($content);
            return;
        }
        $folder->newFile($fileName, $content);
    }

    public function get(string $path): ?string
    {
        $segments = $this->segments($path);
        $fileName = array_pop($segments);
        $folder = $this->folder($segments, false);
        if ($folder === null || !$folder->fileExists($fileName))
        {
            return null;
        }
        return $folder->getFile($fileName)->getContent();
    }

    public function delete(string $path): void
    {
        $segments = $this->segments($path);
        $fileName = array_pop($segments);
        $folder = $this->folder($segments, false);
        if ($folder !== null && $folder->fileExists($fileName))
        {
            $folder->getFile($fileName)->delete();
        }
    }

    public function deleteForEntry(int $entryId): void
    {
        if ($entryId < 1)
        {
            throw new RuntimeException('Ungültiger Ablagepfad.');
        }
        $folder = $this->folder(['anhaenge', (string)$entryId], false);
        if ($folder !== null)
        {
            $folder->delete();
        }
    }

    /** @return list<string> */
    private function segments(string $path): array
    {
        $segments = [];
        foreach (explode('/', $path) as $segment)
        {
            if ($segment === '' || $segment === '.' || $segment === '..')
            {
                throw new RuntimeException('Ungültiger Ablagepfad.');
            }
            $segments[] = $segment;
        }
        if ($segments === [])
        {
            throw new RuntimeException('Ungültiger Ablagepfad.');
        }
        return $segments;
    }

    /** @param list<string> $segments @return ISimpleFolder|null */
    private function folder(array $segments, bool $create = true): ?ISimpleFolder
    {
        $root = $this->appDataFactory->get(Application::APP_ID);
        $folder = null;
        foreach ($segments as $segment)
        {
            try
            {
                $folder = $folder === null ? $root->getFolder($segment) : $folder->getFolder($segment);
            }
            catch (NotFoundException)
            {
                if (!$create)
                {
                    return null;
                }
                $folder = $folder === null ? $root->newFolder($segment) : $folder->newFolder($segment);
            }
        }
        return $folder;
    }
}
