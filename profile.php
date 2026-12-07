<?php
/*
========================================================
 SIGATRA V2 - PROFIL PENGGUNA
 SIDEBAR, TOPBAR, FOTO DAN PERSETUJUAN
========================================================
*/

require_once __DIR__ . "/hak_akses.php";

$pfAkun = wajibLogin();

$pfId = (int)$pfAkun["id"];

$pfRole = (int)$pfAkun["id_role"];

function pfAman($nilai)
{
    return htmlspecialchars(
        (string)$nilai,
        ENT_QUOTES,
        "UTF-8"
    );
}

/* =================================================
   TOKEN KEAMANAN
================================================= */

if (empty($_SESSION["csrf_profil"])) {
    $_SESSION["csrf_profil"] =
        bin2hex(random_bytes(32));
}

$pfCsrf = $_SESSION["csrf_profil"];

$pfError = "";

$pfSukses =
    $_SESSION["pesan_profil"] ?? "";

unset($_SESSION["pesan_profil"]);

/* =================================================
   FOTO PROFIL AKTIF
================================================= */

$pfFotoAktif = "";

if (
    !empty($pfAkun["foto"]) &&
    preg_match(
        '/^pengajuan:[0-9]+$/',
        $pfAkun["foto"]
    ) &&
    is_file(__DIR__ . "/foto_profil.php")
) {
    $pfFotoAktif = "foto_profil.php?v=" . rawurlencode($pfAkun["foto"]);
}

/* =================================================
   PIHAK YANG MEMBERIKAN PERSETUJUAN
================================================= */

$pfPenyetuju = "pengguna yang memiliki izin ACC Persetujuan Profil";

/* =================================================
   PROSES PENGAJUAN PERUBAHAN PROFIL
================================================= */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    try {

        if (!hash_equals(
            $pfCsrf,
            (string)($_POST["csrf"] ?? "")
        )) {
            throw new RuntimeException(
                "Token keamanan tidak valid."
            );
        }

        $pfNama = trim(
            (string)($_POST["nama"] ?? "")
        );

        $pfEmail = trim(
            (string)($_POST["email"] ?? "")
        );

        $pfNip = trim(
            (string)($_POST["nip"] ?? "")
        );

        /* VALIDASI NAMA */

        if (
            $pfNama === "" ||
            mb_strlen($pfNama, "UTF-8") > 150
        ) {
            throw new RuntimeException(
                "Nama lengkap tidak valid."
            );
        }

        /* VALIDASI EMAIL */

        if (
            $pfEmail !== "" &&
            (
                strlen($pfEmail) > 150 ||
                !filter_var(
                    $pfEmail,
                    FILTER_VALIDATE_EMAIL
                )
            )
        ) {
            throw new RuntimeException(
                "Email tidak valid."
            );
        }

        /* VALIDASI NIP */

        if (strlen($pfNip) > 50) {
            throw new RuntimeException(
                "NIP terlalu panjang."
            );
        }

        $pfFoto = null;
        $pfMime = null;

        /* =========================================
           VALIDASI FOTO YANG DIUNGGAH
        ========================================= */

        if (
            isset($_FILES["foto"]) &&
            $_FILES["foto"]["error"] !==
                UPLOAD_ERR_NO_FILE
        ) {

            $pfFile = $_FILES["foto"];

            if (
                $pfFile["error"] !== UPLOAD_ERR_OK ||
                $pfFile["size"] > 2097152 ||
                !is_uploaded_file(
                    $pfFile["tmp_name"]
                )
            ) {
                throw new RuntimeException(
                    "Foto gagal diunggah. Maksimal 2 MB."
                );
            }

            $pfInfo = @getimagesize(
                $pfFile["tmp_name"]
            );

            $pfMime = $pfInfo["mime"] ?? "";

            if (
                !$pfInfo ||
                !in_array(
                    $pfMime,
                    [
                        "image/jpeg",
                        "image/png",
                        "image/webp"
                    ],
                    true
                ) ||
                $pfInfo[0] > 4000 ||
                $pfInfo[1] > 4000
            ) {
                throw new RuntimeException(
                    "Gunakan foto JPG, PNG atau WEBP " .
                    "maksimal 4000 piksel."
                );
            }

            $pfFoto = file_get_contents(
                $pfFile["tmp_name"]
            );

            if (
                $pfFoto === false ||
                $pfFoto === "" ||
                strlen($pfFoto) > 2097152
            ) {
                throw new RuntimeException(
                    "Foto tidak dapat diproses."
                );
            }
        }

        /* =========================================
           VALIDASI AKUN DAN PENGAJUAN
        ========================================= */

        $db->beginTransaction();
        $db->query("SELECT id FROM users WHERE id_user='USR0001' FOR UPDATE")->fetch();

        $pfStmt = $db->prepare("
            SELECT
                nama_lengkap,
                email,
                nip,
                id_role,
                status

            FROM users

            WHERE id = ?

            FOR UPDATE
        ");

        $pfStmt->execute([$pfId]);

        $pfSekarang = $pfStmt->fetch();

        if (
            !$pfSekarang ||
            $pfSekarang["status"] !== "Aktif" ||
            (int)$pfSekarang["id_role"] !== $pfRole
        ) {
            throw new RuntimeException(
                "Identitas akun tidak valid."
            );
        }

        /* Kunci pengajuan aktif dan cegah perubahan dari formulir lama. */
        $pfStmt = $db->prepare("SELECT id, nama_baru, email_baru, nip_baru, foto_baru, foto_mime FROM pengajuan_profil WHERE id_user = ? AND status = 'Menunggu' ORDER BY id DESC FOR UPDATE");
        $pfStmt->execute([$pfId]);
        $pfPendingRows = $pfStmt->fetchAll(PDO::FETCH_ASSOC);
        if (count($pfPendingRows) > 1) {
            throw new RuntimeException("Ada lebih dari satu pengajuan aktif. Hubungi Admin untuk memeriksa data.");
        }
        $pfPending = $pfPendingRows[0] ?? null;
        if ((int)($_POST['id_pending'] ?? 0) !== (int)($pfPending['id'] ?? 0)) {
            throw new RuntimeException("Pengajuan telah berubah. Muat ulang halaman sebelum menyimpan.");
        }
        if ($pfPending && $pfFoto === null) {
            $pfFoto = $pfPending['foto_baru'];
            $pfMime = $pfPending['foto_mime'];
            if (is_resource($pfFoto)) $pfFoto = stream_get_contents($pfFoto);
        }
        if (!$pfPending && $pfNama === $pfSekarang['nama_lengkap'] &&
            $pfEmail === (string)$pfSekarang['email'] &&
            $pfNip === (string)$pfSekarang['nip'] && $pfFoto === null) {
            throw new RuntimeException("Belum ada perubahan profil.");
        }

        /* CEK KETERSEDIAAN PENYETUJU */

        if (!sigAdaPemberiACC('persetujuan_profil', $pfId)) {
            throw new RuntimeException("Belum ada akun lain yang aktif dengan izin ACC Persetujuan Profil.");
        }

        /* =========================================
           SIMPAN PENGAJUAN
        ========================================= */

        // Ganti pengajuan yang belum diputuskan dengan ID baru agar
        // halaman ACC lama tidak dapat menyetujui versi yang belum dilihat.
        if ($pfPending) {
            $pfStmt = $db->prepare("DELETE FROM pengajuan_profil WHERE id = ? AND id_user = ? AND status = 'Menunggu'");
            $pfStmt->execute([(int)$pfPending['id'], $pfId]);
            if ($pfStmt->rowCount() !== 1) throw new RuntimeException("Pengajuan sudah berubah.");
        }

        $pfStmt = $db->prepare("
            INSERT INTO pengajuan_profil (

                id_user,
                nama_baru,
                email_baru,
                nip_baru,
                foto_baru,
                foto_mime,
                status

            )

            VALUES (
                ?, ?, ?, ?, ?, ?, 'Menunggu'
            )
        ");

        $pfStmt->execute([
            $pfId,
            $pfNama,
            $pfEmail,
            $pfNip,
            $pfFoto,
            $pfMime
        ]);

        $db->commit();

        $_SESSION["pesan_profil"] =
            ($pfPending ? "Pengajuan profil berhasil diperbarui dan dikirim kembali " : "Pengajuan perubahan profil berhasil dikirim ") .
            "kepada " . $pfPenyetuju . ".";

        header(
            "Location: profile.php#riwayat-profil"
        );

        exit;

    } catch (Throwable $pfE) {

        if ($db->inTransaction()) {
            $db->rollBack();
        }

        if ($pfE instanceof PDOException) {

            error_log(
                "SIGATRA Profil: " .
                $pfE->getMessage()
            );

            $pfError =
                "Pengajuan gagal disimpan.";

        } elseif (
            $pfE instanceof RuntimeException
        ) {

            $pfError =
                $pfE->getMessage();

        } else {

            error_log(
                $pfE->getMessage()
            );

            $pfError =
                "Terjadi kesalahan sistem.";
        }
    }
}

/* =================================================
   RIWAYAT PENGAJUAN PROFIL
================================================= */

$pfStmt = $db->prepare("
    SELECT

        p.id,
        p.nama_baru,
        p.email_baru,
        p.nip_baru,
        p.status,
        p.catatan,
        p.tanggal_pengajuan,
        p.tanggal_keputusan,

        p.foto_baru IS NOT NULL AS ada_foto,

        u.nama_lengkap AS nama_penyetuju

    FROM pengajuan_profil p

    LEFT JOIN users u
        ON u.id = p.disetujui_oleh

    WHERE p.id_user = ?

    ORDER BY p.id DESC
");

$pfStmt->execute([$pfId]);

$pfRiwayat = $pfStmt->fetchAll();

$pfMenunggu = false;
$pfDraft = null;

foreach ($pfRiwayat as $pfRow) {

    if ($pfRow["status"] === "Menunggu") {

        $pfMenunggu = true;
        $pfDraft = $pfRow;

        break;
    }
}

/* =================================================
   IKON SVG
================================================= */

function pfIcon($nama)
{
    $icons = [

        "user" =>
            '<circle cx="12" cy="8" r="4"/>
             <path d="M4 22v-3a8 8 0 0 1 16 0v3"/>',

        "edit" =>
            '<path d="m16 3 5 5-12 12-6 1 1-6z"/>
             <path d="m13 6 5 5"/>',

        "camera" =>
            '<rect x="3" y="6" width="18" height="15" rx="2"/>
             <path d="M8 6l2-3h4l2 3"/>
             <circle cx="12" cy="13" r="4"/>',

        "clock" =>
            '<circle cx="12" cy="12" r="9"/>
             <path d="M12 6v6l4 2"/>',

        "lock" =>
            '<rect x="4" y="10" width="16" height="11" rx="2"/>
             <path d="M8 10V7a4 4 0 0 1 8 0v3"/>',

        "history" =>
            '<path d="M3 12a9 9 0 1 0 3-7"/>
             <path d="M3 3v6h6"/>
             <path d="M12 7v5l4 2"/>',

        "check" =>
            '<circle cx="12" cy="12" r="9"/>
             <path d="m7 12 3 3 7-7"/>'
    ];

    return '<svg
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="1.7"
        stroke-linecap="round"
        stroke-linejoin="round"
        aria-hidden="true">' .
        ($icons[$nama] ?? "") .
        '</svg>';
}
?>

<!DOCTYPE html>
<html lang="id">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Profil Saya | SIGATRA</title>

<style>

:root {
    --pf-dark: #4C1035;
    --pf-marun: #710D3D;
    --pf-pink: #FC789A;
    --pf-soft: #FFF0F3;
    --pf-bg: #FFF8FA;
    --pf-border: #E4A7BD;
    --pf-shadow:
        0 4px 14px rgba(76,16,53,.08);
}

* {
    box-sizing: border-box;
}

html {
    scroll-behavior: smooth;
}

body {
    margin: 0;
    font-family: Arial, Helvetica, sans-serif;
    background: var(--pf-bg);
    color: var(--pf-dark);
}

button,
input {
    font-family: inherit;
}

[hidden] {
    display: none !important;
}

.pf-main {
    margin-left: 245px;
    padding: 22px 25px;
    min-height: 100vh;
}

.pf-heading {
    margin-bottom: 25px;
}

.pf-heading h1 {
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 0 0 8px;
    color: var(--pf-marun);
    font-size: 26px;
}

.pf-heading svg {
    width: 28px;
    height: 28px;
}

.pf-heading p {
    margin: 0;
    color: #97657D;
    font-size: 12px;
}

/* CARD */

.pf-card {
    padding: 24px;
    background: white;
    border: 1px solid var(--pf-border);
    border-radius: 15px;
    box-shadow: var(--pf-shadow);
    margin-bottom: 20px;
}

.pf-card h3 {
    display: flex;
    align-items: center;
    gap: 9px;
    margin: 0 0 20px;
    color: var(--pf-marun);
    font-size: 17px;
}

.pf-card h3 svg {
    width: 21px;
    height: 21px;
}

.pf-grid {
    display: grid;
    grid-template-columns:
        290px minmax(0,1fr);
    align-items: start;
    gap: 20px;
}

/* IDENTITAS AKUN */

.pf-identity {
    text-align: center;
}

.pf-avatar {
    width: 120px;
    height: 120px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 20px;
    border-radius: 50%;
    background: #FFD7E5;
    border: 5px solid #FFF0F3;
    color: var(--pf-marun);
    overflow: hidden;
}

.pf-avatar svg {
    width: 60px;
    height: 60px;
}

.pf-avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.pf-identity h2 {
    margin: 0 0 10px;
    color: var(--pf-marun);
    font-size: 19px;
    line-height: 1.5;
    overflow-wrap: anywhere;
}

.pf-role {
    display: inline-block;
    padding: 8px 15px;
    border-radius: 30px;
    background: #FFF0F3;
    color: var(--pf-marun);
    font-size: 12px;
    font-weight: bold;
}

.pf-information {
    margin-top: 24px;
    border-top: 1px solid var(--pf-border);
    text-align: left;
}

.pf-information div {
    padding: 13px 0;
    border-bottom: 1px solid #F4DEE7;
}

.pf-information span {
    display: block;
    font-size: 11px;
    color: #97657D;
    margin-bottom: 7px;
}

.pf-information strong {
    font-size: 13px;
    overflow-wrap: anywhere;
}

.pf-active {
    color: #187451;
}

/* FORM */

.pf-form {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 18px;
}

.pf-full {
    grid-column: 1/-1;
}

.pf-field label {
    display: block;
    font-size: 12px;
    color: var(--pf-marun);
    font-weight: bold;
    margin-bottom: 8px;
}

.pf-input {
    width: 100%;
    min-height: 43px;
    padding: 10px 12px;
    border: 1px solid var(--pf-border);
    border-radius: 8px;
    background: white;
    color: var(--pf-dark);
    font-size: 13px;
    outline: none;
}

.pf-input:focus {
    border-color: var(--pf-marun);
}

.pf-input:disabled {
    color: #97657D;
    background: #F6EFF3;
    cursor: not-allowed;
}

.pf-hint {
    color: #97657D;
    font-size: 11px;
    line-height: 1.7;
}

/* INFORMASI PERSETUJUAN */

.pf-notice {
    padding: 14px;
    background: #FFF0F3;
    border: 1px solid var(--pf-border);
    border-radius: 9px;
    margin-bottom: 20px;
    font-size: 12px;
    line-height: 1.7;
}

.pf-notice.pending {
    background: #FFF5D9;
    border-color: #EBD79C;
    color: #946500;
}

/* UPLOAD FOTO */

.pf-photo-upload {
    display: flex;
    align-items: center;
    gap: 18px;
    padding: 18px;
    background: #FFF8FA;
    border: 1px dashed var(--pf-border);
    border-radius: 12px;
}

.pf-photo-preview {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 85px;
    height: 85px;
    flex-shrink: 0;
    border-radius: 50%;
    background: #FFD7E5;
    color: var(--pf-marun);
    overflow: hidden;
}

.pf-photo-preview svg {
    width: 35px;
    height: 35px;
}

.pf-photo-preview img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.pf-photo-controls {
    flex: 1;
    min-width: 0;
}

.pf-photo-controls input {
    width: 100%;
    font-size: 12px;
    color: var(--pf-dark);
}

.pf-photo-controls input::file-selector-button {
    padding: 9px 13px;
    margin-right: 10px;
    background: #FFF0F3;
    color: var(--pf-marun);
    border: 1px solid var(--pf-border);
    border-radius: 7px;
    cursor: pointer;
}

/* TOMBOL */

.pf-actions {
    display: flex;
    justify-content: flex-end;
    margin-top: 8px;
}

.pf-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 13px 19px;
    background: linear-gradient(
        120deg,
        #D7296C,
        #710D3D
    );
    color: white;
    border: none;
    border-radius: 8px;
    font-size: 12px;
    font-weight: bold;
    text-decoration: none;
    cursor: pointer;
}

.pf-btn svg {
    width: 17px;
    height: 17px;
}

.pf-btn:disabled {
    opacity: .5;
    cursor: not-allowed;
}

/* PESAN */

.pf-alert {
    padding: 15px;
    margin-bottom: 20px;
    border-radius: 9px;
    background: #DDF5E9;
    border: 1px solid #A6DCC0;
    color: #187451;
    font-size: 13px;
}

.pf-alert.error {
    background: #FFE0E9;
    border-color: var(--pf-pink);
    color: #A02051;
}

/* TABEL RIWAYAT */

.pf-table-wrap {
    overflow-x: auto;
    border: 1px solid var(--pf-border);
    border-radius: 12px;
}

.pf-table {
    width: 100%;
    min-width: 850px;
    border-collapse: collapse;
    font-size: 12px;
}

.pf-table th,
.pf-table td {
    padding: 14px 12px;
    border: 1px solid var(--pf-border);
    text-align: left;
    vertical-align: middle;
}

.pf-table th {
    background: #FADCE7;
    color: var(--pf-marun);
    white-space: nowrap;
}

.pf-table tbody tr:nth-child(even) {
    background: #FFF8FA;
}

.pf-status {
    display: inline-block;
    padding: 7px 10px;
    border-radius: 25px;
    font-size: 10px;
    font-weight: bold;
    white-space: nowrap;
}

.pf-status.menunggu {
    color: #946500;
    background: #FFF1CD;
}

.pf-status.disetujui {
    color: #187451;
    background: #DDF5E9;
}

.pf-status.ditolak {
    color: #A02051;
    background: #FFE0E9;
}

.pf-photo-link {
    color: var(--pf-marun);
    font-size: 11px;
    font-weight: bold;
}

#ubah-profil,
#riwayat-profil {
    scroll-margin-top: 25px;
}

/* RESPONSIVE */

@media (max-width: 1100px) {

    .pf-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 800px) {

    .pf-main {
        margin-left: 0;
        padding: 20px;
    }
}

@media (max-width: 550px) {

    .pf-form {
        grid-template-columns: 1fr;
    }

    .pf-photo-upload {
        flex-direction: column;
        align-items: flex-start;
    }

    .pf-photo-controls {
        width: 100%;
    }

    .pf-actions .pf-btn {
        width: 100%;
    }
}

</style>

</head>

<body>

<!-- SIDEBAR DAN POPUP GLOBAL -->

<?php require_once __DIR__ . "/sidebar.php"; ?>

<main class="pf-main">

    <!-- TOPBAR GLOBAL -->

    <?php require_once __DIR__ . "/topbar.php"; ?>

    <!-- JUDUL -->

    <div class="pf-heading">

        <h1>

            <?= pfIcon("user") ?>

            Profil Saya

        </h1>

        <p>
            Kelola informasi pribadi akun
            Sistem Informasi Inventaris
            Jurusan Administrasi Niaga.
        </p>

    </div>

    <!-- PESAN BERHASIL -->

    <?php if ($pfSukses !== ""): ?>

        <div class="pf-alert" role="status">

            <?= pfAman($pfSukses) ?>

        </div>

    <?php endif; ?>

    <!-- PESAN GAGAL -->

    <?php if ($pfError !== ""): ?>

        <div class="pf-alert error" role="alert">

            <?= pfAman($pfError) ?>

        </div>

    <?php endif; ?>

    <section class="pf-grid">

        <!-- IDENTITAS PROFIL -->

        <article class="pf-card pf-identity">

            <div class="pf-avatar">

                <?php if (
                    $pfFotoAktif !== ""
                ): ?>

                    <img
                        src="<?= pfAman(
                            $pfFotoAktif
                        ) ?>"
                        alt="Foto profil pengguna" onerror="this.hidden=true;this.nextElementSibling.hidden=false">
                    <span hidden><?= pfIcon("user") ?></span>

                <?php else: ?>

                    <?= pfIcon("user") ?>

                <?php endif; ?>

            </div>

            <h2>

                <?= pfAman(
                    $pfAkun["nama_lengkap"]
                ) ?>

            </h2>

            <span class="pf-role">

                <?= pfAman(
                    adminUtama()

                        ? "Admin Utama"

                        : $pfAkun["nama_role"]
                ) ?>

            </span>

            <div class="pf-information">

                <div>

                    <span>ID User</span>

                    <strong>

                        <?= pfAman(
                            $pfAkun["id_user"]
                        ) ?>

                    </strong>

                </div>

                <div>

                    <span>Username</span>

                    <strong>

                        <?= pfAman(
                            $pfAkun["username"]
                        ) ?>

                    </strong>

                </div>

                <div>

                    <span>Role</span>

                    <strong>

                        <?= pfAman(
                            $pfAkun["nama_role"]
                        ) ?>

                    </strong>

                </div>

                <div>

                    <span>Email</span>

                    <strong>

                        <?= pfAman(
                            $pfAkun["email"] ?: "-"
                        ) ?>

                    </strong>

                </div>

                <div>

                    <span>NIP</span>

                    <strong>

                        <?= pfAman(
                            $pfAkun["nip"] ?: "-"
                        ) ?>

                    </strong>

                </div>

                <div>

                    <span>Status Akun</span>

                    <strong class="pf-active">

                        Aktif

                    </strong>

                </div>

            </div>

        </article>

        <!-- FORM PERUBAHAN PROFIL -->

        <article class="pf-card" id="ubah-profil">

            <h3>

                <?= pfIcon("edit") ?>

                Ubah Profil

            </h3>

            <div class="pf-notice">

                Perubahan nama lengkap, email, NIP,
                dan foto profil akan berlaku
                setelah disetujui oleh

                <strong>

                    <?= pfAman(
                        $pfPenyetuju
                    ) ?>.

                </strong>

            </div>

            <?php if ($pfMenunggu): ?>

                <div class="pf-notice pending">

                    Pengajuan profil sebelumnya
                    masih menunggu persetujuan.

                    Anda dapat memperbarui pengajuan ini tanpa menunggu ACC.
                    Perubahan terbaru menggantikan pengajuan yang masih menunggu.

                </div>

            <?php endif; ?>

            <form
                method="post"

                action="profile.php"

                enctype="multipart/form-data"

                class="pf-form">

                <input
                    type="hidden"
                    name="csrf"
                    value="<?= pfAman($pfCsrf) ?>">
                <input type="hidden" name="id_pending" value="<?= (int)($pfDraft['id'] ?? 0) ?>">

                <!-- NAMA -->

                <div class="pf-field pf-full">

                    <label for="pfNama">

                        Nama Lengkap

                    </label>

                    <input
                        type="text"

                        id="pfNama"

                        name="nama"

                        class="pf-input"

                        maxlength="150"

                        value="<?= pfAman(
                            $pfDraft["nama_baru"] ?? $pfAkun["nama_lengkap"]
                        ) ?>"

                        

                        required>

                </div>

                <!-- EMAIL -->

                <div class="pf-field">

                    <label for="pfEmail">

                        Email

                    </label>

                    <input
                        type="email"

                        id="pfEmail"

                        name="email"

                        class="pf-input"

                        maxlength="150"

                        placeholder="Masukkan email"

                        value="<?= pfAman(
                            $pfDraft["email_baru"] ?? $pfAkun["email"]
                        ) ?>"

                        >

                </div>

                <!-- NIP -->

                <div class="pf-field">

                    <label for="pfNip">

                        NIP

                    </label>

                    <input
                        type="text"

                        id="pfNip"

                        name="nip"

                        class="pf-input"

                        maxlength="50"

                        placeholder="Masukkan NIP"

                        value="<?= pfAman(
                            $pfDraft["nip_baru"] ?? $pfAkun["nip"]
                        ) ?>"

                        >

                </div>

                <!-- USERNAME TERKUNCI -->

                <div class="pf-field">

                    <label for="pfUsername">

                        Username

                    </label>

                    <input
                        type="text"

                        id="pfUsername"

                        class="pf-input"

                        value="<?= pfAman(
                            $pfAkun["username"]
                        ) ?>"

                        disabled>

                </div>

                <!-- PASSWORD TERKUNCI -->

                <div class="pf-field">

                    <label for="pfPassword">

                        Password

                    </label>

                    <input
                        type="password"

                        id="pfPassword"

                        class="pf-input"

                        value="************"

                        disabled>

                </div>

                <div class="pf-full pf-hint">

                    Username dan password hanya
                    dapat diubah oleh Admin yang
                    berwenang melalui menu Data User.

                </div>

                <!-- UPLOAD FOTO PROFIL -->

                <div class="pf-field pf-full">

                    <label for="pfFoto">

                        Foto Profil Baru

                    </label>

                    <div class="pf-photo-upload">

                        <div class="pf-photo-preview">

                            <span id="pfFotoIcon">

                                <?= pfIcon("camera") ?>

                            </span>

                            <img
                                id="pfPreview"

                                alt="Pratinjau foto baru"

                                hidden>

                        </div>

                        <div class="pf-photo-controls">

                            <input
                                type="file"

                                name="foto"

                                id="pfFoto"

                                accept="image/jpeg,image/png,image/webp"

                                >

                            <p class="pf-hint">

                                JPG, PNG atau WEBP.
                                Maksimal 2 MB.
                                Kosongkan jika tidak ingin mengganti foto.
                                Foto yang sudah diajukan tetap dipertahankan.
                                <?php if ($pfDraft && (int)$pfDraft["ada_foto"] === 1): ?>
                                <a class="pf-photo-link" href="foto_profil.php?pengajuan=<?= (int)$pfDraft["id"] ?>" target="_blank" rel="noopener">Lihat foto yang sedang diajukan</a>
                                <?php endif; ?>

                            </p>

                        </div>

                    </div>

                </div>

                <!-- TOMBOL AJUKAN -->

                <div class="pf-actions pf-full">

                    <button
                        type="submit"

                        class="pf-btn"

                        >

                        <?= pfIcon("check") ?>

                        <?= $pfMenunggu ? "Perbarui Pengajuan Profil" : "Ajukan Perubahan Profil" ?>

                    </button>

                </div>

            </form>

        </article>

    </section>

    <!-- RIWAYAT PENGAJUAN -->

    <section class="pf-card" id="riwayat-profil">

        <h3>

            <?= pfIcon("history") ?>

            Riwayat Pengajuan Profil

        </h3>

        <div class="pf-table-wrap">

            <table class="pf-table">

                <thead>

                    <tr>

                        <th>No.</th>

                        <th>Tanggal Pengajuan</th>

                        <th>Nama Diajukan</th>

                        <th>Foto Baru</th>

                        <th>Status</th>

                        <th>Diproses Oleh</th>

                        <th>Catatan</th>

                    </tr>

                </thead>

                <tbody>

                    <?php if (!$pfRiwayat): ?>

                        <tr>

                            <td
                                colspan="7"

                                style="
                                    padding:35px;
                                    text-align:center;
                                    color:#97657D;
                                ">

                                Belum ada riwayat
                                pengajuan profil.

                            </td>

                        </tr>

                    <?php endif; ?>

                    <?php foreach (
                        $pfRiwayat as $pfIndex => $pfRow
                    ): ?>

                        <tr>

                            <td>

                                <?= $pfIndex + 1 ?>

                            </td>

                            <td>

                                <?= pfAman(date(
                                    "d/m/Y H:i",

                                    strtotime(
                                        $pfRow["tanggal_pengajuan"]
                                    )
                                )) ?>

                            </td>

                            <td>

                                <?= pfAman(
                                    $pfRow["nama_baru"]
                                ) ?>

                            </td>

                            <td>

                                <?php if (
                                    (int)$pfRow["ada_foto"] === 1
                                ): ?>

                                    <a
                                        class="pf-photo-link"

                                        href="foto_profil.php?pengajuan=<?= 
                                            (int)$pfRow["id"]
                                        ?>"

                                        target="_blank"

                                        rel="noopener">

                                        Lihat Foto

                                    </a>

                                <?php else: ?>

                                    -

                                <?php endif; ?>

                            </td>

                            <td>

                                <span class="pf-status <?=
                                    pfAman(strtolower(
                                        $pfRow["status"]
                                    ))
                                ?>">

                                    <?= pfAman(
                                        $pfRow["status"]
                                    ) ?>

                                </span>

                            </td>

                            <td>

                                <?= pfAman(
                                    $pfRow["nama_penyetuju"]
                                    ?: "-"
                                ) ?>

                            </td>

                            <td>

                                <?= pfAman(
                                    $pfRow["catatan"]
                                    ?: "-"
                                ) ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    </section>

</main>

<script>

/* =================================================
   PRATINJAU FOTO PROFIL
================================================= */

const pfFotoInput =
    document.getElementById("pfFoto");

const pfPreview =
    document.getElementById("pfPreview");

const pfFotoIcon =
    document.getElementById("pfFotoIcon");

let pfPreviewURL = null;

function pfResetPreview() {

    if (pfPreviewURL) {

        URL.revokeObjectURL(
            pfPreviewURL
        );

        pfPreviewURL = null;
    }

    pfPreview.hidden = true;

    pfPreview.removeAttribute("src");

    pfFotoIcon.hidden = false;
}

pfFotoInput.addEventListener(
    "change",
    function() {

        pfResetPreview();

        const file = this.files[0];

        if (!file) {
            return;
        }

        const tipeValid = [

            "image/jpeg",

            "image/png",

            "image/webp"
        ];

        if (
            file.size > 2097152 ||
            !tipeValid.includes(file.type)
        ) {

            alert(
                "Gunakan foto JPG, PNG atau WEBP " +
                "maksimal 2 MB."
            );

            this.value = "";

            return;
        }

        pfPreviewURL =
            URL.createObjectURL(file);

        pfPreview.src =
            pfPreviewURL;

        pfPreview.hidden = false;

        pfFotoIcon.hidden = true;
    }
);

</script>

</body>
</html>
