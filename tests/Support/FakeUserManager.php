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
    if (!interface_exists(IUserManager::class)) {
        interface IUserManager {
            public function get(string $userId): ?IUser;
            public function createUser(string $uid, string $password): ?IUser;
        }
    }
}

namespace OCA\BrSprechstundenbuch\Tests\Support {
    use OCP\IUser;
    use OCP\IUserManager;

    /** In-Memory-IUserManager für Demo-Provisioning-Tests. */
    final class FakeUserManager implements IUserManager
    {
        /** @var array<string, FakeUser> */
        public array $users = [];

        public function get(string $userId): ?IUser
        {
            $user = $this->users[$userId] ?? null;
            return $user !== null && !$user->deleted ? $user : null;
        }

        public function createUser(string $uid, string $password): ?IUser
        {
            if (isset($this->users[$uid])) return null;
            return $this->users[$uid] = new FakeUser($uid);
        }

        public function search(string $pattern, ?int $limit = null, ?int $offset = null): array
        {
            $pattern = strtolower($pattern);
            $found = [];
            foreach ($this->users as $uid => $user) {
                if ($user->deleted) continue;
                if ($pattern === '' || str_contains(strtolower($uid), $pattern) || str_contains(strtolower($user->displayName), $pattern)) {
                    $found[] = $user;
                    if ($limit !== null && count($found) >= $limit) break;
                }
            }
            return $found;
        }
    }
}
