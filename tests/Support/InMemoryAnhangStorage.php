<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Tests\Support;

use OCA\BrSprechstundenbuch\Repository\AnhangStorage;

/** Test-Double: In-Memory-Anhang-Ablage. */
final class InMemoryAnhangStorage implements AnhangStorage {
    /** @var array<string, string> */
    public array $files = [];
    public ?string $failDeletePath = null;

    public function put(string $path, string $content): void {
        $this->files[$path] = $content;
    }

    public function get(string $path): ?string {
        return $this->files[$path] ?? null;
    }

    public function deleteForEntry(int $entryId): void
    {
        foreach (array_keys($this->files) as $path)
        {
            if (str_starts_with($path, 'anhaenge/' . $entryId . '/'))
            {
                $this->delete($path);
            }
        }
    }

    public function delete(string $path): void {
        if ($path === $this->failDeletePath)
        {
            throw new \RuntimeException('Synthetic storage deletion failed.');
        }
        unset($this->files[$path]);
    }
}
