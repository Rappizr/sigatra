
<?php
/*
==================================================
 SIGATRA V2 - POPUP LOGOUT GLOBAL
==================================================
*/

require_once __DIR__ . "/session_config.php";

if (($_SESSION["login"] ?? false) !== true) {
    return;
}

if (empty($_SESSION["csrf_logout"])) {
    $_SESSION["csrf_logout"] =
        bin2hex(random_bytes(32));
}
?>

<style>

.sig-logout-trigger {
    display: flex;
    align-items: center;
    gap: 12px;
    width: 100%;
    padding: 13px 15px;
    margin-top: 30px;

    border: 1px solid rgba(255,255,255,.3);
    border-radius: 9px;

    background: rgba(255,255,255,.12);
    color: white;

    font-family: inherit;
    font-size: 13px;
    text-align: left;
    cursor: pointer;
}

.sig-logout-trigger:hover {
    background: rgba(255,255,255,.23);
}

.sig-logout-trigger svg {
    width: 19px;
    height: 19px;
    flex-shrink: 0;
}

.sig-logout-overlay {
    display: none;
    position: fixed;
    inset: 0;
    z-index: 999999;

    padding: 20px;

    align-items: center;
    justify-content: center;

    background: rgba(50,17,38,.48);

    backdrop-filter: blur(5px);
    -webkit-backdrop-filter: blur(5px);
}

.sig-logout-overlay.show {
    display: flex;
}

.sig-logout-box {
    position: relative;

    width: 430px;
    max-width: 100%;
    padding: 30px 30px 65px;

    border-radius: 22px;
    background: #FFF5F8;

    font-family: Arial, sans-serif;
    text-align: center;

    box-shadow:
        0 15px 45px rgba(76,16,53,.22);

    overflow: hidden;

    animation: sigPopupIn .2s ease;
}

@keyframes sigPopupIn {
    from {
        opacity: 0;
        transform: scale(.95);
    }

    to {
        opacity: 1;
        transform: scale(1);
    }
}

.sig-logout-close {
    position: absolute;
    top: 13px;
    right: 15px;
    z-index: 2;

    background: transparent;
    border: none;
    color: #800035;

    font-size: 26px;
    line-height: 1;
    cursor: pointer;
}

.sig-logout-icon {
    display: flex;
    align-items: center;
    justify-content: center;

    width: 95px;
    height: 95px;
    margin: 0 auto 18px;

    border-radius: 25px;
    background: #FFD7E5;
}

.sig-logout-icon svg {
    width: 58px;
    height: 58px;
}

.sig-logout-message {
    margin: 0 0 25px;

    font-size: 20px;
    line-height: 1.5;
    font-weight: 400;

    color: #710D3D;
}

.sig-logout-message strong {
    font-weight: 800;
}

.sig-logout-actions {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 12px;

    margin: 0;
}

.sig-logout-button {
    width: 145px;
    min-height: 42px;
    padding: 9px 16px;

    border: 2px solid #AE004C;
    border-radius: 999px;

    font-family: inherit;
    font-size: 15px;
    font-weight: 700;

    cursor: pointer;
    transition: .2s ease;
}

.sig-logout-no {
    color: #800035;
    background: transparent;
}

.sig-logout-no:hover {
    background: #FFD7E5;
}

.sig-logout-yes {
    color: white;
    background: #AE004C;
}

.sig-logout-yes:hover {
    background: #710D3D;
    border-color: #710D3D;
}

.sig-logout-wave {
    position: absolute;
    bottom: 0;
    left: 0;

    width: 100%;
    height: 38px;

    pointer-events: none;
}

@media (max-width: 480px) {

    .sig-logout-box {
        padding: 25px 18px 60px;
    }

    .sig-logout-message {
        font-size: 17px;
    }

    .sig-logout-icon {
        width: 80px;
        height: 80px;
    }

    .sig-logout-button {
        width: 125px;
        max-width: 47%;
        font-size: 14px;
    }
}

@media (prefers-reduced-motion: reduce) {

    .sig-logout-box {
        animation: none;
    }
}

</style>

<div class="sig-logout-overlay"
     id="sigLogoutOverlay"
     aria-hidden="true">

    <div class="sig-logout-box"
         role="dialog"
         aria-modal="true"
         aria-labelledby="sigLogoutMessage">

        <!-- TOMBOL TUTUP -->

        <button
            type="button"
            class="sig-logout-close"
            onclick="tutupPopupLogout()"
            aria-label="Tutup popup">

            &times;

        </button>

        <!-- IKON PINTU KELUAR -->

        <div class="sig-logout-icon">

            <svg viewBox="0 0 64 64"
                 aria-hidden="true">

                <rect
                    x="10"
                    y="9"
                    width="29"
                    height="46"
                    rx="5"
                    fill="#800035"
                />

                <path
                    d="M30 32 H59"
                    stroke="#FC789A"
                    stroke-width="5"
                    stroke-linecap="round"
                />

                <path
                    d="M49 22 L59 32 L49 42"
                    fill="none"
                    stroke="#FC789A"
                    stroke-width="5"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />

            </svg>

        </div>

        <!-- PESAN KONFIRMASI -->

        <p class="sig-logout-message"
           id="sigLogoutMessage">

            Apakah Anda yakin ingin keluar<br>
            dari aplikasi <strong>SIGATRA?</strong>

        </p>

        <!-- PILIHAN IYA / TIDAK -->

        <form method="post"
              action="logout.php"
              class="sig-logout-actions">

            <input
                type="hidden"
                name="csrf"
                value="<?= htmlspecialchars(
                    $_SESSION["csrf_logout"],
                    ENT_QUOTES,
                    "UTF-8"
                ) ?>"
            >

            <button
                type="button"
                id="sigLogoutNo"
                class="sig-logout-button sig-logout-no"
                onclick="tutupPopupLogout()">

                Tidak

            </button>

            <button
                type="submit"
                class="sig-logout-button sig-logout-yes">

                Iya

            </button>

        </form>

        <!-- GRADASI LENGKUNG BAWAH -->

        <svg
            class="sig-logout-wave"
            viewBox="0 0 430 40"
            preserveAspectRatio="none"
            aria-hidden="true">

            <defs>

                <linearGradient id="sigLogoutGradient"
                    x1="0%"
                    y1="0%"
                    x2="100%"
                    y2="0%">

                    <stop offset="0%"
                          stop-color="#FC789A"/>

                    <stop offset="50%"
                          stop-color="#FFB0C6"/>

                    <stop offset="100%"
                          stop-color="#B4487A"/>

                </linearGradient>

            </defs>

            <path
                d="M0 32 Q230 -25 430 18 V40 H0 Z"
                fill="url(#sigLogoutGradient)"
            />

        </svg>

    </div>

</div>

<script>

let sigLogoutFocus = null;
let sigLogoutOverflow = "";

function bukaPopupLogout() {

    const popup = document.getElementById(
        "sigLogoutOverlay"
    );

    if (!popup || popup.classList.contains("show")) {
        return;
    }

    sigLogoutFocus = document.activeElement;
    sigLogoutOverflow = document.body.style.overflow;

    popup.classList.add("show");

    popup.setAttribute(
        "aria-hidden",
        "false"
    );

    document.body.style.overflow = "hidden";

    document.getElementById(
        "sigLogoutNo"
    ).focus();
}

function tutupPopupLogout() {

    const popup = document.getElementById(
        "sigLogoutOverlay"
    );

    if (!popup || !popup.classList.contains("show")) {
        return;
    }

    popup.classList.remove("show");

    popup.setAttribute(
        "aria-hidden",
        "true"
    );

    document.body.style.overflow =
        sigLogoutOverflow;

    if (sigLogoutFocus) {
        sigLogoutFocus.focus();
    }
}

document.getElementById(
    "sigLogoutOverlay"
).addEventListener(
    "click",
    function(e) {

        if (e.target === this) {
            tutupPopupLogout();
        }
    }
);

document.addEventListener(
    "keydown",
    function(e) {

        const popup = document.getElementById(
            "sigLogoutOverlay"
        );

        if (!popup.classList.contains("show")) {
            return;
        }

        if (e.key === "Escape") {
            tutupPopupLogout();
        }

        if (e.key === "Tab") {

            const buttons = popup.querySelectorAll(
                "button"
            );

            const first = buttons[0];
            const last = buttons[buttons.length - 1];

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
