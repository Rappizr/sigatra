<?php
/*
========================================================
 SIGATRA V2 - DASHBOARD UTAMA
 SIDEBAR, TOPBAR DAN POPUP LOGOUT GLOBAL
========================================================
*/

require_once __DIR__ . "/hak_akses.php";

$akun = wajibLogin();

$dashDiizinkan = bolehAkses("dashboard", "lihat");

function dashAman($nilai)
{
    return htmlspecialchars(
        (string)$nilai,
        ENT_QUOTES,
        "UTF-8"
    );
}

$nama = $akun["nama_lengkap"];
$role = $akun["nama_role"];

// Statistik aktual: jumlah barang adalah stok fisik di luar pinjaman aktif.
date_default_timezone_set('Asia/Jakarta');
$totalBarang = $barangTersedia = $barangDipinjam = $barangBermasalah = 0;
$kondisiBarang = ['Baik'=>0,'Rusak'=>0,'Perbaikan'=>0,'Hilang'=>0];
$kategoriBarang = ['BHP'=>0,'ATK'=>0,'Lainnya'=>0];
$terlambat = [];
$dashError = false;
function dashQuery($sql, $params = []) {
    global $db;
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
$dashScope = '';
$dashParams = [];
if (sigScopePJ('dashboard')) {
    $dashScope = " AND EXISTS (SELECT 1 FROM penugasan_ruangan p
        JOIN penanggung_jawab pj ON pj.id=p.id_pj
        JOIN ruangan r ON r.id=p.id_ruangan
        WHERE p.id_ruangan=b.id_ruangan AND p.status='Aktif'
        AND pj.id_user=? AND pj.status='Aktif' AND pj.deleted_at IS NULL
        AND r.status='Aktif' AND r.deleted_at IS NULL)";
    $dashParams = [(int)$akun['id']];
}
if ($dashDiizinkan) try {
    // Satu snapshot baca untuk statistik dan keterlambatan.
    $db->beginTransaction();
    $dashRows = dashQuery("SELECT b.kondisi_barang,b.kategori_barang,b.jumlah,
        COALESCE(l.dipinjam,0) AS dipinjam
        FROM barang b LEFT JOIN (
            SELECT id_barang,SUM(GREATEST(CAST(jumlah_pinjam AS SIGNED)-CAST(jumlah_dikembalikan AS SIGNED),0)) AS dipinjam
            FROM transaksi_peminjaman WHERE status='Dipinjam' AND stok_diterapkan=1 GROUP BY id_barang
        ) l ON l.id_barang=b.id WHERE b.deleted_at IS NULL".$dashScope,$dashParams);
    foreach ($dashRows as $row) {
        $qty = (int)$row['jumlah'];
        $loan = (int)$row['dipinjam'];
        $condition = $row['kondisi_barang'];
        $totalBarang += $qty + $loan;
        $barangDipinjam += $loan;
        if ($condition === 'Baik') $barangTersedia += $qty;
        else $barangBermasalah += $qty;
        $kondisiBarang[$condition] = ($kondisiBarang[$condition] ?? 0) + $qty;
        $kondisiBarang['Baik'] += $loan;
        // Normalisasi label lama untuk grafik; data dalam database tidak diubah.
        $category = $row['kategori_barang'] === 'PHP' ? 'BHP' : $row['kategori_barang'];
        $kategoriBarang[$category] = ($kategoriBarang[$category] ?? 0) + $qty + $loan;
    }
    $hari = date('Y-m-d');
    $dashLoanScope = ''; $dashLoanParams=[];
    if (sigScopePJ('transaksi_peminjaman') || sigScopePJ('dashboard')) {
        $dashLoanScope = " AND EXISTS (SELECT 1 FROM penugasan_ruangan p JOIN penanggung_jawab pj ON pj.id=p.id_pj JOIN ruangan r ON r.id=p.id_ruangan WHERE p.id_ruangan=t.id_ruangan AND p.status='Aktif' AND pj.id_user=? AND pj.status='Aktif' AND pj.deleted_at IS NULL AND r.status='Aktif' AND r.deleted_at IS NULL)";
        $dashLoanParams=[(int)$akun['id']];
    }
    $terlambat = bolehAkses('transaksi_peminjaman','lihat') ? dashQuery("SELECT t.id_transaksi_peminjaman,t.nama_peminjam,t.nama_barang_snapshot,
        t.tanggal_rencana_kembali, (t.jumlah_pinjam-t.jumlah_dikembalikan) AS sisa,
        DATEDIFF(?,t.tanggal_rencana_kembali) AS hari_terlambat
        FROM transaksi_peminjaman t JOIN barang b ON b.id=t.id_barang
        WHERE t.status='Dipinjam' AND t.stok_diterapkan=1
        AND t.jumlah_pinjam>t.jumlah_dikembalikan AND t.tanggal_rencana_kembali < ?
        AND b.deleted_at IS NULL".$dashLoanScope." ORDER BY t.tanggal_rencana_kembali,t.id",array_merge([$hari,$hari],$dashLoanParams)) : [];
    $db->commit();
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    error_log('SIGATRA dashboard: '.$e->getMessage());
    $dashError = true;
}
arsort($kategoriBarang);
function dashAngka($n) { global $dashError; return $dashError ? '—' : number_format($n,0,',','.'); }
$dashStops=[]; $dashStart=0;
$dashColors=['Baik'=>'#22a06b','Rusak'=>'#dc3545','Perbaikan'=>'#e9a23b','Hilang'=>'#991b36'];
if (!$dashError && $totalBarang>0) {
    foreach ($dashColors as $c=>$color) {
        $end=$dashStart+100*$kondisiBarang[$c]/$totalBarang;
        $dashStops[]=$color.' '.$dashStart.'% '.$end.'%';
        $dashStart=$end;
    }
}
$dashRing=$dashStops ? 'conic-gradient('.implode(',',$dashStops).')' : '#f4e4eb';

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Dashboard | SIGATRA</title>

    <link rel="stylesheet" href="dashboard.css">

    <style>
        .dash-main {
            background-color: #faf7fa;
            background-image:
                linear-gradient(180deg, rgba(255, 255, 255, 0.94) 0%, rgba(255, 255, 255, 0.72) 42%, rgba(219, 39, 92, 0.11) 78%, rgba(126, 34, 150, 0.13) 100%),
                radial-gradient(circle at 82% 94%, rgba(126, 34, 150, 0.13) 0%, transparent 48%),
                radial-gradient(circle at 18% 96%, rgba(185, 28, 68, 0.12) 0%, transparent 48%),
                url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='160' height='160' viewBox='0 0 160 160'%3E%3Cg fill='none' stroke='%23710d3d' stroke-opacity='0.065' stroke-width='1.2'%3E%3Cpath d='M80 14 C62 32, 62 52, 80 68 C98 52, 98 32, 80 14 Z'/%3E%3Cpath d='M80 146 C62 128, 62 108, 80 92 C98 108, 98 128, 80 146 Z'/%3E%3Cpath d='M80 68 C58 68, 42 52, 34 32 C24 46, 28 66, 44 76 C28 86, 24 106, 34 120 C42 100, 58 84, 80 84 Z'/%3E%3Cpath d='M80 68 C102 68, 118 52, 126 32 C136 46, 132 66, 116 76 C132 86, 136 106, 126 120 C118 100, 102 84, 80 84 Z'/%3E%3Cpath d='M80 73 L86 80 L80 87 L74 80 Z'/%3E%3Ccircle cx='20' cy='20' r='10'/%3E%3Cpath d='M20 10 C12 10, 8 16, 10 24 M20 30 C28 30, 32 24, 30 16'/%3E%3Ccircle cx='140' cy='20' r='10'/%3E%3Cpath d='M140 10 C132 10, 128 16, 130 24 M140 30 C148 30, 152 24, 150 16'/%3E%3Ccircle cx='20' cy='140' r='10'/%3E%3Cpath d='M20 130 C12 130, 8 136, 10 144 M20 150 C28 150, 32 144, 30 136'/%3E%3Ccircle cx='140' cy='140' r='10'/%3E%3Cpath d='M140 130 C132 130, 128 136, 130 144 M140 150 C148 150, 152 144, 150 136'/%3E%3C/g%3E%3C/svg%3E");
            background-repeat: no-repeat, no-repeat, no-repeat, repeat;
            background-size: 100% 100%, 100% 100%, 100% 100%, 160px 160px;
            animation: dashPageEnter 0.55s cubic-bezier(0.22, 1, 0.36, 1) both;
        }

        @keyframes dashPageEnter {
            from {
                opacity: 0;
                transform: translateY(8px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .dash-banner {
            position: relative;
            min-height: 230px;
            border-radius: 18px;
            border: 1px solid rgba(113, 13, 61, 0.1);
            box-shadow: 0 10px 28px -12px rgba(113, 13, 61, 0.22);
            background-position: right 80% !important;
            background-size: cover !important;
            overflow: hidden;
        }

        .dash-banner::before,
        .dash-banner::after {
            content: none !important;
        }

        .dash-banner-content {
            position: relative;
            z-index: 2;
            max-width: 55%;
        }

        @media (max-width: 768px) {
            .dash-banner {
                min-height: 210px;
                background-position: center 80% !important;
            }
            .dash-banner-content {
                max-width: 100%;
            }
        }

        /* 4 kartu statistik: latar belakang putih + aksen warna di sisi kiri */
        .dash-stat {
            background: #ffffff !important;
            color: #2c1622 !important;
            border-radius: 16px;
            border: 1px solid #f0dbe4;
            border-left-width: 5px;
            border-left-style: solid;
            box-shadow: 0 6px 18px -8px rgba(113, 13, 61, 0.14);
            opacity: 0;
            transform: translateY(10px);
            transition: opacity 0.55s cubic-bezier(0.22, 1, 0.36, 1), transform 0.55s cubic-bezier(0.22, 1, 0.36, 1), box-shadow 0.22s ease;
        }

        .dash-stat.stat-one { border-left-color: #f48fb1 !important; }
        .dash-stat.stat-two { border-left-color: #ec407a !important; }
        .dash-stat.stat-three { border-left-color: #c2185b !important; }
        .dash-stat.stat-four { border-left-color: #710d3d !important; }

        .dash-stat p,
        .dash-stat small {
            color: #6e4f60 !important;
        }

        .dash-stat.stat-one h2 { color: #9d174d !important; }
        .dash-stat.stat-two h2 { color: #be185d !important; }
        .dash-stat.stat-three h2 { color: #9d174d !important; }
        .dash-stat.stat-four h2 { color: #710d3d !important; }

        .dash-stat-icon {
            background: #fdf2f7 !important;
            color: #710d3d !important;
            opacity: 0;
            transform: scale(0.9);
            transition: opacity 0.5s cubic-bezier(0.22, 1, 0.36, 1), transform 0.25s cubic-bezier(0.22, 1, 0.36, 1);
        }

        .dash-stats.is-visible .dash-stat {
            opacity: 1;
            transform: translateY(0);
        }

        .dash-stats.is-visible .dash-stat:nth-child(1) { transition-delay: 0.05s; }
        .dash-stats.is-visible .dash-stat:nth-child(2) { transition-delay: 0.12s; }
        .dash-stats.is-visible .dash-stat:nth-child(3) { transition-delay: 0.19s; }
        .dash-stats.is-visible .dash-stat:nth-child(4) { transition-delay: 0.26s; }

        .dash-stats.is-visible .dash-stat:hover {
            transform: translateY(-3px);
            box-shadow: 0 12px 24px -10px rgba(113, 13, 61, 0.22);
        }

        .dash-stat h2 {
            opacity: 0;
            transform: translateY(5px);
            transition: opacity 0.5s cubic-bezier(0.22, 1, 0.36, 1), transform 0.5s cubic-bezier(0.22, 1, 0.36, 1);
        }

        .dash-stats.is-visible .dash-stat h2 {
            opacity: 1;
            transform: translateY(0);
        }

        .dash-stats.is-visible .dash-stat:nth-child(1) h2 { transition-delay: 0.12s; }
        .dash-stats.is-visible .dash-stat:nth-child(2) h2 { transition-delay: 0.19s; }
        .dash-stats.is-visible .dash-stat:nth-child(3) h2 { transition-delay: 0.26s; }
        .dash-stats.is-visible .dash-stat:nth-child(4) h2 { transition-delay: 0.33s; }

        .dash-stats.is-visible .dash-stat-icon {
            opacity: 1;
            transform: scale(1);
        }

        .dash-stat:hover .dash-stat-icon {
            transform: scale(1.06);
        }

        .dash-card {
            background-color: rgba(255, 255, 255, 0.96);
            border-radius: 16px;
            border: 1px solid #f0dbe4;
            box-shadow: 0 6px 20px -10px rgba(113, 13, 61, 0.12);
            transition: box-shadow 0.2s ease, border-color 0.2s ease;
        }

        .dash-card:hover {
            border-color: #e4bfd0;
            box-shadow: 0 10px 26px -10px rgba(113, 13, 61, 0.17);
        }

        /* Diagram ring tetap statis; animasi hanya pada teks & bar saat terlihat */
        .dash-chart-ring {
            box-shadow: inset 0 0 0 1px rgba(0, 0, 0, 0.04), 0 8px 20px -8px rgba(34, 160, 107, 0.22);
        }

        .dash-chart-center {
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            opacity: 0;
            transform: translateY(6px);
            transition: opacity 0.55s cubic-bezier(0.22, 1, 0.36, 1), transform 0.55s cubic-bezier(0.22, 1, 0.36, 1);
        }

        .dash-card.is-visible .dash-chart-center {
            opacity: 1;
            transform: translateY(0);
        }

        .dash-legend > div {
            opacity: 0;
            transform: translateY(6px);
            transition: opacity 0.5s cubic-bezier(0.22, 1, 0.36, 1), transform 0.5s cubic-bezier(0.22, 1, 0.36, 1);
        }

        .dash-card.is-visible .dash-legend > div {
            opacity: 1;
            transform: translateY(0);
        }
        .dash-card.is-visible .dash-legend > div:nth-child(1) { transition-delay: 0.08s; }
        .dash-card.is-visible .dash-legend > div:nth-child(2) { transition-delay: 0.14s; }
        .dash-card.is-visible .dash-legend > div:nth-child(3) { transition-delay: 0.20s; }
        .dash-card.is-visible .dash-legend > div:nth-child(4) { transition-delay: 0.26s; }

        .dash-category {
            opacity: 0;
            transform: translateY(6px);
            transition: opacity 0.5s cubic-bezier(0.22, 1, 0.36, 1), transform 0.5s cubic-bezier(0.22, 1, 0.36, 1);
        }

        .dash-card.is-visible .dash-category {
            opacity: 1;
            transform: translateY(0);
        }
        .dash-card.is-visible .dash-category:nth-of-type(1) { transition-delay: 0.08s; }
        .dash-card.is-visible .dash-category:nth-of-type(2) { transition-delay: 0.16s; }
        .dash-card.is-visible .dash-category:nth-of-type(3) { transition-delay: 0.24s; }

        .dash-category-label span,
        .dash-category-label strong {
            transition: opacity 0.45s ease;
        }

        .dash-progress {
            border-radius: 999px;
            background: #f6e7ee;
            overflow: hidden;
        }

        .dash-progress > span {
            display: block;
            height: 100%;
            border-radius: 999px;
            background: linear-gradient(90deg, #9e1b52 0%, #d6336c 100%);
            transform-origin: left center;
            transform: scaleX(0);
            transition: transform 0.85s cubic-bezier(0.22, 1, 0.36, 1);
        }

        .dash-card.is-visible .dash-progress > span {
            transform: scaleX(1);
        }
        .dash-card.is-visible .dash-category:nth-of-type(1) .dash-progress > span { transition-delay: 0.12s; }
        .dash-card.is-visible .dash-category:nth-of-type(2) .dash-progress > span { transition-delay: 0.20s; }
        .dash-card.is-visible .dash-category:nth-of-type(3) .dash-progress > span { transition-delay: 0.28s; }

        @media (prefers-reduced-motion: reduce) {
            .dash-main,
            .dash-stat,
            .dash-stat h2,
            .dash-stat-icon,
            .dash-chart-center,
            .dash-legend > div,
            .dash-category,
            .dash-progress > span {
                animation: none !important;
                opacity: 1 !important;
                transform: none !important;
                transition: none !important;
            }
        }

        .dash-grid:has(> .dash-late-card) { grid-template-columns: repeat(2,minmax(0,1fr)); }
        .dash-late-card { grid-column: 1 / -1; }
        .dash-late-scroll {
            max-height: 300px;
            overflow: auto;
            border: 1px solid #E4A7BD;
            border-radius: 12px;
            box-shadow: inset 0 1px 3px rgba(113, 13, 61, 0.05);
        }
        .dash-late-table { width: 100%; min-width: 680px; border-collapse: separate; border-spacing: 0; font-size: 12px; text-align: left; }
        .dash-late-table th, .dash-late-table td { padding: 11px 12px; border-right: 1px solid #E4A7BD; border-bottom: 1px solid #E4A7BD; vertical-align: middle; }
        .dash-late-table th { position: sticky; top: 0; background: #FADCE7; color: #710D3D; white-space: nowrap; font-weight: 600; z-index: 1; }
        .dash-late-table td { background: #fff; }
        .dash-late-table tr:nth-child(even) td { background: #FFF8FA; }
        .dash-late-table tbody tr:hover td { background: #fdebf2; }
        .dash-late-table th:last-child, .dash-late-table td:last-child { border-right: 0; }
        .dash-late-table tbody tr:last-child td { border-bottom: 0; }
        .dash-late-table th:nth-child(5), .dash-late-table td:nth-child(5) { text-align: center; }
        .dash-late-table td:nth-child(2), .dash-late-table td:nth-child(6), .dash-late-days { white-space: nowrap; }
        .dash-late-days { color: #B42338; font-weight: bold; }
        .dash-late-count { color: #8b5d74; font-size: 11px; margin: 12px 0 0; }
        .dash-late-card .dash-warning-empty { min-height: 90px; }

        .dash-calendar-nav button {
            border-radius: 8px;
            border: 1px solid #eccfd9;
            background: #fff9fb;
            color: #710D3D;
            transition: background-color 0.15s ease, transform 0.15s ease;
        }

        .dash-calendar-nav button:hover {
            background: #fadce7;
        }

        .dash-calendar-nav button:active {
            transform: scale(0.96);
        }

        .dash-clock {
            letter-spacing: 0.04em;
            font-variant-numeric: tabular-nums;
        }

        .dash-footer {
            color: #8b6678;
        }

        @media(max-width: 600px) { .dash-grid:has(> .dash-late-card) { grid-template-columns: 1fr; } }
    </style>
</head>

<body>

<!-- SIDEBAR DAN POPUP LOGOUT GLOBAL -->

<?php require_once __DIR__ . "/sidebar.php"; ?>

<main class="dash-main">

    <!-- TOPBAR GLOBAL -->

    <?php require_once __DIR__ . "/topbar.php"; ?>

    <?php if ($dashDiizinkan): ?>
<!-- BANNER SIGATRA -->

    <section class="dash-banner">

        <div class="dash-banner-content">

            <p class="dash-welcome">

                Selamat datang,
                <?= dashAman($nama) ?>!

            </p>

            <h1>SIGATRA</h1>

            <h2>

                Sistem Informasi Inventaris<br>
                Jurusan Administrasi Niaga

            </h2>

            <p class="dash-description">

                Kelola dan pantau inventaris jurusan
                secara efektif, terintegrasi, dan
                sistematis.

            </p>

        </div>

    </section>

    <!-- EMPAT KARTU STATISTIK -->

    <section class="dash-stats" data-animate-card>

        <!-- TOTAL BARANG -->

        <article class="dash-stat stat-one">

            <div>

                <p>Total Barang</p>

                <h2><?= dashAngka($totalBarang) ?></h2>

                <small>Seluruh inventaris</small>

            </div>

            <div class="dash-stat-icon">

                <svg viewBox="0 0 24 24"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="1.6"
                     stroke-linejoin="round">

                    <path d="M3 7l9-4 9 4v14H3z"/>

                    <path d="M3 7l9 5 9-5M12 12v9"/>

                </svg>

            </div>

        </article>

        <!-- BARANG TERSEDIA -->

        <article class="dash-stat stat-two">

            <div>

                <p>Barang Tersedia</p>

                <h2><?= dashAngka($barangTersedia) ?></h2>

                <small>Siap digunakan</small>

            </div>

            <div class="dash-stat-icon">

                <svg viewBox="0 0 24 24"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="1.8"
                     stroke-linecap="round"
                     stroke-linejoin="round">

                    <circle cx="12" cy="12" r="9"/>

                    <path d="m7 12 3 3 7-7"/>

                </svg>

            </div>

        </article>

        <!-- BARANG DIPINJAM -->

        <article class="dash-stat stat-three">

            <div>

                <p>Barang Dipinjam</p>

                <h2><?= dashAngka($barangDipinjam) ?></h2>

                <small>Sedang digunakan</small>

            </div>

            <div class="dash-stat-icon">

                <svg viewBox="0 0 24 24"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="1.8"
                     stroke-linecap="round"
                     stroke-linejoin="round">

                    <path d="M3 7h18l-4-4"/>

                    <path d="M21 17H3l4 4"/>

                </svg>

            </div>

        </article>

        <!-- BARANG BERMASALAH -->

        <article class="dash-stat stat-four">

            <div>

                <p>Barang Bermasalah</p>

                <h2><?= dashAngka($barangBermasalah) ?></h2>

                <small>Rusak / Perbaikan / Hilang</small>

            </div>

            <div class="dash-stat-icon">

                <svg viewBox="0 0 24 24"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="1.8"
                     stroke-linecap="round"
                     stroke-linejoin="round">

                    <path d="M12 3 2 21h20z"/>

                    <path d="M12 9v5M12 17v1"/>

                </svg>

            </div>

        </article>

    </section>

    <!-- GRAFIK DAN INFORMASI INVENTARIS -->

    <section class="dash-grid">

        <!-- KONDISI BARANG -->

        <article class="dash-card" data-animate-card>

            <h3>Kondisi Barang</h3>

            <p class="dash-card-subtitle">

                Ringkasan kondisi inventaris

            </p>

            <div class="dash-chart">

                <div class="dash-chart-ring" style="background:<?= dashAman($dashRing) ?>">

                    <div class="dash-chart-center">

                        <strong>
                            <?= dashAngka($totalBarang) ?>
                        </strong>

                        <small>Total Barang</small>

                    </div>

                </div>

            </div>

            <div class="dash-legend">

                <div>

                    <span class="dot baik" style="background:<?= dashAman($dashColors['Baik']) ?>"></span>

                    Baik

                    <strong><?= dashAngka($kondisiBarang['Baik']) ?></strong>

                </div>

                <div>

                    <span class="dot rusak" style="background:<?= dashAman($dashColors['Rusak']) ?>"></span>

                    Rusak

                    <strong><?= dashAngka($kondisiBarang['Rusak']) ?></strong>

                </div>

                <div>

                    <span class="dot perbaikan" style="background:<?= dashAman($dashColors['Perbaikan']) ?>"></span>

                    Perbaikan

                    <strong><?= dashAngka($kondisiBarang['Perbaikan']) ?></strong>

                </div>

                <div>

                    <span class="dot hilang" style="background:<?= dashAman($dashColors['Hilang']) ?>"></span>

                    Hilang

                    <strong><?= dashAngka($kondisiBarang['Hilang']) ?></strong>

                </div>

            </div>

        </article>

        <!-- KATEGORI BARANG -->

        <article class="dash-card" data-animate-card>

            <h3>Kategori Barang Terbanyak</h3>

            <p class="dash-card-subtitle">

                Berdasarkan jumlah inventaris

            </p>

            <?php

            foreach (
                $kategoriBarang as $kategori => $jumlah
            ):

            ?>

                <div class="dash-category">

                    <div class="dash-category-label">

                        <span>

                            <?= dashAman($kategori) ?>

                        </span>

                        <strong>

                            <?= dashAngka($jumlah) ?>

                        </strong>

                    </div>

                    <div class="dash-progress">

                        <span style="width:<?= (!$dashError && $totalBarang > 0) ? 100*$jumlah/$totalBarang : 0 ?>%"></span>

                    </div>

                </div>

            <?php endforeach; ?>

            <?php if ($dashError || $totalBarang === 0): ?>
            <div class="dash-empty">

                <?= $dashError ? "Data tidak dapat dimuat." : "Data kategori barang belum tersedia." ?>

            </div>
            <?php endif; ?>

        </article>

        <!-- PERINGATAN KETERLAMBATAN -->

        <article class="dash-card dash-late-card">

            <h3>Peringatan Keterlambatan</h3>

            <p class="dash-card-subtitle">

                Daftar peminjaman melewati jatuh tempo

            </p>

            <?php if (!$dashError && $terlambat): ?>
                <div class="dash-late-scroll" tabindex="0" role="region" aria-label="Tabel peminjaman terlambat">
                    <table class="dash-late-table">
                        <thead><tr><th>No.</th><th>ID Peminjaman</th><th>Nama Peminjam</th><th>Barang</th><th>Sisa (unit)</th><th>Jatuh Tempo</th><th>Keterlambatan</th></tr></thead>
                        <tbody>
                        <?php foreach ($terlambat as $i => $t): ?>
                            <tr>
                                <td><?= $i + 1 ?></td>
                                <td><?= dashAman($t['id_transaksi_peminjaman']) ?></td>
                                <td><?= dashAman($t['nama_peminjam']) ?></td>
                                <td><?= dashAman($t['nama_barang_snapshot']) ?></td>
                                <td><?= (int)$t['sisa'] ?></td>
                                <td><?= dashAman(date('d/m/Y', strtotime($t['tanggal_rencana_kembali']))) ?></td>
                                <td class="dash-late-days"><?= (int)$t['hari_terlambat'] ?> hari</td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="dash-late-count">Menampilkan <?= count($terlambat) ?> peminjaman terlambat.</p>
            <?php elseif (!$dashError && !bolehAkses('transaksi_peminjaman','lihat')): ?>
                <div class="dash-empty">Anda tidak memiliki akses melihat data peminjaman.</div>
            <?php else: ?>
            <div class="dash-warning-empty">

                <svg viewBox="0 0 24 24"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="1.5"
                     stroke-linecap="round">

                    <circle cx="12" cy="12" r="9"/>

                    <path d="M12 6v6l4 2"/>

                </svg>

                <strong>

                    <?= $dashError ? "Data tidak dapat dimuat" : "Tidak ada peminjaman terlambat" ?>

                </strong>

                <p>

                    <?= $dashError ? "Periksa koneksi dan tabel database." : "Tidak ada pinjaman aktif yang melewati jatuh tempo." ?>

                </p>

            </div>
            <?php endif; ?>

        </article>

    </section>

    <!-- KALENDER DAN JAM DIGITAL -->

    <section class="dash-bottom-grid">

        <!-- KALENDER -->

        <article class="dash-card">

            <div class="dash-calendar-header">

                <h3>Kalender</h3>

                <div class="dash-calendar-nav">

                    <button
                        type="button"
                        onclick="ubahBulan(-1)"
                        aria-label="Bulan sebelumnya">

                        &#10094;

                    </button>

                    <strong id="calendarTitle"></strong>

                    <button
                        type="button"
                        onclick="ubahBulan(1)"
                        aria-label="Bulan berikutnya">

                        &#10095;

                    </button>

                </div>

            </div>

            <div class="dash-calendar"
                 id="calendarGrid">
            </div>

        </article>

        <!-- JAM DIGITAL -->

        <article class="dash-card dash-clock-card">

            <h3>Waktu Sekarang</h3>

            <div class="dash-clock-icon">

                <svg viewBox="0 0 24 24"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="1.5"
                     stroke-linecap="round">

                    <circle cx="12" cy="12" r="10"/>

                    <path d="M12 5v7l5 3"/>

                </svg>

            </div>

            <div class="dash-clock"
                 id="digitalClock">

                00:00:00

            </div>

            <p id="digitalDate"></p>

            <small>

                Waktu Indonesia Barat (WIB)

            </small>

        </article>

    </section>

    <!-- FOOTER -->

    <footer class="dash-footer">

        SIGATRA &copy; <?= date("Y") ?>

        &mdash; Jurusan Administrasi Niaga

    </footer>

<?php else: ?><p style="padding:20px">Akses Dashboard tidak diberikan. Silakan pilih menu yang diizinkan atau keluar.</p><?php endif; ?>
</main>

<?php if ($dashDiizinkan): ?>
<script>

/* =================================================
   ANIMASI TEKS, STATISTIK & BAR SAAT TERLIHAT
================================================= */

(function() {
    const cards = document.querySelectorAll("[data-animate-card]");
    if (!cards.length) return;

    if (!("IntersectionObserver" in window)) {
        cards.forEach(c => c.classList.add("is-visible"));
        return;
    }

    const observer = new IntersectionObserver(function(entries) {
        entries.forEach(function(entry) {
            if (entry.isIntersecting) {
                entry.target.classList.add("is-visible");
            } else {
                entry.target.classList.remove("is-visible");
            }
        });
    }, {
        threshold: 0.15
    });

    cards.forEach(c => observer.observe(c));
})();

/* =================================================
   JAM DIGITAL WIB
================================================= */

const formatTanggal = new Intl.DateTimeFormat(
    "id-ID",
    {
        timeZone: "Asia/Jakarta",
        weekday: "long",
        day: "numeric",
        month: "long",
        year: "numeric"
    }
);

const formatJam = new Intl.DateTimeFormat(
    "en-GB",
    {
        timeZone: "Asia/Jakarta",
        hour: "2-digit",
        minute: "2-digit",
        second: "2-digit",
        hourCycle: "h23"
    }
);

function updateJam() {

    const sekarang = new Date();

    document.getElementById(
        "digitalClock"
    ).textContent = formatJam.format(sekarang);

    document.getElementById(
        "digitalDate"
    ).textContent = formatTanggal.format(sekarang);
}

updateJam();

setInterval(updateJam, 1000);

/* =================================================
   TANGGAL WIB
================================================= */

function tanggalWIB() {

    const parts = new Intl.DateTimeFormat(
        "en-GB",
        {
            timeZone: "Asia/Jakarta",
            day: "numeric",
            month: "numeric",
            year: "numeric"
        }
    ).formatToParts(new Date());

    const hasil = {};

    parts.forEach(function(p) {

        hasil[p.type] = p.value;

    });

    return {

        day: Number(hasil.day),

        month: Number(hasil.month) - 1,

        year: Number(hasil.year)
    };
}

/* =================================================
   KALENDER INTERAKTIF
================================================= */

const hariIni = tanggalWIB();

let bulanAktif = hariIni.month;

let tahunAktif = hariIni.year;

const namaBulan = [

    "Januari",
    "Februari",
    "Maret",
    "April",
    "Mei",
    "Juni",
    "Juli",
    "Agustus",
    "September",
    "Oktober",
    "November",
    "Desember"
];

function renderKalender() {

    const grid = document.getElementById(
        "calendarGrid"
    );

    grid.innerHTML = "";

    document.getElementById(
        "calendarTitle"
    ).textContent =
        namaBulan[bulanAktif] +
        " " +
        tahunAktif;

    const namaHari = [

        "Sen",
        "Sel",
        "Rab",
        "Kam",
        "Jum",
        "Sab",
        "Min"
    ];

    namaHari.forEach(function(hari) {

        const item =
            document.createElement("div");

        item.className =
            "calendar-day-name";

        item.textContent = hari;

        grid.appendChild(item);
    });

    const awal = (

        new Date(
            tahunAktif,
            bulanAktif,
            1
        ).getDay() + 6

    ) % 7;

    const jumlahHari = new Date(

        tahunAktif,
        bulanAktif + 1,
        0

    ).getDate();

    for (let i = 0; i < awal; i++) {

        const kosong =
            document.createElement("div");

        grid.appendChild(kosong);
    }

    const tanggalSekarang = tanggalWIB();

    for (let t = 1; t <= jumlahHari; t++) {

        const item =
            document.createElement("div");

        item.className =
            "calendar-date";

        item.textContent = t;

        if (

            t === tanggalSekarang.day &&

            bulanAktif === tanggalSekarang.month &&

            tahunAktif === tanggalSekarang.year

        ) {

            item.classList.add("today");
        }

        grid.appendChild(item);
    }
}

/* =================================================
   NAVIGASI BULAN
================================================= */

function ubahBulan(arah) {

    bulanAktif += arah;

    if (bulanAktif > 11) {

        bulanAktif = 0;

        tahunAktif++;

    } else if (bulanAktif < 0) {

        bulanAktif = 11;

        tahunAktif--;
    }

    renderKalender();
}

renderKalender();

</script>
<?php endif; ?>

</body>
</html>