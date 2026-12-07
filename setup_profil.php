
<?php
/*
==================================================
 SIGATRA V2 - SETUP DATABASE PROFIL
==================================================
*/

require_once __DIR__ . "/hak_akses.php";

wajibLogin();

if (!adminUtama()) {
    http_response_code(403);
    exit("Akses khusus Admin Utama.");
}

if (empty($_SESSION["csrf_setup_profil"])) {
    $_SESSION["csrf_setup_profil"] =
        bin2hex(random_bytes(32));
}

$pesan = "";
$berhasil = false;

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!hash_equals(
        $_SESSION["csrf_setup_profil"],
        (string)($_POST["csrf"] ?? "")
    )) {
        http_response_code(403);
        exit("Token keamanan tidak valid.");
    }

    try {

        $db->exec("
            CREATE TABLE IF NOT EXISTS pengajuan_profil (

                id INT AUTO_INCREMENT PRIMARY KEY,

                id_user INT NOT NULL,

                nama_baru VARCHAR(150) NOT NULL,

                email_baru VARCHAR(150),

                nip_baru VARCHAR(50),

                foto_baru MEDIUMBLOB,

                foto_mime VARCHAR(50),

                status ENUM(
                    'Menunggu',
                    'Disetujui',
                    'Ditolak'
                ) NOT NULL DEFAULT 'Menunggu',

                catatan TEXT,

                disetujui_oleh INT DEFAULT NULL,

                tanggal_pengajuan TIMESTAMP
                    DEFAULT CURRENT_TIMESTAMP,

                tanggal_keputusan DATETIME DEFAULT NULL,

                INDEX idx_profil_user (
                    id_user, status
                ),

                FOREIGN KEY (id_user)
                    REFERENCES users(id),

                FOREIGN KEY (disetujui_oleh)
                    REFERENCES users(id)

            ) ENGINE=InnoDB
              DEFAULT CHARSET=utf8mb4
        ");

        $pesan =
            "Database profil berhasil disiapkan!";

        $berhasil = true;

    } catch (Throwable $e) {

        error_log(
            "SIGATRA Profil: " . $e->getMessage()
        );

        $pesan =
            "Pembuatan tabel profil gagal.";
    }
}
?>

<!DOCTYPE html>
<html lang="id">

<head>

<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Setup Profil | SIGATRA</title>

<style>

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    padding: 25px;
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #FFF0F3;
    font-family: Arial, sans-serif;
    color: #710D3D;
}

.card {
    width: 480px;
    max-width: 100%;
    padding: 35px;
    border: 1px solid #FC789A;
    border-radius: 18px;
    background: white;
    box-shadow: 0 5px 20px rgba(76,16,53,.1);
}

button {
    width: 100%;
    padding: 14px;
    border: none;
    border-radius: 9px;
    background: #710D3D;
    color: white;
    font-weight: bold;
    cursor: pointer;
}

.pesan {
    padding: 14px;
    margin: 15px 0;
    border-radius: 8px;
    background: #FFE0E9;
}

.sukses {
    background: #DDF5E9;
    color: #187451;
}

a {
    color: #710D3D;
}

</style>

</head>

<body>

<div class="card">

    <img src="assets/logo.png"
         width="60"
         alt="Logo SIGATRA">

    <h1>SIGATRA</h1>

    <h3>Setup Database Profil</h3>

    <p>
        Menyiapkan penyimpanan pengajuan
        perubahan profil pengguna.
    </p>

    <?php if ($pesan !== ""): ?>

        <div class="pesan <?= $berhasil ? "sukses" : "" ?>">

            <?= htmlspecialchars(
                $pesan,
                ENT_QUOTES,
                "UTF-8"
            ) ?>

        </div>

    <?php endif; ?>

    <?php if (!$berhasil): ?>

        <form method="post">

            <input type="hidden"
                   name="csrf"
                   value="<?= htmlspecialchars(
                       $_SESSION["csrf_setup_profil"],
                       ENT_QUOTES,
                       "UTF-8"
                   ) ?>">

            <button type="submit">
                SIAPKAN DATABASE PROFIL
            </button>

        </form>

    <?php else: ?>

        <p>
            Setup selesai. File setup_profil.php
            dapat dihapus.
        </p>

        <a href="dashboard.php">
            Kembali ke Dashboard
        </a>

    <?php endif; ?>

</div>

</body>
</html>