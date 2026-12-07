
aku juga mau ubah design yang ruangan sama penanggung jawab bagian totalnya disamain kayak yang barang dll tapi bagian preview nya juga cuma dari tabelnya aja yang beda
Bisa bes. Kita samakan halaman Ruangan dan Data Penanggung Jawab dengan standar desain halaman Barang.

Yang akan disamakan adalah card total, background putih dengan aksen warna di sisi kiri, animasi muncul bertahap, efek hover, filter, tombol, serta tampilan preview sebelum export PDF. Perbedaannya hanya isi data, kolom tabel, dan fungsi masing-masing menu.

Menampilkan Daftar Berkas Data

<?php
/**
 * =====================================================
 * SIGATRA V2 - GLOBAL PDF EXPORT TEMPLATE
 * =====================================================
 * Sistem Informasi Inventaris
 * Jurusan Administrasi Niaga
 * Politeknik Negeri Malang
 *
 * Template PDF terpusat tanpa library tambahan.
 * =====================================================
 */

function sigPdfText($value)
{
    $value = (string) $value;

    if (function_exists('iconv')) {
        $converted = iconv(
            'UTF-8',
            'Windows-1252//TRANSLIT//IGNORE',
            $value
        );

        if ($converted !== false) {
            $value = $converted;
        }
    }

    return str_replace(
        ["\\", "(", ")", "\r", "\n"],
        ["\\\\", "\\(", "\\)", " ", " "],
        $value
    );
}

/* =====================================================
   WARNA GLOBAL SIGATRA
===================================================== */

function sigPdfPalette()
{
    return [
        'marun'   => '0.502 0.000 0.208',
        'dark'    => '0.298 0.063 0.208',
        'pink'    => '0.988 0.471 0.604',
        'soft'    => '1.000 0.941 0.953',
        'light'   => '0.988 0.965 0.976',
        'border'  => '0.894 0.776 0.827',
        'muted'   => '0.545 0.420 0.482',
        'text'    => '0.235 0.176 0.208',
        'white'   => '1 1 1'
    ];
}

/* =====================================================
   KOMPONEN DASAR PDF
===================================================== */

function sigPdfWrite(
    $x,
    $y,
    $text,
    $size = 10,
    $bold = false,
    $color = null
) {
    $palette = sigPdfPalette();
    $color = $color ?? $palette['text'];

    return $color . " rg\n"
        . "BT /" . ($bold ? 'F2' : 'F1')
        . " $size Tf "
        . "1 0 0 1 $x $y Tm ("
        . sigPdfText($text)
        . ") Tj ET\n";
}

function sigPdfRect($x, $y, $w, $h, $color)
{
    return "$color rg\n$x $y $w $h re f\n";
}

function sigPdfLine(
    $x1,
    $y1,
    $x2,
    $y2,
    $color,
    $width = 0.5
) {
    return "$color RG\n$width w\n"
        . "$x1 $y1 m $x2 $y2 l S\n";
}

/* =====================================================
   ESTIMASI LEBAR TEKS HELVETICA
===================================================== */

function sigPdfWidth($text, $size = 9)
{
    $text = (string) $text;

    if (function_exists('iconv')) {
        $converted = iconv(
            'UTF-8',
            'Windows-1252//TRANSLIT//IGNORE',
            $text
        );

        if ($converted !== false) {
            $text = $converted;
        }
    }

    $width = 0;

    foreach (str_split($text) as $char) {
        if (strpos(" ilI.,:;!'|", $char) !== false) {
            $width += 278;
        } elseif (strpos('MWmw@%', $char) !== false) {
            $width += 889;
        } elseif (ctype_upper($char)) {
            $width += 722;
        } else {
            $width += 556;
        }
    }

    return $width * $size / 1000;
}

function sigPdfCenter(
    $center,
    $y,
    $text,
    $size = 10,
    $bold = false,
    $color = null
) {
    $x = $center - sigPdfWidth($text, $size) / 2;

    return sigPdfWrite(
        $x,
        $y,
        $text,
        $size,
        $bold,
        $color
    );
}

function sigPdfRight(
    $right,
    $y,
    $text,
    $size = 9,
    $bold = false,
    $color = null
) {
    return sigPdfWrite(
        $right - sigPdfWidth($text, $size),
        $y,
        $text,
        $size,
        $bold,
        $color
    );
}

/* =====================================================
   TEKS OTOMATIS TURUN BARIS
===================================================== */

function sigPdfWrap($value, $width, $size = 9)
{
    $value = trim(
        preg_replace('/\s+/u', ' ', (string) $value)
    );

    if ($value === '') {
        return ['-'];
    }

    $width = max(10, $width);
    $words = explode(' ', $value);
    $lines = [];
    $line = '';

    foreach ($words as $word) {

        $candidate = $line === ''
            ? $word
            : $line . ' ' . $word;

        if (sigPdfWidth($candidate, $size) <= $width) {
            $line = $candidate;
            continue;
        }

        if ($line !== '') {
            $lines[] = $line;
            $line = '';
        }

        while (
            sigPdfWidth($word, $size) > $width
            && count(preg_split('//u', $word, -1, PREG_SPLIT_NO_EMPTY) ?: []) > 1
        ) {
            $part = '';

            while (count(preg_split('//u', $word, -1, PREG_SPLIT_NO_EMPTY) ?: []) > 0) {
                $char = preg_split('//u', $word, -1, PREG_SPLIT_NO_EMPTY)[0];

                if (
                    $part !== ''
                    && sigPdfWidth(
                        $part . $char,
                        $size
                    ) > $width
                ) {
                    break;
                }

                $part .= $char;
                $word = substr($word, strlen($char));
            }

            $lines[] = $part;
        }

        $line = $word;
    }

    if ($line !== '') {
        $lines[] = $line;
    }

    return $lines ?: ['-'];
}

/* =====================================================
   HEADER MODERN SIGATRA
===================================================== */

function sigPdfHeader($w, $h, $title, $subtitle)
{
    $p = sigPdfPalette();
    $margin = 42;

    $c = sigPdfRect(
        0,
        $h - 7,
        $w,
        7,
        $p['marun']
    );

    // Ornamen lengkungan kanan atas.

    $c .= $p['soft'] . " rg\n"
        . ($w - 145) . " " . ($h - 7) . " m\n"
        . "$w " . ($h - 7) . " l\n"
        . "$w " . ($h - 135) . " l\n"
        . ($w - 75) . " " . ($h - 95) . " "
        . ($w - 105) . " " . ($h - 60) . " "
        . ($w - 145) . " " . ($h - 7) . " c\n"
        . "h f\n";

    $c .= "0.965 0.800 0.859 rg\n"
        . ($w - 85) . " " . ($h - 7) . " m\n"
        . "$w " . ($h - 7) . " l\n"
        . "$w " . ($h - 85) . " l\n"
        . ($w - 35) . " " . ($h - 60) . " "
        . ($w - 60) . " " . ($h - 30) . " "
        . ($w - 85) . " " . ($h - 7) . " c\n"
        . "h f\n";

    $c .= sigPdfWrite(
        $margin,
        $h - 48,
        'SIGATRA',
        25,
        true,
        $p['marun']
    );

    $c .= sigPdfWrite(
        $margin,
        $h - 64,
        'Sistem Informasi Inventaris Jurusan Administrasi Niaga',
        8,
        false,
        $p['muted']
    );

    $c .= sigPdfWrite(
        $margin,
        $h - 76,
        'Politeknik Negeri Malang',
        8,
        false,
        $p['muted']
    );

    $c .= sigPdfLine(
        $margin,
        $h - 94,
        $w - $margin,
        $h - 94,
        $p['border']
    );

    // Aksen judul laporan.

    $c .= sigPdfRect(
        $margin,
        $h - 145,
        4,
        34,
        $p['marun']
    );

    $c .= sigPdfWrite(
        $margin + 14,
        $h - 124,
        $title,
        17,
        true,
        $p['dark']
    );

    $c .= sigPdfWrite(
        $margin + 14,
        $h - 140,
        $subtitle,
        9,
        false,
        $p['muted']
    );

    return $c;
}

/* =====================================================
   FOOTER GLOBAL
===================================================== */

function sigPdfFooter($w, $page, $total)
{
    $p = sigPdfPalette();

    $c = sigPdfLine(
        42,
        37,
        $w - 42,
        37,
        $p['border']
    );

    $c .= sigPdfWrite(
        42,
        23,
        'SIGATRA / Dokumen Inventaris',
        8,
        false,
        $p['muted']
    );

    $c .= sigPdfRight(
        $w - 42,
        23,
        sprintf('%02d / %02d', $page, $total),
        8,
        false,
        $p['muted']
    );

    $c .= sigPdfRect(
        0,
        0,
        $w,
        5,
        $p['marun']
    );

    return $c;
}

/* =====================================================
   PEMBENTUK FILE PDF
===================================================== */

function sigPdfBuild($pages, $w, $h)
{
    $objects = [];

    $objects[1] =
        '<< /Type /Catalog /Pages 2 0 R >>';

    $objects[3] =
        '<< /Type /Font /Subtype /Type1 '
        . '/BaseFont /Helvetica '
        . '/Encoding /WinAnsiEncoding >>';

    $objects[4] =
        '<< /Type /Font /Subtype /Type1 '
        . '/BaseFont /Helvetica-Bold '
        . '/Encoding /WinAnsiEncoding >>';

    $kids = [];
    $total = count($pages);

    foreach ($pages as $i => $stream) {

        $pageId = 5 + ($i * 2);
        $streamId = $pageId + 1;

        $kids[] = "$pageId 0 R";

        $stream .= sigPdfFooter(
            $w,
            $i + 1,
            $total
        );

        $objects[$pageId] =
            "<< /Type /Page /Parent 2 0 R "
            . "/MediaBox [0 0 $w $h] "
            . "/Resources << /Font "
            . "<< /F1 3 0 R /F2 4 0 R >> >> "
            . "/Contents $streamId 0 R >>";

        $objects[$streamId] =
            '<< /Length ' . strlen($stream)
            . " >>\nstream\n"
            . $stream
            . "\nendstream";
    }

    $objects[2] =
        '<< /Type /Pages /Kids ['
        . implode(' ', $kids)
        . '] /Count ' . $total . ' >>';

    ksort($objects);

    $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
    $offsets = [];

    foreach ($objects as $id => $object) {
        $offsets[$id] = strlen($pdf);

        $pdf .= "$id 0 obj\n"
            . $object
            . "\nendobj\n";
    }

    $xref = strlen($pdf);

    $pdf .= "xref\n0 "
        . (count($objects) + 1)
        . "\n0000000000 65535 f \n";

    foreach ($offsets as $offset) {
        $pdf .= sprintf(
            "%010d 00000 n \n",
            $offset
        );
    }

    $pdf .= "trailer\n<< /Size "
        . (count($objects) + 1)
        . " /Root 1 0 R >>\n"
        . "startxref\n$xref\n%%EOF\n";

    return $pdf;
}

/* =====================================================
   TEMPLATE UTAMA EXPORT
===================================================== */

function sigatraExportPDF(array $config)
{
    $p = sigPdfPalette();

    $title = $config['title']
        ?? 'Laporan Inventaris';

    $subtitle = $config['subtitle']
        ?? 'Dokumen Administrasi Inventaris';

    $columns = $config['columns'] ?? [];
    $rows = $config['rows'] ?? [];
    $identity = $config['identity'] ?? [];
    $summary = $config['summary'] ?? [];
    $signatures = $config['signatures'] ?? [];

    $source = $config['source']
        ?? 'Database Inventaris SIGATRA';

    $officer = $config['officer'] ?? '-';

    $orientation = $config['orientation']
        ?? (count($columns) > 7
            ? 'landscape'
            : 'portrait');

    if (!$columns) {
        throw new InvalidArgumentException(
            'Kolom laporan belum ditentukan.'
        );
    }

    // Ukuran kertas A4.

    $w = $orientation === 'landscape'
        ? 842 : 595;

    $h = $orientation === 'landscape'
        ? 595 : 842;

    $margin = 42;
    $tableWidth = $w - ($margin * 2);

    $font = count($columns) > 10
        ? 8 : 9;

    $lineHeight = $font + 3;

    $pages = [];
    $widths = [];
    $weights = [];

    foreach ($columns as $column) {
        $weight = max(1, (float) ($column['width'] ?? 1));
        $label = strtolower(trim($column['label'] ?? ''));
        if (in_array($label, ['nama barang','petugas','id barang'], true)) $weight *= 1.35;
        if (in_array($label, ['kondisi','ruangan','status'], true)) $weight *= 0.80;
        $weights[] = $weight;
    }

    $totalWeight = array_sum($weights);

    foreach ($weights as $weight) {
        $widths[] =
            $tableWidth * $weight / $totalWeight;
    }

    /* HEADER HALAMAN */

    $newPage = function () use (
        $w,
        $h,
        $title,
        $subtitle
    ) {
        return sigPdfHeader(
            $w,
            $h,
            $title,
            $subtitle
        );
    };

    $c = $newPage();
    $y = $h - 170;

    /* =================================================
       IDENTITAS LAPORAN
    ================================================= */

    $identityTop = $y;

    $identityWidth = $tableWidth;

    $labelWidth = min(
        115,
        $identityWidth * 0.40
    );

    foreach ($identity as $label => $value) {

        $labelLines = sigPdfWrap(
            $label,
            $labelWidth - 8,
            8
        );

        $valueLines = sigPdfWrap(
            $value,
            $identityWidth - $labelWidth - 12,
            9
        );

        foreach ($labelLines as $i => $line) {
            $c .= sigPdfWrite(
                $margin,
                $y - ($i * 12),
                $line,
                8,
                false,
                $p['muted']
            );
        }

        $c .= sigPdfWrite(
            $margin + $labelWidth,
            $y,
            ':',
            9
        );

        foreach ($valueLines as $i => $line) {
            $c .= sigPdfWrite(
                $margin + $labelWidth + 10,
                $y - ($i * 12),
                $line,
                9,
                true
            );
        }

        $y -= max(
            count($labelLines),
            count($valueLines)
        ) * 12 + 6;
    }

    /* =================================================
       RINGKASAN INVENTARIS
    ================================================= */

    if ($summary) {
        $top = $y + 2;
        $heading = min(135, $tableWidth * 0.28);
        $n = min(3, count($summary));
        $cell = ($tableWidth - $heading - 12) / $n;
        foreach (array_chunk($summary, $n, true) as $group) {
            $items = [];
            $height = 30;
            foreach ($group as $label => $value) {
                $v = sigPdfWrap($value, $cell - 14, 14);
                $l = sigPdfWrap($label, $cell - 14, 8);
                $items[] = [$v, $l];
                $height = max($height, 10 + count($v)*16 + count($l)*10);
            }
            $bottom = $top - $height;
            $c .= sigPdfRect($margin, $bottom, $tableWidth, $height, $p['light']);
            $c .= sigPdfRect($margin, $bottom, 3, $height, $p['marun']);
            $c .= sigPdfWrite($margin + 10, $top - $height/2 - 3, 'RINGKASAN LAPORAN', 8, true, $p['marun']);
            foreach ($items as $i => $item) {
                $x = $margin + $heading + $i*$cell;
                $c .= sigPdfLine($x, $top-6, $x, $bottom+6, $p['border']);
                foreach ($item[0] as $j => $line) $c .= sigPdfWrite($x+9, $top-16-$j*16, $line, 14, true, $p['marun']);
                foreach ($item[1] as $j => $line) $c .= sigPdfWrite($x+9, $top-16-count($item[0])*16+5-$j*10, $line, 8, false, $p['muted']);
            }
            $top = $bottom - 4;
        }
        $y = $top - 9;
    }

    $y -= 8;

    /* =================================================
       HEADER TABEL COMPACT
    ================================================= */

    $drawTableHeader = function ($top) use (
        $columns,
        $widths,
        $margin,
        $tableWidth,
        $font,
        $p
    ) {
        $headerLines = [];
        $maxLines = 1;

        foreach ($columns as $i => $column) {
            $headerLines[$i] = sigPdfWrap(
                $column['label'] ?? '',
                $widths[$i] - 10,
                $font
            );

            $maxLines = max(
                $maxLines,
                count($headerLines[$i])
            );
        }

        $height = max(
            23,
            $maxLines * ($font + 3) + 10
        );

        $content = sigPdfRect(
            $margin,
            $top - $height,
            $tableWidth,
            $height,
            $p['marun']
        );

        $x = $margin;

        foreach ($headerLines as $i => $lines) {

            foreach ($lines as $j => $line) {
                $content .= sigPdfWrite(
                    $x + 5,
                    $top - $font - 5
                        - $j * ($font + 3),
                    $line,
                    $font,
                    true,
                    $p['white']
                );
            }

            $x += $widths[$i];
        }

        return [
            $content,
            $top - $height
        ];
    };

    if ($y < 140) {
        $pages[] = $c;
        $c = $newPage();
        $y = $h - 175;
    }

    $c .= sigPdfWrite(
        $margin,
        $y,
        'Rincian Data Inventaris',
        11,
        true,
        $p['dark']
    );

    $y -= 12;

    [$tableHeader, $y] = $drawTableHeader($y);
    $c .= $tableHeader;

    /* =================================================
       ISI TABEL DINAMIS
       Tanpa garis kotak vertikal.
    ================================================= */

    foreach ($rows as $index => $row) {

        $cells = [];
        $maxLines = 1;

        foreach ($columns as $i => $column) {

            $key = $column['key'] ?? '';

            $value = $key === '__no'
                ? $index + 1
                : ($row[$key] ?? '-');

            $cells[$i] = sigPdfWrap(
                $value,
                $widths[$i] - 10,
                $font
            );

            $maxLines = max(
                $maxLines,
                count($cells[$i])
            );
        }

        $rowHeight = max(
            19,
            $maxLines * $lineHeight + 8
        );

        // Baris panjang dapat diteruskan ke halaman baru.

        $lineOffset = 0;

        while ($lineOffset < $maxLines) {

            $remainingLines =
                $maxLines - $lineOffset;

            $availableLines = (int) floor(
                ($y - 55 - 8) / $lineHeight
            );

            if (
                $availableLines < 1
                || $y - 19 < 55
            ) {
                $pages[] = $c;
                $c = $newPage();

                [$tableHeader, $y] =
                    $drawTableHeader($h - 175);

                $c .= $tableHeader;
                continue;
            }

            // Hindari memecah baris pendek jika masih
            // dapat dimuat utuh pada halaman berikutnya.

            $freshCapacity = (int) floor(
                ($h - 175 - 60 - 55)
                / $lineHeight
            );

            if (
                $lineOffset === 0
                && $rowHeight > $y - 55
                && $maxLines <= $freshCapacity
            ) {
                $pages[] = $c;
                $c = $newPage();

                [$tableHeader, $y] =
                    $drawTableHeader($h - 175);

                $c .= $tableHeader;
                continue;
            }

            $take = min(
                $remainingLines,
                $availableLines
            );

            $height = max(
                19,
                $take * $lineHeight + 8
            );

            $bottom = $y - $height;

            $c .= sigPdfRect(
                $margin,
                $bottom,
                $tableWidth,
                $height,
                $index % 2 === 0
                    ? $p['light']
                    : $p['white']
            );

            $x = $margin;

            foreach ($cells as $i => $lines) {

                $part = array_slice(
                    $lines,
                    $lineOffset,
                    $take
                );

                $align = in_array(strtolower(trim($columns[$i]['label'] ?? '')), ['jumlah','jml.','no.','total unit'], true) ? 'center' : ($columns[$i]['align'] ?? 'left');

                foreach ($part as $j => $line) {

                    $ty = $y - $font - 4
                        - $j * $lineHeight;

                    if ($align === 'center') {

                        $c .= sigPdfCenter(
                            $x + $widths[$i] / 2,
                            $ty,
                            $line,
                            $font
                        );

                    } elseif ($align === 'right') {

                        $c .= sigPdfRight(
                            $x + $widths[$i] - 5,
                            $ty,
                            $line,
                            $font
                        );

                    } else {

                        $c .= sigPdfWrite(
                            $x + 5,
                            $ty,
                            $line,
                            $font
                        );
                    }
                }

                $x += $widths[$i];
            }

            $c .= sigPdfLine(
                $margin,
                $bottom,
                $w - $margin,
                $bottom,
                $p['border'],
                0.3
            );

            $y = $bottom;
            $lineOffset += $take;
        }
    }

    /* DATA KOSONG */

    if (!$rows) {

        if ($y < 90) {
            $pages[] = $c;
            $c = $newPage();
            $y = $h - 175;
        }

        $c .= sigPdfCenter(
            $w / 2,
            $y - 20,
            'Tidak ada data sesuai pilihan.',
            9,
            false,
            $p['muted']
        );

        $y -= 35;
    }

    $c .= sigPdfLine(
        $margin,
        $y,
        $w - $margin,
        $y,
        $p['marun'],
        1
    );

    /* =================================================
       SUMBER DAN PETUGAS
    ================================================= */

    $sourceLines = sigPdfWrap(
        'Sumber: ' . $source,
        $tableWidth,
        8
    );

    $officerLines = sigPdfWrap(
        $officer,
        $tableWidth,
        9
    );

    $needed = 65
        + count($sourceLines) * 12
        + count($officerLines) * 12
        + ($signatures ? 150 : 0);

    if ($y - $needed < 50) {
        $pages[] = $c;
        $c = $newPage();
        $y = $h - 175;
    }

    $y -= 17;

    foreach ($sourceLines as $line) {
        $c .= sigPdfWrite(
            $margin,
            $y,
            $line,
            8,
            false,
            $p['muted']
        );

        $y -= 12;
    }

    $months = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember'
    ];

    $date = date('j')
        . ' ' . $months[(int) date('n')]
        . ' ' . date('Y');

    $y -= 23;

    $c .= sigPdfRight(
        $w - $margin,
        $y,
        'Malang, ' . $date,
        9
    );

    $y -= 15;

    foreach ($officerLines as $line) {

        $c .= sigPdfRight(
            $w - $margin,
            $y,
            $line,
            9,
            true,
            $p['dark']
        );

        $y -= 12;
    }

    /* =================================================
       AREA TANDA TANGAN
    ================================================= */

    if ($signatures) {

        $y -= 22;

        $signatureCount = count($signatures);
        $signatureWidth =
            $tableWidth / $signatureCount;

        foreach ($signatures as $i => $signature) {

            $center = $margin
                + $signatureWidth * $i
                + $signatureWidth / 2;

            $role = $signature['role'] ?? '';
            $name = $signature['name'] ?? '-';
            $nip = $signature['nip'] ?? '';

            $roleLines = sigPdfWrap(
                $role,
                $signatureWidth - 16,
                9
            );

            foreach ($roleLines as $j => $line) {
                $c .= sigPdfCenter(
                    $center,
                    $y - $j * 12,
                    $line,
                    9,
                    true
                );
            }

            $nameY = $y - 82;

            $nameLines = sigPdfWrap(
                $name,
                $signatureWidth - 16,
                9
            );

            foreach ($nameLines as $j => $line) {
                $c .= sigPdfCenter(
                    $center,
                    $nameY - $j * 12,
                    $line,
                    9,
                    true,
                    $p['dark']
                );
            }

            $nipY = $nameY
                - count($nameLines) * 12;

            $c .= sigPdfLine(
                $center - $signatureWidth * 0.35,
                $nipY + 5,
                $center + $signatureWidth * 0.35,
                $nipY + 5,
                $p['border']
            );

            if ($nip !== '') {
                $c .= sigPdfCenter(
                    $center,
                    $nipY - 8,
                    'NIP. ' . $nip,
                    8,
                    false,
                    $p['muted']
                );
            }
        }
    }

    $pages[] = $c;

    return sigPdfBuild(
        $pages,
        $w,
        $h
    );
}

/* =====================================================
   OUTPUT PREVIEW ATAU DOWNLOAD PDF
===================================================== */

function sigatraSendPDF(
    array $config,
    $filename = 'SIGATRA_Laporan.pdf',
    $preview = false
) {
    $pdf = sigatraExportPDF($config);

    $filename = preg_replace(
        '/[^a-zA-Z0-9_.-]/',
        '_',
        $filename
    );

    if (substr($filename, -4) !== '.pdf') {
        $filename .= '.pdf';
    }

    if (headers_sent()) {
        throw new RuntimeException(
            'PDF gagal dikirim karena header sudah terkirim.'
        );
    }

    header('Content-Type: application/pdf');

    header(
        'Content-Disposition: '
        . ($preview ? 'inline' : 'attachment')
        . '; filename="' . $filename . '"'
    );

    header('Content-Length: ' . strlen($pdf));
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');

    echo $pdf;
    exit;
}
