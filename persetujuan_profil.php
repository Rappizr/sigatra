<?php
/*
========================================================
 SIGATRA V2 - PERSETUJUAN PERUBAHAN PROFIL
========================================================
*/

require_once __DIR__ . "/hak_akses.php";

$ppAkun = wajibLogin();
$ppId = (int)$ppAkun["id"];
$ppRole = (int)$ppAkun["id_role"];

wajibAkses('persetujuan_profil','lihat');
$ppACC = bolehAkses('persetujuan_profil','approve');

function ppAman($nilai)
{
    return htmlspecialchars(
        (string)$nilai,
        ENT_QUOTES,
        "UTF-8"
    );
}



if (empty($_SESSION["csrf_pp"])) {
    $_SESSION["csrf_pp"] =
        bin2hex(random_bytes(32));
}

$ppCsrf = $_SESSION["csrf_pp"];
$ppError = "";
$ppSukses = $_SESSION["pesan_pp"] ?? "";

unset($_SESSION["pesan_pp"]);

/* =================================================
   PROSES PERSETUJUAN DAN PENOLAKAN
================================================= */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    try {

        if (!hash_equals(
            $ppCsrf,
            (string)($_POST["csrf"] ?? "")
        )) {
            throw new RuntimeException(
                "Token keamanan tidak valid."
            );
        }

        $ppIdPengajuan =
            (int)($_POST["id_pengajuan"] ?? 0);

        $ppAksi = (string)(
            $_POST["aksi"] ?? ""
        );

        $ppCatatan = trim(
            (string)($_POST["catatan"] ?? "")
        );

        if (!in_array(
            $ppAksi,
            ["setujui", "tolak"],
            true
        )) {
            throw new RuntimeException(
                "Aksi tidak valid."
            );
        }

        if (
            mb_strlen($ppCatatan, "UTF-8") > 1000
        ) {
            throw new RuntimeException(
                "Catatan maksimal 1000 karakter."
            );
        }

        if (
            $ppAksi === "tolak" &&
            $ppCatatan === ""
        ) {
            throw new RuntimeException(
                "Alasan penolakan wajib diisi."
            );
        }

        $db->beginTransaction();
        $db->query("SELECT id FROM users WHERE id_user='USR0001' FOR UPDATE")->fetch();
        if (!bolehAkses('persetujuan_profil','approve')) throw new RuntimeException('Izin ACC tidak tersedia.');

        // Cari pemilik pengajuan.

        $ppStmt = $db->prepare("
            SELECT id_user
            FROM pengajuan_profil
            WHERE id = ?
        ");

        $ppStmt->execute([$ppIdPengajuan]);

        $ppTargetId =
            (int)$ppStmt->fetchColumn();

        if (
            $ppTargetId < 1 ||
            $ppTargetId === $ppId
        ) {
            throw new RuntimeException(
                "Pengajuan tidak valid."
            );
        }

        // Kunci akun reviewer dan pemohon.

        $ppStmt = $db->prepare("
            SELECT id, id_role, status
            FROM users
            WHERE id IN (?, ?)
            ORDER BY id ASC
            FOR UPDATE
        ");

        $ppStmt->execute([
            $ppId,
            $ppTargetId
        ]);

        $ppUsers = [];

        foreach ($ppStmt->fetchAll() as $ppU) {
            $ppUsers[(int)$ppU["id"]] = $ppU;
        }

        $ppReviewer =
            $ppUsers[$ppId] ?? null;

        $ppTarget =
            $ppUsers[$ppTargetId] ?? null;

        if (
            !$ppReviewer ||
            !$ppTarget ||
            $ppReviewer["status"] !== "Aktif" ||
            $ppTarget["status"] !== "Aktif" ||
            (int)$ppReviewer["id_role"] !== $ppRole
        ) {
            throw new RuntimeException(
                "Anda tidak berwenang memproses pengajuan ini."
            );
        }

        // Kunci pengajuan agar tidak diproses dua kali.

        $ppStmt = $db->prepare("
            SELECT
                id,
                id_user,
                nama_baru,
                email_baru,
                nip_baru,
                status,
                foto_baru IS NOT NULL AS ada_foto
            FROM pengajuan_profil
            WHERE id = ?
            FOR UPDATE
        ");

        $ppStmt->execute([$ppIdPengajuan]);

        $ppPengajuan = $ppStmt->fetch();

        if (
            !$ppPengajuan ||
            (int)$ppPengajuan["id_user"] !== $ppTargetId ||
            $ppPengajuan["status"] !== "Menunggu"
        ) {
            throw new RuntimeException(
                "Pengajuan sudah diproses atau tidak tersedia."
            );
        }

        /* =========================================
           SETUJUI PERUBAHAN PROFIL
        ========================================= */

        if ($ppAksi === "setujui") {

            $ppSql = "
                UPDATE users
                SET nama_lengkap = ?,
                    email = ?,
                    nip = ?
            ";

            $ppParams = [
                $ppPengajuan["nama_baru"],
                $ppPengajuan["email_baru"],
                $ppPengajuan["nip_baru"]
            ];

            // Foto tetap disimpan di database.
            // Kolom foto menyimpan referensi pengajuan.

            if ((int)$ppPengajuan["ada_foto"] === 1) {

                $ppSql .= ", foto = ?";

                $ppParams[] =
                    "pengajuan:" . $ppIdPengajuan;
            }

            $ppSql .= " WHERE id = ?";

            $ppParams[] = $ppTargetId;

            $ppStmt = $db->prepare($ppSql);

            $ppStmt->execute($ppParams);

            $ppStatusBaru = "Disetujui";

            $ppPesan =
                "Perubahan profil berhasil disetujui.";

        } else {

            $ppStatusBaru = "Ditolak";

            $ppPesan =
                "Pengajuan perubahan profil ditolak.";
        }

        // Simpan riwayat keputusan.

        $ppStmt = $db->prepare("
            UPDATE pengajuan_profil
            SET status = ?,
                catatan = ?,
                disetujui_oleh = ?,
                tanggal_keputusan = NOW()
            WHERE id = ?
            AND status = 'Menunggu'
        ");

        $ppStmt->execute([
            $ppStatusBaru,
            $ppCatatan,
            $ppId,
            $ppIdPengajuan
        ]);

        if ($ppStmt->rowCount() !== 1) {
            throw new RuntimeException(
                "Pengajuan gagal diperbarui."
            );
        }

        $db->commit();

        $_SESSION["pesan_pp"] = $ppPesan;

        header("Location: persetujuan_profil.php");
        exit;

    } catch (Throwable $e) {

        if ($db->inTransaction()) {
            $db->rollBack();
        }

        if ($e instanceof PDOException) {

            error_log($e->getMessage());

            $ppError =
                "Pengajuan gagal diproses.";

        } else {

            $ppError = $e->getMessage();
        }
    }
}

/* =================================================
   FILTER STATUS
================================================= */

$ppFilter = (string)(
    $_GET["status"] ?? "Menunggu"
);

if (!in_array(
    $ppFilter,
    ["Semua", "Menunggu", "Disetujui", "Ditolak"],
    true
)) {
    $ppFilter = "Menunggu";
}

/* =================================================
   AMBIL DATA PENGAJUAN
================================================= */

$ppSql = "
    SELECT
        p.id,
        p.id_user,
        p.nama_baru,
        p.email_baru,
        p.nip_baru,
        p.status,
        p.catatan,
        p.tanggal_pengajuan,
        p.tanggal_keputusan,
        p.foto_baru IS NOT NULL AS ada_foto,

        u.id_user AS kode_user,
        u.nama_lengkap AS nama_lama,
        u.email AS email_lama,
        u.nip AS nip_lama,
        u.status AS status_akun,

        r.nama_role,

        a.nama_lengkap AS nama_penyetuju

    FROM pengajuan_profil p

    INNER JOIN users u
        ON u.id = p.id_user

    INNER JOIN roles r
        ON r.id_role = u.id_role

    LEFT JOIN users a
        ON a.id = p.disetujui_oleh

    WHERE u.id <> ?
";

$ppParams = [$ppId];



if ($ppFilter !== "Semua") {

    $ppSql .= " AND p.status = ?";

    $ppParams[] = $ppFilter;
}

$ppSql .= "
    ORDER BY
        CASE
            WHEN p.status = 'Menunggu' THEN 0
            ELSE 1
        END,
        p.id DESC
";

$ppStmt = $db->prepare($ppSql);

$ppStmt->execute($ppParams);

$ppData = $ppStmt->fetchAll();

?>

<!DOCTYPE html>
<html lang="id">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Persetujuan Profil | SIGATRA</title>

<style>

:root {
    --pp-dark: #4C1035;
    --pp-marun: #710D3D;
    --pp-pink: #FC789A;
    --pp-soft: #FFF0F3;
    --pp-bg: #FFF8FA;
    --pp-border: #E4A7BD;
}

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    background: var(--pp-bg);
    color: var(--pp-dark);
    font-family: Arial, Helvetica, sans-serif;
}

button,
select,
textarea {
    font-family: inherit;
}

button {
    cursor: pointer;
}

[hidden] {
    display: none !important;
}

.pp-main {
    margin-left: 245px;
    padding: 22px 25px;
    min-height: 100vh;
}

/* JUDUL */

.pp-heading {
    margin-bottom: 25px;
}

.pp-heading h1 {
    display: flex;
    align-items: center;
    gap: 10px;
    color: var(--pp-marun);
    font-size: 26px;
    margin: 0 0 8px;
}

.pp-heading svg {
    width: 28px;
    height: 28px;
}

.pp-heading p {
    color: #97657D;
    margin: 0;
    font-size: 12px;
}

/* CARD */

.pp-card {
    padding: 20px;
    margin-bottom: 20px;
    background: white;
    border: 1px solid var(--pp-border);
    border-radius: 15px;
    box-shadow: 0 4px 14px rgba(76,16,53,.08);
}

/* FILTER */

.pp-filter {
    display: flex;
    align-items: end;
    gap: 12px;
}

.pp-field {
    flex: 1;
}

.pp-field label {
    display: block;
    margin-bottom: 8px;
    font-size: 12px;
    font-weight: bold;
    color: var(--pp-marun);
}

.pp-field select,
.pp-field textarea {
    width: 100%;
    padding: 12px;
    background: white;
    border: 1px solid var(--pp-border);
    border-radius: 8px;
    color: var(--pp-dark);
    outline: none;
    font-size: 13px;
}

.pp-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    padding: 12px 17px;
    border: none;
    border-radius: 8px;
    background: linear-gradient(
        120deg,
        #D7296C,
        #710D3D
    );
    color: white;
    font-size: 12px;
    font-weight: bold;
    text-decoration: none;
}

.pp-btn-light {
    color: var(--pp-marun);
    border: 1px solid var(--pp-border);
    background: white;
}

.pp-btn-green {
    background: #24835D;
}

.pp-btn-red {
    background: #BE3159;
}

.pp-btn:hover {
    filter: brightness(.95);
}

/* TABEL */

.pp-table-wrap {
    overflow-x: auto;
    background: white;
    border: 1px solid var(--pp-border);
    border-radius: 13px;
    box-shadow: 0 4px 14px rgba(76,16,53,.08);
}

.pp-table {
    width: 100%;
    min-width: 850px;
    border-collapse: collapse;
    font-size: 12px;
}

.pp-table th,
.pp-table td {
    padding: 15px 12px;
    border: 1px solid var(--pp-border);
    vertical-align: middle;
    text-align: left;
}

.pp-table th {
    background: #FADCE7;
    color: var(--pp-marun);
}

.pp-table tbody tr:nth-child(even) {
    background: #FFF8FA;
}

/* STATUS */

.pp-status {
    display: inline-block;
    padding: 7px 11px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: bold;
    white-space: nowrap;
}

.pp-menunggu {
    background: #FFF1CD;
    color: #946500;
}

.pp-disetujui {
    background: #DDF5E9;
    color: #187451;
}

.pp-ditolak {
    background: #FFE0E9;
    color: #A02051;
}

.pp-hint {
    font-size: 11px;
    color: #97657D;
    line-height: 1.7;
}

.pp-alert {
    padding: 15px;
    margin-bottom: 20px;
    border: 1px solid #A6DCC0;
    border-radius: 9px;
    background: #DDF5E9;
    color: #187451;
    font-size: 13px;
}

.pp-alert.error {
    background: #FFE0E9;
    border-color: var(--pp-pink);
    color: #A02051;
}

/* POPUP DETAIL */

.pp-overlay {
    display: none;
    position: fixed;
    inset: 0;
    z-index: 5000;
    padding: 20px;
    background: rgba(50,17,38,.48);
    backdrop-filter: blur(5px);
    align-items: center;
    justify-content: center;
}

.pp-overlay.show {
    display: flex;
}

.pp-modal {
    width: 700px;
    max-width: 100%;
    max-height: 90vh;
    overflow-y: auto;
    padding: 25px;
    background: #FFF8FA;
    border: 1px solid var(--pp-border);
    border-radius: 20px;
    box-shadow: 0 12px 35px rgba(76,16,53,.2);
}

.pp-modal-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
}

.pp-modal-head h2 {
    color: var(--pp-marun);
    font-size: 20px;
    margin: 0;
}

.pp-close {
    border: none;
    background: transparent;
    color: var(--pp-marun);
    font-size: 26px;
}

.pp-identity {
    padding: 15px;
    background: #FFF0F3;
    border: 1px solid var(--pp-border);
    border-radius: 10px;
    margin-bottom: 20px;
}

.pp-identity strong {
    display: block;
    font-size: 15px;
    margin-bottom: 5px;
}

.pp-compare {
    width: 100%;
    border-collapse: collapse;
    font-size: 12px;
    margin-bottom: 20px;
}

.pp-compare th,
.pp-compare td {
    padding: 13px;
    border: 1px solid var(--pp-border);
    text-align: left;
    overflow-wrap: anywhere;
}

.pp-compare th {
    background: #FADCE7;
    color: var(--pp-marun);
}

.pp-compare td {
    background: white;
}

.pp-photo {
    text-align: center;
    margin-bottom: 20px;
}

.pp-photo img {
    display: block;
    width: 110px;
    height: 110px;
    margin: 12px auto;
    border: 4px solid #FFD7E5;
    border-radius: 50%;
    object-fit: cover;
}

.pp-actions {
    display: flex;
    justify-content: flex-end;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 20px;
}

@media (max-width: 800px) {

    .pp-main {
        margin-left: 0;
        padding: 20px;
    }

    .pp-filter {
        flex-wrap: wrap;
    }
}

</style>

</head>

<body>

<?php require_once __DIR__ . "/sidebar.php"; ?>

<main class="pp-main">

    <?php require_once __DIR__ . "/topbar.php"; ?>

    <div class="pp-heading">

        <h1>

            <svg viewBox="0 0 24 24"
                 fill="none"
                 stroke="currentColor"
                 stroke-width="1.8"
                 stroke-linejoin="round">

                <path d="M12 2 21 6v6
                         c0 5-9 10-9 10
                         S3 17 3 12V6z"/>

                <path d="m7 12 3 3 7-7"/>

            </svg>

            Persetujuan Profil

        </h1>

        <p>
            Kelola pengajuan perubahan profil
            pengguna SIGATRA.
        </p>

    </div>

    <?php if ($ppSukses !== ""): ?>

        <div class="pp-alert">

            <?= ppAman($ppSukses) ?>

        </div>

    <?php endif; ?>

    <?php if ($ppError !== ""): ?>

        <div class="pp-alert error">

            <?= ppAman($ppError) ?>

        </div>

    <?php endif; ?>

    <section class="pp-card">

        <form method="get" class="pp-filter">

            <div class="pp-field">

                <label>Status Pengajuan</label>

                <select name="status">

                    <?php foreach (
                        [
                            "Semua",
                            "Menunggu",
                            "Disetujui",
                            "Ditolak"
                        ] as $ppS
                    ): ?>

                        <option
                            value="<?= ppAman($ppS) ?>"

                            <?= $ppFilter === $ppS
                                ? "selected"
                                : "" ?>>

                            <?= ppAman($ppS) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <button type="submit" class="pp-btn">
                Filter
            </button>

            <a class="pp-btn pp-btn-light"
               href="persetujuan_profil.php">

                Reset

            </a>

        </form>

    </section>

    <div class="pp-table-wrap">

        <table class="pp-table">

            <thead>

                <tr>
                    <th>No.</th>
                    <th>ID User</th>
                    <th>Nama Pengguna</th>
                    <th>Role</th>
                    <th>Tanggal Pengajuan</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>

            </thead>

            <tbody>

                <?php if (!$ppData): ?>

                    <tr>

                        <td colspan="7"
                            style="text-align:center;padding:40px">

                            Belum ada pengajuan profil.

                        </td>

                    </tr>

                <?php endif; ?>

                <?php foreach (
                    $ppData as $ppIndex => $ppRow
                ): ?>

                    <?php

                    $ppJson = ppAman(
                        json_encode(
                            $ppRow,
                            JSON_UNESCAPED_UNICODE |
                            JSON_HEX_TAG |
                            JSON_HEX_AMP |
                            JSON_HEX_APOS |
                            JSON_HEX_QUOT
                        )
                    );

                    ?>

                    <tr>

                        <td><?= $ppIndex + 1 ?></td>

                        <td>

                            <?= ppAman(
                                $ppRow["kode_user"]
                            ) ?>

                        </td>

                        <td>

                            <?= ppAman(
                                $ppRow["nama_lama"]
                            ) ?>

                        </td>

                        <td>

                            <?= ppAman(
                                $ppRow["nama_role"]
                            ) ?>

                        </td>

                        <td>

                            <?= date(
                                "d/m/Y H:i",
                                strtotime(
                                    $ppRow["tanggal_pengajuan"]
                                )
                            ) ?>

                        </td>

                        <td>

                            <span class="pp-status pp-<?=
                                ppAman(
                                    strtolower(
                                        $ppRow["status"]
                                    )
                                )
                            ?>">

                                <?= ppAman(
                                    $ppRow["status"]
                                ) ?>

                            </span>

                        </td>

                        <td>

                            <button
                                type="button"
                                class="pp-btn"
                                data-pengajuan="<?= $ppJson ?>"
                                onclick="ppBukaDetail(this)">

                                Lihat Detail

                            </button>

                        </td>

                    </tr>

                <?php endforeach; ?>

            </tbody>

        </table>

    </div>

</main>

<!-- POPUP DETAIL PERUBAHAN -->

<div class="pp-overlay" id="ppModal">

    <div class="pp-modal"
         role="dialog"
         aria-modal="true"
         aria-labelledby="ppJudul">

        <div class="pp-modal-head">

            <h2 id="ppJudul">
                Detail Perubahan Profil
            </h2>

            <button type="button"
                    class="pp-close"
                    aria-label="Tutup"
                    onclick="ppTutup()">

                &times;

            </button>

        </div>

        <div class="pp-identity">

            <strong id="ppNama"></strong>

            <span class="pp-hint"
                  id="ppIdentitas"></span>

        </div>

        <table class="pp-compare">

            <thead>

                <tr>
                    <th>Informasi</th>
                    <th>Data Saat Ini</th>
                    <th>Data Diajukan</th>
                </tr>

            </thead>

            <tbody>

                <tr>
                    <td>Nama Lengkap</td>
                    <td id="ppNamaLama"></td>
                    <td id="ppNamaBaru"></td>
                </tr>

                <tr>
                    <td>Email</td>
                    <td id="ppEmailLama"></td>
                    <td id="ppEmailBaru"></td>
                </tr>

                <tr>
                    <td>NIP</td>
                    <td id="ppNipLama"></td>
                    <td id="ppNipBaru"></td>
                </tr>

            </tbody>

        </table>

        <div class="pp-photo" id="ppFotoBox" hidden>

            <strong>Foto Profil yang Diajukan</strong>

            <img id="ppFoto"
                 alt="Foto profil yang diajukan">

        </div>

        <p class="pp-hint" id="ppKeputusan"></p>

        <form method="post" id="ppForm">

            <input type="hidden"
                   name="csrf"
                   value="<?= ppAman($ppCsrf) ?>">

            <input type="hidden"
                   name="id_pengajuan"
                   id="ppIdPengajuan">

            <div class="pp-field">

                <label>Catatan Persetujuan</label>

                <textarea
                    name="catatan"
                    id="ppCatatan"
                    rows="3"
                    maxlength="1000"
                    placeholder="Isi alasan jika pengajuan ditolak..."></textarea>

            </div>

            <div class="pp-actions">

                <button type="button"
                        class="pp-btn pp-btn-light"
                        onclick="ppTutup()">

                    Batal

                </button>

                <button type="submit"
                        name="aksi"
                        value="tolak"
                        class="pp-btn pp-btn-red"
                        onclick="return ppValidasiTolak()">

                    Tolak

                </button>

                <button type="submit"
                        name="aksi"
                        value="setujui"
                        class="pp-btn pp-btn-green"
                        onclick="return confirm(
                            'Setujui perubahan profil ini?'
                        )">

                    Setujui

                </button>

            </div>

        </form>

    </div>

</div>

<script>

function ppEl(id) {
    return document.getElementById(id);
}

function ppIsi(id, nilai) {
    ppEl(id).textContent = nilai || "-";
}

let ppFokus = null;
let ppOverflow = "";

function ppBukaDetail(button) {

    const p = JSON.parse(
        button.dataset.pengajuan
    );

    ppFokus = document.activeElement;
    ppOverflow = document.body.style.overflow;

    ppIsi("ppNama", p.nama_lama);

    ppIsi(
        "ppIdentitas",
        p.kode_user + " | " + p.nama_role
    );

    ppIsi("ppNamaLama", p.nama_lama);
    ppIsi("ppNamaBaru", p.nama_baru);

    ppIsi("ppEmailLama", p.email_lama);
    ppIsi("ppEmailBaru", p.email_baru);

    ppIsi("ppNipLama", p.nip_lama);
    ppIsi("ppNipBaru", p.nip_baru);

    ppEl("ppIdPengajuan").value = p.id;

    ppEl("ppCatatan").value = "";

    const adaFoto = Number(p.ada_foto) === 1;

    ppEl("ppFotoBox").hidden = !adaFoto;

    if (adaFoto) {

        ppEl("ppFoto").src =
            "foto_profil.php?pengajuan=" +
            encodeURIComponent(p.id);

    } else {

        ppEl("ppFoto").removeAttribute("src");
    }

    ppEl("ppForm").hidden = (

        !<?= $ppACC ? "true" : "false" ?> ||
        p.status !== "Menunggu" ||

        p.status_akun !== "Aktif"
    );

    ppIsi(
        "ppKeputusan",

        "Status: " + p.status +

        (
            p.nama_penyetuju
                ? " | Diproses oleh: " +
                  p.nama_penyetuju
                : ""
        ) +

        (
            p.catatan
                ? " | Catatan: " + p.catatan
                : ""
        )
    );

    ppEl("ppModal").classList.add("show");

    document.body.style.overflow = "hidden";

    ppEl("ppModal").querySelector("button").focus();
}

function ppTutup() {

    ppEl("ppModal").classList.remove("show");

    ppEl("ppFoto").removeAttribute("src");

    document.body.style.overflow = ppOverflow;

    if (ppFokus) {
        ppFokus.focus();
    }
}

function ppValidasiTolak() {

    if (
        ppEl("ppCatatan").value.trim() === ""
    ) {

        alert("Alasan penolakan wajib diisi.");

        ppEl("ppCatatan").focus();

        return false;
    }

    return confirm(
        "Tolak pengajuan perubahan profil ini?"
    );
}

ppEl("ppModal").addEventListener(
    "click",
    function(e) {

        if (e.target === this) {
            ppTutup();
        }
    }
);

document.addEventListener(
    "keydown",
    function(e) {

        if (
            e.key === "Escape" &&
            ppEl("ppModal").classList.contains("show")
        ) {
            ppTutup();
        }
    }
);

</script>

</body>
</html>
