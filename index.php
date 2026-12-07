






<?php
require_once __DIR__ . "/session_config.php";

header("Cache-Control: no-store, no-cache, must-revalidate");

if (($_SESSION["login"] ?? false) === true) {
    header("Location: dashboard.php");
    exit;
}

if (empty($_SESSION["csrf_login"])) {
    $_SESSION["csrf_login"] = bin2hex(random_bytes(32));
}

$error = isset($_GET["error"]);

$campusVersion = is_file(__DIR__ . "/assets/campus.png")
    ? filemtime(__DIR__ . "/assets/campus.png")
    : 1;
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Login SIGATRA</title>

<style>

/* =========================================
   SIGATRA V2 - LOGIN RESPONSIVE
   REVISI BACKGROUND GEDUNG
========================================= */

:root {
    --marun: #800035;
    --marun-dark: #4C1035;
    --pink: #FC789A;
    --white: #FFFFFF;
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

html, body {
    width: 100%;
    min-height: 100%;
}

body {
    font-family: Arial, Helvetica, sans-serif;
    background: #ffffff;
    color: var(--marun);
    min-height: 100vh;
    min-height: 100dvh;
    position: relative;
    overflow-x: hidden;
}

/* =========================================
   BACKGROUND FOTO GEDUNG
========================================= */

.background {
    position: fixed;
    inset: 0;
    z-index: 0;
    overflow: hidden;
    background: #ffffff;
}

.background::before {
    content: "";
    position: absolute;
    top: 0;
    right: 0;
    bottom: 0;
    width: 100%;

    background-image: url('assets/campus.png?v=<?= $campusVersion ?>');
    background-size: cover;
    background-position: center bottom;
    background-repeat: no-repeat;
}

/* =========================================
   PANEL PUTIH MELENGKUNG
========================================= */

.white-shape {
    position: fixed;
    inset: 0;
    width: 100%;
    height: 100%;
    pointer-events: none;
    z-index: 1;
}

/* =========================================
   LOGO DAN IDENTITAS SIGATRA
========================================= */

.brand {
    position: absolute;
    top: 30px;
    left: 2.7%;
    z-index: 2;
    display: flex;
    align-items: center;
    gap: 14px;
}

.brand img {
    width: 50px;
    height: 50px;
    object-fit: contain;
    flex-shrink: 0;
}

.brand-text {
    min-width: 0;
    overflow-wrap: anywhere;
}

.brand-text h2 {
    font-size: 26px;
    font-weight: 800;
    letter-spacing: .4px;
    line-height: 1.2;
    color: var(--marun);
    margin-bottom: 2px;
}

.brand-text p {
    font-size: 11px;
    line-height: 1.4;
    color: var(--marun);
}

/* =========================================
   KONTEN LOGIN
========================================= */

.login-content {
    position: relative;
    z-index: 2;
    width: 390px;
    max-width: 34%;
    margin-left: 11%;
    padding: max(17vh, 115px) 0 35px;
}

.login-content h1 {
    font-size: 28px;
    font-weight: 400;
    line-height: 1.3;
    color: #94274F;
    margin-bottom: 36px;
    overflow-wrap: anywhere;
}

.login-content h1 strong {
    font-size: 29px;
    font-weight: 800;
    color: var(--marun);
}

/* =========================================
   FORM LOGIN
========================================= */

.login-form {
    display: flex;
    flex-direction: column;
    width: 350px;
    max-width: 100%;
    min-width: 0;
}

.login-form label {
    display: block;
    color: var(--marun);
    font-size: 12px;
    font-weight: 700;
    letter-spacing: .4px;
    margin-bottom: 8px;
    overflow-wrap: anywhere;
}

.login-form input:not([type='hidden']) {
    width: 100%;
    min-width: 0;
    height: 37px;
    border: 0;
    border-bottom: 1px solid #FC789A;
    border-radius: 0;
    background: transparent;
    padding: 8px 2px;
    font-family: inherit;
    font-size: 14px;
    color: #222;
    outline: none;
}

.login-form input::placeholder {
    color: #999;
    font-size: 13px;
}

.login-form input:focus {
    border-bottom: 2px solid #800035;
}

.login-form > input:not([type='hidden']) {
    margin-bottom: 25px;
}

.login-form input[type='hidden'] {
    display: none;
}

/* =========================================
   PASSWORD
========================================= */

.password-box {
    position: relative;
    width: 100%;
    min-width: 0;
    margin-bottom: 44px;
}

.password-box input:not([type='hidden']) {
    padding-right: 35px;
}

.show-password {
    position: absolute;
    top: 50%;
    right: 0;
    transform: translateY(-50%);
    display: flex;
    align-items: center;
    justify-content: center;
    width: 30px;
    height: 30px;
    padding: 3px;
    border: 0;
    background: transparent;
    color: #FF005C;
    font-size: 17px;
    cursor: pointer;
}

.show-password:hover {
    color: #710D3D;
}

/* =========================================
   TOMBOL LOGIN
========================================= */

.login-button {
    width: 140px;
    max-width: 100%;
    height: 42px;
    background: linear-gradient(
        110deg,
        #FF477E,
        #FF005C
    );
    border: 0;
    border-radius: 6px;
    color: #fff;
    font-family: inherit;
    font-size: 15px;
    font-weight: 700;
    cursor: pointer;
    transition: .2s ease;
}

.login-button:hover {
    background: linear-gradient(
        110deg,
        #EA477C,
        #710D3D
    );
    box-shadow: 0 4px 12px rgba(113,13,61,.2);
}

.login-button:active {
    transform: scale(.98);
}

.login-button:focus-visible,
.show-password:focus-visible {
    outline: 2px solid #710D3D;
    outline-offset: 3px;
}

/* =========================================
   NOTIFIKASI LOGIN GAGAL
========================================= */

.login-content [role='alert'] {
    width: 350px;
    max-width: 100%;
    padding: 8px 12px !important;
    margin-bottom: 12px !important;
    font-size: 12px !important;
    line-height: 1.5;
    overflow-wrap: anywhere;
}

.login-content:has([role='alert']) {
    padding-top: max(13vh, 110px);
}

.login-content:has([role='alert']) h1 {
    margin-bottom: 15px;
}

.login-content:has([role='alert']) .password-box {
    margin-bottom: 20px;
}

/* =========================================
   RESPONSIVE LAPTOP DAN DESKTOP
========================================= */

@media (min-width: 1001px) and (max-width: 1200px) {

    .login-content {
        margin-left: 9%;
        max-width: 36%;
    }

    .login-content h1 {
        font-size: 25px;
    }

    .login-content h1 strong {
        font-size: 27px;
    }

}

@media (min-width: 1001px) and (max-height: 600px) {

    .brand {
        top: 20px;
    }

    .login-content,
    .login-content:has([role='alert']) {
        padding-top: 95px;
        padding-bottom: 25px;
    }

    .login-content h1 {
        font-size: 25px;
        margin-bottom: 20px;
    }

    .login-content h1 strong {
        font-size: 27px;
    }

    .login-form > input:not([type='hidden']) {
        margin-bottom: 15px;
    }

    .password-box {
        margin-bottom: 20px;
    }

}

/* =========================================
   RESPONSIVE TABLET DAN IPAD
========================================= */

@media (max-width: 1000px) {

    body {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: flex-start;
        padding: 24px clamp(8px, 4vw, 20px);
        gap: 18px;
    }

    .background::before {
        width: 100%;
        background-size: cover;
        background-position: center bottom;
    }

    .white-shape {
        display: none;
    }

    header.brand {
        position: relative !important;
        inset: auto !important;
        display: flex;
        width: 100%;
        max-width: 430px;
        flex: none;
        justify-content: center;
        align-items: center;
        margin: auto 0 0;
        padding: 15px 16px;
        background: #fff;
        border-radius: 14px;
        box-shadow: 0 5px 20px rgba(76,16,53,.12);
    }

    .brand img {
        width: 45px;
        height: 45px;
    }

    .brand-text h2 {
        font-size: 24px;
    }

    .brand-text p {
        font-size: 10px;
    }

    main.login-content,
    main.login-content:has([role='alert']) {
        position: relative !important;
        inset: auto !important;
        width: 100%;
        max-width: 430px;
        min-width: 0;
        flex: none;
        margin: 0 0 auto !important;
        padding: clamp(16px,4vw,30px);
        background: #fff;
        border-radius: 18px;
        box-shadow: 0 5px 25px rgba(76,16,53,.12);
    }

    .login-content h1 {
        font-size: 25px;
        margin-bottom: 30px;
    }

    .login-content h1 strong {
        font-size: 27px;
        white-space: normal;
    }

    .login-form,
    .login-content [role='alert'] {
        width: 100%;
    }

    .password-box {
        margin-bottom: 30px;
    }

}

/* =========================================
   RESPONSIVE HANDPHONE
========================================= */

@media (max-width: 480px) {

    body {
        padding: 20px clamp(8px,4vw,16px);
        gap: 16px;
    }

    .background::before {
        background-position: 60% bottom;
    }

    .brand {
        gap: 10px;
    }

    .brand img {
        width: 42px;
        height: 42px;
    }

    .brand-text h2 {
        font-size: 23px;
    }

    .login-content h1 {
        font-size: 23px;
        margin-bottom: 25px;
    }

    .login-content h1 strong {
        font-size: 25px;
    }

    .login-form input:not([type='hidden']) {
        height: 42px;
        font-size: 16px;
    }

    .login-button {
        width: 100%;
        height: 45px;
    }

    .password-box {
        margin-bottom: 25px;
    }

}

@media (max-width: 340px) {

    header.brand {
        padding: 12px 8px;
        gap: 8px;
    }

    .brand img {
        width: 36px;
        height: 36px;
    }

    .brand-text h2 {
        font-size: 20px;
    }

    .brand-text p {
        font-size: 9px;
    }

    .login-content h1 {
        font-size: 21px;
    }

    .login-content h1 strong {
        font-size: 23px;
    }

}

@media (max-width: 220px) {

    header.brand {
        flex-direction: column;
        text-align: center;
    }

    .brand-text h2 {
        font-size: 17px;
    }

    .login-content h1,
    .login-content h1 strong {
        font-size: 18px;
    }

    .login-button {
        font-size: 12px;
    }

}

@media (max-width: 1000px) and (max-height: 650px) {

    body {
        padding-top: 20px;
        padding-bottom: 20px;
        gap: 16px;
    }

    .login-content h1 {
        margin-bottom: 22px;
    }

    .login-form > input:not([type='hidden']) {
        margin-bottom: 18px;
    }

    .password-box {
        margin-bottom: 22px;
    }

}

</style>
</head>

<body>

<!-- BACKGROUND GEDUNG -->

<div class="background"></div>

<!-- PANEL PUTIH MELENGKUNG -->

<svg
    class="white-shape"
    viewBox="0 0 1440 900"
    preserveAspectRatio="none"
    aria-hidden="true"
>
    <path
        d="
            M 0 0
            H 760
            C 665 95, 755 200, 720 340
            C 690 510, 625 700, 480 790
            C 320 890, 145 810, 0 735
            Z
        "
        fill="white"
    />
</svg>

<!-- LOGO SIGATRA -->

<header class="brand">

    <img src="assets/logo.png" alt="Logo SIGATRA">

    <div class="brand-text">

        <h2>SIGATRA</h2>

        <p>
            Sistem Informasi Inventaris<br>
            Jurusan Administrasi Niaga
        </p>

    </div>

</header>

<!-- HALAMAN LOGIN -->

<main class="login-content">

    <h1>
        Hello there,<br>
        <strong>welcome to SIGATRA</strong>
    </h1>

    <?php if ($error): ?>

    <div
        role="alert"
        style="
            background:#FFE4EC;
            color:#A02051;
            border:1px solid #FC789A;
            border-radius:8px;
            padding:12px;
            margin-bottom:18px;
            font-size:13px;
        "
    >
        Login gagal. Periksa username, password, dan status akun Anda.
    </div>

    <?php endif; ?>

    <form
        class="login-form"
        action="login.php"
        method="post"
    >

        <input
            type="hidden"
            name="csrf"
            value="<?= htmlspecialchars(
                $_SESSION['csrf_login'],
                ENT_QUOTES,
                'UTF-8'
            ) ?>"
        >

        <!-- USERNAME -->

        <label for="username">USERNAME</label>

        <input
            type="text"
            id="username"
            name="username"
            placeholder="Enter your username"
            autocomplete="username"
            maxlength="100"
            required
        >

        <!-- PASSWORD -->

        <label for="password">PASSWORD</label>

        <div class="password-box">

            <input
                type="password"
                id="password"
                name="password"
                placeholder="Enter your password"
                autocomplete="current-password"
                required
            >

            <button
                type="button"
                class="show-password"
                id="togglePassword"
                aria-label="Tampilkan password"
                aria-pressed="false"
            >
                👁
            </button>

        </div>

        <!-- TOMBOL LOGIN -->

        <button type="submit" class="login-button">
            LOGIN
        </button>

    </form>

</main>

<script>

const passwordInput = document.getElementById("password");
const togglePassword = document.getElementById("togglePassword");

togglePassword.addEventListener("click", function () {

    const visible = passwordInput.type === "text";

    passwordInput.type = visible ? "password" : "text";

    togglePassword.setAttribute(
        "aria-pressed",
        String(!visible)
    );

    togglePassword.setAttribute(
        "aria-label",
        visible ? "Tampilkan password" : "Sembunyikan password"
    );

});

</script>

</body>
</html>
