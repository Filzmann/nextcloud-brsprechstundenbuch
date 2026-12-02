<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/bootstrap.php';

use OCA\BrSprechstundenbuch\AppInfo\Application;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

$context = new class implements IRegistrationContext
{
    public array $listeners = [];

    public function registerServiceAlias(string $alias, string $service): void
    {
    }

    public function registerEventListener(string $event, string $listener): void
    {
        $this->listeners[$event] = $listener;
    }
};
(new Application())->register($context);
foreach (array_keys($context->listeners) as $event)
{
    if (str_starts_with($event, 'OCP\\Group\\Events\\'))
    {
        throw new RuntimeException('Angehaltene Retention darf native Gruppenlöschungen nicht durch app-eigene Sperr- oder Konfigurationsaktionen beeinflussen.');
    }
}
echo "GroupDeletionIsolationTest: OK\n";
