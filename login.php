<?php
/*
==================================================
 SIGATRA V2 - LOGIN DATABASE
==================================================
*/

require_once __DIR__ . "/session_config.php";

header("Cache-Control: no-store, no-cache, must-revalidate");

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: index.php");
    exit;
}

if (
    empty($_SESSION["csrf_login"]) ||
    !hash_equals(
        $_SESSION["csrf_login"],
        (string)($_POST["csrf"] ?? "")
    )
) {
    header("Location: index.php?error=1");
    exit;
}

require_once __DIR__ . "/koneksi.php";

$usernameInput = trim(
    (string)($_POST["username"] ?? "")
);

$passwordInput = (string)(
    $_POST["password"] ?? ""
);

if (
    $usernameInput === "" ||
    $passwordInput === "" ||
    strlen($usernameInput) > 100 ||
    strlen($passwordInput) > 72
) {
    header("Location: index.php?error=1");
    exit;
}

try {

    $stmt = $db->prepare("
        SELECT
            u.id,
            u.id_user,
            u.nama_lengkap,
            u.username,
            u.password_hash,
            u.id_role,
            u.admin_utama,
            u.status,
            r.nama_role

        FROM users u

        INNER JOIN roles r
            ON r.id_role = u.id_role

        WHERE u.username = ?

        LIMIT 1
    ");

    $stmt->execute([$usernameInput]);

    $akun = $stmt->fetch();

    if (
        !$akun ||
        $akun["status"] !== "Aktif" ||
        !password_verify(
            $passwordInput,
            $akun["password_hash"]
        )
    ) {

        header("Location: index.php?error=1");
        exit;
    }

    session_regenerate_id(true);

    $_SESSION = [];

    $_SESSION["login"] = true;

    $_SESSION["id_user_db"] =
        (int)$akun["id"];

    $_SESSION["kode_user"] =
        $akun["id_user"];

    $_SESSION["username"] =
        $akun["username"];

    $_SESSION["nama"] =
        $akun["nama_lengkap"];

    $_SESSION["id_role"] =
        (int)$akun["id_role"];

    $_SESSION["role"] =
        $akun["nama_role"];

    $_SESSION["admin_utama"] = (
        $akun["id_user"] === "USR0001" &&
        (int)$akun["admin_utama"] === 1 &&
        (int)$akun["id_role"] === 1
    );

    $_SESSION["last_activity"] = time();

    $_SESSION["csrf_logout"] =
        bin2hex(random_bytes(32));

    header("Location: dashboard.php");
    exit;

} catch (Throwable $e) {

    error_log(
        "SIGATRA V2 Login: " .
        $e->getMessage()
    );

    header("Location: index.php?error=1");
    exit;
}