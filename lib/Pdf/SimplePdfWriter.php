<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Pdf;

/**
 * Minimaler, dependency-freier PDF-Writer (A4, Helvetica/Helvetica-Bold,
 * WinAnsiEncoding) für den Sprechstunden-Export. Mehrere Seiten, Text-,
 * Linien- und Rechteck-Operatoren sowie Wortumbruch nach geschätzter Breite.
 */
final class SimplePdfWriter
{
    public const PAGE_WIDTH = 595.28;
    public const PAGE_HEIGHT = 841.89;

    /** @var list<string> Inhalts-Streams je Seite */
    private array $pages = [];

    public function addPage(string $content): void
    {
        $this->pages[] = $content;
    }

    public function pageCount(): int
    {
        return max(1, count($this->pages));
    }

    /** Serialisiert das Dokument (Katalog, Seitenbaum, Fonts, Inhalts-Streams, xref). */
    public function build(): string
    {
        if ($this->pages === [])
        {
            $this->pages = [''];
        }
        // Objekte: 1 = Katalog, 2 = Pages, dann je Seite (Page, Contents), danach die beiden Fonts
        $fontRegularId = 3 + 2 * count($this->pages);
        $fontBoldId = $fontRegularId + 1;
        $objects = [];
        $pageObjectIds = [];
        $nextId = 3;
        foreach ($this->pages as $content)
        {
            $pageId = $nextId++;
            $contentId = $nextId++;
            $pageObjectIds[] = $pageId;
            $objects[$pageId] = sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %s %s] /Resources << /Font << /F1 %d 0 R /F2 %d 0 R >> >> /Contents %d 0 R >>',
                self::number(self::PAGE_WIDTH),
                self::number(self::PAGE_HEIGHT),
                $fontRegularId,
                $fontBoldId,
                $contentId,
            );
            $objects[$contentId] = sprintf("<< /Length %d >>\nstream\n%s\nendstream", strlen($content), $content);
        }
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = sprintf('<< /Type /Pages /Kids [%s] /Count %d >>', implode(' ', array_map(static fn (int $id): string => $id . ' 0 R', $pageObjectIds)), count($pageObjectIds));
        $objects[$fontRegularId] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[$fontBoldId] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';

        ksort($objects);
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0 => 0];
        foreach ($objects as $id => $object)
        {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id . " 0 obj\n" . $object . "\nendobj\n";
        }
        $xrefOffset = strlen($pdf);
        $count = max(array_keys($objects)) + 1;
        $pdf .= "xref\n0 " . $count . "\n";
        $pdf .= "0000000000 65535 f \n";
        for ($id = 1; $id < $count; $id++)
        {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$id] ?? 0);
        }
        $pdf .= "trailer\n<< /Size " . $count . " /Root 1 0 R >>\n";
        $pdf .= "startxref\n" . $xrefOffset . "\n%%EOF\n";
        return $pdf;
    }

    /** UTF-8 → Windows-1252 (Translit), anschließend PDF-String-Escaping. */
    public static function escape(string $text): string
    {
        $encoded = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $text);
        if ($encoded === false)
        {
            $encoded = $text;
        }
        return str_replace(
            ['\\', '(', ')', "\r", "\n"],
            ['\\\\', '\\(', '\\)', ' ', ' '],
            $encoded,
        );
    }

    public static function number(float $value): string
    {
        return number_format($value, 2, '.', '');
    }

    /** Geschätzte Textbreite (Helvetica ≈ 0.5/0.55 em je Zeichen). */
    public static function textWidth(string $text, int $size, bool $bold = false): float
    {
        $encoded = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $text);
        $len = strlen($encoded === false ? $text : $encoded);
        return $len * $size * ($bold ? 0.55 : 0.5);
    }

    /** Text-Operator: BT /F1|F2 size Tf x y Td (text) Tj ET. x/y = Basislinie. */
    public static function text(float $x, float $y, string $text, int $size = 10, bool $bold = false): string
    {
        return sprintf(
            'BT /%s %d Tf %s %s Td (%s) Tj ET',
            $bold ? 'F2' : 'F1',
            $size,
            self::number($x),
            self::number($y),
            self::escape($text),
        );
    }

    /** Linie: q w x1 y1 m x2 y2 l S Q. */
    public static function line(float $x1, float $y1, float $x2, float $y2, float $width = 0.75): string
    {
        return sprintf('q %s w %s %s m %s %s l S Q', self::number($width), self::number($x1), self::number($y1), self::number($x2), self::number($y2));
    }

    /** Rechteck (Umriss): q w x y width height re S Q. */
    public static function rect(float $x, float $y, float $width, float $height, float $lineWidth = 0.75): string
    {
        return sprintf('q %s w %s %s %s %s re S Q', self::number($lineWidth), self::number($x), self::number($y), self::number($width), self::number($height));
    }

    /**
     * Wortumbruch nach geschätzter Breite.
     * @return list<string>
     */
    public static function wrap(string $text, int $size, float $maxWidth, bool $bold = false): array
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $lines = [];
        foreach (explode("\n", $text) as $paragraph)
        {
            $words = preg_split('/ +/u', trim($paragraph)) ?: [];
            $current = '';
            foreach ($words as $word)
            {
                if ($word === '')
                {
                    continue;
                }
                $candidate = $current === '' ? $word : $current . ' ' . $word;
                if ($current !== '' && self::textWidth($candidate, $size, $bold) > $maxWidth)
                {
                    $lines[] = $current;
                    $current = $word;
                }
                else
                {
                    $current = $candidate;
                }
            }
            $lines[] = $current;
        }
        return $lines === [] ? [''] : $lines;
    }
}
