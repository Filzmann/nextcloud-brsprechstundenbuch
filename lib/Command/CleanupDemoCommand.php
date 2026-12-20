<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Command;

use OCA\BrSprechstundenbuch\Service\BrSprechstundenbuchDemoPackService;
use OCP\IL10N;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** Zweck: Räumt den sicheren BR-Sprechstundenbuch-Demo-Pack vollständig wieder auf (app-eigene Demodaten und registrierte Demokonten). */
final class CleanupDemoCommand extends Command {
    public function __construct(private BrSprechstundenbuchDemoPackService $demoPack, private ?IL10N $l10n = null) { parent::__construct(); }

    /** Lokalisierung fachlicher Texte; im Test ohne IL10N identity. */
    private function t(string $text): string
    {
        return $this->l10n?->t($text) ?? $text;
    }

    protected function configure(): void { $this->setName('brsprechstundenbuch:demo:cleanup')->setDescription($this->t('Entfernt die synthetischen Demo-Sprechstunden samt Demokonto vollständig wieder.')); }
    protected function execute(InputInterface $input, OutputInterface $output): int {
        $result = $this->demoPack->cleanup();
        $output->writeln('<info>' . (string)$result['deletedSprechstunden'] . ' ' . $this->t('synthetische Demo-Sprechstunden wurden entfernt.') . '</info>');
        $output->writeln((string)$result['deletedUsers'] . ' ' . $this->t('Demokonten und') . ' ' . (string)$result['deletedGroups'] . ' ' . $this->t('Demogruppen entfernt.'));
        return self::SUCCESS;
    }
}
