<?php
/*
========================================================
 SIGATRA V2 - DATA USER
 SIDEBAR, TOPBAR DAN POPUP LOGOUT GLOBAL
========================================================
*/

require_once __DIR__ . "/hak_akses.php";

wajibAkses("data_user", "lihat");

$akunLogin = wajibLogin();
$adminUtama = adminUtama();

function aman($nilai)
{
    return htmlspecialchars(
        (string)$nilai,
        ENT_QUOTES,
        "UTF-8"
    );
}

/* =====================================================
   TOKEN KEAMANAN
===================================================== */

if (empty($_SESSION["csrf_data_user"])) {
    $_SESSION["csrf_data_user"] =
        bin2hex(random_bytes(32));
}

$csrf = $_SESSION["csrf_data_user"];

$error = "";

$sukses = $_SESSION["pesan_data_user"] ?? "";

$passwordBaru =
    $_SESSION["password_baru_user"] ?? null;

unset(
    $_SESSION["pesan_data_user"],
    $_SESSION["password_baru_user"]
);

/* =====================================================
   DATA ROLE
===================================================== */

$roles = $db->query("
    SELECT id_role, nama_role
    FROM roles
    ORDER BY id_role
")->fetchAll();

/* =====================================================
   PROSES DATA USER
===================================================== */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    try {

        if (!hash_equals(
            $csrf,
            (string)($_POST["csrf"] ?? "")
        )) {
            throw new RuntimeException(
                "Token keamanan tidak valid."
            );
        }

        $aksi = (string)($_POST["aksi"] ?? "");

        $id = (int)($_POST["id"] ?? 0);

        if (!in_array(
            $aksi,
            ["tambah", "edit", "status", "reset", "hapus"],
            true
        )) {
            throw new RuntimeException(
                "Aksi tidak valid."
            );
        }

        $izinAksi =
            $aksi === "tambah" ? "tambah" : ($aksi === "hapus" ? "hapus" : "edit");

        if (!bolehAkses(
            "data_user",
            $izinAksi
        )) {
            throw new RuntimeException(
                "Anda tidak memiliki izin."
            );
        }

        $db->beginTransaction();

        /* KUNCI AKUN ADMIN UTAMA */

        $db->query("
            SELECT id
            FROM users
            WHERE id_user = 'USR0001'
            FOR UPDATE
        ")->fetch();

        /* VALIDASI ADMIN */

        $stmt = $db->prepare("
            SELECT
                id,
                id_user,
                id_role,
                admin_utama,
                status
            FROM users
            WHERE id = ?
            FOR UPDATE
        ");

        $stmt->execute([
            (int)$akunLogin["id"]
        ]);

        $adminSekarang = $stmt->fetch();

        if (
            !$adminSekarang ||
            $adminSekarang["status"] !== "Aktif" ||
            (int)$adminSekarang["id_role"] !== (int)$akunLogin["id_role"]
        ) {
            throw new RuntimeException(
                "Identitas admin tidak valid."
            );
        }

        if (!bolehAkses("data_user",$izinAksi)) throw new RuntimeException("Hak akses tidak berlaku lagi.");
        $utamaSekarang = (
            $adminSekarang["id_user"] === "USR0001" &&
            (int)$adminSekarang["admin_utama"] === 1
        );

        $target = null;

        if ($aksi !== "tambah") {

            $stmt = $db->prepare("
                SELECT *
                FROM users
                WHERE id = ?
                FOR UPDATE
            ");

            $stmt->execute([$id]);

            $target = $stmt->fetch();

            if (!$target) {
                throw new RuntimeException(
                    "Akun tidak ditemukan."
                );
            }

            if (!sigBisaKelolaAkun($target)) { throw new RuntimeException("Akun terlindungi atau memiliki hak akses lebih tinggi."); }
        }

        /* =============================================
           TAMBAH DAN EDIT USER
        ============================================= */

        if (
            $aksi === "tambah" ||
            $aksi === "edit"
        ) {

            $nama = trim(
                (string)($_POST["nama"] ?? "")
            );

            $username = trim(
                (string)($_POST["username"] ?? "")
            );

            $idRole = (int)(
                $_POST["id_role"] ?? 0
            );

            $email = trim(
                (string)($_POST["email"] ?? "")
            );

            $nip = trim(
                (string)($_POST["nip"] ?? "")
            );

            $password = (string)(
                $_POST["password"] ?? ""
            );

            if (
                $nama === "" ||
                mb_strlen($nama, "UTF-8") > 150
            ) {
                throw new RuntimeException(
                    "Nama lengkap tidak valid."
                );
            }

            if (!preg_match(
                '/^[A-Za-z0-9_.-]{3,100}$/',
                $username
            )) {
                throw new RuntimeException(
                    "Username minimal 3 karakter dan tanpa spasi."
                );
            }

            if (!in_array(
                $idRole,
                [1, 2, 3, 4],
                true
            )) {
                throw new RuntimeException(
                    "Role tidak valid."
                );
            }

            if ((!$target || (int)$target["id_role"] !== $idRole) && !sigBisaKelolaAkun(["id_role"=>$idRole],true)) { throw new RuntimeException("Role memiliki hak akses default di luar kewenangan Anda."); }

            if (
                $email !== "" &&
                (
                    strlen($email) > 150 ||
                    !filter_var(
                        $email,
                        FILTER_VALIDATE_EMAIL
                    )
                )
            ) {
                throw new RuntimeException(
                    "Email tidak valid."
                );
            }

            if (strlen($nip) > 50) {
                throw new RuntimeException(
                    "NIP terlalu panjang."
                );
            }

            if (
                $aksi === "tambah" ||
                $password !== ""
            ) {

                if (
                    strlen($password) < 10 ||
                    strlen($password) > 72 ||
                    strpos($password, "\0") !== false
                ) {
                    throw new RuntimeException(
                        "Password harus 10-72 byte."
                    );
                }
            }

            /* CEK USERNAME */

            $stmt = $db->prepare("
                SELECT COUNT(*)
                FROM users
                WHERE username = ?
                AND id <> ?
            ");

            $stmt->execute([
                $username,
                $aksi === "tambah" ? 0 : $id
            ]);

            if ((int)$stmt->fetchColumn() > 0) {
                throw new RuntimeException(
                    "Username sudah digunakan."
                );
            }

            /* TAMBAH USER */

            if ($aksi === "tambah") {

                $kodeSementara =
                    "TMP" .
                    bin2hex(random_bytes(8));

                $stmt = $db->prepare("
                    INSERT INTO users (
                        id_user,
                        nama_lengkap,
                        username,
                        password_hash,
                        id_role,
                        admin_utama,
                        email,
                        nip,
                        status
                    )
                    VALUES (
                        ?, ?, ?, ?, ?, 0, ?, ?, 'Aktif'
                    )
                ");

                $stmt->execute([
                    $kodeSementara,
                    $nama,
                    $username,

                    password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    ),

                    $idRole,
                    $email,
                    $nip
                ]);

                $idBaru =
                    (int)$db->lastInsertId();

                $kodeBaru = "USR" . str_pad(
                    (string)$idBaru,
                    4,
                    "0",
                    STR_PAD_LEFT
                );

                $stmt = $db->prepare("
                    UPDATE users
                    SET id_user = ?
                    WHERE id = ?
                ");

                $stmt->execute([
                    $kodeBaru,
                    $idBaru
                ]);

                $pesan =
                    "Akun pengguna berhasil ditambahkan.";

            } else {

                /* EDIT USER */

                if (
                    $target["id_user"] === "USR0001" &&
                    $idRole !== 1
                ) {
                    throw new RuntimeException(
                        "Role Admin Utama tidak boleh diubah."
                    );
                }

                if (
                    $id === (int)$akunLogin["id"] &&
                    $idRole !==
                        (int)$akunLogin["id_role"]
                ) {
                    throw new RuntimeException(
                        "Anda tidak boleh mengganti role sendiri."
                    );
                }

                if ((int)$target["id_role"] === 4 && $idRole !== 4) {
                    $cekPJ = $db->prepare("SELECT id FROM penanggung_jawab WHERE id_user = ? LIMIT 1 FOR UPDATE");
                    $cekPJ->execute([$id]);
                    if ($cekPJ->fetch()) {
                        throw new RuntimeException("Lepaskan hubungan akun dengan Data Penanggung Jawab melalui persetujuan Sekjur sebelum mengganti role.");
                    }
                }

                $sql = "
                    UPDATE users
                    SET
                        nama_lengkap = ?,
                        username = ?,
                        id_role = ?,
                        email = ?,
                        nip = ?
                ";

                $params = [
                    $nama,
                    $username,
                    $idRole,
                    $email,
                    $nip
                ];

                if ($password !== "") {

                    $sql .= ", password_hash = ?";

                    $params[] = password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    );
                }

                $sql .= " WHERE id = ?";

                $params[] = $id;

                $stmt = $db->prepare($sql);

                $stmt->execute($params);

                /* RESET PERMISSION JIKA ROLE BERUBAH */

                if (
                    (int)$target["id_role"] !== $idRole
                ) {

                    $stmt = $db->prepare("
                        DELETE FROM user_permissions
                        WHERE id_user = ?
                    ");

                    $stmt->execute([$id]);
                }

                $pesan =
                    "Data pengguna berhasil diperbarui.";
            }
        }

        /* =============================================
           AKTIF DAN NONAKTIF
        ============================================= */

        if ($aksi === "status") {

            if (
                $target["id_user"] === "USR0001" ||
                (int)$target["admin_utama"] === 1
            ) {
                throw new RuntimeException(
                    "Admin Utama tidak dapat dinonaktifkan."
                );
            }

            if ($id === (int)$akunLogin["id"]) {
                throw new RuntimeException(
                    "Tidak dapat menonaktifkan akun sendiri."
                );
            }

            if ($target["status"] === "Aktif" && (int)$target["id_role"] === 4) {
                $cekPJ = $db->prepare("SELECT p.id FROM penugasan_ruangan p JOIN penanggung_jawab pj ON pj.id=p.id_pj WHERE pj.id_user=? AND p.status IN ('Aktif','Menunggu') LIMIT 1 FOR UPDATE");
                $cekPJ->execute([$id]);
                if ($cekPJ->fetch()) {
                    throw new RuntimeException("Selesaikan atau pindahkan penugasan ruangan PJ melalui persetujuan Sekjur sebelum menonaktifkan akun.");
                }
            }

            $statusBaru =
                $target["status"] === "Aktif"
                    ? "Nonaktif"
                    : "Aktif";

            $stmt = $db->prepare("
                UPDATE users
                SET status = ?
                WHERE id = ?
            ");

            $stmt->execute([
                $statusBaru,
                $id
            ]);

            $pesan =
                "Status akun berhasil diperbarui.";
        }

        /* =============================================
           RESET PASSWORD
        ============================================= */

        if ($aksi === "reset") {

            $passwordAcak =
                bin2hex(random_bytes(10));

            $stmt = $db->prepare("
                UPDATE users
                SET password_hash = ?
                WHERE id = ?
            ");

            $stmt->execute([

                password_hash(
                    $passwordAcak,
                    PASSWORD_DEFAULT
                ),

                $id
            ]);

            $pesan =
                "Password berhasil direset.";
        }

        /* HAPUS PERMANEN - hanya akun tanpa riwayat */
        if ($aksi === "hapus") {
            if ($id === (int)$akunLogin["id"] ||
                $target["id_user"] === "USR0001" || (int)$target["admin_utama"] === 1) {
                throw new RuntimeException("Akun ini tidak boleh dihapus.");
            }
            if ($target["status"] !== "Nonaktif") {
                throw new RuntimeException("Nonaktifkan akun terlebih dahulu sebelum menghapus permanen.");
            }
            // Periksa seluruh FK menuju users, termasuk FK CASCADE/SET NULL.
            $refs = $db->query("SELECT TABLE_SCHEMA, TABLE_NAME, COLUMN_NAME, REFERENCED_COLUMN_NAME
                FROM information_schema.KEY_COLUMN_USAGE
                WHERE REFERENCED_TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = 'users'")->fetchAll(PDO::FETCH_ASSOC);
            $quote = static function($v) { return '`' . str_replace('`', '``', $v) . '`'; };
            foreach ($refs as $ref) {
                if ($ref['TABLE_SCHEMA'] === $db->query('SELECT DATABASE()')->fetchColumn() &&
                    $ref['TABLE_NAME'] === 'user_permissions' && $ref['COLUMN_NAME'] === 'id_user') continue;
                $col = $ref['REFERENCED_COLUMN_NAME'];
                if (!array_key_exists($col, $target)) throw new RuntimeException('Relasi akun tidak dapat diverifikasi.');
                $q = $db->prepare('SELECT 1 FROM '.$quote($ref['TABLE_SCHEMA']).'.'.$quote($ref['TABLE_NAME']).
                    ' WHERE '.$quote($ref['COLUMN_NAME']).' = ? LIMIT 1 FOR UPDATE');
                $q->execute([$target[$col]]);
                if ($q->fetchColumn()) throw new RuntimeException('Akun memiliki riwayat atau relasi data. Akun hanya boleh dinonaktifkan.');
            }
            // Referensi akun PJ juga dapat tersimpan di JSON pengajuan (bukan FK).
            $q = $db->query('SELECT data_baru FROM pengajuan_pj FOR UPDATE');
            foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $json) {
                $dataPJ = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
                if (!is_array($dataPJ)) throw new RuntimeException('Riwayat PJ tidak dapat diverifikasi.');
                if ((int)($dataPJ['id_user'] ?? 0) === $id) throw new RuntimeException('Akun terkait riwayat pengajuan PJ. Akun hanya boleh dinonaktifkan.');
            }
            $stmt = $db->prepare('DELETE FROM user_permissions WHERE id_user = ?');
            $stmt->execute([$id]);
            $stmt = $db->prepare("DELETE FROM users WHERE id = ? AND status = 'Nonaktif' AND admin_utama = 0 AND id_user <> 'USR0001'");
            $stmt->execute([$id]);
            if ($stmt->rowCount() !== 1) throw new RuntimeException('Akun gagal dihapus.');
            $pesan = 'Akun tanpa riwayat berhasil dihapus permanen.';
        }

        $db->commit();
        $_SESSION["csrf_data_user"] = bin2hex(random_bytes(32));

        if ($aksi === "reset") {

            $_SESSION["password_baru_user"] = [
                "username" => $target["username"],
                "password" => $passwordAcak
            ];
        }

        $_SESSION["pesan_data_user"] = $pesan;

        header("Location: data_user.php");

        exit;

    } catch (Throwable $e) {

        if ($db->inTransaction()) {
            $db->rollBack();
        }

        if ($e instanceof PDOException) {

            error_log($e->getMessage());

            $error =
                "Data gagal disimpan. Periksa kembali isian.";

        } elseif ($e instanceof RuntimeException) {

            $error = $e->getMessage();

        } else {

            error_log($e->getMessage());

            $error = "Terjadi kesalahan sistem.";
        }
    }
}

/* =====================================================
   SEARCH DAN FILTER
===================================================== */

$filterRole = (int)(
    $_GET["role"] ?? 0
);

$filterStatus = (string)(
    $_GET["status"] ?? ""
);

$sql = "
    SELECT
        u.id,
        u.id_user,
        u.nama_lengkap,
        u.username,
        u.id_role,
        u.admin_utama,
        u.email,
        u.nip,
        u.status,
        u.created_at,
        r.nama_role

    FROM users u

    INNER JOIN roles r
        ON r.id_role = u.id_role

    WHERE 1 = 1
";

$params = [];



if ($filterRole > 0) {

    $sql .= " AND u.id_role = ?";

    $params[] = $filterRole;
}

if (in_array(
    $filterStatus,
    ["Aktif", "Nonaktif"],
    true
)) {

    $sql .= " AND u.status = ?";

    $params[] = $filterStatus;
}

$sql .= " ORDER BY u.id ASC";

$stmt = $db->prepare($sql);

$stmt->execute($params);

$semuaData = $stmt->fetchAll();

/* =====================================================
   PAGINATION
===================================================== */

$perPage = 10;

$totalFilter = count($semuaData);

$totalHalaman = max(
    1,
    (int)ceil($totalFilter / $perPage)
);

$page = max(
    1,
    min(
        (int)($_GET["page"] ?? 1),
        $totalHalaman
    )
);

$offset = ($page - 1) * $perPage;

$data = array_slice(
    $semuaData,
    $offset,
    $perPage
);

function linkHalaman($nomor)
{
    $query = $_GET;
    unset($query["cari"]);

    $query["page"] = $nomor;

    return "data_user.php?" .
        http_build_query($query);
}

/* =====================================================
   STATISTIK AKUN
===================================================== */

$total = (int)$db->query("
    SELECT COUNT(*)
    FROM users
")->fetchColumn();

$aktif = (int)$db->query("
    SELECT COUNT(*)
    FROM users
    WHERE status = 'Aktif'
")->fetchColumn();

$nonaktif = $total - $aktif;

$bisaTambah = bolehAkses(
    "data_user",
    "tambah"
);

$bisaEdit = bolehAkses(
    "data_user",
    "edit"
);

/* =====================================================
   IKON SVG DATA USER
===================================================== */

function duIcon($nama)
{
    $icons = [

        "user" =>
            '<circle cx="12" cy="8" r="4"/>
             <path d="M4 22v-3a8 8 0 0 1 16 0v3"/>',

        "edit" =>
            '<path d="m16 3 5 5-12 12-6 1 1-6z"/>
             <path d="m13 6 5 5"/>',

        "trash" => '<path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/>',

        "key" =>
            '<circle cx="8" cy="8" r="5"/>
             <path d="m12 12 9 9m-5-5 3-3"/>',

        "lock" =>
            '<rect x="4" y="10" width="16" height="11" rx="2"/>
             <path d="M8 10V7a4 4 0 0 1 8 0v3"/>
             <path d="M12 14v3"/>',

        "unlock" =>
            '<rect x="4" y="10" width="16" height="11" rx="2"/>
             <path d="M8 10V7a4 4 0 0 1 8 0"/>
             <path d="M12 14v3"/>',

        "plus" =>
            '<path d="M12 5v14M5 12h14"/>',

        "search" =>
            '<circle cx="10" cy="10" r="6"/>
             <path d="m15 15 6 6"/>',

        "copy" =>
            '<rect x="8" y="8" width="12" height="12" rx="2"/>
             <path d="M16 8V4H4v12h4"/>'
    ];

    return '<svg viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="1.8"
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

<title>Data User | SIGATRA</title>

<style>

/* =====================================================
   TEMA SIGATRA
===================================================== */

:root {
    --marun: #710D3D;
    --dark: #4C1035;
    --pink: #FC789A;
    --soft: #FFF0F3;
    --background: #FFF8FA;
    --border: #E4A7BD;
    --shadow: 0 4px 14px rgba(76,16,53,.08);
}

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: Arial, Helvetica, sans-serif;
    background: var(--background);
    color: var(--dark);
}

button,
input,
select {
    font-family: inherit;
}

button {
    cursor: pointer;
}

[hidden] {
    display: none !important;
}

/* KONTEN UTAMA */

.du-main {
    margin-left: 245px;
    padding: 22px 25px;
    min-height: 100vh;
}

/* JUDUL HALAMAN */

.du-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 22px;
}

.du-heading h1 {
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 0 0 7px;
    color: var(--marun);
    font-size: 26px;
}

.du-heading h1 svg {
    width: 28px;
    height: 28px;
}

.du-heading p {
    margin: 0;
    font-size: 12px;
    color: #97657D;
}

/* TOMBOL */

.du-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    border: none;
    border-radius: 9px;
    padding: 12px 16px;
    color: white;
    background: linear-gradient(
        120deg,
        #D7296C,
        #710D3D
    );
    font-weight: bold;
    font-size: 12px;
    text-decoration: none;
    text-align: center;
    white-space: nowrap;
}

.du-btn svg {
    width: 16px;
    height: 16px;
}

.du-btn-light {
    background: white;
    border: 1px solid var(--border);
    color: var(--marun);
}

.du-btn:hover {
    filter: brightness(.95);
}

/* STATISTIK */

.du-stats {
    display: grid;
    grid-template-columns: repeat(3,minmax(0,1fr));
    gap: 14px;
    margin-bottom: 20px;
}

.du-stat {
    padding: 19px;
    background: white;
    border: 1px solid var(--border);
    border-radius: 14px;
    box-shadow: var(--shadow);
}

.du-stat span {
    display: block;
    font-size: 12px;
    color: #97657D;
    margin-bottom: 8px;
}

.du-stat strong {
    font-size: 27px;
    color: var(--marun);
}

/* FILTER DAN INPUT */

.du-input,
.du-select {
    width: 100%;
    height: 42px;
    padding: 9px 12px;
    background: white;
    border: 1px solid var(--border);
    border-radius: 8px;
    outline: none;
    color: var(--dark);
    font-size: 12px;
}

.du-input:focus,
.du-select:focus {
    border-color: var(--marun);
}

.du-filter {
    display: grid;
    grid-template-columns: minmax(0,1fr) minmax(0,1fr) auto auto;

    align-items: end;
    gap: 12px;
    padding: 17px;

    background: var(--soft);

    border: 1px solid var(--border);
    border-radius: 14px;

    margin-bottom: 20px;
}

.du-field label {
    display: block;
    margin-bottom: 7px;
    font-size: 12px;
    font-weight: bold;
    color: var(--marun);
}

/* TABEL */

.du-table-wrap {
    overflow-x: auto;
    background: white;
    border: 1px solid var(--border);
    border-radius: 13px;
    box-shadow: var(--shadow);
}

.du-table {
    width: 100%;
    min-width: 970px;
    border-collapse: collapse;
    font-size: 12px;
}

.du-table th,
.du-table td {
    padding: 14px 12px;
    border: 1px solid var(--border);
    text-align: left;
    vertical-align: middle;
}

.du-table th {
    background: #FADCE7;
    color: var(--marun);
    white-space: nowrap;
}

.du-table tbody tr:nth-child(even) {
    background: #FFF8FA;
}

.du-table tbody tr:hover {
    background: #FFF0F3;
}

.du-badge {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: bold;
    background: #FFE0E9;
    color: #A02051;
    white-space: nowrap;
}

.du-badge.aktif {
    background: #DDF5E9;
    color: #187451;
}

.du-badge.utama {
    background: #F5E5FF;
    color: #710D3D;
    margin-top: 6px;
}

.du-actions {
    display: flex;
    align-items: center;
    gap: 6px;
}

.du-action {
    width: 35px;
    height: 35px;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 7px;
    background: #FFF0F3;
    border: 1px solid var(--border);
    border-radius: 7px;
    color: var(--marun);
}

.du-action svg {
    width: 17px;
    height: 17px;
}

.du-action:hover {
    background: #FFD7E5;
}

/* PESAN */

.du-alert {
    padding: 14px;
    margin-bottom: 18px;
    border-radius: 10px;
    background: #DDF5E9;
    border: 1px solid #A6DCC0;
    color: #187451;
    font-size: 13px;
}

.du-alert.error {
    background: #FFE0E9;
    border-color: var(--pink);
    color: #A02051;
}

.du-password-card {
    background: var(--soft);
    border: 1px solid var(--pink);
    border-radius: 12px;
    padding: 17px;
    margin-bottom: 20px;
    font-size: 13px;
}

.du-password-card code {
    background: white;
    border: 1px solid var(--border);
    border-radius: 6px;
    padding: 6px 9px;
    display: inline-block;
    user-select: all;
    overflow-wrap: anywhere;
}

/* PAGINATION */

.du-bottom {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-top: 18px;
    font-size: 12px;
    color: #97657D;
}

.du-pages {
    display: flex;
    flex-wrap: wrap;
    gap: 5px;
}

.du-pages a {
    padding: 8px 11px;
    color: var(--marun);
    border: 1px solid var(--border);
    border-radius: 6px;
    background: white;
    text-decoration: none;
}

.du-pages a.active {
    background: var(--marun);
    color: white;
}

/* POPUP TAMBAH DAN EDIT */

.du-overlay {
    display: none;
    position: fixed;
    inset: 0;
    padding: 20px;
    z-index: 5000;
    background: rgba(50,17,38,.48);
    backdrop-filter: blur(4px);
    -webkit-backdrop-filter: blur(4px);
    align-items: center;
    justify-content: center;
}

.du-overlay.show {
    display: flex;
}

.du-modal {
    width: 650px;
    max-width: 100%;
    max-height: 90vh;
    overflow-y: auto;
    background: white;
    padding: 25px;
    border: 1px solid var(--border);
    border-radius: 17px;
    box-shadow: 0 12px 35px rgba(0,0,0,.2);
}

.du-modal-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 23px;
}

.du-modal-head h2 {
    margin: 0;
    color: var(--marun);
    font-size: 20px;
}

.du-close {
    background: transparent;
    border: none;
    color: var(--marun);
    font-size: 25px;
}

.du-form-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 17px;
}

.du-full {
    grid-column: 1/-1;
}

.du-hint {
    font-size: 11px;
    color: #97657D;
    line-height: 1.6;
}

.du-form-actions {
    display: flex;
    justify-content: flex-end;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 12px;
}

/* POPUP KONFIRMASI */

.du-confirm-modal {
    width: 430px;
    text-align: center;
    padding: 30px;
    background: #FFF5F8;
}

.du-confirm-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 75px;
    height: 75px;
    margin: 0 auto 20px;
    background: #FFD7E5;
    color: #710D3D;
    border-radius: 22px;
}

.du-confirm-icon svg {
    width: 38px;
    height: 38px;
}

.du-confirm-modal h2 {
    color: #710D3D;
    font-size: 19px;
}

.du-confirm-modal p {
    color: #710D3D;
    font-size: 14px;
    line-height: 1.6;
}

.du-confirm-buttons {
    display: flex;
    justify-content: center;
    gap: 10px;
    margin-top: 25px;
}

.du-confirm-buttons .du-btn {
    min-width: 110px;
    border-radius: 25px;
}

/* RESPONSIVE */

@media (max-width: 1150px) {

    .du-filter {
        grid-template-columns: 1fr 1fr;
    }

    .du-search-field {
        grid-column: 1/-1;
    }
}

@media (max-width: 800px) {

    .du-main {
        margin-left: 0;
        padding: 20px;
    }

    .du-heading {
        flex-wrap: wrap;
    }
}

@media (max-width: 480px) {

    .du-stats,
    .du-filter,
    .du-form-grid {
        grid-template-columns: 1fr;
    }

    .du-bottom {
        flex-direction: column;
    }
}

</style>

</head>

<body>

<!-- SIDEBAR DAN POPUP LOGOUT GLOBAL -->

<?php require_once __DIR__ . "/sidebar.php"; ?>

<main class="du-main">

    <!-- TOPBAR GLOBAL -->

    <?php require_once __DIR__ . "/topbar.php"; ?>

    <!-- JUDUL -->

    <div class="du-heading">

        <div>

            <h1>

                <?= duIcon("user") ?>

                Data User

            </h1>

            <p>
                Kelola akun pengguna Sistem Informasi
                Inventaris Jurusan Administrasi Niaga.
            </p>

        </div>

        <?php if ($bisaTambah): ?>

            <button
                class="du-btn"
                type="button"
                onclick="duTambahUser()">

                <?= duIcon("plus") ?>

                Tambah Data User

            </button>

        <?php endif; ?>

    </div>

    <!-- PESAN SUKSES -->

    <?php if ($sukses !== ""): ?>

        <div class="du-alert" role="status">

            <?= aman($sukses) ?>

        </div>

    <?php endif; ?>

    <!-- PESAN ERROR -->

    <?php if ($error !== ""): ?>

        <div class="du-alert error" role="alert">

            <?= aman($error) ?>

        </div>

    <?php endif; ?>

    <!-- HASIL RESET PASSWORD -->

    <?php if ($passwordBaru): ?>

        <div class="du-password-card">

            <strong>Password Akun Baru</strong>

            <p>

                Username:

                <code>

                    <?= aman(
                        $passwordBaru["username"]
                    ) ?>

                </code>

            </p>

            <p>

                Password:

                <code id="duPasswordBaru"><?= aman(
                    $passwordBaru["password"]
                ) ?></code>

            </p>

            <button
                type="button"
                class="du-btn"
                onclick="duSalinPassword()">

                <?= duIcon("copy") ?>

                Salin Password

            </button>

            <p class="du-hint">

                Simpan password dengan aman.
                Password hanya ditampilkan satu kali.

            </p>

        </div>

    <?php endif; ?>

    <!-- STATISTIK -->

    <section class="du-stats">

        <div class="du-stat">

            <span>Total Akun</span>

            <strong><?= $total ?></strong>

        </div>

        <div class="du-stat">

            <span>Akun Aktif</span>

            <strong><?= $aktif ?></strong>

        </div>

        <div class="du-stat">

            <span>Akun Nonaktif</span>

            <strong><?= $nonaktif ?></strong>

        </div>

    </section>

    <!-- PENCARIAN DAN FILTER DATA USER -->

    <form class="du-filter" method="get">

        

        <div class="du-field">

            <label for="duFilterRole">Role</label>

            <select
                name="role"
                id="duFilterRole"
                class="du-select">

                <option value="0">

                    Semua Role

                </option>

                <?php foreach ($roles as $r): ?>

                    <option
                        value="<?= (int)$r["id_role"] ?>"
                        <?= $filterRole ===
                            (int)$r["id_role"]
                            ? "selected" : "" ?>>

                        <?= aman($r["nama_role"]) ?>

                    </option>

                <?php endforeach; ?>

            </select>

        </div>

        <div class="du-field">

            <label for="duFilterStatus">

                Status Akun

            </label>

            <select
                name="status"
                id="duFilterStatus"
                class="du-select">

                <option value="">

                    Semua Status

                </option>

                <option value="Aktif"
                    <?= $filterStatus === "Aktif"
                        ? "selected" : "" ?>>

                    Aktif

                </option>

                <option value="Nonaktif"
                    <?= $filterStatus === "Nonaktif"
                        ? "selected" : "" ?>>

                    Nonaktif

                </option>

            </select>

        </div>

        <button class="du-btn" type="submit">

            <?= duIcon("search") ?>

            Filter

        </button>

        <a
            class="du-btn du-btn-light"
            href="data_user.php">

            Reset

        </a>

    </form>

    <!-- TABEL DATA USER -->

    <div class="du-table-wrap">

        <table class="du-table">

            <thead>

                <tr>

                    <th>No.</th>

                    <th>ID User</th>

                    <th>Nama User</th>

                    <th>Username</th>

                    <th>Role</th>

                    <th>Status</th>

                    <th>Tanggal Dibuat</th>

                    <th>Aksi</th>

                </tr>

            </thead>

            <tbody>

            <?php if (!$data): ?>

                <tr>

                    <td colspan="8"
                        style="text-align:center;padding:30px">

                        Tidak ada data pengguna.

                    </td>

                </tr>

            <?php endif; ?>

            <?php foreach ($data as $i => $u): ?>

                <?php

                $utamaTarget = (

                    $u["id_user"] === "USR0001" &&

                    (int)$u["admin_utama"] === 1 &&

                    (int)$u["id_role"] === 1
                );

                $bolehKelola = $bisaEdit && sigBisaKelolaAkun($u);

                $json = aman(json_encode(
                    $u,

                    JSON_UNESCAPED_UNICODE |
                    JSON_HEX_TAG |
                    JSON_HEX_AMP |
                    JSON_HEX_APOS |
                    JSON_HEX_QUOT
                ));

                ?>

                <tr>

                    <td>

                        <?= $offset + $i + 1 ?>

                    </td>

                    <td>

                        <strong>

                            <?= aman($u["id_user"]) ?>

                        </strong>

                    </td>

                    <td>

                        <?= aman($u["nama_lengkap"]) ?>

                    </td>

                    <td>

                        <?= aman($u["username"]) ?>

                    </td>

                    <td>

                        <?= aman($u["nama_role"]) ?>

                        <?php if ($utamaTarget): ?>

                            <br>

                            <span class="du-badge utama">

                                Admin Utama

                            </span>

                        <?php endif; ?>

                    </td>

                    <td>

                        <span class="du-badge <?=
                            $u["status"] === "Aktif"
                                ? "aktif" : ""
                        ?>">

                            <?= aman($u["status"]) ?>

                        </span>

                    </td>

                    <td>

                        <?= date(
                            "d/m/Y",

                            strtotime(
                                $u["created_at"]
                            )
                        ) ?>

                    </td>

                    <td>

                        <?php if ($bolehKelola || (bolehAkses("data_user","hapus") && sigBisaKelolaAkun($u) && !$utamaTarget && $u["status"] === "Nonaktif")): ?>

                            <div class="du-actions">

                                <?php if ($bolehKelola): ?>
                                <!-- EDIT -->

                                <button
                                    type="button"
                                    class="du-action"
                                    title="Edit Data"
                                    aria-label="Edit Data"
                                    data-user="<?= $json ?>"
                                    onclick="duEditUser(this)">

                                    <?= duIcon("edit") ?>

                                </button>

                                <!-- RESET PASSWORD -->

                                <button
                                    type="button"
                                    class="du-action"
                                    title="Reset Password"
                                    aria-label="Reset Password"

                                    data-id="<?=
                                        (int)$u["id"]
                                    ?>"

                                    data-nama="<?= aman(
                                        $u["nama_lengkap"]
                                    ) ?>"

                                    onclick="duResetUser(this)">

                                    <?= duIcon("key") ?>

                                </button>

                                <!-- AKTIF / NONAKTIF -->

                                <?php if (

                                    !$utamaTarget &&

                                    (int)$u["id"] !==
                                    (int)$akunLogin["id"]

                                ): ?>

                                    <button
                                        type="button"
                                        class="du-action"
                                        title="Aktif / Nonaktif"
                                        aria-label="Ubah status akun"

                                        data-id="<?=
                                            (int)$u["id"]
                                        ?>"

                                        data-nama="<?= aman(
                                            $u["nama_lengkap"]
                                        ) ?>"

                                        data-status="<?= aman(
                                            $u["status"]
                                        ) ?>"

                                        onclick="duStatusUser(this)">

                                        <?= duIcon(

                                            $u["status"] === "Aktif"

                                                ? "lock"

                                                : "unlock"
                                        ) ?>

                                    </button>

                                <?php endif; ?>

                            <?php endif; ?>

                                <?php if (bolehAkses("data_user","hapus") && sigBisaKelolaAkun($u) && !$utamaTarget && (int)$u['admin_utama'] === 0 && $u['id_user'] !== 'USR0001' && $u['status'] === 'Nonaktif'): ?>
                                    <button type="button" class="du-action" style="color:#A02051" title="Hapus Permanen" aria-label="Hapus Permanen" data-id="<?= (int)$u['id'] ?>" data-nama="<?= aman($u['nama_lengkap']) ?>" onclick="duHapusUser(this)"><?= duIcon('trash') ?></button>
                                <?php endif; ?>
</div>

                        <?php else: ?>

                            <span class="du-hint">

                                Akses terbatas

                            </span>

                        <?php endif; ?>

                    </td>

                </tr>

            <?php endforeach; ?>

            </tbody>

        </table>

    </div>

    <!-- PAGINATION -->

    <div class="du-bottom">

        <span>

            Menampilkan <?= count($data) ?>

            dari <?= $totalFilter ?> akun

        </span>

        <div class="du-pages">

            <?php for (
                $n = 1;
                $n <= $totalHalaman;
                $n++
            ): ?>

                <a

                    href="<?= aman(
                        linkHalaman($n)
                    ) ?>"

                    class="<?= $n === $page
                        ? "active" : "" ?>">

                    <?= $n ?>

                </a>

            <?php endfor; ?>

        </div>

    </div>

</main>

<!-- ==================================================
     POPUP TAMBAH DAN EDIT DATA USER
=================================================== -->

<div class="du-overlay"
     id="duModalUser">

    <div class="du-modal"
         role="dialog"
         aria-modal="true"
         aria-labelledby="duJudulModal">

        <div class="du-modal-head">

            <h2 id="duJudulModal">

                Tambah Data User

            </h2>

            <button
                type="button"
                class="du-close"
                aria-label="Tutup"
                onclick="duTutup('duModalUser')">

                &times;

            </button>

        </div>

        <form method="post"
              class="du-form-grid"
              id="duFormUser">

            <input
                type="hidden"
                name="csrf"
                value="<?= aman($csrf) ?>">

            <input
                type="hidden"
                name="aksi"
                id="duAksi"
                value="tambah">

            <input
                type="hidden"
                name="id"
                id="duIdUser"
                value="0">

            <!-- NAMA LENGKAP -->

            <div class="du-field du-full">

                <label for="duNama">

                    Nama Lengkap *

                </label>

                <input
                    type="text"
                    class="du-input"
                    name="nama"
                    id="duNama"
                    maxlength="150"
                    required>

            </div>

            <!-- USERNAME -->

            <div class="du-field">

                <label for="duUsername">

                    Username *

                </label>

                <input
                    type="text"
                    class="du-input"
                    name="username"
                    id="duUsername"
                    minlength="3"
                    maxlength="100"
                    autocomplete="off"
                    required>

            </div>

            <!-- ROLE -->

            <div class="du-field">

                <label for="duIdRole">

                    Role *

                </label>

                <select
                    name="id_role"
                    id="duIdRole"
                    class="du-select"
                    required>

                    <option value="">

                        Pilih Role

                    </option>

                    <?php foreach ($roles as $r): ?>

                        

                        <option value="<?=
                            (int)$r["id_role"]
                        ?>">

                            <?= aman($r["nama_role"]) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <!-- EMAIL -->

            <div class="du-field">

                <label for="duEmail">

                    Email

                </label>

                <input
                    type="email"
                    class="du-input"
                    name="email"
                    id="duEmail"
                    maxlength="150">

            </div>

            <!-- NIP -->

            <div class="du-field">

                <label for="duNip">

                    NIP

                </label>

                <input
                    type="text"
                    class="du-input"
                    name="nip"
                    id="duNip"
                    maxlength="50">

            </div>

            <!-- PASSWORD -->

            <div class="du-field du-full">

                <label
                    for="duPassword"
                    id="duLabelPassword">

                    Password *

                </label>

                <input
                    type="password"
                    class="du-input"
                    name="password"
                    id="duPassword"
                    minlength="10"
                    maxlength="72"
                    autocomplete="new-password">

                <p class="du-hint">

                    Minimal 10 karakter.
                    Username tidak boleh menggunakan spasi.
                    Kosongkan password saat edit apabila
                    password tidak ingin diganti.

                </p>

            </div>

            <div class="du-form-actions du-full">

                <button
                    type="button"
                    class="du-btn du-btn-light"
                    onclick="duTutup('duModalUser')">

                    Batal

                </button>

                <button
                    type="submit"
                    class="du-btn">

                    Simpan Data User

                </button>

            </div>

        </form>

    </div>

</div>

<!-- ==================================================
     POPUP RESET PASSWORD DAN STATUS
=================================================== -->

<div class="du-overlay"
     id="duModalConfirm">

    <div class="du-modal du-confirm-modal"
         role="dialog"
         aria-modal="true"
         aria-labelledby="duConfirmTitle">

        <div class="du-confirm-icon"
             id="duConfirmIcon">

            <?= duIcon("key") ?>

        </div>

        <h2 id="duConfirmTitle">

            Konfirmasi

        </h2>

        <p id="duConfirmMessage"></p>

        <form method="post"
              id="duFormAksi">

            <input
                type="hidden"
                name="csrf"
                value="<?= aman($csrf) ?>">

            <input
                type="hidden"
                name="aksi"
                id="duAksiCepat">

            <input
                type="hidden"
                name="id"
                id="duIdCepat">

            <div class="du-confirm-buttons">

                <button
                    type="button"
                    class="du-btn du-btn-light"
                    onclick="duTutup('duModalConfirm')">

                    Tidak

                </button>

                <button
                    type="submit"
                    class="du-btn">

                    Iya

                </button>

            </div>

        </form>

    </div>

</div>

<!-- ==================================================
     JAVASCRIPT DATA USER
=================================================== -->

<script>

function duEl(id) {

    return document.getElementById(id);
}

let duFocusSebelum = null;
let duOverflowSebelum = "";

function duBuka(id) {

    duFocusSebelum =
        document.activeElement;

    duOverflowSebelum =
        document.body.style.overflow;

    duEl(id).classList.add("show");

    document.body.style.overflow =
        "hidden";

    const fokus = duEl(id).querySelector(
        'button, input:not([type="hidden"])'
    );

    if (fokus) {
        fokus.focus();
    }
}

function duTutup(id) {

    duEl(id).classList.remove("show");

    document.body.style.overflow =
        duOverflowSebelum;

    if (duFocusSebelum) {
        duFocusSebelum.focus();
    }
}

/* TAMBAH USER */

function duTambahUser() {

    duEl("duFormUser").reset();

    duEl("duJudulModal").textContent =
        "Tambah Data User";

    duEl("duAksi").value = "tambah";

    duEl("duIdUser").value = "0";

    duEl("duPassword").required = true;

    duEl("duLabelPassword").textContent =
        "Password *";

    duBuka("duModalUser");

    duEl("duNama").focus();
}

/* EDIT USER */

function duEditUser(button) {

    const user = JSON.parse(
        button.dataset.user
    );

    duEl("duFormUser").reset();

    duEl("duJudulModal").textContent =
        "Edit Data User";

    duEl("duAksi").value = "edit";

    duEl("duIdUser").value = user.id;

    duEl("duNama").value =
        user.nama_lengkap;

    duEl("duUsername").value =
        user.username;

    duEl("duIdRole").value =
        user.id_role;

    duEl("duEmail").value =
        user.email || "";

    duEl("duNip").value =
        user.nip || "";

    duEl("duPassword").value = "";

    duEl("duPassword").required = false;

    duEl("duLabelPassword").textContent =
        "Password Baru (Opsional)";

    duBuka("duModalUser");

    duEl("duNama").focus();
}

/* RESET PASSWORD */

function duHapusUser(button) {
    duEl("duConfirmTitle").textContent = "Hapus Permanen Akun";
    duEl("duConfirmMessage").textContent = "Hapus akun " + button.dataset.nama + " secara permanen? Tindakan ini tidak dapat dibatalkan. Akun dengan riwayat atau relasi akan ditolak.";
    duEl("duConfirmIcon").innerHTML = <?= json_encode(duIcon("trash")) ?>;
    duEl("duAksiCepat").value = "hapus";
    duEl("duIdCepat").value = button.dataset.id;
    duBuka("duModalConfirm");
}

function duResetUser(button) {

    duEl("duConfirmTitle").textContent =
        "Reset Password";

    duEl("duConfirmMessage").textContent =

        "Apakah Anda yakin ingin mereset " +
        "password akun " +
        button.dataset.nama + "?";

    duEl("duConfirmIcon").innerHTML =
        <?= json_encode(duIcon("key")) ?>;

    duEl("duAksiCepat").value =
        "reset";

    duEl("duIdCepat").value =
        button.dataset.id;

    duBuka("duModalConfirm");
}

/* AKTIF / NONAKTIF */

function duStatusUser(button) {

    const nonaktifkan =
        button.dataset.status === "Aktif";

    duEl("duConfirmTitle").textContent =

        nonaktifkan

            ? "Nonaktifkan Akun"

            : "Aktifkan Akun";

    duEl("duConfirmMessage").textContent =

        "Apakah Anda yakin ingin " +

        (
            nonaktifkan

                ? "menonaktifkan"

                : "mengaktifkan"
        ) +

        " akun " +

        button.dataset.nama + "?";

    duEl("duConfirmIcon").innerHTML =

        nonaktifkan

            ? <?= json_encode(duIcon("lock")) ?>

            : <?= json_encode(duIcon("unlock")) ?>;

    duEl("duAksiCepat").value =
        "status";

    duEl("duIdCepat").value =
        button.dataset.id;

    duBuka("duModalConfirm");
}

/* SALIN PASSWORD */

async function duSalinPassword() {

    const password =
        duEl("duPasswordBaru").textContent;

    try {

        await navigator.clipboard.writeText(
            password
        );

        alert("Password berhasil disalin.");

    } catch (error) {

        alert(
            "Silakan salin password secara manual."
        );
    }
}

/* TUTUP POPUP SAAT KLIK DI LUAR */

document.querySelectorAll(
    ".du-overlay"
).forEach(function(modal) {

    modal.addEventListener(
        "click",
        function(e) {

            if (e.target === modal) {

                duTutup(modal.id);
            }
        }
    );
});

/* TUTUP POPUP DENGAN ESC */

document.addEventListener(
    "keydown",
    function(e) {

        const modal =
            document.querySelector(
                ".du-overlay.show"
            );

        if (!modal) return;

        if (e.key === "Escape") {

            duTutup(modal.id);
        }

        if (e.key === "Tab") {

            const focusable = Array.from(
                modal.querySelectorAll(
                    'button, input:not([type="hidden"]), select'
                )
            ).filter(function(item) {

                return !item.disabled &&
                    item.getClientRects().length > 0;
            });

            if (!focusable.length) return;

            const first = focusable[0];

            const last =
                focusable[focusable.length - 1];

            if (
                e.shiftKey &&
                document.activeElement === first
            ) {

                e.preventDefault();

                last.focus();

            } else if (
                !e.shiftKey &&
                document.activeElement === last
            ) {

                e.preventDefault();

                first.focus();
            }
        }
    }
);

</script>

</body>
</html>
