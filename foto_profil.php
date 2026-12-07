<?php
// SIGATRA - endpoint foto profil. Simpan sebagai foto_profil.php (UTF-8 tanpa BOM).
ob_start();
require_once __DIR__ . '/hak_akses.php';
$akun = wajibLogin();
function sigFotoBersih() {
    while (ob_get_level() > 0) { ob_end_clean(); }
}
function sigFotoGagal($status, $pesan) {
    sigFotoBersih();
    http_response_code($status);
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    exit($pesan);
}
try {
    $uid = (int)$akun['id'];
    $preview = isset($_GET['pengajuan']);
    if ($preview) {
        $id = filter_var($_GET['pengajuan'], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if (!$id) sigFotoGagal(400, 'ID pengajuan tidak valid.');
    } else {
        if (!preg_match('/^pengajuan:([0-9]+)$/D', (string)($akun['foto'] ?? ''), $m)) {
            sigFotoGagal(404, 'Belum ada referensi foto profil aktif.');
        }
        $id = (int)$m[1];
    }
    $stmt = $db->prepare('SELECT id_user, status, foto_baru FROM pengajuan_profil WHERE id = ?');
    $stmt->execute([$id]);
    $r = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$r) sigFotoGagal(404, 'Foto pengajuan tidak ditemukan.');
    $owner = (int)$r['id_user'] === $uid;
    if (!$owner && (!$preview || !bolehAkses('persetujuan_profil','lihat'))) {
        sigFotoGagal(403, 'Tidak memiliki izin melihat foto pengajuan.');
    }
    if (!$preview && (!$owner || $r['status'] !== 'Disetujui')) sigFotoGagal(403, 'Foto belum menjadi foto profil aktif.');
    $bytes = $r['foto_baru'];
    if (is_resource($bytes)) $bytes = stream_get_contents($bytes);
    if (!is_string($bytes) || $bytes === '') sigFotoGagal(404, 'Data gambar kosong di database.');
    if (strlen($bytes) > 2097152) sigFotoGagal(422, 'Ukuran gambar melebihi 2 MB.');
    $info = @getimagesizefromstring($bytes);
    $mime = $info['mime'] ?? '';
    if (!in_array($mime, ['image/jpeg','image/png','image/webp'], true)) sigFotoGagal(422, 'Data gambar dalam database tidak dikenali sebagai JPG, PNG atau WEBP.');
    if ($info[0] > 4000 || $info[1] > 4000) sigFotoGagal(422, 'Dimensi gambar melebihi batas.');
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    sigFotoBersih();
    header('Content-Type: '.$mime);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store, max-age=0');
    echo $bytes;
    exit;
} catch (Throwable $e) {
    error_log('SIGATRA foto profil: '.$e->getMessage());
    sigFotoGagal(500, 'Foto tidak dapat dibaca. Periksa log PHP atau koneksi database.');
}
