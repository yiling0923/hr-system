<?php

namespace App\Support;

/** A tiny A4 PDF writer (Helvetica, text, lines and shaded boxes) so payslips need no extra library. Coordinates are in points from the top-left. */
class SimplePdf
{
    public const W = 595.0;

    public const H = 842.0;

    private string $ops = '';

    /** @var list<string> pages already finished */
    private array $done = [];

    public function newPage(): self
    {
        $this->done[] = $this->ops;
        $this->ops = '';

        return $this;
    }

    private static function esc(string $s): string
    {
        $s = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s) ?: $s;

        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], $s);
    }

    /** Rough width of a string in Helvetica (good enough to right-align numbers and centre titles). */
    public static function width(string $s, float $size, bool $bold = false): float
    {
        $w = 0.0;
        foreach (mb_str_split($s) as $ch) {
            $w += match (true) {
                ctype_digit($ch) => 0.556, $ch === ',' || $ch === '.' || $ch === ' ' || $ch === ':' => 0.278, $ch === '-' => 0.333, $ch === 'i' || $ch === 'l' || $ch === 'j' || $ch === 'I' || $ch === '|' => 0.25,
                $ch === 'm' || $ch === 'M' || $ch === 'W' || $ch === 'w' => 0.85, ctype_upper($ch) => 0.68, default => 0.52,
            } * ($bold ? 1.06 : 1.0);
        }

        return $w * $size;
    }

    public function text(float $x, float $y, string $s, float $size = 10, bool $bold = false, string $align = 'left', array $rgb = [0, 0, 0]): self
    {
        $w = self::width($s, $size, $bold);
        $x = match ($align) {'right' => $x - $w, 'center' => $x - $w / 2, default => $x};
        $this->ops .= sprintf("BT %.3F %.3F %.3F rg /%s %.1F Tf %.2F %.2F Td (%s) Tj ET\n", $rgb[0] / 255, $rgb[1] / 255, $rgb[2] / 255, $bold ? 'F2' : 'F1', $size, $x, self::H - $y, self::esc($s));

        return $this;
    }

    public function line(float $x1, float $y1, float $x2, float $y2, float $width = 0.6, array $rgb = [180, 186, 200]): self
    {
        $this->ops .= sprintf("%.3F %.3F %.3F RG %.2F w %.2F %.2F m %.2F %.2F l S\n", $rgb[0] / 255, $rgb[1] / 255, $rgb[2] / 255, $width, $x1, self::H - $y1, $x2, self::H - $y2);

        return $this;
    }

    public function box(float $x, float $y, float $w, float $h, array $fill, ?array $stroke = null): self
    {
        $this->ops .= sprintf("%.3F %.3F %.3F rg %.2F %.2F %.2F %.2F re f\n", $fill[0] / 255, $fill[1] / 255, $fill[2] / 255, $x, self::H - $y - $h, $w, $h);
        if ($stroke) {
            $this->ops .= sprintf("%.3F %.3F %.3F RG 0.6 w %.2F %.2F %.2F %.2F re S\n", $stroke[0] / 255, $stroke[1] / 255, $stroke[2] / 255, $x, self::H - $y - $h, $w, $h);
        }

        return $this;
    }

    public function output(): string
    {
        $pages = array_merge($this->done, [$this->ops]);
        $n = count($pages);
        $f1 = 3 + 2 * $n;
        $kids = implode(' ', array_map(fn ($i) => (3 + 2 * $i).' 0 R', range(0, $n - 1)));
        $objs = ['<< /Type /Catalog /Pages 2 0 R >>', "<< /Type /Pages /Kids [{$kids}] /Count {$n} >>"];
        foreach ($pages as $i => $ops) {
            $objs[] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents '.(4 + 2 * $i)." 0 R /Resources << /Font << /F1 {$f1} 0 R /F2 ".($f1 + 1).' 0 R >> >> >>';
            $objs[] = '<< /Length '.strlen($ops)." >>\nstream\n{$ops}endstream";
        }
        $objs[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objs[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $pdf = "%PDF-1.4\n";
        $off = [];
        foreach ($objs as $i => $o) {
            $off[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n{$o}\nendobj\n";
        }
        $x = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objs) + 1)."\n0000000000 65535 f \n";
        foreach ($off as $o) {
            $pdf .= sprintf("%010d 00000 n \n", $o);
        }

        return $pdf."trailer\n<< /Size ".(count($objs) + 1)." /Root 1 0 R >>\nstartxref\n{$x}\n%%EOF";
    }
}
