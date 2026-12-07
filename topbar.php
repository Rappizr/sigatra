<?php
/*
========================================================
 SIGATRA V2 - TOPBAR GLOBAL
 PROFIL DAN NOTIFIKASI PERSETUJUAN
========================================================
*/

require_once __DIR__ . "/hak_akses.php";

$tbAkun = wajibLogin();

$tbIdUser = (int)$tbAkun["id"];

$tbIdRole = (int)$tbAkun["id_role"];

$tbHalaman = basename(
    $_SERVER["SCRIPT_NAME"],
    ".php"
);

$tbDashboard = $tbHalaman === "dashboard";

$tbMenu = menuUser();

$tbNama = $tbAkun["nama_lengkap"];

$tbRole = adminUtama()
    ? "Admin Utama"
    : $tbAkun["nama_role"];

function tbAman($nilai)
{
    return htmlspecialchars(
        (string)$nilai,
        ENT_QUOTES,
        "UTF-8"
    );
}

/* ==================================================
   FOTO PROFIL
================================================== */

$tbFoto = "";

if (
    !empty($tbAkun["foto"]) &&
    preg_match(
        '/^pengajuan:[0-9]+$/',
        $tbAkun["foto"]
    ) &&
    is_file(__DIR__ . "/foto_profil.php")
) {
    $tbFoto = "foto_profil.php?v=" . rawurlencode($tbAkun["foto"]);
}

/* ==================================================
   NOTIFIKASI DASHBOARD
================================================== */

$tbNotifikasi = [];
$tbJumlahMenunggu = 0;
$tbErrorNotifikasi = false;

// Setiap sumber diproses terpisah agar kegagalan satu tabel
// tidak menyembunyikan notifikasi dari tabel lainnya.
function tbAmbil($sql, $params, $judul, $link, $pesan, $aktif = true) {
    global $db, $tbNotifikasi, $tbJumlahMenunggu, $tbErrorNotifikasi;
    try {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if ($aktif) $tbJumlahMenunggu += count($rows);
        foreach (array_slice($rows, 0, 10) as $r) {
            $jenis = $aktif ? 'menunggu' :
                (in_array($r['status'], ['Disetujui','Aktif','Selesai','Dipinjam','Dikembalikan'], true) ? 'disetujui' : 'ditolak');
            $tbNotifikasi[] = [
                'jenis' => $jenis,
                'judul' => $judul . ($aktif ? '' : ' - ' . $r['status']),
                'pesan' => $pesan($r),
                'tanggal' => $r['tanggal'],
                'link' => $link
            ];
        }
    } catch (Throwable $e) {
        error_log('SIGATRA Notifikasi: ' . $e->getMessage());
        $tbErrorNotifikasi = true;
    }
}

if ($tbDashboard) {
    if (bolehAkses('persetujuan_profil','approve') && is_file(__DIR__.'/persetujuan_profil.php')) {
        tbAmbil("SELECT p.tanggal_pengajuan AS tanggal, u.nama_lengkap
            FROM pengajuan_profil p JOIN users u ON u.id=p.id_user
            WHERE p.status='Menunggu' AND u.status='Aktif' AND u.id<>?
            ORDER BY p.id DESC", [$tbIdUser], 'Pengajuan Perubahan Profil',
            'persetujuan_profil.php', fn($r)=>$r['nama_lengkap'].' mengajukan perubahan profil.');
    }
    tbAmbil("SELECT status, tanggal_keputusan AS tanggal FROM pengajuan_profil
        WHERE id_user=? AND status IN ('Disetujui','Ditolak') ORDER BY tanggal_keputusan DESC,id DESC",
        [$tbIdUser], 'Pengajuan Profil', 'profile.php#riwayat-profil',
        fn($r)=>'Pengajuan perubahan profil Anda: '.$r['status'].'.', false);

    if (bolehAkses('penanggung_jawab','lihat') && is_file(__DIR__.'/penanggung_jawab.php')) {
        if (bolehAkses('penanggung_jawab','approve')) {
            tbAmbil("SELECT q.jenis,q.tanggal_pengajuan AS tanggal,u.nama_lengkap FROM pengajuan_pj q
                JOIN users u ON u.id=q.diajukan_oleh WHERE q.status='Menunggu' AND q.diajukan_oleh<>? ORDER BY q.id DESC",
                [$tbIdUser], 'Pengajuan Data Penanggung Jawab','penanggung_jawab.php',
                fn($r)=>$r['nama_lengkap'].' mengajukan '.$r['jenis'].' data PJ.');
            tbAmbil("SELECT a.tanggal_pengajuan AS tanggal,r.nama_ruangan,p.nama_pj FROM penugasan_ruangan a
                JOIN ruangan r ON r.id=a.id_ruangan JOIN penanggung_jawab p ON p.id=a.id_pj
                WHERE a.status='Menunggu' AND a.diajukan_oleh<>? ORDER BY a.id DESC",
                [$tbIdUser], 'Penugasan Ruangan','penanggung_jawab.php',
                fn($r)=>$r['nama_pj'].' diajukan untuk '.$r['nama_ruangan'].'.');
        }
        if (true) {
            tbAmbil("SELECT jenis,status,tanggal_keputusan AS tanggal FROM pengajuan_pj
                WHERE diajukan_oleh=? AND status IN ('Disetujui','Ditolak') ORDER BY id DESC",
                [$tbIdUser], 'Hasil Pengajuan PJ','penanggung_jawab.php',fn($r)=>$r['jenis'].' data PJ: '.$r['status'].'.',false);
            tbAmbil("SELECT a.status,a.tanggal_persetujuan AS tanggal,r.nama_ruangan FROM penugasan_ruangan a
                JOIN ruangan r ON r.id=a.id_ruangan WHERE a.diajukan_oleh=? AND a.status IN ('Aktif','Ditolak') ORDER BY a.id DESC",
                [$tbIdUser], 'Hasil Penugasan Ruangan','penanggung_jawab.php',fn($r)=>$r['nama_ruangan'].': '.$r['status'].'.',false);
        }
    }
    if (bolehAkses('penghapusan_barang','lihat') && is_file(__DIR__.'/penghapusan_barang.php')) {
        if (!sigScopePJ('penghapusan_barang') && bolehAkses('penghapusan_barang','approve')) {
            tbAmbil("SELECT nama_barang_snapshot,jumlah,created_at AS tanggal FROM penghapusan_barang WHERE status='Menunggu' ORDER BY id DESC",[], 'Pengajuan Penghapusan Barang','penghapusan_barang.php',fn($r)=>$r['nama_barang_snapshot'].' ('.$r['jumlah'].' unit) menunggu persetujuan.');
        }
        if (!sigScopePJ('penghapusan_barang') && bolehAkses('penghapusan_barang','edit')) {
            tbAmbil("SELECT nama_barang_snapshot,tanggal_persetujuan AS tanggal FROM penghapusan_barang WHERE status='Disetujui' ORDER BY id DESC",[], 'Penghapusan Siap Diproses','penghapusan_barang.php',fn($r)=>$r['nama_barang_snapshot'].' menunggu bukti penyelesaian.');
        }
        tbAmbil("SELECT nama_barang_snapshot,status,COALESCE(tanggal_selesai,tanggal_persetujuan) AS tanggal FROM penghapusan_barang WHERE diajukan_oleh=? AND status IN ('Disetujui','Ditolak','Selesai') ORDER BY id DESC",[$tbIdUser], 'Hasil Pengajuan Penghapusan','penghapusan_barang.php',fn($r)=>$r['nama_barang_snapshot'].': '.$r['status'].'.',false);
    }
    if (bolehAkses('transaksi_peminjaman','lihat') && is_file(__DIR__.'/transaksi_peminjaman.php')) {
        $scope = ''; $params = [date('Y-m-d')];
        if (sigScopePJ('transaksi_peminjaman')) {
            $scope = " AND EXISTS (SELECT 1 FROM penugasan_ruangan a JOIN penanggung_jawab p ON p.id=a.id_pj
                JOIN ruangan r ON r.id=a.id_ruangan WHERE a.id_ruangan=m.id_ruangan AND a.status='Aktif'
                AND p.id_user=? AND p.status='Aktif' AND p.deleted_at IS NULL AND r.status='Aktif' AND r.deleted_at IS NULL)";
            $params[]=$tbIdUser;
        }
        $scopeParams = sigScopePJ('transaksi_peminjaman') ? [$tbIdUser] : [];
        if (bolehAkses('transaksi_peminjaman','approve') && !sigScopePJ('transaksi_peminjaman')) {
            tbAmbil("SELECT m.nama_peminjam,m.nama_barang_snapshot,m.jumlah_pinjam,m.created_at AS tanggal FROM transaksi_peminjaman m WHERE m.status='Menunggu' $scope ORDER BY m.id DESC",$scopeParams,'Pengajuan Peminjaman','transaksi_peminjaman.php#persetujuan-peminjaman',fn($r)=>$r['nama_peminjam'].' mengajukan '.$r['nama_barang_snapshot'].' ('.$r['jumlah_pinjam'].' unit).');
        }
        tbAmbil("SELECT m.nama_barang_snapshot,m.status,m.tanggal_diproses AS tanggal FROM transaksi_peminjaman m WHERE m.dicatat_oleh=? AND m.status IN ('Dipinjam','Ditolak','Dikembalikan') AND m.tanggal_diproses IS NOT NULL $scope ORDER BY m.id DESC",array_merge([$tbIdUser],$scopeParams),'Hasil Pengajuan Peminjaman','transaksi_peminjaman.php',fn($r)=>$r['nama_barang_snapshot'].': '.$r['status'].'.',false);
        tbAmbil("SELECT m.nama_peminjam,m.nama_barang_snapshot,m.tanggal_rencana_kembali AS tanggal,
            m.jumlah_pinjam-m.jumlah_dikembalikan AS sisa FROM transaksi_peminjaman m
            WHERE m.status='Dipinjam' AND m.tanggal_rencana_kembali < ? AND m.jumlah_pinjam>m.jumlah_dikembalikan $scope
            ORDER BY m.tanggal_rencana_kembali ASC",$params,'Keterlambatan Peminjaman','transaksi_peminjaman.php',
            fn($r)=>$r['nama_peminjam'].' belum mengembalikan '.$r['nama_barang_snapshot'].' ('.$r['sisa'].' unit).');
    }
    if (bolehAkses('pemindahan_barang','lihat') && is_file(__DIR__.'/pemindahan_barang.php')) {
        $pmNotifScope = ''; $pmNotifParams = [];
        if (sigScopePJ('pemindahan_barang')) {
            $pmNotifScope = " AND EXISTS (SELECT 1 FROM penugasan_ruangan a JOIN penanggung_jawab p ON p.id=a.id_pj JOIN ruangan r ON r.id=a.id_ruangan WHERE a.id_ruangan IN (m.id_ruangan_asal,m.id_ruangan_tujuan) AND a.status='Aktif' AND p.id_user=? AND p.status='Aktif' AND p.deleted_at IS NULL AND r.status='Aktif' AND r.deleted_at IS NULL)";
            $pmNotifParams = [$tbIdUser];
        }
        if (bolehAkses('pemindahan_barang','edit') && !sigScopePJ('pemindahan_barang')) {
            tbAmbil("SELECT m.id_pemindahan,m.nama_barang_snapshot,m.jumlah,m.status,m.updated_at AS tanggal FROM pemindahan_barang m WHERE m.status IN ('Pending','Diproses') ORDER BY m.id DESC", [], 'Proses Pemindahan Barang','pemindahan_barang.php#proses-pemindahan',fn($r)=>$r['id_pemindahan'].' — '.$r['nama_barang_snapshot'].' ('.$r['jumlah'].' unit): '.$r['status'].'.');
        }
        tbAmbil("SELECT m.id_pemindahan,m.nama_barang_snapshot,m.status,m.tanggal_selesai AS tanggal FROM pemindahan_barang m WHERE m.dicatat_oleh=? AND m.status='Selesai' $pmNotifScope ORDER BY m.id DESC",array_merge([$tbIdUser],$pmNotifParams),'Hasil Pemindahan Barang','pemindahan_barang.php',fn($r)=>$r['id_pemindahan'].' — '.$r['nama_barang_snapshot'].' telah dipindahkan.',false);
    }
    usort($tbNotifikasi, function($a,$b){
        $prioritas = (int)($b['jenis']==='menunggu') - (int)($a['jenis']==='menunggu');
        return $prioritas ?: strcmp((string)$b['tanggal'],(string)$a['tanggal']);
    });
}

?>

<style>

/* ==================================================
   TOPBAR GLOBAL
================================================== */

.sig-topbar,
.sig-topbar * {
    box-sizing: border-box;
}

.sig-topbar [hidden] {
    display: none !important;
}

.sig-topbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    width: 100%;
    margin-bottom: 25px;
    font-family: Arial, Helvetica, sans-serif;
}

/* SEARCH */

.sig-top-search {
    position: relative;
    display: flex;
    align-items: center;
    gap: 10px;
    width: 410px;
    max-width: 100%;
}

.sig-top-search > svg {
    position: absolute;
    top: 50%;
    left: 13px;
    transform: translateY(-50%);
    width: 18px;
    height: 18px;
    color: #B77A96;
    pointer-events: none;
}

.sig-top-search input {
    flex: 1;
    width: 100%;
    min-width: 0;
    height: 43px;
    padding: 10px 15px 10px 38px;
    border: 1px solid #E4A7BD;
    border-radius: 25px;
    background: #FFFFFF;
    color: #4C1035;
    font-family: inherit;
    font-size: 12px;
    outline: none;
}

.sig-top-search input:focus {
    border-color: #710D3D;
}

.sig-top-search-button {
    height: 43px;
    padding: 0 23px;
    border: none;
    border-radius: 25px;
    background: linear-gradient(
        120deg,
        #D7296C,
        #710D3D
    );
    color: #FFFFFF;
    font-family: inherit;
    font-size: 12px;
    font-weight: bold;
    cursor: pointer;
}

.sig-top-search-result {
    position: absolute;
    top: 51px;
    left: 0;
    right: 0;
    padding: 7px;
    background: white;
    border: 1px solid #E4A7BD;
    border-radius: 13px;
    box-shadow: 0 5px 18px rgba(76,16,53,.12);
    z-index: 1200;
}

.sig-top-search-result a {
    display: block;
    padding: 12px;
    border-radius: 8px;
    color: #710D3D;
    font-size: 13px;
    text-decoration: none;
}

.sig-top-search-result a:hover {
    background: #FFF0F3;
}

.sig-top-search-result p {
    padding: 10px;
    color: #97657D;
    font-size: 12px;
}

/* BAGIAN KANAN */

.sig-top-right {
    display: flex;
    align-items: center;
    gap: 16px;
    margin-left: auto;
}

/* NOTIFIKASI */

.sig-top-notification {
    position: relative;
}

.sig-top-bell {
    position: relative;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 43px;
    height: 43px;
    padding: 0;
    background: white;
    border: 1px solid #E4A7BD;
    border-radius: 50%;
    color: #710D3D;
    cursor: pointer;
    box-shadow: 0 3px 10px rgba(76,16,53,.07);
}

.sig-top-bell svg {
    width: 22px;
    height: 22px;
}

.sig-top-bell:hover {
    background: #FFF0F3;
}

.sig-top-notif-count {
    position: absolute;
    top: -5px;
    right: -5px;
    min-width: 19px;
    height: 19px;
    padding: 2px 5px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #C60045;
    color: white;
    border: 2px solid white;
    border-radius: 20px;
    font-size: 10px;
    font-weight: bold;
}

.sig-top-notification-panel {
    position: absolute;
    top: 55px;
    right: 0;
    width: 355px;
    max-width: calc(100vw - 40px);
    background: white;
    border: 1px solid #E4A7BD;
    border-radius: 15px;
    box-shadow: 0 8px 25px rgba(76,16,53,.15);
    z-index: 1200;
    overflow: hidden;
}

.sig-top-notification-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 17px;
    border-bottom: 1px solid #F4DEE7;
}

.sig-top-notification-head h3 {
    margin: 0;
    font-size: 16px;
    color: #710D3D;
}

.sig-top-notification-head small {
    color: #97657D;
    font-size: 10px;
}

.sig-top-notification-list {
    max-height: 350px;
    overflow-y: auto;
}

.sig-top-notification-item {
    display: flex;
    align-items: flex-start;
    gap: 11px;
    padding: 15px;
    border-bottom: 1px solid #F4DEE7;
    text-decoration: none;
    color: #4C1035;
}

.sig-top-notification-item:hover {
    background: #FFF0F3;
}

.sig-top-notif-icon {
    width: 39px;
    height: 39px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 12px;
    background: #FFF1CD;
    color: #946500;
}

.sig-top-notif-icon.disetujui {
    background: #DDF5E9;
    color: #187451;
}

.sig-top-notif-icon.ditolak {
    background: #FFE0E9;
    color: #A02051;
}

.sig-top-notif-icon svg {
    width: 21px;
    height: 21px;
}

.sig-top-notif-text {
    flex: 1;
    min-width: 0;
}

.sig-top-notif-text strong {
    display: block;
    margin-bottom: 6px;
    color: #710D3D;
    font-size: 12px;
}

.sig-top-notif-text p {
    margin: 0 0 7px;
    font-size: 11px;
    line-height: 1.6;
    color: #4C1035;
    overflow-wrap: anywhere;
}

.sig-top-notif-text small {
    font-size: 10px;
    color: #97657D;
}

.sig-top-notification-empty {
    padding: 30px 15px;
    text-align: center;
    color: #97657D;
    font-size: 12px;
}

.sig-top-notification-footer {
    display: block;
    padding: 14px;
    color: #710D3D;
    text-align: center;
    text-decoration: none;
    font-size: 12px;
    font-weight: bold;
    background: #FFF8FA;
}

.sig-top-notification-footer:hover {
    background: #FFF0F3;
}

/* PROFIL */

.sig-top-account {
    position: relative;
}

.sig-top-account-button {
    display: flex;
    align-items: center;
    gap: 10px;
    min-height: 48px;
    padding: 6px 14px 6px 7px;
    border: 1px solid #E4A7BD;
    border-radius: 30px;
    background: white;
    color: #710D3D;
    font-family: inherit;
    text-align: left;
    cursor: pointer;
    box-shadow: 0 3px 10px rgba(76,16,53,.07);
}

.sig-top-account-button:hover {
    background: #FFF0F3;
}

.sig-top-avatar {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 37px;
    height: 37px;
    flex-shrink: 0;
    border-radius: 50%;
    background: #FFD7E5;
    color: #710D3D;
    overflow: hidden;
}

.sig-top-avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.sig-top-avatar svg {
    width: 22px;
    height: 22px;
}

.sig-top-account-name {
    min-width: 0;
    max-width: 190px;
}

.sig-top-account-name strong {
    display: block;
    font-size: 12px;
    font-weight: 700;
    color: #710D3D;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.sig-top-account-name small {
    display: block;
    margin-top: 4px;
    color: #97657D;
    font-size: 10px;
}

.sig-top-chevron {
    width: 15px;
    height: 15px;
    margin-left: 5px;
    flex-shrink: 0;
    transition: transform .2s ease;
}

.sig-top-account-button[aria-expanded="true"]
.sig-top-chevron {
    transform: rotate(180deg);
}

/* DROPDOWN PROFIL */

.sig-top-profile-menu {
    position: absolute;
    top: 60px;
    right: 0;
    width: 255px;
    max-width: calc(100vw - 40px);
    padding: 9px;
    background: white;
    border: 1px solid #E4A7BD;
    border-radius: 15px;
    box-shadow: 0 8px 25px rgba(76,16,53,.15);
    z-index: 1200;
}

.sig-top-profile-info {
    padding: 12px;
    border-radius: 10px;
    background: #FFF0F3;
    margin-bottom: 7px;
}

.sig-top-profile-info strong {
    display: block;
    color: #710D3D;
    font-size: 13px;
    overflow-wrap: anywhere;
}

.sig-top-profile-info small {
    display: block;
    margin-top: 5px;
    font-size: 11px;
    color: #97657D;
}

.sig-top-profile-item {
    display: flex;
    align-items: center;
    gap: 12px;
    width: 100%;
    padding: 13px 11px;
    border: none;
    border-radius: 8px;
    background: transparent;
    color: #710D3D;
    font-family: inherit;
    font-size: 13px;
    text-align: left;
    text-decoration: none;
    cursor: pointer;
}

.sig-top-profile-item:hover {
    background: #FFF0F3;
}

.sig-top-profile-item svg {
    width: 19px;
    height: 19px;
    flex-shrink: 0;
}

.sig-top-divider {
    height: 1px;
    margin: 3px 7px;
    background: #F4DEE7;
}

/* RESPONSIVE */

@media (max-width: 800px) {

    .sig-topbar {
        flex-wrap: wrap;
        gap: 15px;
    }

    .sig-top-search {
        width: 100%;
    }
}

@media (max-width: 450px) {

    .sig-top-account-name {
        max-width: 145px;
    }

    .sig-top-right {
        gap: 8px;
    }

    .sig-top-notification-panel {
        right: auto;
        left: -10px;
        width: 280px;
    }
}

</style>

<header class="sig-topbar">

    <!-- SEARCH -->

    <div class="sig-top-search">

        <svg viewBox="0 0 24 24"
             fill="none"
             stroke="currentColor"
             stroke-width="2">

            <circle cx="10" cy="10" r="6"/>

            <path d="m15 15 6 6"/>

        </svg>

        <input
            type="search"
            id="sigTopSearchInput"
            placeholder="Cari menu SIGATRA..."
            autocomplete="off"
            aria-label="Cari menu SIGATRA">

        <button
            type="button"
            class="sig-top-search-button"
            onclick="sigTopCariMenu()">

            Cari

        </button>

        <div class="sig-top-search-result"
             id="sigTopSearchResult"
             hidden>

            <?php foreach ($tbMenu as $tbM): ?>

                <?php

                $tbFile =
                    $tbM["kode_menu"] . ".php";
                if ($tbM["kode_menu"] === "persetujuan_profil") continue;

                if (!is_file(
                    __DIR__ . "/" . $tbFile
                )) continue;

                ?>

                <a
                    href="<?= tbAman($tbFile) ?>"

                    data-menu="<?= tbAman(
                        $tbM["nama_menu"]
                    ) ?>">

                    <?= tbAman(
                        $tbM["nama_menu"]
                    ) ?>

                </a>

            <?php endforeach; ?>

            <a href="profile.php"
               data-menu="Profil Saya">

                Profil Saya

            </a>

            <?php if (
                bolehAkses('persetujuan_profil','lihat') &&
                is_file(
                    __DIR__ .
                    "/persetujuan_profil.php"
                )
            ): ?>

                <a
                    href="persetujuan_profil.php"

                    data-menu="Persetujuan Profil">

                    Persetujuan Profil

                </a>

            <?php endif; ?>

            <p id="sigTopSearchEmpty" hidden>

                Menu tidak ditemukan.

            </p>

        </div>

    </div>

    <div class="sig-top-right">

        <!-- NOTIFIKASI KHUSUS DASHBOARD -->

        <?php if ($tbDashboard): ?>

            <div class="sig-top-notification">

                <button
                    type="button"
                    class="sig-top-bell"
                    id="sigTopBellButton"
                    aria-label="Notifikasi"
                    aria-expanded="false"
                    onclick="sigTopToggleBell()">

                    <svg viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="1.8"
                         stroke-linecap="round"
                         stroke-linejoin="round">

                        <path d="
                            M18 8
                            a6 6 0 0 0-12 0
                            c0 7-3 7-3 9
                            h18
                            c0-2-3-2-3-9
                        "/>

                        <path d="M10 21h4"/>

                    </svg>

                    <?php if (
                        $tbJumlahMenunggu > 0
                    ): ?>

                        <span class="sig-top-notif-count">

                            <?= $tbJumlahMenunggu > 99

                                ? "99+"

                                : $tbJumlahMenunggu ?>

                        </span>

                    <?php endif; ?>

                </button>

                <div
                    class="sig-top-notification-panel"
                    id="sigTopBellPanel"
                    hidden>

                    <div class="sig-top-notification-head">

                        <h3>Notifikasi</h3>

                        <small>

                            <?= $tbJumlahMenunggu ?>

                            Perlu perhatian

                        </small>

                    </div>

                    <div class="sig-top-notification-list">

                        <?php if (
                            $tbErrorNotifikasi && !$tbNotifikasi
                        ): ?>

                            <div class="sig-top-notification-empty">

                                Notifikasi belum dapat dimuat.

                            </div>

                        <?php elseif (
                            !$tbNotifikasi
                        ): ?>

                            <div class="sig-top-notification-empty">

                                Belum ada notifikasi.

                            </div>

                        <?php else: ?>

                            <?php foreach (
                                $tbNotifikasi as $tbN
                            ): ?>

                                <a
                                    class="sig-top-notification-item"

                                    href="<?= tbAman(
                                        $tbN["link"]
                                    ) ?>">

                                    <span class="sig-top-notif-icon <?=
                                        tbAman(
                                            $tbN["jenis"]
                                        )
                                    ?>">

                                        <svg
                                            viewBox="0 0 24 24"
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="1.8"
                                            stroke-linecap="round"
                                            stroke-linejoin="round">

                                            <circle
                                                cx="12"
                                                cy="12"
                                                r="9"/>

                                            <?php if (
                                                $tbN["jenis"] ===
                                                "disetujui"
                                            ): ?>

                                                <path d="m7 12 3 3 7-7"/>

                                            <?php elseif (
                                                $tbN["jenis"] ===
                                                "ditolak"
                                            ): ?>

                                                <path d="m9 9 6 6M15 9l-6 6"/>

                                            <?php else: ?>

                                                <path d="M12 6v6l4 2"/>

                                            <?php endif; ?>

                                        </svg>

                                    </span>

                                    <span class="sig-top-notif-text">

                                        <strong>

                                            <?= tbAman(
                                                $tbN["judul"]
                                            ) ?>

                                        </strong>

                                        <p>

                                            <?= tbAman(
                                                $tbN["pesan"]
                                            ) ?>

                                        </p>

                                        <small>

                                            <?= $tbN["tanggal"]

                                                ? tbAman(date(
                                                    "d/m/Y H:i",
                                                    strtotime(
                                                        $tbN["tanggal"]
                                                    )
                                                ))

                                                : "-" ?>

                                        </small>

                                    </span>

                                </a>

                            <?php endforeach; ?>

                        <?php endif; ?>
                        <?php if ($tbErrorNotifikasi && $tbNotifikasi): ?>
                            <div class="sig-top-notification-empty">Sebagian notifikasi belum dapat dimuat.</div>
                        <?php endif; ?>

                    </div>

                    <?php if (
                        bolehAkses('persetujuan_profil','lihat')
                    ): ?>

                        <a
                            href="persetujuan_profil.php"

                            class="sig-top-notification-footer">

                            Buka Persetujuan Profil

                        </a>

                    <?php else: ?>

                        <a
                            href="profile.php"

                            class="sig-top-notification-footer">

                            Lihat Riwayat Profil

                        </a>

                    <?php endif; ?>

                </div>

            </div>

        <?php endif; ?>

        <!-- AKUN PENGGUNA -->

        <div class="sig-top-account">

            <button
                type="button"
                class="sig-top-account-button"
                id="sigTopAccountButton"
                aria-expanded="false"
                aria-controls="sigTopProfileMenu"
                onclick="sigTopToggleProfile()">

                <span class="sig-top-avatar">

                    <?php if ($tbFoto !== ""): ?>

                        <img
                            src="<?= tbAman($tbFoto) ?>"
                            alt="Foto Profil" onerror="this.hidden=true;this.nextElementSibling.hidden=false">
                        <span hidden><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><circle cx="12" cy="8" r="4"/><path d="M4 22v-3a8 8 0 0 1 16 0v3"/></svg></span>

                    <?php else: ?>

                        <svg viewBox="0 0 24 24"
                             fill="none"
                             stroke="currentColor"
                             stroke-width="1.7">

                            <circle cx="12" cy="8" r="4"/>

                            <path d="M4 22v-3a8 8 0 0 1 16 0v3"/>

                        </svg>

                    <?php endif; ?>

                </span>

                <span class="sig-top-account-name">

                    <strong>

                        <?= tbAman($tbNama) ?>

                    </strong>

                    <small>

                        <?= tbAman($tbRole) ?>

                    </small>

                </span>

                <svg
                    class="sig-top-chevron"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2">

                    <path d="M6 9l6 6 6-6"/>

                </svg>

            </button>

            <div
                class="sig-top-profile-menu"
                id="sigTopProfileMenu"
                hidden>

                <div class="sig-top-profile-info">

                    <strong>

                        <?= tbAman($tbNama) ?>

                    </strong>

                    <small>

                        <?= tbAman(
                            $tbAkun["id_user"]
                        ) ?>

                        &bull;

                        <?= tbAman($tbRole) ?>

                    </small>

                </div>

                <a href="profile.php"
                   class="sig-top-profile-item">

                    <svg viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="1.8">

                        <circle cx="12" cy="8" r="4"/>

                        <path d="M4 22v-3a8 8 0 0 1 16 0v3"/>

                    </svg>

                    Profil Saya

                </a>

                <div class="sig-top-divider"></div>

                <a href="profile.php#ubah-profil"
                   class="sig-top-profile-item">

                    <svg viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="1.8"
                         stroke-linejoin="round">

                        <path d="M12 20H4V4h12"/>

                        <path d="m13 15 7-7-4-4-7 7-1 5z"/>

                    </svg>

                    Edit Profil

                </a>

                <?php if (
                    bolehAkses('persetujuan_profil','lihat')
                ): ?>

                    <div class="sig-top-divider"></div>

                    <a href="persetujuan_profil.php"
                       class="sig-top-profile-item">

                        <svg viewBox="0 0 24 24"
                             fill="none"
                             stroke="currentColor"
                             stroke-width="1.8"
                             stroke-linejoin="round">

                            <path d="
                                M12 2 21 6v6
                                c0 5-9 10-9 10
                                S3 17 3 12V6z
                            "/>

                            <path d="m7 12 3 3 7-7"/>

                        </svg>

                        Persetujuan Profil

                    </a>

                <?php endif; ?>

                <div class="sig-top-divider"></div>

                <button
                    type="button"
                    class="sig-top-profile-item"
                    onclick="sigTopKeluar()">

                    <svg viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="1.8"
                         stroke-linecap="round"
                         stroke-linejoin="round">

                        <path d="M10 17l5-5-5-5"/>

                        <path d="M15 12H3"/>

                        <path d="
                            M13 3h6
                            a2 2 0 0 1 2 2
                            v14
                            a2 2 0 0 1-2 2h-6
                        "/>

                    </svg>

                    Keluar

                </button>

            </div>

        </div>

    </div>

</header>

<script>

function sigTopEl(id) {
    return document.getElementById(id);
}

function sigTopTutupProfile() {

    sigTopEl("sigTopProfileMenu").hidden = true;

    sigTopEl("sigTopAccountButton")
        .setAttribute("aria-expanded", "false");
}

function sigTopTutupBell() {

    const panel = sigTopEl("sigTopBellPanel");
    const tombol = sigTopEl("sigTopBellButton");

    if (panel && tombol) {

        panel.hidden = true;

        tombol.setAttribute(
            "aria-expanded",
            "false"
        );
    }
}

function sigTopCariMenu() {

    const input =
        sigTopEl("sigTopSearchInput");

    const panel =
        sigTopEl("sigTopSearchResult");

    const keyword =
        input.value.trim().toLowerCase();

    let jumlah = 0;

    sigTopTutupProfile();
    sigTopTutupBell();

    panel.hidden = false;

    panel.querySelectorAll("a")
        .forEach(function(link) {

            const cocok =
                link.dataset.menu
                    .toLowerCase()
                    .includes(keyword);

            link.hidden = !cocok;

            if (cocok) jumlah++;
        });

    sigTopEl("sigTopSearchEmpty").hidden =
        jumlah !== 0;
}

function sigTopToggleProfile() {

    const panel =
        sigTopEl("sigTopProfileMenu");

    const tombol =
        sigTopEl("sigTopAccountButton");

    const buka = panel.hidden;

    sigTopTutupBell();

    sigTopEl("sigTopSearchResult").hidden = true;

    panel.hidden = !buka;

    tombol.setAttribute(
        "aria-expanded",
        String(buka)
    );
}

function sigTopToggleBell() {

    const panel =
        sigTopEl("sigTopBellPanel");

    const tombol =
        sigTopEl("sigTopBellButton");

    if (!panel || !tombol) return;

    const buka = panel.hidden;

    sigTopTutupProfile();

    sigTopEl("sigTopSearchResult").hidden = true;

    panel.hidden = !buka;

    tombol.setAttribute(
        "aria-expanded",
        String(buka)
    );
}

function sigTopKeluar() {

    sigTopTutupProfile();

    if (
        typeof bukaPopupLogout === "function"
    ) {

        bukaPopupLogout();

    } else {

        alert("Popup logout belum terpasang.");
    }
}

sigTopEl("sigTopSearchInput")
    .addEventListener(
        "input",
        sigTopCariMenu
    );

sigTopEl("sigTopSearchInput")
    .addEventListener(
        "keydown",
        function(e) {

            if (e.key === "Enter") {
                sigTopCariMenu();
            }
        }
    );

document.addEventListener(
    "click",
    function(e) {

        if (!e.target.closest(
            ".sig-top-account"
        )) {
            sigTopTutupProfile();
        }

        if (!e.target.closest(
            ".sig-top-notification"
        )) {
            sigTopTutupBell();
        }

        if (!e.target.closest(
            ".sig-top-search"
        )) {
            sigTopEl(
                "sigTopSearchResult"
            ).hidden = true;
        }
    }
);

document.addEventListener(
    "keydown",
    function(e) {

        if (e.key === "Escape") {

            sigTopTutupProfile();

            sigTopTutupBell();

            sigTopEl(
                "sigTopSearchResult"
            ).hidden = true;
        }
    }
);

</script>
