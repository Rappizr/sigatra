<?php
// SIGATRA V2 - Pusat Hak Akses
require_once __DIR__ . '/session_config.php';
require_once __DIR__ . '/koneksi.php';
function userAktif() {
    global $db;
    static $akun = null;
    if (($_SESSION['login'] ?? false) !== true) return null;
    if ($akun !== null) return $akun;
    $stmt = $db->prepare('SELECT u.id,u.id_user,u.nama_lengkap,u.username,u.id_role,u.admin_utama,u.email,u.nip,u.foto,u.status,r.nama_role FROM users u INNER JOIN roles r ON r.id_role=u.id_role WHERE u.id=? LIMIT 1');
    $stmt->execute([(int)($_SESSION['id_user_db'] ?? 0)]);
    $hasil = $stmt->fetch();
    if (!$hasil || $hasil['status'] !== 'Aktif' || $hasil['id_user'] !== ($_SESSION['kode_user'] ?? '') || (int)$hasil['id_role'] !== (int)($_SESSION['id_role'] ?? 0)) return null;
    return $akun = $hasil;
}
function wajibLogin() {
    if (!headers_sent()) { header('Cache-Control: no-store, no-cache, must-revalidate'); header('Pragma: no-cache'); }
    $akun = userAktif();
    if (!$akun) {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
        if (!headers_sent()) header('Location: index.php');
        else echo '<p>Sesi login tidak valid. <a href="index.php">Silakan login kembali.</a></p>';
        exit;
    }
    return $akun;
}
function adminUtama() {
    $akun = userAktif();
    return $akun !== null && $akun['id_user'] === 'USR0001' && (int)$akun['id_role'] === 1 && (int)$akun['admin_utama'] === 1;
}
function roleUser() { return userAktif()['nama_role'] ?? ''; }
// Role menentukan default, bukan batas izin operasional.
function izinManualRole($role, $menu, $aksi) {
    if (!in_array((int)$role,[1,2,3,4],true)) return false;
    $fitur = [
        'persetujuan_profil'=>['lihat','approve'], 'dashboard'=>['lihat'], 'user'=>[], 'data_user'=>['lihat','tambah','edit','hapus'],
        'barang'=>['lihat','tambah','edit','hapus','export'],
        'barang_masuk'=>['lihat','tambah','export'], 'barang_keluar'=>['lihat','tambah','export'],
        'pemindahan_barang'=>['lihat','tambah','edit','export'],
        'penghapusan_barang'=>['lihat','tambah','edit','export','approve'],
        'ruangan'=>['lihat','tambah','edit','hapus','export'],
        'penanggung_jawab'=>['lihat','tambah','edit','hapus','export','approve'],
        'transaksi_peminjaman'=>['lihat','tambah','edit','export','approve'],
        'transaksi_pengembalian'=>['lihat','tambah','export']
    ];
    return in_array($aksi,$fitur[$menu]??[],true);
}
function sigHakAkun($akun, $menu, $aksi='lihat', $default=false) {
    global $db;
    $cols=['lihat'=>'boleh_lihat','tambah'=>'boleh_tambah','edit'=>'boleh_edit','hapus'=>'boleh_hapus','export'=>'boleh_export','approve'=>'boleh_approve'];
    if (!isset($cols[$aksi])) return false;
    $role=(int)$akun['id_role'];
    $utama=!$default && ($akun['id_user']??'')==='USR0001' && $role===1 && (int)($akun['admin_utama']??0)===1;
    if ($menu==='user') return $utama && in_array($aksi,['lihat','edit'],true);
    if (!izinManualRole($role,$menu,$aksi)) return false;
    if ($utama) return true;
    $kolom=$cols[$aksi];
    $q=$db->prepare("SELECT COALESCE(up.boleh_lihat,rp.boleh_lihat,CASE WHEN m.kode_menu='dashboard' THEN 1 ELSE 0 END) AS l, COALESCE(up.$kolom,rp.$kolom,CASE WHEN m.kode_menu='dashboard' THEN 1 ELSE 0 END) AS a FROM menus m LEFT JOIN role_permissions rp ON rp.id_menu=m.id_menu AND rp.id_role=? LEFT JOIN user_permissions up ON up.id_menu=m.id_menu AND up.id_user=? WHERE m.kode_menu=? LIMIT 1");
    $q->execute([$role,$default?0:(int)($akun['id']??0),$menu]);$r=$q->fetch();
    // Dashboard awal tersedia meski belum ada baris default; override eksplisit tetap berlaku.
    if ($menu==='dashboard' && !$r) return true;
    return $r && (int)$r['l']===1 && (int)$r['a']===1;
}
function bolehAkses($menu,$aksi='lihat') {
    $akun=userAktif();return $akun ? sigHakAkun($akun,$menu,$aksi) : false;
}
// Delegasi pengelolaan akun tidak boleh menjadi jalan untuk mengambil alih akun lebih berwenang.
function sigBisaKelolaAkun($target,$default=false) {
    global $db;
    if(adminUtama()) return true;
    if(($target['id_user']??'')==='USR0001'||(int)($target['admin_utama']??0)===1) return false;
    foreach($db->query('SELECT kode_menu FROM menus')->fetchAll(PDO::FETCH_COLUMN) as $menu)
        foreach(['lihat','tambah','edit','hapus','export','approve'] as $aksi)
            if(sigHakAkun($target,$menu,$aksi,$default) && (!bolehAkses($menu,$aksi) || (sigScopePJ($menu) && !sigScopeAkun($target,$menu,$default)))) return false;
    return true;
}
function sigAdaPemberiACC($menu,$kecuali=0) {
    global $db;
    foreach($db->query("SELECT id,id_user,id_role,admin_utama FROM users WHERE status='Aktif'")->fetchAll(PDO::FETCH_ASSOC) as $u)
        if((int)$u['id']!==$kecuali && sigHakAkun($u,$menu,'approve')) return true;
    return false;
}
// PJ tetap melihat ruangan sendiri pada default; izin khusus yang disimpan admin berlaku global.
function sigScopePJ($menu) { return sigScopeAkun(userAktif(),$menu); }
function sigScopeAkun($u,$menu,$default=false) {
    global $db;if(!$u||(int)$u['id_role']!==4)return false;
    if($default)return true;
    $q=$db->prepare('SELECT 1 FROM user_permissions p JOIN menus m ON m.id_menu=p.id_menu WHERE p.id_user=? AND m.kode_menu=? LIMIT 1');
    $q->execute([(int)$u['id'],$menu]);return !$q->fetchColumn();
}
function wajibAkses($menu, $aksi = 'lihat') {
    wajibLogin();
    if (!bolehAkses($menu,$aksi)) {
        if (!headers_sent()) http_response_code(403);
        exit('Akses ditolak. Anda tidak memiliki izin untuk membuka fitur ini.');
    }
}
function menuUser() {
    global $db;
    $menus = $db->query("SELECT * FROM menus ORDER BY CASE grup_menu WHEN 'Inventaris' THEN 1 WHEN 'Transaksi Inventaris' THEN 2 WHEN 'Penanggung Jawab' THEN 3 WHEN 'Pengaturan' THEN 4 ELSE 0 END, urutan ASC")->fetchAll();
    $hasil = [];
    foreach ($menus as $menu) if (bolehAkses($menu['kode_menu'],'lihat')) $hasil[] = $menu;
    return $hasil;
}
