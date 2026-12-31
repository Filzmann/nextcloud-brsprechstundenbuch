<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Service;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\BrSprechstundenbuch\Controller\PageController;
use OCA\BrSprechstundenbuch\Pdf\SimplePdfWriter;
use OCA\BrSprechstundenbuch\Repository\SprechstundenStore;
use OCP\IL10N;
use OCP\IUserManager;

/**
 * PDF-Export der Ereignisse einer einzelnen Sprechstunde für die
 * Sitzungsprotokolle: alle Einträge oder nur die als wichtig markierten.
 * Zugriff nur für BR-Mitglieder (fail-closed). Dokumenterzeugung bleibt von
 * Controller und Datenzugriff getrennt.
 */
final class SprechstundenPdfService
{
    public const MODUS_ALLE = 'alle';
    public const MODUS_WICHTIG = 'wichtig';

    private const MARGIN_X = 40.0;
    private const TOP = 800.0;
    private const BOTTOM = 48.0;
    private const USABLE_WIDTH = SimplePdfWriter::PAGE_WIDTH - 2 * self::MARGIN_X;

    /** Spaltenbreiten: W(!), Bereich, Beteiligte, Inhalt, Tags, Aktion, Termin */
    private const COLS = [16.0, 64.0, 92.0, 150.0, 72.0, 66.0, 55.0];

    public function __construct(
        private SprechstundenAccessService $access,
        private SprechstundenStore $store,
        private BereichsKonfigurationService $bereiche,
        private ?IL10N $l10n = null,
        private ?IUserManager $users = null,
    )
    {
    }

    /**
     * Anzeigename des BR-Mitglieds für den PDF-Kopf; fällt auf den Username
     * zurück, wenn kein Usersobjekt (mehr) existiert.
     */
    private function memberLabel(string $uid): string
    {
        $user = $this->users?->get($uid);
        $display = $user?->getDisplayName();

        return ($display !== null && $display !== '') ? $display : $uid;
    }

    /**
     * Lokalisierung fachlicher Texte. NCs PHP-t() ersetzt {name}-Platzhalter
     * nicht (nur vsprintf/%s), deshalb werden die Parameter nach der Übersetzung
     * selbst eingesetzt — so landen sie auch in der übersetzten Fassung.
     */
    private function t(string $text, array $parameters = []): string
    {
        $translated = $this->l10n !== null ? (string)$this->l10n->t($text) : $text;
        if ($parameters === [])
        {
            return $translated;
        }
        $replace = [];
        foreach ($parameters as $name => $value)
        {
            $replace['{' . $name . '}'] = (string)$value;
        }
        return strtr($translated, $replace);
    }

    /**
     * Baut den PDF-Export der Ereignisse einer Sprechstunde.
     * @return array{filename: string, content: string, contentType: string}
     */
    public function exportForSprechstunde(string $memberUid, int $sprechstundenId, string $modus): array
    {
        if (!$this->access->isBrMember($memberUid))
        {
            throw new SprechstundenAccessDeniedException('Nur BR-Mitglieder dürfen Sprechstunden exportieren.');
        }
        if (!in_array($modus, [self::MODUS_ALLE, self::MODUS_WICHTIG], true))
        {
            throw new InvalidArgumentException('Der Export-Modus ist nicht zulässig.');
        }
        $sp = $this->store->getById($sprechstundenId);
        if ($sp === null)
        {
            // Unbekannte ID wird wie verweigerter Zugriff behandelt (kein Existenz-Leck)
            throw new SprechstundenAccessDeniedException('Nur BR-Mitglieder dürfen Sprechstunden exportieren.');
        }
        $entries = $this->store->listEntriesForSprechstunde($sprechstundenId);
        if ($modus === self::MODUS_WICHTIG)
        {
            $entries = array_values(array_filter($entries, static fn (array $e): bool => (bool)($e['wichtig'] ?? false)));
        }

        $writer = new SimplePdfWriter();
        $ops = [];
        $y = self::TOP;

        $neueseite = function () use (&$ops, &$y, $writer): void
        {
            if ($ops !== [])
            {
                $writer->addPage(implode("\n", $ops) . "\n");
            }
            $ops = [];
            $y = self::TOP;
        };

        // Titelblock
        $ops[] = SimplePdfWriter::text(self::MARGIN_X, $y, $this->t('BR-Sprechstundenbuch'), 16, true);
        $y -= 18;
        $ops[] = SimplePdfWriter::text(self::MARGIN_X, $y, $this->t($modus === self::MODUS_WICHTIG ? 'Sprechstunden-Export – nur wichtige Einträge' : 'Sprechstunden-Export – alle Einträge'), 12, true);
        $y -= 14;
        $ops[] = SimplePdfWriter::text(self::MARGIN_X, $y, $this->t('Erstellt am {datum}', ['datum' => (new DateTimeImmutable('today'))->format('d.m.Y')]), 9);
        $y -= 12;
        $ops[] = SimplePdfWriter::text(self::MARGIN_X, $y, $this->t('! = als wichtig markiert'), 8);
        $y -= 16;

        $this->renderSprechstunde($ops, $y, $sp, $entries, $this->bereiche->labels(), $neueseite);

        $neueseite();
        return [
            'filename' => 'br-sprechstundenbuch-' . (string)$sp['sprechstunde_date'] . '-' . $modus . '.pdf',
            'content' => $writer->build(),
            'contentType' => 'application/pdf',
        ];
    }

    /** Zeichnet den Abschnitt einer Sprechstunde (Kopf + Ereignistabelle) ab $y. */
    private function renderSprechstunde(array &$ops, float &$y, array $sp, array $entries, array $labels, callable $neueseite): void
    {
        $spId = (int)$sp['id'];
        // Abschnittskopf + Tabellenkopf brauchen zusammen ~64pt
        if ($y < self::BOTTOM + 64)
        {
            $neueseite();
        }
        $zeit = trim((string)($sp['start_time'] ?? '') . '–' . (string)($sp['end_time'] ?? ''), '–');
        $kopf = $this->t('Sprechstunde vom {datum}', ['datum' => $this->fmtDatum((string)$sp['sprechstunde_date'])])
            . ' · ' . $this->t('Anlass: {anlass}', ['anlass' => $this->t(PageController::ANLASS_LABELS[$sp['anlass'] ?? 'sonstiges'] ?? 'Sonstiger Anlass')])
            . ' · ' . $this->t('BR-Mitglied: {mitglied}', ['mitglied' => $this->memberLabel((string)$sp['member_uid'])]);
        foreach (SimplePdfWriter::wrap($kopf, 10, self::USABLE_WIDTH, true) as $zeile)
        {
            $ops[] = SimplePdfWriter::text(self::MARGIN_X, $y, $zeile, 10, true);
            $y -= 12;
        }
        $meta = trim(
            ($zeit !== '' ? $this->t('Uhrzeit: {zeit}', ['zeit' => $zeit]) . ' · ' : '')
            . $this->t('Bearbeiter: {bearbeiter}', ['bearbeiter' => implode(', ', $this->store->listEditorsForSprechstunde($spId)) ?: '—']),
        );
        foreach (SimplePdfWriter::wrap($meta, 8, self::USABLE_WIDTH) as $zeile)
        {
            $ops[] = SimplePdfWriter::text(self::MARGIN_X, $y, $zeile, 8);
            $y -= 10;
        }
        $y -= 4;
        $y = $this->tabellenkopf($ops, $y);
        if ($entries === [])
        {
            $ops[] = SimplePdfWriter::text(self::MARGIN_X + 4, $y - 10, $this->t('Keine Einträge.'), 8);
            $y -= 16;
            return;
        }
        foreach ($entries as $entry)
        {
            $this->eintragszeile($ops, $y, $entry, $labels, $neueseite);
        }
        $y -= 10;
    }

    /** Zeichnet den Tabellenkopf und liefert die neue y-Position. */
    private function tabellenkopf(array &$ops, float $y): float
    {
        $header = ['!', $this->t('Bereich'), $this->t('Beteiligte'), $this->t('Inhalt'), $this->t('Tags'), $this->t('Aktion'), $this->t('Termin')];
        $x = self::MARGIN_X;
        foreach (self::COLS as $i => $w)
        {
            $ops[] = SimplePdfWriter::text($x + 2, $y - 9, $header[$i], 8, true);
            $x += $w;
        }
        $ops[] = SimplePdfWriter::line(self::MARGIN_X, $y - 12, self::MARGIN_X + self::USABLE_WIDTH, $y - 12, 1.0);
        return $y - 16;
    }

    /** Zeichnet eine Eintragszeile (mit Umbruch je Zelle); $y wird fortgeschrieben (Seitenumbruch setzt auf TOP). */
    private function eintragszeile(array &$ops, float &$y, array $entry, array $labels, callable $neueseite): void
    {
        $wichtig = (bool)($entry['wichtig'] ?? false);
        $termin = '';
        $startRaw = $entry['termin_start'] ?? null;
        if ($startRaw instanceof \DateTimeInterface)
        {
            $startRaw = $startRaw->format(DATE_ATOM);
        }
        if (is_string($startRaw) && $startRaw !== '')
        {
            $start = strtotime($startRaw);
            $endeRaw = $entry['termin_ende'] ?? null;
            if ($endeRaw instanceof \DateTimeInterface)
            {
                $endeRaw = $endeRaw->format(DATE_ATOM);
            }
            $ende = is_string($endeRaw) && $endeRaw !== '' ? strtotime($endeRaw) : false;
            $termin = $start !== false ? date('d.m. H:i', $start) : '';
            if ($ende !== false)
            {
                $termin .= '–' . date('H:i', $ende);
            }
        }
        $inhalt = (string)($entry['kurzinhalt'] ?? '');
        foreach ((array)($entry['ergaenzungen'] ?? []) as $erg)
        {
            if (is_array($erg) && trim((string)($erg['text'] ?? '')) !== '')
            {
                $inhalt .= "\n" . $this->t('Korrektur: {text}', ['text' => trim((string)$erg['text'])]);
            }
        }
        $zellen = [
            $wichtig ? '!' : '',
            $this->t((string)($labels[$entry['bereich'] ?? ''] ?? ($entry['bereich'] ?? ''))),
            implode(', ', (array)($entry['beteiligte'] ?? [])) ?: (string)($entry['absender'] ?? ''),
            $inhalt,
            implode(', ', (array)($entry['tags'] ?? [])),
            (string)($entry['aktion'] ?? ''),
            $termin,
        ];
        $wrapped = [];
        $maxLines = 1;
        foreach (self::COLS as $i => $w)
        {
            $lines = SimplePdfWriter::wrap($zellen[$i], 8, $w - 4, $i === 0 && $wichtig);
            $wrapped[] = $lines;
            $maxLines = max($maxLines, count($lines));
        }
        $rowHeight = $maxLines * 9.5 + 5;
        if ($y - $rowHeight < self::BOTTOM)
        {
            $neueseite();
            $y = $this->tabellenkopf($ops, $y);
        }
        $top = $y;
        $x = self::MARGIN_X;
        foreach (self::COLS as $i => $w)
        {
            $lineY = $y - 9;
            foreach ($wrapped[$i] as $line)
            {
                if ($line !== '')
                {
                    $ops[] = SimplePdfWriter::text($x + 2, $lineY, $line, 8, $i === 0 && $wichtig);
                }
                $lineY -= 9.5;
            }
            $x += $w;
        }
        $y = $top - $rowHeight;
        $ops[] = SimplePdfWriter::line(self::MARGIN_X, $y, self::MARGIN_X + self::USABLE_WIDTH, $y, 0.4);
    }

    private function fmtDatum(string $date): string
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $parsed !== false ? $parsed->format('d.m.Y') : $date;
    }
}
