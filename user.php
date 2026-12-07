<?php
/*
==================================================
 SIGATRA V2 - PENGATURAN HAK AKSES USER
==================================================
*/

require_once __DIR__ . "/hak_akses.php";

wajibAkses("user", "lihat");

$akunLogin = wajibLogin();

function aman($nilai)
{
    return htmlspecialchars(
        (string)$nilai,
        ENT_QUOTES,
        "UTF-8"
    );
}

if (empty($_SESSION["csrf_permission"])) {
    $_SESSION["csrf_permission"] =
        bin2hex(random_bytes(32));
}

$csrf = $_SESSION["csrf_permission"];

$error = "";

$sukses = $_SESSION["pesan_permission"] ?? "";

unset($_SESSION["pesan_permission"]);

/* =================================================
   DAFTAR AKSI
================================================= */

$aksiList = [
    "boleh_lihat"   => "Lihat",
    "boleh_tambah"  => "Tambah",
    "boleh_edit"    => "Edit",
    "boleh_hapus"   => "Hapus",
    "boleh_export"  => "Export",
    "boleh_approve" => "ACC"
];

/* =================================================
   BATAS PERMISSION SETIAP ROLE
================================================= */

function izinDiatur($role, $menu, $aksi)
{
    if (strpos($aksi, 'boleh_') !== 0) return false;
    return in_array((int)$role, [1,2,3,4], true) && $menu !== 'user' && in_array($aksi, ['boleh_lihat','boleh_tambah','boleh_edit','boleh_hapus','boleh_export','boleh_approve'], true);
}

/* =================================================
   AMBIL DAFTAR MENU
================================================= */

$menus = $db->query("
    SELECT *
    FROM menus
    WHERE kode_menu <> 'user'
    ORDER BY CASE grup_menu WHEN 'Inventaris' THEN 1 WHEN 'Transaksi Inventaris' THEN 2 WHEN 'Penanggung Jawab' THEN 3 WHEN 'Pengaturan' THEN 4 ELSE 0 END, urutan ASC
")->fetchAll();

/* =================================================
   AMBIL DAFTAR USER
================================================= */

$users = $db->query("
    SELECT
        u.id,
        u.id_user,
        u.nama_lengkap,
        u.username,
        u.id_role,
        u.status,
        r.nama_role
    FROM users u
    INNER JOIN roles r
        ON r.id_role = u.id_role
    WHERE u.id_user <> 'USR0001'
    AND u.admin_utama = 0
    ORDER BY u.id ASC
")->fetchAll();

$idTerpilih = (int)(
    $_POST["id_user"] ??
    $_GET["id_user"] ??
    0
);

$target = null;

foreach ($users as $u) {

    if ((int)$u["id"] === $idTerpilih) {
        $target = $u;
        break;
    }
}

/* =================================================
   SIMPAN HAK AKSES
================================================= */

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

        if (!adminUtama()) {
            throw new RuntimeException(
                "Hanya Admin Utama yang dapat mengatur hak akses."
            );
        }

        if (!$target) {
            throw new RuntimeException(
                "Pilih akun pengguna terlebih dahulu."
            );
        }

        $aksiForm = (string)(
            $_POST["aksi"] ?? ""
        );

        if (!in_array(
            $aksiForm,
            ["simpan", "reset"],
            true
        )) {
            throw new RuntimeException(
                "Aksi tidak valid."
            );
        }

        $db->beginTransaction();

        // Gunakan urutan penguncian yang sama
        // dengan halaman Data User.

        $stmt = $db->prepare("
            SELECT id
            FROM users
            WHERE id = ?
            AND id_user = 'USR0001'
            AND admin_utama = 1
            AND id_role = 1
            AND status = 'Aktif'
            FOR UPDATE
        ");

        $stmt->execute([
            (int)$akunLogin["id"]
        ]);

        if (!$stmt->fetch()) {
            throw new RuntimeException(
                "Identitas Admin Utama tidak valid."
            );
        }

        $stmt = $db->prepare("
            SELECT id, id_user,
                   id_role, admin_utama
            FROM users
            WHERE id = ?
            FOR UPDATE
        ");

        $stmt->execute([$idTerpilih]);

        $targetDB = $stmt->fetch();

        if (
            !$targetDB ||
            $targetDB["id_user"] === "USR0001" ||
            (int)$targetDB["admin_utama"] === 1 ||
            (int)$targetDB["id_role"] !==
            (int)$target["id_role"]
        ) {
            throw new RuntimeException(
                "Data pengguna berubah. Muat ulang halaman."
            );
        }

        /* =========================================
           RESET KE PERMISSION DEFAULT
        ========================================= */

        $stmt = $db->prepare("
            DELETE FROM user_permissions
            WHERE id_user = ?
        ");

        $stmt->execute([$idTerpilih]);

        if ($aksiForm === "simpan") {

            $role = (int)$targetDB["id_role"];

            $input = $_POST["izin"] ?? [];

            if (!is_array($input)) {
                throw new RuntimeException(
                    "Format permission tidak valid."
                );
            }

            $stmtInsert = $db->prepare("
                INSERT INTO user_permissions (
                    id_user,
                    id_menu,
                    boleh_lihat,
                    boleh_tambah,
                    boleh_edit,
                    boleh_hapus,
                    boleh_export,
                    boleh_approve
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");

            foreach ($menus as $m) {

                $idMenu = (int)$m["id_menu"];

                $kodeMenu = $m["kode_menu"];

                $nilai = [];

                foreach ($aksiList as $k => $label) {

                    $nilai[$k] = (
                        izinDiatur(
                            $role,
                            $kodeMenu,
                            $k
                        ) &&
                        isset($input[$idMenu][$k]) &&
                        $input[$idMenu][$k] === "1"
                    ) ? 1 : 0;
                }
                // Simpan enam pilihan secara independen. Pemeriksaan Lihat tetap berlaku saat fitur dijalankan.

                

                $stmtInsert->execute([
                    $idTerpilih,
                    $idMenu,
                    $nilai["boleh_lihat"],
                    $nilai["boleh_tambah"],
                    $nilai["boleh_edit"],
                    $nilai["boleh_hapus"],
                    $nilai["boleh_export"],
                    $nilai["boleh_approve"]
                ]);
            }

            $pesan =
                "Hak akses pengguna berhasil disimpan.";

        } else {

            $pesan =
                "Hak akses dikembalikan ke pengaturan default role.";
        }

        $db->commit();
        $_SESSION["csrf_permission"] = bin2hex(random_bytes(32));

        $_SESSION["pesan_permission"] = $pesan;

        header(
            "Location: user.php?id_user=" .
            $idTerpilih
        );

        exit;

    } catch (Throwable $e) {

        if ($db->inTransaction()) {
            $db->rollBack();
        }

        if ($e instanceof PDOException) {

            error_log($e->getMessage());

            $error = "Hak akses gagal disimpan.";

        } else {

            $error = $e->getMessage();
        }
    }
}

/* =================================================
   AMBIL PERMISSION USER TERPILIH
================================================= */

$permissions = [];

$permissionKhusus = false;

if ($target) {

    $stmt = $db->prepare("
        SELECT
            m.id_menu,

            COALESCE(
                up.boleh_lihat,
                rp.boleh_lihat,
                CASE WHEN m.kode_menu='dashboard' THEN 1 ELSE 0 END
            ) AS boleh_lihat,

            COALESCE(
                up.boleh_tambah,
                rp.boleh_tambah,
                0
            ) AS boleh_tambah,

            COALESCE(
                up.boleh_edit,
                rp.boleh_edit,
                0
            ) AS boleh_edit,

            COALESCE(
                up.boleh_hapus,
                rp.boleh_hapus,
                0
            ) AS boleh_hapus,

            COALESCE(
                up.boleh_export,
                rp.boleh_export,
                0
            ) AS boleh_export,

            COALESCE(
                up.boleh_approve,
                rp.boleh_approve,
                0
            ) AS boleh_approve,

            up.id_user AS khusus

        FROM menus m

        LEFT JOIN role_permissions rp
            ON rp.id_menu = m.id_menu
            AND rp.id_role = ?

        LEFT JOIN user_permissions up
            ON up.id_menu = m.id_menu
            AND up.id_user = ?

        ORDER BY m.urutan ASC
    ");

    $stmt->execute([
        (int)$target["id_role"],
        $idTerpilih
    ]);

    foreach ($stmt->fetchAll() as $p) {

        $permissions[(int)$p["id_menu"]] = $p;

        if ($p["khusus"] !== null) {
            $permissionKhusus = true;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>User | SIGATRA</title>

<style>

:root {
    --marun: #710D3D;
    --dark: #4C1035;
    --pink: #FC789A;
    --soft: #FFF0F3;
    --bg: #FFF8FA;
    --border: #E4A7BD;
    --shadow: 0 4px 14px rgba(76,16,53,.08);
}

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: var(--bg);
    color: var(--dark);
}

button,
select {
    font-family: inherit;
}

button {
    cursor: pointer;
}

/* SIDEBAR */

.sidebar {
    position: fixed;
    inset: 0 auto 0 0;
    width: 245px;
    padding: 25px 15px;
    color: white;
    overflow-y: auto;
    background: linear-gradient(
        160deg,
        #4C1035,
        #710D3D 60%,
        #EA477C
    );
}

.brand {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 40px;
}

.brand img {
    width: 45px;
}

.brand h2 {
    margin: 0 0 5px;
    font-size: 23px;
}

.brand p {
    margin: 0;
    font-size: 10px;
    line-height: 1.5;
}

.menu-link,
.menu-toggle {
    display: block;
    width: 100%;
    padding: 14px;
    margin-bottom: 7px;
    border: none;
    border-radius: 9px;
    background: transparent;
    color: white;
    text-align: left;
    text-decoration: none;
    font-size: 13px;
}

.menu-link:hover,
.menu-toggle:hover {
    background: rgba(255,255,255,.13);
}

.menu-toggle {
    background: rgba(255,255,255,.13);
}

.submenu {
    padding-left: 20px;
}

.submenu .active {
    background: linear-gradient(
        120deg,
        #FF94AF,
        #FC789A
    );
}

.logout {
    margin-top: 35px;
    background: rgba(255,255,255,.12);
    border: 1px solid rgba(255,255,255,.3);
}

/* KONTEN */

.main {
    margin-left: 245px;
    padding: 25px 30px;
}

.topbar {
    display: flex;
    justify-content: flex-end;
    margin-bottom: 30px;
}

.profile {
    padding: 10px 16px;
    background: white;
    border: 1px solid var(--border);
    border-radius: 30px;
    font-size: 12px;
    box-shadow: var(--shadow);
}

.heading {
    margin-bottom: 24px;
}

.heading h1 {
    color: var(--marun);
    font-size: 26px;
    margin: 0 0 7px;
}

.heading p {
    margin: 0;
    font-size: 12px;
    color: #97657D;
}

.card {
    padding: 20px;
    margin-bottom: 20px;
    border: 1px solid var(--border);
    border-radius: 14px;
    background: white;
    box-shadow: var(--shadow);
}

.card h3 {
    color: var(--marun);
    margin: 0 0 15px;
    font-size: 17px;
}

label {
    display: block;
    font-size: 12px;
    color: var(--marun);
    font-weight: bold;
    margin-bottom: 8px;
}

select {
    width: 100%;
    min-height: 42px;
    padding: 10px 12px;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: white;
    color: var(--dark);
    font-size: 13px;
}

.pilih-user {
    display: grid;
    grid-template-columns: 1fr auto;
    gap: 12px;
    align-items: end;
}

.btn {
    display: inline-block;
    border: none;
    padding: 12px 17px;
    background: linear-gradient(
        120deg,
        #D7296C,
        #710D3D
    );
    color: white;
    font-size: 12px;
    font-weight: bold;
    border-radius: 8px;
    text-decoration: none;
}

.btn-light {
    color: var(--marun);
    border: 1px solid var(--border);
    background: white;
}

.btn:hover {
    filter: brightness(.95);
}

/* INFORMASI USER */

.user-info {
    display: grid;
    grid-template-columns: repeat(4,1fr);
    gap: 12px;
    margin-bottom: 20px;
}

.info-item {
    padding: 16px;
    border: 1px solid var(--border);
    border-radius: 12px;
    background: var(--soft);
}

.info-item span {
    display: block;
    color: #97657D;
    font-size: 11px;
    margin-bottom: 8px;
}

.info-item strong {
    color: var(--marun);
    font-size: 13px;
    overflow-wrap: anywhere;
}

/* TABEL PERMISSION */

.table-wrap {
    overflow-x: auto;
    border: 1px solid var(--border);
    border-radius: 12px;
    background: white;
}

.permission-table {
    width: 100%;
    min-width: 780px;
    border-collapse: collapse;
    font-size: 12px;
}

.permission-table th,
.permission-table td {
    padding: 14px 12px;
    border: 1px solid var(--border);
    text-align: center;
}

.permission-table th {
    background: #FADCE7;
    color: var(--marun);
    white-space: nowrap;
}

.permission-table td:first-child,
.permission-table th:first-child {
    text-align: left;
}

.permission-table tbody tr:nth-child(even) {
    background: #FFF8FA;
}

.permission-table tbody tr:hover {
    background: #FFF0F3;
}

.group-row td {
    background: #F4C4D6;
    color: var(--marun);
    font-weight: bold;
}

input[type="checkbox"] {
    width: 17px;
    height: 17px;
    accent-color: #710D3D;
    cursor: pointer;
}

input[type="checkbox"]:disabled {
    opacity: .45;
    cursor: not-allowed;
}

.hint {
    font-size: 12px;
    color: #97657D;
    line-height: 1.6;
}

.mode {
    display: inline-block;
    padding: 6px 12px;
    margin-bottom: 15px;
    color: #710D3D;
    background: #FFF0F3;
    border: 1px solid var(--border);
    border-radius: 20px;
    font-size: 11px;
    font-weight: bold;
}

.actions {
    display: flex;
    justify-content: flex-end;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 20px;
}

.alert {
    padding: 14px;
    margin-bottom: 20px;
    background: #DDF5E9;
    border: 1px solid #A6DCC0;
    color: #187451;
    border-radius: 10px;
    font-size: 13px;
}

.alert.error {
    background: #FFE0E9;
    color: #A02051;
    border-color: var(--pink);
}

.empty {
    padding: 35px 20px;
    text-align: center;
    color: #97657D;
}

/* POPUP LOGOUT */

.overlay {
    display: none;
    position: fixed;
    inset: 0;
    z-index: 100;
    background: rgba(35,5,25,.55);
    padding: 20px;
    align-items: center;
    justify-content: center;
}

.overlay.show {
    display: flex;
}

.modal {
    width: 420px;
    max-width: 100%;
    padding: 30px;
    border-radius: 17px;
    border: 1px solid var(--border);
    background: #FFF8FA;
    text-align: center;
}

.modal h2 {
    font-size: 18px;
    line-height: 1.6;
    color: var(--marun);
}

@media (max-width: 850px) {

    .sidebar {
        position: relative;
        width: 100%;
    }

    .main {
        margin-left: 0;
        padding: 20px;
    }

    .user-info {
        grid-template-columns: 1fr 1fr;
    }

    .pilih-user {
        grid-template-columns: 1fr;
    }
}

/* Tabel permission: hindari benturan CSS global dan pertahankan kolom menu. */
.main .table-wrap { max-width:100%; overflow-x:auto; }
.main .permission-table { min-width:850px; width:100%; table-layout:auto; }
.main .permission-table th:first-child, .main .permission-table .permission-row td:first-child { min-width:190px; position:sticky; left:0; z-index:2; background:#FFF0F3; color:#710D3D; white-space:normal; text-align:left; }
.main .permission-table .group-row td { color:#710D3D; background:#F4C4D6; }
.main .permission-table th:first-child { background:#FADCE7; }
@media(max-width:480px){.main .permission-table th:first-child,.main .permission-table .permission-row td:first-child{min-width:135px;max-width:135px;}}
</style>

</head>

<body>

<!-- SIDEBAR -->

<?php require_once __DIR__ . "/sidebar.php"; ?>

<!-- KONTEN -->

<main class="main">

    <?php require_once __DIR__ . "/topbar.php"; ?>

    <div class="heading">

        <h1>👥 User</h1>

        <p>
            Pengaturan hak akses pengguna
            Sistem Informasi Inventaris
            Jurusan Administrasi Niaga.
        </p>

    </div>

    <?php if ($sukses !== ""): ?>

        <div class="alert">
            <?= aman($sukses) ?>
        </div>

    <?php endif; ?>

    <?php if ($error !== ""): ?>

        <div class="alert error">
            <?= aman($error) ?>
        </div>

    <?php endif; ?>

    <!-- PILIH USER -->

    <div class="card">

        <h3>Pilih Pengguna</h3>

        <form method="get"
              class="pilih-user">

            <div>

                <label>Akun Pengguna</label>

                <select name="id_user" required>

                    <option value="">
                        Pilih akun pengguna
                    </option>

                    <?php foreach ($users as $u): ?>

                        <option value="<?=
                            (int)$u["id"]
                        ?>"
                        <?= $idTerpilih ===
                            (int)$u["id"]
                            ? "selected" : "" ?>>

                            <?= aman(
                                $u["id_user"] . " — " .
                                $u["nama_lengkap"] . " (" .
                                $u["nama_role"] . ")"
                            ) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <button class="btn"
                    type="submit">
                Tampilkan Hak Akses
            </button>

        </form>

        <p class="hint">

            Hak akses Admin Utama bersifat tetap
            dan tidak dapat diubah melalui halaman ini.

        </p>

    </div>

    <?php if ($target): ?>

        <!-- IDENTITAS USER -->

        <div class="user-info">

            <div class="info-item">

                <span>ID User</span>

                <strong>
                    <?= aman($target["id_user"]) ?>
                </strong>

            </div>

            <div class="info-item">

                <span>Nama Pengguna</span>

                <strong>
                    <?= aman($target["nama_lengkap"]) ?>
                </strong>

            </div>

            <div class="info-item">

                <span>Role</span>

                <strong>
                    <?= aman($target["nama_role"]) ?>
                </strong>

            </div>

            <div class="info-item">

                <span>Status Akun</span>

                <strong>
                    <?= aman($target["status"]) ?>
                </strong>

            </div>

        </div>

        <!-- TABEL HAK AKSES -->

        <div class="card">

            <h3>Roles & Permission</h3>

            <span class="mode">

                <?= $permissionKhusus
                    ? "Hak Akses Khusus"
                    : "Hak Akses Default Role" ?>

            </span>

            <p class="hint">

                Centang hak akses yang ingin diberikan.
                Admin Utama dapat mencentang atau mengosongkan keenam izin pada setiap menu operasional, untuk semua role. Izin disimpan secara independen; menu dan tindakannya hanya dapat digunakan jika Lihat juga dicentang. Centang pada fungsi yang belum tersedia tidak membuat fitur baru. Menu pengaturan User tetap khusus Admin Utama. Izin khusus PJ berlaku untuk seluruh ruangan; Reset Default mengembalikan cakupan bawaan.

            </p>

            <form method="post"
                  id="formPermission">

                <input type="hidden"
                       name="csrf"
                       value="<?= aman($csrf) ?>">

                <input type="hidden"
                       name="id_user"
                       value="<?= $idTerpilih ?>">

                <div class="table-wrap">

                    <table class="permission-table">

                        <thead>

                            <tr>

                                <th>Menu</th>

                                <?php foreach (
                                    $aksiList as $label
                                ): ?>

                                    <th>
                                        <?= aman($label) ?>
                                    </th>

                                <?php endforeach; ?>

                            </tr>

                        </thead>

                        <tbody>

                        <?php

                        $grupTerakhir = "";

                        foreach ($menus as $m):

                            $idMenu =
                                (int)$m["id_menu"];

                            $grup =
                                $m["grup_menu"] ??
                                "Menu Utama";

                            $p =
                                $permissions[$idMenu] ??
                                [];

                            if (
                                $grup !==
                                $grupTerakhir
                            ):

                                $grupTerakhir = $grup;
                        ?>

                            <tr class="group-row">

                                <td colspan="7">
                                    <span style="position:sticky;left:12px;color:#710D3D"><?= aman($grup) ?></span>
                                </td>

                            </tr>

                        <?php endif; ?>

                            <tr class="permission-row">

                                <td>
                                    <?= aman(
                                        $m["nama_menu"]
                                    ) ?>
                                </td>

                                <?php foreach (
                                    $aksiList as $k => $label
                                ):

                                    $diatur = izinDiatur(
                                        (int)$target["id_role"],
                                        $m["kode_menu"],
                                        $k
                                    );

                                    $dashboardTetap = false;

                                    $checked = (
                                        $dashboardTetap ||
                                        (
                                            $diatur &&
                                            (int)($p[$k] ?? 0)
                                                === 1
                                        )
                                    );

                                ?>

                                    <td>

                                        <input
                                            type="checkbox"

                                            name="izin[<?=
                                                $idMenu
                                            ?>][<?= aman($k) ?>]"

                                            value="1"

                                            data-aksi="<?=
                                                aman($k)
                                            ?>"

                                            data-allowed="<?=
                                                $diatur &&
                                                !$dashboardTetap
                                                    ? "1" : "0"
                                            ?>"

                                            aria-label="<?=
                                                aman(
                                                    $m["nama_menu"] .
                                                    " - " . $label
                                                )
                                            ?>"

                                            <?= $checked
                                                ? "checked" : "" ?>

                                            <?= !$diatur ||
                                                $dashboardTetap
                                                ? "disabled" : "" ?>

                                        >

                                    </td>

                                <?php endforeach; ?>

                            </tr>

                        <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

                <div class="actions">

                    <button
                        type="submit"
                        name="aksi"
                        value="reset"
                        class="btn btn-light"
                        onclick="return confirm(
                            'Kembalikan hak akses ke pengaturan default role?'
                        );">

                        Reset Default

                    </button>

                    <button
                        type="submit"
                        name="aksi"
                        value="simpan"
                        class="btn">

                        Simpan Hak Akses

                    </button>

                </div>

            </form>

        </div>

    <?php else: ?>

        <div class="card empty">

            <div style="font-size:38px">
                🔐
            </div>

            <?php if (!$users): ?>

                <h3>Belum Ada Akun Tambahan</h3>

                <p class="hint">

                    Tambahkan akun pengguna melalui
                    halaman Data User terlebih dahulu.

                </p>

                <a class="btn"
                   href="data_user.php">
                    Buka Data User
                </a>

            <?php else: ?>

                <h3>Pilih Akun Pengguna</h3>

                <p class="hint">

                    Pilih akun untuk menampilkan
                    dan mengatur hak aksesnya.

                </p>

            <?php endif; ?>

        </div>

    <?php endif; ?>

</main>



</body>
</html>
