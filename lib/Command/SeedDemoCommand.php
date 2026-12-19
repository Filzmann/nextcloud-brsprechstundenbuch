<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Command;

use OCA\BrSprechstundenbuch\Service\BrSprechstundenbuchDemoPackService;
use OCP\IL10N;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** Zweck: Stellt den sicheren BR-Sprechstundenbuch-Demo-Pack für automatisierte Staging-Setups bereit. */
final class SeedDemoCommand extends Command {
    public function __construct(private BrSprechstundenbuchDemoPackService $demoPack, private ?IL10N $l10n = null) { parent::__construct(); }

    /** Lokalisierung fachlicher Texte; im Test ohne IL10N identity. */
    private function t(string $text): string
    {
        return $this->l10n?->t($text) ?? $text;
    }

    protected function configure(): void { $this->setName('brsprechstundenbuch:demo:seed')->setDescription($this->t('Erzeugt zwei synthetische Demo-Sprechstunden mit Einträgen und Einzelfall samt Demokonto.')); }
    protected function execute(InputInterface $input, OutputInterface $output): int {
        $result = $this->demoPack->install();
        $output->writeln('<info>' . (string)count($result['sprechstunden']) . ' ' . $this->t('synthetische Demo-Sprechstunden wurden angelegt.') . '</info>');
        return self::SUCCESS;
    }
}
