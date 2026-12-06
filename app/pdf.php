<?php
declare(strict_types=1);

/**
 * Minimaler PDF-Writer (A4, Helvetica-Familie, WinAnsi), ohne externe Bibliotheken.
 * Koordinaten in Millimetern, Ursprung oben links.
 */
final class MiniPdf
{
    private array $pages = [];
    private string $cur = '';
    private array $w;
    private const K = 72 / 25.4;   // mm -> pt
    private const H = 297.0;
    private string $font = 'F1';
    private float $size = 10;
    private array $fontNames = ['F1' => 'Helvetica', 'F2' => 'Helvetica-Bold', 'F3' => 'Helvetica-Oblique'];
    public string $title = '';
    private array $images = [];   // [name => [data, w, h, cs]]

    public function __construct()
    {
        $this->w = require __DIR__ . '/metrics.php';
    }

    public function addPage(): void
    {
        if ($this->cur !== '') $this->pages[] = $this->cur;
        $this->cur = ' ';
    }

    public function font(string $style = '', float $size = 10): void
    {
        $this->font = match ($style) { 'B' => 'F2', 'I' => 'F3', default => 'F1' };
        $this->size = $size;
    }

    private function enc(string $s): string
    {
        $s = str_replace(['→', '−'], ['›', '-'], $s);
        $s = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $s);
        return (string)$s;
    }

    public function width(string $s): float
    {
        $s = $this->enc($s);
        $arr = $this->w[$this->fontNames[$this->font]];
        $t = 0;
        for ($i = 0, $n = strlen($s); $i < $n; $i++) $t += $arr[ord($s[$i])];
        return $t * $this->size / 1000 / self::K;
    }

    /** Text an Position (x = links, baseline y); align L|R|C bezogen auf x */
    public function text(float $x, float $y, string $s, string $align = 'L'): void
    {
        if ($align === 'R') $x -= $this->width($s);
        elseif ($align === 'C') $x -= $this->width($s) / 2;
        $e = $this->enc($s);
        $e = str_replace(['\\', '(', ')', "\r"], ['\\\\', '\\(', '\\)', ''], $e);
        $this->cur .= sprintf("BT /%s %.2F Tf %.2F %.2F Td (%s) Tj ET\n", $this->font, $this->size, $x * self::K, (self::H - $y) * self::K, $e);
    }

    /** Text mit Umbruch auf Breite; gibt neue y-Position zurück */
    public function wrap(float $x, float $y, float $width, string $s, float $lh = 4.5): float
    {
        foreach (explode("\n", $s) as $para) {
            $line = '';
            foreach (preg_split('/\s+/', $para) as $word) {
                $try = $line === '' ? $word : "$line $word";
                if ($this->width($try) > $width && $line !== '') {
                    $this->text($x, $y, $line);
                    $y += $lh;
                    $line = $word;
                } else $line = $try;
            }
            $this->text($x, $y, $line);
            $y += $lh;
        }
        return $y;
    }

    public function line(float $x1, float $y1, float $x2, float $y2, float $w = 0.2, float $gray = 0): void
    {
        $this->cur .= sprintf("%.3F G %.2F w %.2F %.2F m %.2F %.2F l S\n", $gray, $w * self::K, $x1 * self::K, (self::H - $y1) * self::K, $x2 * self::K, (self::H - $y2) * self::K);
    }

    public function rect(float $x, float $y, float $w, float $h, float $gray = 0.93): void
    {
        // $gray < 0: aktuelle Füllfarbe (vorher mit color() gesetzt) verwenden
        $this->cur .= ($gray >= 0 ? sprintf("%.3F g ", $gray) : '')
            . sprintf("%.2F %.2F %.2F %.2F re f 0 g\n", $x * self::K, (self::H - $y - $h) * self::K, $w * self::K, $h * self::K);
    }

    /** Linienfarbe RGB (0–1) */
    public function stroke(float $r, float $g, float $b): void
    {
        $this->cur .= sprintf("%.3F %.3F %.3F RG\n", $r, $g, $b);
    }

    /** Abgerundetes Rechteck; $fill/$stroke als [r,g,b] (0–1) oder null */
    public function roundRect(float $x, float $y, float $w, float $h, float $r, ?array $fill, ?array $stroke = null, float $lw = 0.25): void
    {
        $k = self::K; $r = min($r, $w / 2, $h / 2); $c = 0.5523 * $r;
        $X = fn($v) => $v * $k; $Y = fn($v) => (self::H - $v) * $k;
        $o = sprintf("%.2F %.2F m ", $X($x + $r), $Y($y));
        $o .= sprintf("%.2F %.2F l ", $X($x + $w - $r), $Y($y));
        $o .= sprintf("%.2F %.2F %.2F %.2F %.2F %.2F c ", $X($x + $w - $r + $c), $Y($y), $X($x + $w), $Y($y + $r - $c), $X($x + $w), $Y($y + $r));
        $o .= sprintf("%.2F %.2F l ", $X($x + $w), $Y($y + $h - $r));
        $o .= sprintf("%.2F %.2F %.2F %.2F %.2F %.2F c ", $X($x + $w), $Y($y + $h - $r + $c), $X($x + $w - $r + $c), $Y($y + $h), $X($x + $w - $r), $Y($y + $h));
        $o .= sprintf("%.2F %.2F l ", $X($x + $r), $Y($y + $h));
        $o .= sprintf("%.2F %.2F %.2F %.2F %.2F %.2F c ", $X($x + $r - $c), $Y($y + $h), $X($x), $Y($y + $h - $r + $c), $X($x), $Y($y + $h - $r));
        $o .= sprintf("%.2F %.2F l ", $X($x), $Y($y + $r));
        $o .= sprintf("%.2F %.2F %.2F %.2F %.2F %.2F c h ", $X($x), $Y($y + $r - $c), $X($x + $r - $c), $Y($y), $X($x + $r), $Y($y));
        $pre = 'q ';
        if ($fill) $pre .= sprintf("%.3F %.3F %.3F rg ", ...$fill);
        if ($stroke) $pre .= sprintf("%.3F %.3F %.3F RG %.2F w ", $stroke[0], $stroke[1], $stroke[2], $lw * $k);
        $this->cur .= $pre . $o . ($fill && $stroke ? 'B' : ($fill ? 'f' : 'S')) . " Q\n";
    }

    /** Linie in Farbe */
    public function lineRgb(float $x1, float $y1, float $x2, float $y2, array $rgb, float $w = 0.2): void
    {
        $this->cur .= sprintf("q %.3F %.3F %.3F RG %.2F w %.2F %.2F m %.2F %.2F l S Q\n", $rgb[0], $rgb[1], $rgb[2], $w * self::K, $x1 * self::K, (self::H - $y1) * self::K, $x2 * self::K, (self::H - $y2) * self::K);
    }

    /** Anzahl Seiten bisher (inkl. aktueller) */
    public function pageNo(): int { return count($this->pages) + ($this->cur !== '' ? 1 : 0); }

    public function color(float $r, float $g, float $b): void
    {
        $this->cur .= sprintf("%.3F %.3F %.3F rg\n", $r, $g, $b);
    }

    /** JPEG (direkt) oder PNG/WebP (über GD) einbetten; gibt false zurück, wenn nicht möglich */
    public function image(string $data, float $x, float $y, float $maxW, float $maxH): bool
    {
        $info = @getimagesizefromstring($data);
        if (!$info) return false;
        if ($info[2] !== IMAGETYPE_JPEG) {
            if (!function_exists('imagecreatefromstring')) return false;
            $im = @imagecreatefromstring($data);
            if (!$im) return false;
            $w = imagesx($im); $h = imagesy($im);
            $bg = imagecreatetruecolor($w, $h);
            imagefill($bg, 0, 0, imagecolorallocate($bg, 255, 255, 255));
            imagecopy($bg, $im, 0, 0, 0, 0, $w, $h);
            ob_start(); imagejpeg($bg, null, 85); $data = (string)ob_get_clean();
            $info = getimagesizefromstring($data);
        }
        $cs = ($info['channels'] ?? 3) === 1 ? '/DeviceGray' : ((($info['channels'] ?? 3) === 4) ? '/DeviceCMYK' : '/DeviceRGB');
        $name = 'Im' . (count($this->images) + 1);
        $this->images[$name] = [$data, $info[0], $info[1], $cs];
        $ratio = min($maxW / $info[0], $maxH / $info[1]);
        $w = $info[0] * $ratio; $h = $info[1] * $ratio;
        $this->cur .= sprintf("q %.2F 0 0 %.2F %.2F %.2F cm /%s Do Q\n", $w * self::K, $h * self::K, $x * self::K, (self::H - $y - $h) * self::K, $name);
        return true;
    }

    public function output(): string
    {
        if ($this->cur !== '') { $this->pages[] = $this->cur; $this->cur = ''; }
        $objs = [];
        $n = count($this->pages);
        // 1 Catalog, 2 Pages, 3..5 Fonts, dann je Seite Page + Content, zuletzt Info
        $fontObj = [];
        $id = 3;
        foreach ($this->fontNames as $k => $name) {
            $fontObj[$k] = $id;
            $objs[$id++] = "<< /Type /Font /Subtype /Type1 /BaseFont /$name /Encoding /WinAnsiEncoding >>";
        }
        $imgRefs = '';
        foreach ($this->images as $name => [$data, $w, $h, $cs]) {
            $objs[$id] = "<< /Type /XObject /Subtype /Image /Width $w /Height $h /ColorSpace $cs /BitsPerComponent 8 /Filter /DCTDecode"
                . ($cs === '/DeviceCMYK' ? ' /Decode [1 0 1 0 1 0 1 0]' : '') . " /Length " . strlen($data) . " >>\nstream\n" . $data . "\nendstream";
            $imgRefs .= "/$name $id 0 R ";
            $id++;
        }
        $kids = [];
        foreach ($this->pages as $content) {
            $pid = $id++; $cid = $id++;
            $kids[] = "$pid 0 R";
            $fonts = '';
            foreach ($fontObj as $k => $o) $fonts .= "/$k $o 0 R ";
            $objs[$pid] = sprintf("<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] /Resources << /Font << %s>>" . ($imgRefs ? " /XObject << $imgRefs>>" : '') . " >> /Contents %d 0 R >>", $fonts, $cid);
            $z = gzcompress(str_replace('{nb}', (string)$n, $content));
            $objs[$cid] = "<< /Length " . strlen($z) . " /Filter /FlateDecode >>\nstream\n" . $z . "\nendstream";
        }
        $objs[1] = "<< /Type /Catalog /Pages 2 0 R >>";
        $objs[2] = "<< /Type /Pages /Kids [" . implode(' ', $kids) . "] /Count $n >>";
        $info = $id;
        $objs[$info] = "<< /Producer (Lohn-App) /Title (" . str_replace(['(', ')'], '', $this->enc($this->title)) . ") /CreationDate (D:" . date('YmdHis') . ") >>";
        ksort($objs);
        $out = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objs as $i => $o) {
            $offsets[$i] = strlen($out);
            $out .= "$i 0 obj\n$o\nendobj\n";
        }
        $xref = strlen($out);
        $max = max(array_keys($objs));
        $out .= "xref\n0 " . ($max + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= $max; $i++) $out .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
        $out .= "trailer\n<< /Size " . ($max + 1) . " /Root 1 0 R /Info $info 0 R >>\nstartxref\n$xref\n%%EOF";
        return $out;
    }
}
