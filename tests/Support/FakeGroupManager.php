<?php

declare(strict_types=1);

namespace OCP {
    if (!interface_exists(IGroup::class)) {
        interface IGroup {
            public function getGID(): string;
            public function canAddUser(): bool;
            public function canRemoveUser(): bool;
            public function addUser(IUser $user): void;
            public function removeUser(IUser $user): void;
            public function inGroup(IUser $user): bool;
            /** @return list<IUser> */
            public function getUsers(): array;
            public function delete(): bool;
        }
    }
    if (!interface_exists(IGroupManager::class)) {
        interface IGroupManager {
            public function get(string $gid): ?IGroup;
            public function createGroup(string $gid): ?IGroup;
            public function isAdmin(string $uid): bool;
        }
    }
}

namespace OCA\BrSprechstundenbuch\Tests\Support {
    use OCP\IGroup;
    use OCP\IGroupManager;
    use OCP\IUser;

    /** In-Memory-IGroup für Demo-Provisioning-Tests. */
    final class FakeGroup implements IGroup
    {
        /** @var array<string, IUser> */
        public array $users = [];
        public bool $deleted = false;

        public function __construct(private string $gid) {}

        public function getGID(): string { return $this->gid; }
        public function canAddUser(): bool { return true; }
        public function canRemoveUser(): bool { return true; }
        public function addUser(IUser $user): void { $this->users[$user->getUID()] = $user; }
        public function removeUser(IUser $user): void { unset($this->users[$user->getUID()]); }
        public function inGroup(IUser $user): bool { return isset($this->users[$user->getUID()]); }
        public function getUsers(): array { return array_values($this->users); }
        public function delete(): bool { $this->deleted = true; return true; }
    }

    /** In-Memory-IGroupManager für Demo-Provisioning- und Controller-Tests. */
    final class FakeGroupManager implements IGroupManager
    {
        /** @var array<string, FakeGroup> */
        public array $groups = [];
        /** @var array<string, bool> */
        public array $admins = [];

        public function get(string $gid): ?IGroup
        {
            $group = $this->groups[$gid] ?? null;
            return $group !== null && !$group->deleted ? $group : null;
        }

        public function createGroup(string $gid): ?IGroup
        {
            if (isset($this->groups[$gid])) return null;
            return $this->groups[$gid] = new FakeGroup($gid);
        }

        public function isAdmin(string $uid): bool
        {
            return $this->admins[$uid] ?? false;
        }
    }
}
