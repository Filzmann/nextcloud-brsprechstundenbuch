<?php

declare(strict_types=1);

namespace OCP {
    if (!interface_exists(IAppConfig::class)) {
        interface IAppConfig {
            public function getValueString(string $app, string $key, string $default = ''): string;
            public function setValueString(string $app, string $key, string $value): void;
            public function deleteKey(string $app, string $key): void;
            public function clearCache(bool $reload = false): void;
        }
    }
}

namespace OCA\BrSprechstundenbuch\Tests\Support {
    use OCP\IAppConfig;

    /** In-Memory-AppConfig für Tests. */
    final class FakeAppConfig implements IAppConfig
    {
        /** @var array<string, string> */
        public array $values = [];

        public function getValueString(string $app, string $key, string $default = ''): string
        {
            return $this->values[$app . '/' . $key] ?? $default;
        }

        public function setValueString(string $app, string $key, string $value): void
        {
            $this->values[$app . '/' . $key] = $value;
        }

        public function deleteKey(string $app, string $key): void
        {
            unset($this->values[$app . '/' . $key]);
        }

        public function clearCache(bool $reload = false): void
        {
        }

        public function getValueBool(string $app, string $key, bool $default = false): bool
        {
            $raw = $this->values[$app . '/' . $key] ?? null;
            return $raw === null ? $default : in_array($raw, ['1', 'true', 'yes'], true);
        }

        public function setValueBool(string $app, string $key, bool $value): void
        {
            $this->values[$app . '/' . $key] = $value ? '1' : '0';
        }
    }
}
