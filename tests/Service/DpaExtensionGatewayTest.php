<?php

declare(strict_types=1);

namespace OCP\App
{
    if (!interface_exists(IAppManager::class))
    {
        interface IAppManager
        {
            public function isEnabledForUser(string $appId): bool;
        }
    }
}

namespace Psr\Log
{
    if (!interface_exists(LoggerInterface::class))
    {
        interface LoggerInterface
        {
            public function warning(string $message, array $context = []): void;
        }
    }
}

namespace OCP
{
    if (!class_exists(Server::class))
    {
        final class Server
        {
            public static ?object $service = null;
            public static array $requests = [];

            public static function get(string $class): object
            {
                self::$requests[] = $class;
                if (self::$service === null)
                {
                    throw new \RuntimeException('Kein Service registriert.');
                }
                return self::$service;
            }
        }
    }
}

namespace OCA\FlzDpa\PublicApi\V1
{
    if (!class_exists(Contract::class))
    {
        final class Contract
        {
            public const APP_ID = 'flz_dpa';
            public const VERSION = '1.0';

            public static function supports(string $requestedVersion): bool
            {
                return $requestedVersion === self::VERSION;
            }
        }
    }
    if (!class_exists(DpaExtensionProvider::class))
    {
        final class DpaExtensionProvider
        {
            public const CONTRACT = 'dpa-extension';

            /** @var list<array{0:string,1:string}> */
            public array $requests = [];
            public ?array $result = null;
            public bool $throws = false;

            public function requestExtension(string $employeeUid, string $note): ?array
            {
                $this->requests[] = [$employeeUid, $note];
                if ($this->throws)
                {
                    throw new \RuntimeException('Vertraulicher Fehlertext');
                }
                return $this->result;
            }
        }
    }
}

namespace
{
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\Service\DpaExtensionGateway;
    use OCA\FlzDpa\PublicApi\V1\DpaExtensionProvider;
    use OCP\App\IAppManager;
    use OCP\Server;
    use Psr\Log\LoggerInterface;

    /*
     * Invariante: Der Gateway ist fail-closed — deaktivierte Provider-App,
     * fehlender Provider oder geworfene Ausnahme liefern null und loggen nur
     * die Exceptionklasse (keine vertraulichen Fehlertexte). Bei verfügbarem
     * Vertrag wird das Ergebnis 1:1 durchgereicht.
     */
    function dpaGwAssertSame(mixed $expected, mixed $actual, string $message): void
    {
        if ($expected !== $actual)
        {
            throw new RuntimeException($message . ' Erwartet: ' . var_export($expected, true) . '; erhalten: ' . var_export($actual, true));
        }
    }

    $apps = new class implements IAppManager
    {
        public bool $enabledForUser = true;

        public function isEnabledForUser(string $appId): bool
        {
            return $this->enabledForUser && $appId === 'flz_dpa';
        }
    };
    $logger = new class implements LoggerInterface
    {
        public array $warnings = [];

        public function warning(string $message, array $context = []): void
        {
            $this->warnings[] = [$message, $context];
        }
    };
    $gateway = new DpaExtensionGateway($apps, $logger);

    // Deny: Provider-App deaktiviert -> null ohne Server-Aufruf.
    $apps->enabledForUser = false;
    Server::$service = null;
    Server::$requests = [];
    dpaGwAssertSame(null, $gateway->requestExtension('as-demo', 'Notiz'), 'Deaktivierte App muss null liefern.');
    dpaGwAssertSame([], Server::$requests, 'Deaktivierte App darf den Provider nicht aufrufen.');
    $apps->enabledForUser = true;

    // Allow: Provider liefert Ergebnis -> 1:1-Durchreichung.
    $provider = new DpaExtensionProvider();
    $provider->result = ['case_id' => 7, 'revision' => 3, 'applies_month' => '2026-12', 'note' => 'Notiz'];
    Server::$service = $provider;
    Server::$requests = [];
    $result = $gateway->requestExtension('as-demo', 'Notiz');
    dpaGwAssertSame($provider->result, $result, 'Das Provider-Ergebnis muss durchgereicht werden.');
    dpaGwAssertSame([['as-demo', 'Notiz']], $provider->requests, 'uid und Notiz müssen an den Vertrag gehen.');
    dpaGwAssertSame([DpaExtensionProvider::class], Server::$requests, 'Der Provider muss per Server::get resolved werden.');

    // Fail-closed: Provider liefert null (kein offener Fall) -> null.
    $provider->result = null;
    dpaGwAssertSame(null, $gateway->requestExtension('as-demo', 'Notiz'), 'Provider-null muss null bleiben.');

    // Fail-closed: Provider wirft -> null, Log nur mit Exceptionklasse.
    $provider->throws = true;
    dpaGwAssertSame(null, $gateway->requestExtension('as-demo', 'Notiz'), 'Geworfene Ausnahme muss null liefern.');
    dpaGwAssertSame(1, count($logger->warnings), 'Die Ausnahme muss geloggt werden.');
    dpaGwAssertSame('RuntimeException', $logger->warnings[0][1]['exceptionClass'] ?? null, 'Nur die Exceptionklasse darf geloggt werden.');
    dpaGwAssertSame('dpa-extension', $logger->warnings[0][1]['contract'] ?? null, 'Der Vertrag muss im Log-Kontext stehen.');

    echo "DpaExtensionGatewayTest: OK\n";
}
