<?php
/*
==================================================
 SIGATRA V2 - LOGOUT
==================================================
*/

require_once __DIR__ . "/session_config.php";

if (
    $_SERVER["REQUEST_METHOD"] !== "POST" ||
    empty($_SESSION["csrf_logout"]) ||
    !hash_equals(
        $_SESSION["csrf_logout"],
        (string)($_POST["csrf"] ?? "")
    )
) {
    http_response_code(403);
    exit("Permintaan logout tidak valid.");
}

$_SESSION = [];

if (ini_get("session.use_cookies")) {

    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        "",
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

session_destroy();

header("Cache-Control: no-store, no-cache, must-revalidate");

header("Location: index.php");
exit;