<?php

namespace App\Support;

/**
 * Membuat PDF laporan satu tabel (A4 mendatar) tanpa package tambahan.
 * Memakai huruf Helvetica bawaan PDF, jadi tidak perlu menyematkan file font.
 *
 * Tampilan seperti laporan resmi: kop (instansi, judul, keterangan), garis pemisah, tabel dengan baris berselang,
 * baris total, keterangan, kolom tanda tangan "Mengetahui" di halaman terakhir, dan kaki halaman (waktu cetak, nomor halaman).
 */
class PdfTable
{
    private const W = 842;   // lebar A4 mendatar (point)

    private const H = 595;   // tinggi A4 mendatar

    private const M = 36;    // margin

    private const ROW_H = 19;

    private const HEAD_H = 24;

    /** Ruang kop (atas) dan kaki halaman (bawah). */
    private const TOP = 92;

    private const BOTTOM = 34;

    /** Ruang keterangan + tanda tangan di halaman terakhir. */
    private const SIGN_H = 120;

    /** Lebar rata-rata huruf Helvetica (per 1 point ukuran huruf), dipakai untuk memotong teks panjang. */
    private const AVG = 0.52;

    private const DIGIT = 0.556;

    private const NAVY = '0.106 0.227 0.541';

    private const INK = '0.12 0.14 0.18';

    private const MUTED = '0.40 0.43 0.48';

    private const RED = '0.75 0.16 0.16';

    /**
     * @param  array{
     *     org: string, title: string, subtitle: string, printed: string, note: string, place: string,
     *     columns: array<int, array{0: string, 1: int, 2: string, 3?: bool}>,
     *     rows: array<int, array<int, string|int>>, total: array<int, string|int>|null, row_height?: int
     * }  $doc  columns: [judul, lebar point, 'L' atau 'R', true = angka minus berwarna merah]
     */
    public static function make(array $doc): string
    {
        $rh = $doc['row_height'] ?? self::ROW_H;
        $space = self::H - self::TOP - self::BOTTOM - self::HEAD_H;
        $perPage = max(1, (int) floor($space / $rh));
        // Halaman terakhir perlu ruang untuk baris total, keterangan, dan tanda tangan.
        $lastCapacity = max(1, (int) floor(($space - self::SIGN_H - $rh) / $rh));

        $rows = $doc['rows'];
        $chunks = [];
        while (count($rows) > $lastCapacity) {
            // Halaman penuh, kecuali sisa terakhir: sisakan baris secukupnya untuk halaman bertanda tangan.
            $take = count($rows) <= $perPage ? count($rows) - $lastCapacity : $perPage;
            $chunks[] = array_splice($rows, 0, $take);
        }
        $chunks[] = $rows;

        $pages = [];
        foreach ($chunks as $i => $chunk) {
            $pages[] = self::page($doc, $chunk, $i === count($chunks) - 1, $i + 1, count($chunks));
        }

        return self::document($pages);
    }

    private static function page(array $doc, array $rows, bool $last, int $no, int $count): string
    {
        $columns = $doc['columns'];
        $rh = $doc['row_height'] ?? self::ROW_H;
        $width = array_sum(array_column($columns, 1));
        $left = (self::W - $width) / 2;
        $right = $left + $width;
        $s = '';

        // Kop.
        $y = self::H - self::M - 6;
        $s .= self::text($left, $y, mb_strtoupper($doc['org']), 9, true, self::MUTED);
        $s .= self::text($right - self::width('SIMPRES', 9, true), $y, 'SIMPRES', 9, true, self::NAVY);
        $s .= self::text($left, $y - 22, $doc['title'], 17, true, self::NAVY);
        $s .= self::text($left, $y - 38, $doc['subtitle'], 9.5, false, self::MUTED);
        $s .= self::rule($left, $y - 48, $right, 1.4, self::NAVY);

        // Kepala tabel.
        $y = self::H - self::TOP;
        $s .= self::rect($left, $y - self::HEAD_H, $width, self::HEAD_H, self::NAVY);
        $s .= self::cells($columns, array_column($columns, 0), $left, $y, self::HEAD_H, 8.5, true, '1 1 1', false);
        $y -= self::HEAD_H;

        foreach ($rows as $k => $row) {
            if ($k % 2 === 1) {
                $s .= self::rect($left, $y - $rh, $width, $rh, '0.961 0.969 0.984');
            }
            $s .= self::cells($columns, $row, $left, $y, $rh, 8.5, false, self::INK, true);
            $s .= self::rule($left, $y - $rh, $right, 0.4, '0.88 0.9 0.94');
            $y -= $rh;
        }

        if ($last) {
            if ($doc['total']) {
                $s .= self::rect($left, $y - $rh - 2, $width, $rh + 2, '0.91 0.93 0.97');
                $s .= self::rule($left, $y, $right, 1, self::NAVY);
                $s .= self::cells($columns, $doc['total'], $left, $y, $rh + 2, 8.5, true, self::INK, true);
                $y -= $rh + 2;
            }
            $y = self::note($s, $doc['note'], $left, $y - 14, $width * 0.62);
            self::signature($s, $doc['place'], $right, max($y, self::BOTTOM + 96));
        }

        // Kaki halaman.
        $s .= self::rule($left, self::BOTTOM - 4, $right, 0.4, '0.82 0.85 0.9');
        $s .= self::text($left, self::BOTTOM - 16, $doc['printed'], 7.5, false, self::MUTED);
        $pageText = "Halaman $no dari $count";
        $s .= self::text($right - self::width($pageText, 7.5), self::BOTTOM - 16, $pageText, 7.5, false, self::MUTED);

        return $s;
    }

    /** Keterangan di bawah tabel, dipecah per baris. Mengembalikan posisi y setelahnya. */
    private static function note(string &$s, string $note, float $x, float $y, float $max): float
    {
        if ($note === '') {
            return $y;
        }
        $line = '';
        foreach (explode(' ', $note) as $word) {
            if ($line !== '' && self::width($line.' '.$word, 7.5) > $max) {
                $s .= self::text($x, $y, $line, 7.5, false, self::MUTED);
                $y -= 11;
                $line = $word;
            } else {
                $line = $line === '' ? $word : $line.' '.$word;
            }
        }
        $s .= self::text($x, $y, $line, 7.5, false, self::MUTED);

        return $y - 11;
    }

    /** Kolom tanda tangan di kanan bawah halaman terakhir. Nama dan NIP diisi tangan. */
    private static function signature(string &$s, string $place, float $right, float $top): void
    {
        $x = $right - 190;
        $s .= self::text($x, $top, $place, 9, false, self::INK);
        $s .= self::text($x, $top - 13, 'Mengetahui,', 9, false, self::INK);
        $s .= self::text($x, $top - 26, 'Kepala UPTD Puskesmas Simbang', 9, true, self::INK);
        $s .= self::rule($x, $top - 76, $x + 170, 0.6, self::INK);
        $s .= self::text($x, $top - 88, 'NIP.', 8.5, false, self::MUTED);
    }

    private static function cells(array $columns, array $values, float $x, float $top, float $h, float $size, bool $bold, string $color, bool $tone): string
    {
        $s = '';
        foreach ($columns as $i => $col) {
            [, $w, $align] = $col;
            $value = (string) ($values[$i] ?? '');
            $c = $tone && ($col[3] ?? false) && str_starts_with($value, '-') ? self::RED : $color;
            // Teks yang tidak muat dan barisnya cukup tinggi dibagi dua baris ("185 jam" / "30 menit").
            $lines = [$value];
            if ($h >= 26 && self::width($value, $size, $bold) > $w - 12 && preg_match('/^(.+?jam)\s+(.+)$/u', $value, $m)) {
                $lines = [$m[1], $m[2]];
            }
            $lineH = $size + 2;
            $baseline = $top - $h / 2 - $size * 0.35 + (count($lines) - 1) * $lineH / 2;
            foreach ($lines as $n => $line) {
                $text = self::fit($line, $w - 12, $size, $bold);
                $tx = $align === 'R' ? $x + $w - 6 - self::width($text, $size, $bold) : $x + 6;
                $s .= self::text($tx, $baseline - $n * $lineH, $text, $size, $bold, $c);
            }
            $x += $w;
        }

        return $s;
    }

    private static function width(string $text, float $size, bool $bold = false): float
    {
        $avg = preg_match('/^[\d:.,+\- ]+$/', $text) ? self::DIGIT : self::AVG;

        return mb_strlen($text) * $avg * $size * ($bold ? 1.06 : 1);
    }

    /** Potong teks yang lebih lebar dari kolom, diberi "..." di akhir. */
    private static function fit(string $text, float $max, float $size, bool $bold): string
    {
        if (self::width($text, $size, $bold) <= $max) {
            return $text;
        }
        while ($text !== '' && self::width($text.'...', $size, $bold) > $max) {
            $text = mb_substr($text, 0, -1);
        }

        return rtrim($text).'...';
    }

    private static function text(float $x, float $y, string $text, float $size, bool $bold, string $color): string
    {
        $font = $bold ? 'F2' : 'F1';

        return sprintf("BT %s rg /%s %.1F Tf %.2F %.2F Td (%s) Tj ET\n", $color, $font, $size, $x, $y, self::esc($text));
    }

    private static function rect(float $x, float $y, float $w, float $h, string $color): string
    {
        return sprintf("%s rg %.2F %.2F %.2F %.2F re f\n", $color, $x, $y, $w, $h);
    }

    private static function rule(float $x1, float $y, float $x2, float $width, string $color): string
    {
        return sprintf("%s RG %.2F w %.2F %.2F m %.2F %.2F l S\n", $color, $width, $x1, $y, $x2, $y);
    }

    /** Huruf diubah ke Windows-1252 (WinAnsi), lalu tanda kurung dan garis miring diberi escape. */
    private static function esc(string $text): string
    {
        $text = mb_convert_encoding($text, 'Windows-1252', 'UTF-8');

        return strtr($text, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => ' ', "\n" => ' ']);
    }

    /** Susun objek PDF: katalog, daftar halaman, dua huruf, lalu tiap halaman dan isinya. */
    private static function document(array $pages): string
    {
        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $kids = [];
        foreach ($pages as $i => $content) {
            $pageId = 5 + $i * 2;
            $kids[] = "$pageId 0 R";
            $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 '.self::W.' '.self::H.'] '
                .'/Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents '.($pageId + 1).' 0 R >>';
            $objects[$pageId + 1] = '<< /Length '.strlen($content)." >>\nstream\n".$content."endstream";
        }
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.count($pages).' >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "$id 0 obj\n$body\nendobj\n";
        }
        $xref = strlen($pdf);
        $size = max(array_keys($objects)) + 1;
        $pdf .= "xref\n0 $size\n0000000000 65535 f \n";
        for ($id = 1; $id < $size; $id++) {
            $pdf .= isset($offsets[$id]) ? sprintf("%010d 00000 n \n", $offsets[$id]) : "0000000000 65535 f \n";
        }

        return $pdf."trailer\n<< /Size $size /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
    }
}
