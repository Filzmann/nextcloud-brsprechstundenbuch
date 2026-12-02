<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Service;

use OCA\BrSprechstundenbuch\AppInfo\Application;
use OCA\BrSprechstundenbuch\Repository\SprechstundenStore;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * Retention (fachliche Entscheidung Simon, 28.11.2026): Löschung 1 Jahr nach
 * Ende der BR-Amtszeit. Das Amtszeitende wird als Ende der Mitgliedschaft in
 * der BR-Mitgliedergruppe erkannt und als Marker in der AppConfig abgelegt;
 * nach Ablauf von 1 Jahr werden alle Sprechstunden samt Einträgen und Fällen
 * des Mitglieds gelöscht. Zwei-Läufe-Prinzip: Ein Lauf, der den Mitgliedschafts-
 * verlust erstmals beobachtet, setzt nur den Marker; gelöscht wird erst in einem
 * späteren Lauf mit bereits abgelaufenem Marker — und unmittelbar vor der
 * Löschung wird die Mitgliedschaft frisch aus dem Backend gegengeprüft
 * ('member' -> Marker entfernen, nicht löschen; 'unknown' -> Marker behalten).
 * Bei unklarer nativer Gruppenwahl ('unknown') oder angehaltener Konfiguration
 * wird nie gelöscht (fail-safe).
 */
final class RetentionService
{
    public const MARKER_PREFIX = 'amtszeit_ende_';
    public const RETENTION_SECONDS = 365 * 86400;

    public function __construct(
        private SprechstundenAccessService $access,
        private SprechstundenStore $store,
        private IAppConfig $config,
        private MembershipLock $lock,
        private ITimeFactory $time,
        private LoggerInterface $logger,
        private AnhangLifecycleService $anhaenge,
    )
    {
    }

    /** @return array{marked: list<string>, deleted: list<string>} */
    public function run(): array
    {
        if (!$this->access->retentionAllowed())
        {
            return ['marked' => [], 'deleted' => []];
        }
        // Gemeinsame Sperrgrenze mit Konfigurationsänderungen: erst innerhalb des
        // Locks (mit geleertem AppConfig-Cache) wird der Pausenstand gelesen.
        return $this->lock->withLock(fn (): array => $this->runLocked());
    }

    /** @return array{marked: list<string>, deleted: list<string>} */
    private function runLocked(): array
    {
        if (!$this->access->retentionAllowed())
        {
            return ['marked' => [], 'deleted' => []];
        }
        $now = $this->time->getTime();
        $marked = [];
        $deleted = [];
        foreach ($this->store->listMemberUids() as $uid)
        {
            $state = $this->access->membershipState($uid);
            if ($state === 'unknown')
            {
                continue;
            }
            $key = self::MARKER_PREFIX . $uid;
            if ($state === 'member')
            {
                if ($this->config->getValueString(Application::APP_ID, $key, '') !== '')
                {
                    $this->config->deleteKey(Application::APP_ID, $key);
                }
                continue;
            }
            $marker = $this->config->getValueString(Application::APP_ID, $key, '');
            if ($marker === '' || !ctype_digit($marker))
            {
                $this->config->setValueString(Application::APP_ID, $key, (string)$now);
                $marked[] = $uid;
                continue;
            }
            if ($now >= (int)$marker + self::RETENTION_SECONDS)
            {
                // Frischer Backend-Recheck unmittelbar vor der Löschung.
                $recheck = $this->access->membershipState($uid);
                if ($recheck === 'member')
                {
                    $this->config->deleteKey(Application::APP_ID, $key);
                    continue;
                }
                if ($recheck === 'unknown')
                {
                    continue;
                }
                $count = $this->anhaenge->deleteForMember($uid);
                $this->config->deleteKey(Application::APP_ID, $key);
                $deleted[] = $uid;
                $this->logger->info('Retention: Daten eines ehemaligen BR-Mitglieds nach Amtszeitende + 1 Jahr gelöscht.', [
                    'app' => Application::APP_ID,
                    'sprechstunden' => $count,
                ]);
            }
        }
        return ['marked' => $marked, 'deleted' => $deleted];
    }
}
