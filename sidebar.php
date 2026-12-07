<?php
/*
==================================================
 SIGATRA V2 - SIDEBAR GLOBAL
 PERBAIKAN KONFLIK VARIABEL
==================================================
*/

require_once __DIR__ . "/hak_akses.php";

wajibLogin();

$sbMenuAktif = basename(
    $_SERVER["SCRIPT_NAME"],
    ".php"
);

$sbDaftarMenu = menuUser();

function sbAman($nilai)
{
    return htmlspecialchars(
        (string)$nilai,
        ENT_QUOTES,
        "UTF-8"
    );
}

/* =================================================
   IKON SVG
================================================= */

function sbIcon($nama)
{
    $icons = [

        "dashboard" =>
            '<path d="M3 10l9-7 9 7v10H3z"/>
             <path d="M9 20v-7h6v7"/>',

        "inventaris" =>
            '<path d="M3 7l9-4 9 4v14H3z"/>
             <path d="M3 7l9 5 9-5M12 12v9"/>',

        "pj" =>
            '<circle cx="9" cy="7" r="3"/>
             <path d="M3 21v-4a6 6 0 0 1 12 0v4"/>
             <path d="M16 4a3 3 0 0 1 0 6"/>
             <path d="M17 13a5 5 0 0 1 4 5v3"/>',

        "transaksi" =>
            '<path d="M4 7h16l-4-4"/>
             <path d="M20 17H4l4 4"/>
             <path d="M20 7v4M4 17v-4"/>',

        "pengaturan" =>
            '<circle cx="12" cy="12" r="3"/>
             <path d="M12 2v4M12 18v4
                      M2 12h4M18 12h4
                      M5 5l3 3M16 16l3 3
                      M5 19l3-3M16 8l3-3"/>
             <circle cx="12" cy="12" r="8"/>',

        "keluar" =>
            '<path d="M10 17l5-5-5-5"/>
             <path d="M15 12H3"/>
             <path d="M13 3h6a2 2 0 0 1 2 2
                      v14a2 2 0 0 1-2 2h-6"/>'
    ];

    return '<svg
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="1.8"
        stroke-linecap="round"
        stroke-linejoin="round"
        aria-hidden="true">' .
        ($icons[$nama] ?? "") .
        '</svg>';
}

/* =================================================
   KELOMPOK MENU
================================================= */

$sbGrupMenu = [

    "Inventaris" => [
        "icon" => "inventaris",
        "items" => []
    ],

    "Transaksi Inventaris" => [
        "icon" => "transaksi",
        "items" => []
    ],

    "Penanggung Jawab" => [
        "icon" => "pj",
        "items" => []
    ],

    "Pengaturan" => [
        "icon" => "pengaturan",
        "items" => []
    ]
];

$sbTampilDashboard = false;

foreach ($sbDaftarMenu as $sbMenu) {

    $sbKode = $sbMenu["kode_menu"];

    if ($sbKode === "dashboard") {

        $sbTampilDashboard = true;

        continue;
    }

    $sbGrup = $sbMenu["grup_menu"];

    if (isset($sbGrupMenu[$sbGrup])) {

        $sbGrupMenu[$sbGrup]["items"][] =
            $sbMenu;
    }
}
?>

<style>

:root {
    --sig-sidebar-width: 245px;
}

.sig-sidebar,
.sig-sidebar * {
    box-sizing: border-box;
}

.sig-sidebar {
    position: fixed;

    top: 0;
    left: 0;
    bottom: 0;

    width: var(--sig-sidebar-width);

    padding: 24px 15px;

    background: linear-gradient(
        160deg,
        #4C1035 0%,
        #710D3D 55%,
        #EA477C 100%
    );

    color: #FFFFFF;

    font-family: Arial, sans-serif;

    overflow-y: auto;
    overflow-x: hidden;

    z-index: 1000;
}

/* LOGO */

.sig-sidebar-brand {
    display: flex;
    align-items: center;

    gap: 12px;

    margin-bottom: 35px;
}

.sig-sidebar-brand img {
    width: 45px;
    height: 45px;

    object-fit: contain;
}

.sig-sidebar-brand h2 {
    margin: 0 0 5px;

    color: #FFFFFF;

    font-size: 23px;
    font-weight: 800;
}

.sig-sidebar-brand p {
    margin: 0;

    font-size: 10px;
    line-height: 1.5;

    color: #FFFFFF;
}

/* MENU */

.sig-sidebar-nav {
    display: flex;
    flex-direction: column;

    gap: 5px;
}

.sig-sidebar-link,
.sig-menu-toggle {
    display: flex;
    align-items: center;

    gap: 12px;

    width: 100%;
    min-height: 45px;

    padding: 12px 14px;

    border: none;
    border-radius: 9px;

    background: transparent;
    color: #FFFFFF;

    font-family: inherit;
    font-size: 13px;

    text-align: left;
    text-decoration: none;

    cursor: pointer;

    transition: .2s ease;
}

.sig-sidebar-link svg,
.sig-menu-toggle svg {
    width: 19px;
    height: 19px;

    flex-shrink: 0;
}

.sig-sidebar-link:hover,
.sig-menu-toggle:hover {
    background: rgba(255,255,255,.12);
}

.sig-sidebar-link.active {
    background: linear-gradient(
        120deg,
        #FF94AF,
        #FC789A
    );

    color: white;

    box-shadow:
        0 3px 10px rgba(0,0,0,.08);
}

.sig-menu-toggle span {
    flex: 1;
}

.sig-menu-group.open > .sig-menu-toggle {
    background: rgba(255,255,255,.13);
}

/* SUBMENU */

.sig-submenu {
    display: none;

    padding: 5px 0 5px 20px;
}

.sig-menu-group.open > .sig-submenu {
    display: block;
}

.sig-submenu a,
.sig-submenu .sig-menu-pending {
    display: block;

    padding: 12px 14px;

    margin: 3px 0;

    border-radius: 8px;

    color: white;

    font-size: 12px;
    line-height: 1.4;

    text-decoration: none;
}

.sig-submenu a:hover {
    background: rgba(255,255,255,.12);
}

.sig-submenu a.active {
    background: linear-gradient(
        120deg,
        #FF94AF,
        #FC789A
    );
}

.sig-menu-pending {
    opacity: .5;

    cursor: not-allowed;
}

/* PANAH SUBMENU */

.sig-arrow {
    width: 13px !important;
    height: 13px !important;

    transition: transform .2s ease;
}

.sig-menu-group.open .sig-arrow {
    transform: rotate(180deg);
}

/* TOMBOL KELUAR */

.sig-sidebar .sig-logout-trigger {
    display: flex;
    align-items: center;

    width: 100%;

    gap: 12px;

    margin-top: 30px;

    min-height: 45px;

    padding: 12px 14px;

    background: rgba(255,255,255,.12);

    border: 1px solid rgba(255,255,255,.3);
    border-radius: 9px;

    color: white;

    font-size: 13px;
    font-family: inherit;

    text-align: left;
    cursor: pointer;
}

.sig-sidebar .sig-logout-trigger:hover {
    background: rgba(255,255,255,.23);
}

.sig-sidebar .sig-logout-trigger svg {
    width: 19px;
    height: 19px;

    flex-shrink: 0;
}

/* RESPONSIVE GLOBAL - SIGATRA */
.sig-mobile-bar, .sig-mobile-backdrop { display: none; }
.sig-sidebar ~ main { margin-left: var(--sig-sidebar-width) !important; min-width: 0; }
.sig-sidebar a:focus-visible, .sig-sidebar button:focus-visible,
.sig-mobile-bar button:focus-visible { outline: 2px solid #FC789A; outline-offset: 2px; }
@media (min-width: 481px) and (max-width: 1100px) {
    :root { --sig-sidebar-width: 68px; }
    .sig-sidebar { padding: 20px 8px; }
    .sig-sidebar-brand { justify-content: center; margin-bottom: 24px; }
    .sig-sidebar-brand > div { display: none; }
    .sig-sidebar-brand img { width: 40px; height: 40px; }
    .sig-sidebar-link, .sig-menu-toggle, .sig-sidebar .sig-logout-trigger {
        justify-content: center; gap: 0; padding: 12px 0;
    }
    .sig-sidebar-link > span, .sig-menu-toggle > span,
    .sig-menu-toggle > .sig-arrow, .sig-logout-trigger > span { display: none; }
    .sig-sidebar .sig-menu-group > .sig-submenu { display: none; }
    .sig-sidebar .sig-menu-group.open > .sig-menu-toggle { background: transparent; }
    .sig-sidebar .sig-menu-group:has(.sig-submenu a.active) > .sig-menu-toggle,
    .sig-sidebar .sig-menu-group.fly-open > .sig-menu-toggle { background: #FC789A; }
    .sig-sidebar .sig-menu-group.fly-open > .sig-submenu {
        display: block; position: fixed; left: 76px; top: var(--sig-fly-top, 12px);
        width: min(245px, calc(100vw - 88px)); max-height: calc(100dvh - 24px);
        overflow-y: auto; padding: 10px; border-radius: 12px;
        background: #710D3D; border: 1px solid #E4A7BD;
        box-shadow: 0 6px 22px rgba(76,16,53,.25); z-index: 1001;
    }
    .sig-sidebar .sig-menu-group.fly-open > .sig-submenu::before {
        content: attr(data-title); display: block; font-weight: bold;
        font-size: 13px; padding: 9px 14px; color: white;
        border-bottom: 1px solid rgba(255,255,255,.3);
    }
    .sig-sidebar ~ main { padding-left: 16px; padding-right: 16px; }
}
@media (max-width: 480px) {
    :root { --sig-sidebar-width: 0px; }
    .sig-mobile-bar { display: flex; align-items: center; gap: 12px;
        padding: 10px 16px; background: #710D3D; color: white;
        font: bold 16px Arial,sans-serif; }
    .sig-mobile-bar button { width: 40px; height: 40px; border-radius: 8px;
        border: 1px solid rgba(255,255,255,.4); background: transparent; color: white; cursor: pointer; }
    .sig-mobile-bar svg { width: 23px; height: 23px; vertical-align: middle; }
    .sig-sidebar { display: none; position: fixed; width: min(245px, 85vw); z-index: 1401; }
    .sig-sidebar.mobile-open { display: block; }
    .sig-mobile-backdrop.mobile-open { display: block; position: fixed; inset: 0;
        width: 100%; height: 100%; border: 0; background: rgba(35,5,25,.5); z-index: 1400; }
    .sig-sidebar ~ main { margin-left: 0 !important; padding: 16px 12px; }
    .sig-sidebar ~ main .sig-top-right { flex-wrap: wrap; max-width: 100%; }
    .sig-sidebar ~ main .sig-top-notification-panel { position: fixed; left: 10px; right: 10px; top: 120px; width: auto; max-width: none; }
}

</style>

<div class="sig-mobile-bar">
    <button type="button" id="sigMobileToggle" aria-label="Buka menu SIGATRA" aria-controls="sigSidebar" aria-expanded="false" onclick="sigMobileMenu(true)">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
    </button>
    <span>SIGATRA</span>
</div>
<button type="button" class="sig-mobile-backdrop" id="sigMobileBackdrop" aria-label="Tutup menu" onclick="sigMobileMenu(false)"></button>
<aside class="sig-sidebar" id="sigSidebar" aria-label="Menu SIGATRA">

    <!-- LOGO -->

    <div class="sig-sidebar-brand">

        <img src="assets/logo.png"
             alt="Logo SIGATRA">

        <div>

            <h2>SIGATRA</h2>

            <p>
                Inventaris Jurusan<br>
                Administrasi Niaga
            </p>

        </div>

    </div>

    <nav class="sig-sidebar-nav">

        <!-- DASHBOARD -->

        <?php if ($sbTampilDashboard): ?>

            <a
                href="dashboard.php" title="Dashboard" aria-label="Dashboard"

                class="sig-sidebar-link <?=
                    $sbMenuAktif === "dashboard"
                        ? "active" : ""
                ?>">

                <?= sbIcon("dashboard") ?>

                <span>Dashboard</span>

            </a>

        <?php endif; ?>

        <!-- KELOMPOK MENU -->

        <?php foreach (
            $sbGrupMenu as $sbNamaGrup => $sbGrupData
        ): ?>

            <?php

            if (!$sbGrupData["items"]) {
                continue;
            }

            $sbTerbuka = false;

            foreach (
                $sbGrupData["items"] as $sbItem
            ) {

                if (
                    $sbItem["kode_menu"] ===
                    $sbMenuAktif
                ) {

                    $sbTerbuka = true;

                    break;
                }
            }

            ?>

            <div class="sig-menu-group <?=
                $sbTerbuka ? "open" : ""
            ?>">

                <button
                    type="button"

                    class="sig-menu-toggle"
                    title="<?= sbAman($sbNamaGrup) ?>"
                    aria-label="<?= sbAman($sbNamaGrup) ?>"

                    aria-expanded="<?=
                        $sbTerbuka ? "true" : "false"
                    ?>"

                    onclick="sigToggleMenu(this)">

                    <?= sbIcon(
                        $sbGrupData["icon"]
                    ) ?>

                    <span>

                        <?= sbAman($sbNamaGrup) ?>

                    </span>

                    <svg
                        class="sig-arrow"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        aria-hidden="true">

                        <path d="M6 9l6 6 6-6"/>

                    </svg>

                </button>

                <div class="sig-submenu" data-title="<?= sbAman($sbNamaGrup) ?>">

                    <?php foreach (
                        $sbGrupData["items"] as $sbItem
                    ): ?>

                        <?php

                        $sbKodeMenu =
                            $sbItem["kode_menu"];

                        $sbFile =
                            $sbKodeMenu . ".php";

                        $sbTersedia = is_file(
                            __DIR__ . "/" . $sbFile
                        );

                        ?>

                        <?php if ($sbTersedia): ?>

                            <a
                                href="<?= sbAman(
                                    $sbFile
                                ) ?>"

                                class="<?=
                                    $sbMenuAktif ===
                                    $sbKodeMenu
                                        ? "active" : ""
                                ?>">

                                <?= sbAman(
                                    $sbItem["nama_menu"]
                                ) ?>

                            </a>

                        <?php else: ?>

                            <span
                                class="sig-menu-pending"
                                title="Halaman belum dibuat">

                                <?= sbAman(
                                    $sbItem["nama_menu"]
                                ) ?>

                            </span>

                        <?php endif; ?>

                    <?php endforeach; ?>

                </div>

            </div>

        <?php endforeach; ?>

    </nav>

    <!-- KELUAR -->

    <button
        type="button"
        class="sig-logout-trigger" title="Keluar" aria-label="Keluar"
        onclick="sigMobileMenu(false); sigCloseFlyouts(); bukaPopupLogout()">

        <?= sbIcon("keluar") ?>

        <span>Keluar</span>

    </button>

</aside>

<script>

const sigMiniMedia = window.matchMedia('(min-width: 481px) and (max-width: 1100px)');
const sigMobileMedia = window.matchMedia('(max-width: 480px)');
function sigCloseFlyouts() {
    document.querySelectorAll('#sigSidebar .fly-open').forEach(group => group.classList.remove('fly-open'));
    if (sigMiniMedia.matches) document.querySelectorAll('#sigSidebar .sig-menu-toggle').forEach(b => b.setAttribute('aria-expanded','false'));
}
function sigPositionFlyout(group) {
    const panel = group.querySelector('.sig-submenu');
    const button = group.querySelector('.sig-menu-toggle');
    const top = Math.max(12, Math.min(button.getBoundingClientRect().top, window.innerHeight - panel.offsetHeight - 12));
    panel.style.setProperty('--sig-fly-top', top + 'px');
}
function sigToggleMenu(button) {
    const group = button.closest('.sig-menu-group');
    if (!group) return;
    if (sigMiniMedia.matches) {
        const buka = !group.classList.contains('fly-open');
        sigCloseFlyouts();
        if (buka) { group.classList.add('fly-open'); sigPositionFlyout(group); }
        button.setAttribute('aria-expanded', String(buka));
    } else {
        group.classList.toggle('open');
        button.setAttribute('aria-expanded', String(group.classList.contains('open')));
    }
}
function sigMobileMenu(buka) {
    const sidebar = document.getElementById('sigSidebar');
    const toggle = document.getElementById('sigMobileToggle');
    buka = Boolean(buka && sigMobileMedia.matches);
    sidebar.classList.toggle('mobile-open', buka);
    document.getElementById('sigMobileBackdrop').classList.toggle('mobile-open', buka);
    toggle.setAttribute('aria-expanded', String(buka));
    if (buka) { const first = sidebar.querySelector('a,button'); if(first) first.focus(); }
    else if (sigMobileMedia.matches && sidebar.contains(document.activeElement)) toggle.focus();
}
function sigSyncSidebar() {
    sigCloseFlyouts();
    sigMobileMenu(false);
    document.querySelectorAll('#sigSidebar .sig-menu-toggle').forEach(b => b.setAttribute('aria-expanded', String(!sigMiniMedia.matches && b.closest('.sig-menu-group').classList.contains('open'))));
}
sigMiniMedia.addEventListener('change', sigSyncSidebar);
sigMobileMedia.addEventListener('change', sigSyncSidebar);
sigSyncSidebar();
document.addEventListener('click', e => { if (!e.target.closest('#sigSidebar')) sigCloseFlyouts(); });
document.addEventListener('keydown', e => { if(e.key === 'Escape') { const open = document.querySelector('#sigSidebar .fly-open'); if(open) open.querySelector('button').focus(); sigCloseFlyouts(); sigMobileMenu(false); } });
window.addEventListener('resize', () => { const open = document.querySelector('#sigSidebar .fly-open'); if(open) sigPositionFlyout(open); });
document.getElementById('sigSidebar').addEventListener('scroll', () => { const open = document.querySelector('#sigSidebar .fly-open'); if(open) sigPositionFlyout(open); });

</script>

<?php
require_once __DIR__ . "/popup_logout.php";
?>
