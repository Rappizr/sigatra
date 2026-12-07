<?php
/*
==================================================
 SIGATRA V2 - SESSION CONFIG
==================================================
*/

date_default_timezone_set("Asia/Jakarta");

if (session_status() === PHP_SESSION_NONE) {

    ini_set("session.cookie_lifetime", "0");
    ini_set("session.gc_maxlifetime", "1800");
    ini_set("session.use_only_cookies", "1");
    ini_set("session.use_strict_mode", "1");

    session_name("SIGATRA_V2_SESSION");

    session_set_cookie_params([
        "lifetime" => 0,
        "path" => "/",
        "httponly" => true,
        "secure" => !empty($_SERVER["HTTPS"]) &&
            $_SERVER["HTTPS"] !== "off",
        "samesite" => "Lax"
    ]);

    session_start();
}

if (($_SESSION["login"] ?? false) === true) {

    $terakhir = (int)(
        $_SESSION["last_activity"] ?? 0
    );

    if (
        $terakhir === 0 ||
        time() - $terakhir >= 1800
    ) {

        $_SESSION = [];

        session_destroy();

        header("Location: index.php");

        exit;
    }

    $_SESSION["last_activity"] = time();
}