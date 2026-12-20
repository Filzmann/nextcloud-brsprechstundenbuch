<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Service;

use OCA\BrSprechstundenbuch\AppInfo\Application;
use OCA\BrSprechstundenbuch\Repository\SprechstundenStore;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * Gremiendaten bleiben beim Gremium, auch wenn ein erfassendes Mitglied ausscheidet.
 * Der frühere UID-weite Löschpfad ist gesperrt. Persönliche Nextcloud-Ablagen,
 * Kalender und Notizen gehören nicht zum Aufbewahrungsumfang dieser App.
 *
 * Konfigurierbare Gremiendaten-Retention (Entscheidung Simon, 03.12.2026): Frist ab
 * Gremiumsende (Standard ein Jahr), danach automatische Pseudonymisierung persönlicher
 * Referenzen; unbegrenzte Speicherung ist zulässig. Jeder Lauf wird als Audit in der
 * AppConfig protokolliert (retention_last_run).
 */
final class RetentionService
{
    // Frühere Marker bleiben für die Bestandsklärung unverändert erhalten.
    public const MARKER_PREFIX = 'amtszeit_ende_';
    public const RETENTION_SECONDS = 180 * 86400; // vereinheitlicht 2026-12-19
    public const AUDIT_KEY = 'retention_last_run';

    public const STATUS_UNBEGRENZT = 'unbegrenzt';
    public const STATUS_NICHT_KONFIGURIERT = 'nicht-konfiguriert';
    public const STATUS_FRIST_LAEUFT = 'frist-laeuft';
    public const STATUS_PSEUDONYMISIERT = 'pseudonymisiert';
    public const STATUS_GEHALTEN = 'gehalten';

    public function __construct(
        private SprechstundenAccessService $access,
        private SprechstundenStore $store,
        private IAppConfig $config,
        private MembershipLock $lock,
        private ITimeFactory $time,
        private LoggerInterface $logger,
        private AnhangLifecycleService $anhaenge,
        private GremiendatenRetentionSettings $retentionSettings,
    )
    {
    }

    /**
     * @return array{status: string, frist_ende: ?string, pseudonymisiert: int, gehalten: int, details: array<string, int>}
     */
    public function run(): array
    {
        $state = $this->retentionSettings->read();
        $nowDate = gmdate('Y-m-d', $this->time->getTime());
        $result = ['status' => '', 'frist_ende' => null, 'pseudonymisiert' => 0, 'gehalten' => 0, 'details' => []];

        if ($state['mode'] === GremiendatenRetentionSettings::MODE_UNBEGRENZT)
        {
            $result['status'] = self::STATUS_UNBEGRENZT;
            $this->logger->info('Gremiendaten-Retention: unbegrenzte Speicherung konfiguriert, keine Aktion.', ['mode' => $state['mode']]);
        }
        else
        {
            $deadline = $this->retentionSettings->deadline();
            if ($deadline === null)
            {
                $result['status'] = self::STATUS_NICHT_KONFIGURIERT;
                $this->logger->info('Gremiendaten-Retention: kein Gremiumsende konfiguriert, keine Aktion.', ['mode' => $state['mode']]);
            }
            else
            {
                $result['frist_ende'] = $deadline;
                if ($nowDate < $deadline)
                {
                    $result['status'] = self::STATUS_FRIST_LAEUFT;
                    $this->logger->info('Gremiendaten-Retention: Frist läuft bis ' . $deadline . ', keine Aktion.', ['frist_ende' => $deadline]);
                }
                elseif ($state['pseudonymisieren'])
                {
                    $counts = $this->store->pseudonymizePersonalReferences([$this->retentionSettings, 'pseudonymFor']);
                    $result['status'] = self::STATUS_PSEUDONYMISIERT;
                    $result['details'] = $counts;
                    $result['pseudonymisiert'] = array_sum($counts);
                    $this->logger->info('Gremiendaten-Retention: Frist abgelaufen, persönliche Referenzen pseudonymisiert.', ['frist_ende' => $deadline, 'pseudonymisiert' => $result['pseudonymisiert'], 'details' => $counts]);
                }
                else
                {
                    $result['status'] = self::STATUS_GEHALTEN;
                    $result['gehalten'] = count($this->store->listAll());
                    $this->logger->info('Gremiendaten-Retention: Frist abgelaufen, Pseudonymisierung deaktiviert; Gremiendaten werden gehalten.', ['frist_ende' => $deadline, 'gehalten' => $result['gehalten']]);
                }
            }
        }

        $audit = [
            'at' => gmdate('c', $this->time->getTime()),
            'mode' => $state['mode'],
            'gremiumsende' => $state['gremiumsende'],
            'pseudonymisieren' => $state['pseudonymisieren'],
            'status' => $result['status'],
            'frist_ende' => $result['frist_ende'],
            'pseudonymisiert' => $result['pseudonymisiert'],
            'gehalten' => $result['gehalten'],
        ];
        $this->config->setValueString(Application::APP_ID, self::AUDIT_KEY, json_encode($audit, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        return $result;
    }
}
