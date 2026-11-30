<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Tests\Support;

use OCA\BrSprechstundenbuch\Repository\AnhangStorage;

/** Test-Double: In-Memory-Anhang-Ablage. */
final class InMemoryAnhangStorage implements AnhangStorage {
    /** @var array<string, string> */
    public array $files = [];

    public function put(string $path, string $content): void {
        $this->files[$path] = $content;
    }

    public function get(string $path): ?string {
        return $this->files[$path] ?? null;
    }

    public function delete(string $path): void {
        unset($this->files[$path]);
    }
}
