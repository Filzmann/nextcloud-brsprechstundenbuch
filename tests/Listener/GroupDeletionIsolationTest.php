<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/bootstrap.php';

use OCA\BrSprechstundenbuch\AppInfo\Application;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

$context = new class implements IRegistrationContext
{
    public array $listeners = [];
    public array $capabilities = [];
    public function registerServiceAlias(string $alias, string $service): void
    {
    }

    public function registerEventListener(string $event, string $listener): void
    {
        $this->listeners[$event] = $listener;
    }

    public function registerCapability(string $class): void
    {
        $this->capabilities[] = $class;
    }
};
(new Application())->register($context);
if (!in_array(\OCA\BrSprechstundenbuch\Capability\TagPoolCapability::class, $context->capabilities, true))
{
    throw new RuntimeException('TagPoolCapability muss in Application::register registriert werden (öffentlicher Tag-Pool-Vertrag).');
}
$info = (string)file_get_contents(dirname(__DIR__, 2) . '/appinfo/info.xml');
if (!str_contains($info, '<job>OCA\\BrSprechstundenbuch\\BackgroundJob\\RetentionJob</job>'))
{
    throw new RuntimeException('RetentionJob muss über info.xml <background-jobs> registriert werden (NC 33-35 ohne IRegistrationContext::registerBackgroundJob).');
}
foreach (array_keys($context->listeners) as $event)
{
    if (str_starts_with($event, 'OCP\\Group\\Events\\'))
    {
        throw new RuntimeException('Angehaltene Retention darf native Gruppenlöschungen nicht durch app-eigene Sperr- oder Konfigurationsaktionen beeinflussen.');
    }
}
echo "GroupDeletionIsolationTest: OK\n";
