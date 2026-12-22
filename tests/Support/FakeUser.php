<?php

declare(strict_types=1);

namespace OCP {
    if (!interface_exists(IUser::class)) {
        interface IUser {
            public function getUID(): string;
            public function getBackendClassName(): string;
            public function canChangePassword(): bool;
            public function canChangeDisplayName(): bool;
            public function setPassword(string $password): bool;
            public function setDisplayName(string $displayName): void;
            public function delete(): bool;
        }
    }
}

namespace OCA\BrSprechstundenbuch\Tests\Support {
    use OCP\IUser;

    /** In-Memory-IUser für Demo-Provisioning-Tests. */
    final class FakeUser implements IUser
    {
        public string $displayName = '';
        public bool $deleted = false;

        public function __construct(private string $uid) {}

        public function getUID(): string { return $this->uid; }
        public function getBackendClassName(): string { return 'fake-local'; }
        public function canChangePassword(): bool { return true; }
        public function canChangeDisplayName(): bool { return true; }
        public function setPassword(string $password): bool { return true; }
        public function setDisplayName(string $displayName): void { $this->displayName = $displayName; }
        public function delete(): bool { $this->deleted = true; return true; }
        public function isEnabled(): bool { return !$this->deleted; }
        public function getDisplayName(): string { return $this->displayName !== '' ? $this->displayName : $this->uid; }
    }
}
