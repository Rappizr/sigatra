
<?php

require_once __DIR__.'/hak_akses.php';

wajibAkses('barang','lihat');

$bA=wajibLogin();$bUid=(int)$bA['id'];$bRole=(int)$bA['id_role'];

$bAdd=bolehAkses('barang','tambah');$bEdit=bolehAkses('barang','edit');$bArchive=bolehAkses('barang','hapus');$bExport=bolehAkses('barang','export');

function bE($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}

function bQ($sql,$p=[]){global $db;$s=$db->prepare($sql);$s->execute($p);return $s;}

function bFail($s){throw new RuntimeException($s);}

function bOptions($a,$sel=''){foreach($a as $k=>$v)echo '<option value="'.bE($k).'"'.((string)$k===(string)$sel?' selected':'').'>'.bE($v).'</option>';}

$bCat=['BHP'=>'BHP','ATK'=>'ATK','Lainnya'=>'Lainnya'];$bCond=['Baik'=>'Baik','Rusak'=>'Rusak','Perbaikan'=>'Perbaikan','Hilang'=>'Hilang'];$bStatuses=['Tersedia'=>'Tersedia','Dipinjam'=>'Dipinjam','Rusak'=>'Rusak','Perbaikan'=>'Perbaikan','Hilang'=>'Hilang','Tidak Tersedia'=>'Tidak Tersedia'];

if(empty($_SESSION['csrf_barang']))$_SESSION['csrf_barang']=bin2hex(random_bytes(32));$bCsrf=$_SESSION['csrf_barang'];$bErr='';$bMsg=$_SESSION['pesan_barang']??'';unset($_SESSION['pesan_barang']);

$bScope=' WHERE b.deleted_at IS NULL ';$bParams=[];

if(sigScopePJ('barang')){$bScope.=" AND r.deleted_at IS NULL AND r.status='Aktif' AND pj.id_user=? AND pj.status='Aktif' AND pj.deleted_at IS NULL ";$bParams[]=$bUid;}

$bBase="SELECT b.*,r.nama_ruangan,r.id_ruangan AS kode_ruangan,r.gedung,pj.id AS pj_id,pj.nama_pj,COALESCE(l.dipinjam,0) AS jumlah_dipinjam FROM barang b LEFT JOIN (SELECT id_barang,SUM(GREATEST(CAST(jumlah_pinjam AS SIGNED)-CAST(jumlah_dikembalikan AS SIGNED),0)) AS dipinjam FROM transaksi_peminjaman WHERE status='Dipinjam' AND stok_diterapkan=1 GROUP BY id_barang) l ON l.id_barang=b.id JOIN ruangan r ON r.id=b.id_ruangan LEFT JOIN penugasan_ruangan p ON p.id_ruangan=r.id AND p.status='Aktif' LEFT JOIN penanggung_jawab pj ON pj.id=p.id_pj AND pj.deleted_at IS NULL ";

if(isset($_GET['foto'])){

 $row=bQ($bBase.$bScope.' AND b.id=?',array_merge($bParams,[(int)$_GET['foto']]))->fetch();$name=$row['foto']??'';

 if(!preg_match('/^barang_[a-f0-9]{32}\\.(jpg|png|webp)$/D',$name)){http_response_code(404);exit;}

 $path=__DIR__.'/assets/foto_barang/'.$name;$info=@getimagesize($path);if(!$info||!in_array($info['mime'],['image/jpeg','image/png','image/webp'],true)){http_response_code(404);exit;}header('Content-Type: '.$info['mime']);header('X-Content-Type-Options: nosniff');header('Cache-Control: private, no-store');readfile($path);exit;

}

if($_SERVER['REQUEST_METHOD']==='POST'){

 $newFile=null;

 try{

 if(!hash_equals($bCsrf,(string)($_POST['csrf']??'')))bFail('Token keamanan tidak valid.');

 $act=(string)($_POST['aksi']??'');$id=(int)($_POST['id']??0);if(empty(['tambah'=>$bAdd,'edit'=>$bEdit,'arsip'=>$bArchive][$act]))bFail('Akses ditolak.');

 $db->beginTransaction();bQ("SELECT id FROM users WHERE id_user='USR0001' FOR UPDATE")->fetch();$actor=bQ('SELECT id_role,status FROM users WHERE id=? FOR UPDATE',[$bUid])->fetch();if(!$actor||(int)$actor['id_role']!==$bRole||$actor['status']!=='Aktif')bFail('Sesi tidak valid.');if(!bolehAkses('barang',['tambah'=>'tambah','edit'=>'edit','arsip'=>'hapus'][$act]))bFail('Akses ditolak.');

 $old=null;if($act!=='tambah'){$old=bQ('SELECT * FROM barang WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$id])->fetch();if(!$old)bFail('Barang tidak ditemukan.');if(sigScopePJ('barang')&&!bQ("SELECT p.id FROM penugasan_ruangan p JOIN penanggung_jawab pj ON pj.id=p.id_pj JOIN ruangan r ON r.id=p.id_ruangan WHERE p.id_ruangan=? AND p.status='Aktif' AND pj.id_user=? AND pj.status='Aktif' AND pj.deleted_at IS NULL AND r.status='Aktif' AND r.deleted_at IS NULL FOR UPDATE",[(int)$old['id_ruangan'],$bUid])->fetch())bFail('Barang berada di luar ruangan tanggung jawab Anda.');}

 $hasTransactions=(int)bQ("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('barang_masuk','barang_keluar','pemindahan_barang','penghapusan_barang','transaksi_peminjaman','transaksi_pengembalian')")->fetchColumn()>0;

 if($act==='arsip'){if((int)$old['jumlah']!==0)bFail('Arsip hanya untuk stok nol.');foreach(['barang_masuk'=>['id_barang'],'barang_keluar'=>['id_barang'],'pemindahan_barang'=>['id_barang','id_barang_tujuan'],'penghapusan_barang'=>['id_barang'],'transaksi_peminjaman'=>['id_barang'],'transaksi_pengembalian'=>['id_barang']] as $tbl=>$cols){if(!bQ('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$tbl])->fetchColumn())continue;foreach($cols as $col){if(bQ('SELECT 1 FROM '.$tbl.' WHERE '.$col.'=? LIMIT 1',[$id])->fetchColumn())bFail('Barang memiliki riwayat transaksi dan tidak dapat diarsipkan.');}}bQ('UPDATE barang SET deleted_at=NOW() WHERE id=?',[$id]);$msg='Barang berhasil diarsipkan.';}

 else{

 $d=[];foreach(['id_barang','nama_barang','kategori_barang','kategori_lainnya','tahun_perolehan','sumber_perolehan','spesifikasi','kondisi_barang'] as $k)$d[$k]=trim((string)($_POST[$k]??''));

 // ID dibuat di server setelah penguncian transaksi, bukan dari input pengguna.
 if($act==='tambah'){
   $next=(int)bQ("SELECT COALESCE(MAX(CAST(SUBSTRING(id_barang,4) AS UNSIGNED)),0) FROM barang WHERE id_barang REGEXP '^BRG[0-9]{4,10}$'")->fetchColumn()+1;
   do{$d['id_barang']='BRG'.str_pad((string)$next++,4,'0',STR_PAD_LEFT);}while(bQ('SELECT 1 FROM barang WHERE id_barang=? LIMIT 1',[$d['id_barang']])->fetchColumn());
 }else{$d['id_barang']=$old['id_barang'];}
 $room=(int)($_POST['id_ruangan']??0);$qty=filter_var($_POST['jumlah']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>2147483647]]);

 foreach(['id_barang'=>100,'nama_barang'=>150,'kategori_lainnya'=>150,'sumber_perolehan'=>150,'spesifikasi'=>2000] as $k=>$max)if(mb_strlen($d[$k])>$max)bFail('Isian terlalu panjang: '.$k);

 if(!$d['id_barang']||!$d['nama_barang']||!isset($bCat[$d['kategori_barang']])||!isset($bCond[$d['kondisi_barang']])||!preg_match('/^\\d{4}$/D',$d['tahun_perolehan'])||(int)$d['tahun_perolehan']<1901||(int)$d['tahun_perolehan']>(int)date('Y')||$qty===false)bFail('Periksa kode, nama, kategori, kondisi, tahun dan jumlah.');

 if($d['kategori_barang']==='Lainnya'&&!$d['kategori_lainnya'])bFail('Isi kategori lainnya.');if($d['kategori_barang']!=='Lainnya')$d['kategori_lainnya']=null;

 if(!bQ("SELECT id FROM ruangan WHERE id=? AND status='Aktif' AND deleted_at IS NULL FOR UPDATE",[$room])->fetch())bFail('Pilih ruangan aktif.');if(sigScopePJ('barang')&&!bQ("SELECT p.id FROM penugasan_ruangan p JOIN penanggung_jawab pj ON pj.id=p.id_pj WHERE p.id_ruangan=? AND p.status='Aktif' AND pj.id_user=? AND pj.status='Aktif' AND pj.deleted_at IS NULL FOR UPDATE",[$room,$bUid])->fetch())bFail('Ruangan di luar tanggung jawab Anda.');

 if(bQ('SELECT id FROM barang WHERE id_barang=? AND id<>?',[$d['id_barang'],$id])->fetch())bFail('Kode inventaris sudah digunakan.');

 if($old&&$hasTransactions&&((int)$old['jumlah']!==$qty||(int)$old['id_ruangan']!==$room||$old['id_barang']!==$d['id_barang']||$old['kondisi_barang']!==$d['kondisi_barang']))bFail('Perubahan stok, lokasi, kode dan kondisi harus melalui modul transaksi setelah tabel transaksi tersedia.');

 $status=$d['kondisi_barang']==='Baik'?($qty>0?'Tersedia':'Tidak Tersedia'):$d['kondisi_barang'];if($old&&$hasTransactions)$status=$old['status_barang'];

 $photo=$old['foto']??null;

 if(isset($_FILES['foto'])&&$_FILES['foto']['error']!==UPLOAD_ERR_NO_FILE){$f=$_FILES['foto'];if($f['error']!==UPLOAD_ERR_OK||$f['size']>2097152||!is_uploaded_file($f['tmp_name']))bFail('Foto maksimal 2 MB.');$info=@getimagesize($f['tmp_name']);$ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$info['mime']??'']??null;if(!$ext||$info[0]>4000||$info[1]>4000)bFail('Foto JPG, PNG atau WEBP tidak valid.');$dir=__DIR__.'/assets/foto_barang';if(!is_dir($dir)&&!mkdir($dir,0755,true))bFail('Folder foto tidak tersedia.');$photo='barang_'.bin2hex(random_bytes(16)).'.'.$ext;$newFile=$dir.'/'.$photo;if(!move_uploaded_file($f['tmp_name'],$newFile))bFail('Foto gagal disimpan.');}

 $d['jumlah']=$qty;$d['id_ruangan']=$room;$d['status_barang']=$status;$d['foto']=$photo;$keys=array_keys($d);$values=array_values($d);

 if($act==='tambah'){bQ('INSERT INTO barang('.implode(',',$keys).') VALUES('.implode(',',array_fill(0,count($keys),'?')).')',$values);$msg='Barang berhasil ditambahkan. ID Barang: '.$d['id_barang'];}else{$values[]=$id;bQ('UPDATE barang SET '.implode('=?,',$keys).'=? WHERE id=?',$values);$msg='Data barang berhasil diperbarui.';}

 }

 $db->commit();$_SESSION['pesan_barang']=$msg;header('Location: barang.php');exit;

 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();if($newFile&&is_file($newFile))unlink($newFile);if($e instanceof PDOException){error_log($e->getMessage());$bErr='Data gagal disimpan. Periksa struktur database.';}else $bErr=$e->getMessage();}

}

$bAll=bQ($bBase.$bScope.' ORDER BY b.id',$bParams)->fetchAll();

$bRooms=[];$bYears=[];$bPjs=['none'=>'Belum Ada PJ'];$bCategories=$bCat;foreach($bAll as &$r){$r['kategori_label']=$r['kategori_barang']==='Lainnya'?($r['kategori_lainnya']?:'Lainnya'):$r['kategori_barang'];$bRooms[$r['id_ruangan']]=$r['kode_ruangan'].' - '.$r['nama_ruangan'];$bYears[$r['tahun_perolehan']]=$r['tahun_perolehan'];if($r['pj_id'])$bPjs[$r['pj_id']]=$r['nama_pj'];}unset($r);krsort($bYears);

$bRoomForm=[];if($bAdd||$bEdit)foreach(bQ("SELECT r.id,r.id_ruangan,r.nama_ruangan FROM ruangan r WHERE r.deleted_at IS NULL AND r.status='Aktif'".(sigScopePJ('barang')?" AND EXISTS (SELECT 1 FROM penugasan_ruangan p JOIN penanggung_jawab pj ON pj.id=p.id_pj WHERE p.id_ruangan=r.id AND p.status='Aktif' AND pj.id_user=? AND pj.status='Aktif' AND pj.deleted_at IS NULL)":"")." ORDER BY r.nama_ruangan",sigScopePJ('barang')?[$bUid]:[])->fetchAll() as $r)$bRoomForm[$r['id']]=$r['id_ruangan'].' - '.$r['nama_ruangan'];

$bFilters=['kategori'=>['Kategori','kategori_barang',$bCat],'ruangan'=>['Ruangan','id_ruangan',$bRooms],'kondisi'=>['Kondisi','kondisi_barang',$bCond],'tahun'=>['Tahun','tahun_perolehan',$bYears],'status'=>['Status','status_barang',$bStatuses],'pj'=>['Penanggung Jawab','pj_id',$bPjs]];

function bFilter($rows,$prefix,$search=false){global $bFilters;return array_values(array_filter($rows,function($r)use($prefix,$search,$bFilters){foreach($bFilters as $key=>$f){$v=(string)($_GET[$prefix.$key]??'');if($v==='')continue;if($key==='pj'&&$v==='none'){if($r['pj_id'])return false;}elseif((string)$r[$f[1]]!==$v)return false;}if($search){$q=trim((string)($_GET['cari']??''));if($q!==''&&mb_stripos(implode(' ',[$r['id_barang'],$r['nama_barang'],$r['nama_ruangan'],$r['nama_pj'],$r['kategori_label']]),$q)===false)return false;}return true;}));}

function bPdfText($v){$s=(string)$v;if(function_exists('iconv')){$c=iconv('UTF-8','Windows-1252//TRANSLIT//IGNORE',$s);if($c!==false)$s=$c;}return str_replace(['\\','(',')',"\r","\n"],['\\\\','\\(','\\)',' ',' '],$s);}

function bPdf($rows,$subtitle){
 require_once __DIR__.'/export_template.php';
 global $bA;
 $officer=bQ('SELECT nama_lengkap FROM users WHERE id=?',[(int)$bA['id']])->fetchColumn() ?: '-';
 $headers=['No.','ID Barang','Nama Barang','Kategori','Tahun','Jumlah','Kondisi','Status','Ruangan','Penanggung Jawab']; $widths=[28,80,120,70,45,45,65,85,100,147];
 $columns=[]; foreach($headers as $i=>$label) $columns[]=['key'=>$i===0?'__no':(string)$i,'label'=>$label,'width'=>$widths[$i],'align'=>in_array($label,['No.','Jumlah','Masuk','Keluar','Awal','Akhir','Tahun'])?'center':'left'];
 $data=[]; foreach($rows as $r) $data[]=[0,$r['id_barang'],$r['nama_barang'],$r['kategori_label'],$r['tahun_perolehan'],$r['jumlah'],$r['kondisi_barang'],$r['status_barang'],$r['nama_ruangan'],$r['nama_pj']??'Belum Ada PJ'];
 return sigatraExportPDF(['title'=>'Rekap Barang','subtitle'=>$subtitle,'columns'=>$columns,'rows'=>$data,'identity'=>['Jurusan'=>'Administrasi Niaga','Cakupan'=>$subtitle],'summary'=>['Jumlah data'=>count($rows),'Total unit'=>array_sum(array_column($rows,'jumlah'))],'officer'=>$officer,'orientation'=>'landscape']);
}

if(isset($_GET['preview_pdf']) || isset($_GET['export'])){
 if(!$bExport){http_response_code(403);exit('Akses ditolak.');}
 $preview=isset($_GET['preview_pdf']);
 $mode=(string)($_GET[$preview?'preview_pdf':'export']??'');
 if(!in_array($mode,['pilihan','semua'],true)){http_response_code(400);exit('Mode tidak valid.');}
 $rows=$mode==='semua'?$bAll:bFilter($bAll,'ex_');
 $pdf=bPdf($rows,$mode==='semua'?'Seluruh data sesuai hak akses':'Data berdasarkan filter export');
 header('Content-Type: application/pdf');
 header('Cache-Control: private, no-store');
 header('X-Content-Type-Options: nosniff');
 header('Content-Disposition: '.($preview?'inline':'attachment').'; filename="SIGATRA_Barang_'.date('Ymd_His').'.pdf"');
 header('Content-Length: '.strlen($pdf));echo $pdf;exit;
}


$bTotal=0;$bAvailable=0;$bBorrowed=0;$bProblem=0;foreach($bAll as $r){$q=(int)$r['jumlah'];$loan=(int)$r['jumlah_dipinjam'];$bTotal+=$q+$loan;$bBorrowed+=$loan;if($r['kondisi_barang']==='Baik')$bAvailable+=$q;else $bProblem+=$q;}

$bFiltered=bFilter($bAll,'');$bCount=count($bFiltered);$bPages=max(1,(int)ceil($bCount/10));$bPage=max(1,min($bPages,(int)($_GET['page']??1)));$bOffset=($bPage-1)*10;$bData=array_slice($bFiltered,$bOffset,10);

function bIcon($n){$a=['box'=>'<path d="M3 7l9-4 9 4v14H3zM3 7l9 5 9-5M12 12v9"/>','plus'=>'<path d="M12 5v14M5 12h14"/>','eye'=>'<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>','edit'=>'<path d="m16 3 5 5-12 12-6 1 1-6zM13 6l5 5"/>','archive'=>'<rect x="3" y="3" width="18" height="5" rx="1"/><path d="M5 8v13h14V8M10 12h4"/>','export'=>'<path d="M12 3v12m-5-5 5 5 5-5M4 16v5h16v-5"/>'];return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.($a[$n]??'').'</svg>';}

?>

<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Barang | SIGATRA</title>

<style>

:root{--b-dark:#4C1035;--b-marun:#710D3D;--b-pink:#FC789A;--b-soft:#FFF0F3;--b-bg:#ffffff;--b-border:#e8c7d5;--b-shadow:0 6px 20px -10px rgba(113,13,61,.16);--b-ease:cubic-bezier(.22,1,.36,1)}*{box-sizing:border-box}body{margin:0;font-family:Arial,Helvetica,sans-serif;background:#ffffff;color:var(--b-dark)}button,input,select,textarea{font-family:inherit}button{cursor:pointer}[hidden]{display:none!important}.b-main{margin-left:245px;padding:22px 25px;min-height:100vh;background:#ffffff}.b-heading{display:flex;align-items:center;justify-content:space-between;gap:15px;margin-bottom:22px}.b-heading h1{display:flex;align-items:center;gap:10px;margin:0 0 7px;color:var(--b-marun);font-size:26px}.b-heading h1 svg{width:28px;height:28px}.b-heading p{margin:0;color:#8b5d74;font-size:12px}.b-btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;padding:12px 17px;background:linear-gradient(120deg,#D7296C,#710D3D);border:none;border-radius:10px;color:white;font-size:12px;font-weight:bold;text-decoration:none;white-space:nowrap;box-shadow:0 6px 14px -6px rgba(113,13,61,.45);transition:transform .2s var(--b-ease),filter .18s ease,box-shadow .22s var(--b-ease)}.b-btn svg{width:16px;height:16px}.b-btn-light{background:#ffffff;border:1px solid var(--b-border);color:var(--b-marun);box-shadow:0 4px 12px -8px rgba(113,13,61,.25)}.b-btn:hover:not(:disabled){filter:brightness(.97);transform:translateY(-1px)}.b-btn:active:not(:disabled){transform:scale(.97)}.b-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin-bottom:20px}.b-stat{padding:19px;background:#ffffff;border:1px solid #f0dbe4;border-left:5px solid #f48fb1;border-radius:16px;box-shadow:0 6px 18px -8px rgba(113,13,61,.14);opacity:0;transform:translateY(10px);transition:opacity .55s var(--b-ease),transform .55s var(--b-ease),box-shadow .22s ease}.b-stat span{display:block;font-size:12px;color:#6e4f60;margin-bottom:9px}.b-stat strong{display:block;font-size:28px;color:#9d174d;opacity:0;transform:translateY(5px);transition:opacity .5s var(--b-ease),transform .5s var(--b-ease)}.b-stats.is-visible .b-stat{opacity:1;transform:translateY(0)}.b-stats.is-visible .b-stat:nth-child(1){transition-delay:.05s;border-left-color:#f48fb1}.b-stats.is-visible .b-stat:nth-child(2){transition-delay:.12s;border-left-color:#ec407a}.b-stats.is-visible .b-stat:nth-child(3){transition-delay:.19s;border-left-color:#c2185b}.b-stats.is-visible .b-stat:nth-child(4){transition-delay:.26s;border-left-color:#710d3d}.b-stats.is-visible .b-stat:hover{transform:translateY(-3px);box-shadow:0 12px 24px -10px rgba(113,13,61,.22)}.b-stats.is-visible .b-stat strong{opacity:1;transform:translateY(0)}.b-stats.is-visible .b-stat:nth-child(1) strong{transition-delay:.12s;color:#9d174d}.b-stats.is-visible .b-stat:nth-child(2) strong{transition-delay:.19s;color:#be185d}.b-stats.is-visible .b-stat:nth-child(3) strong{transition-delay:.26s;color:#9d174d}.b-stats.is-visible .b-stat:nth-child(4) strong{transition-delay:.33s;color:#710d3d}@media(prefers-reduced-motion:reduce){.b-stat,.b-stat strong,.b-overlay,.b-modal,.b-btn{opacity:1!important;transform:none!important;transition:none!important}}.b-field label{display:block;margin-bottom:8px;font-size:12px;font-weight:bold;color:var(--b-marun)}.b-input{width:100%;min-height:42px;padding:10px 12px;background:#ffffff;border:1px solid var(--b-border);border-radius:9px;outline:none;color:var(--b-dark);font-size:12px;transition:border-color .15s ease,box-shadow .15s ease}.b-input:focus{border-color:var(--b-marun);box-shadow:0 0 0 3px rgba(215,41,108,.12)}.b-input:disabled{background:#F6EFF3;color:#97657D}textarea.b-input{resize:vertical;min-height:75px}.b-filter{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;align-items:end;padding:17px;margin-bottom:20px;background:#ffffff;border:1px solid var(--b-border);border-radius:16px;box-shadow:var(--b-shadow)}.b-table-wrap{overflow-x:auto;background:#ffffff;border:1px solid var(--b-border);border-radius:16px;box-shadow:var(--b-shadow)}.b-table{width:100%;min-width:1650px;border-collapse:collapse;font-size:12px}.b-table th,.b-table td{padding:15px 12px;border:1px solid var(--b-border);vertical-align:middle;text-align:left;line-height:1.5}.b-table th{background:#FADCE7;color:var(--b-marun);white-space:nowrap}.b-table tbody tr:nth-child(even){background:#FFF8FA}.b-table tbody tr{transition:background-color .15s ease}.b-table tbody tr:hover{background:#fdebf2}.b-actions{display:flex;align-items:center;gap:6px}.b-action{display:flex;align-items:center;justify-content:center;width:34px;height:34px;padding:7px;background:#FFF0F3;border:1px solid var(--b-border);border-radius:8px;color:var(--b-marun);transition:background-color .15s ease,transform .15s ease}.b-action svg{width:17px;height:17px}.b-action:hover{background:#FFD7E5;transform:translateY(-1px)}.b-status{display:inline-block;padding:6px 10px;margin:3px 0;border-radius:20px;font-size:10px;font-weight:bold;background:#E6F7EE;color:#187451}.b-status.yellow{background:#FFF1CD;color:#946500}.b-status.red{background:#FFE0E9;color:#A02051}.b-alert{padding:14px;margin-bottom:20px;background:#DDF5E9;border:1px solid #A6DCC0;color:#187451;border-radius:12px;font-size:13px;box-shadow:var(--b-shadow)}.b-alert.error{background:#FFE0E9;border-color:var(--b-pink);color:#A02051}.b-hint{font-size:11px;color:#8b5d74;line-height:1.7}.b-bottom{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:15px;margin-top:20px;font-size:12px;color:#8b5d74}.b-pages{display:flex;flex-wrap:wrap;gap:5px}.b-pages a{padding:8px 11px;background:#ffffff;border:1px solid var(--b-border);border-radius:8px;color:var(--b-marun);font-size:12px;text-decoration:none;transition:background-color .15s ease}.b-pages a:hover{background:#fadce7}.b-pages a.active{background:var(--b-marun);color:white;border-color:var(--b-marun)}.b-export{margin-top:22px;padding:17px;background:#ffffff;border:1px solid var(--b-border);border-radius:16px;box-shadow:var(--b-shadow)}.b-export h3{display:flex;align-items:center;gap:7px;margin:0 0 6px;color:var(--b-marun);font-size:15px}.b-export h3 svg{width:18px;height:18px;vertical-align:middle}.b-export p{margin:0 0 14px}.b-export-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}.b-export-actions{display:flex;justify-content:flex-end;gap:10px;flex-wrap:wrap;margin-top:12px}.b-overlay{display:none;position:fixed;inset:0;z-index:5000;padding:20px;background:rgba(50,17,38,.48);backdrop-filter:blur(5px);align-items:center;justify-content:center;opacity:0;transition:opacity .28s var(--b-ease)}.b-overlay.open{display:flex}.b-overlay.show{opacity:1}.b-modal{width:750px;max-width:100%;max-height:90vh;overflow-y:auto;padding:25px;background:#ffffff;border:1px solid var(--b-border);border-radius:17px;box-shadow:0 18px 42px rgba(76,16,53,.24);opacity:0;transform:translateY(14px) scale(.975);transition:opacity .32s var(--b-ease),transform .34s var(--b-ease);will-change:transform,opacity}.b-overlay.show .b-modal{opacity:1;transform:translateY(0) scale(1)}.b-modal-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:22px}.b-modal-head h2{margin:0;color:var(--b-marun);font-size:20px}.b-close{border:none;background:transparent;color:var(--b-marun);font-size:26px;line-height:1;border-radius:8px;padding:2px 8px;transition:background-color .18s ease,transform .18s var(--b-ease)}.b-close:hover{background:#FFF0F3;transform:rotate(90deg)}.b-form,.b-detail{display:grid;grid-template-columns:1fr 1fr;gap:18px}.b-full{grid-column:1/-1}.b-form input[type=file]{height:auto}.b-form-actions{display:flex;justify-content:flex-end;gap:10px;margin-top:10px}.b-confirm{width:430px;text-align:center;background:#FFF5F8;padding:30px}.b-confirm-icon{width:80px;height:80px;display:flex;align-items:center;justify-content:center;margin:0 auto 20px;border-radius:22px;background:#FFD7E5;color:var(--b-marun)}.b-confirm-icon svg{width:40px;height:40px}.b-confirm h2{color:var(--b-marun);font-size:20px}.b-confirm p{font-size:14px;line-height:1.7}.b-confirm-buttons{display:flex;justify-content:center;gap:10px;margin-top:25px}.b-confirm-buttons .b-btn{min-width:120px;border-radius:25px}.b-detail-item{padding:15px;border:1px solid var(--b-border);border-radius:12px;background:#FFF8FA}.b-detail-item span{display:block;color:#8b5d74;font-size:11px;margin-bottom:8px}.b-detail-item strong{display:block;color:var(--b-marun);font-size:13px;overflow-wrap:anywhere;white-space:pre-wrap}.b-thumb{width:54px;height:54px;object-fit:cover;border-radius:9px;border:1px solid #e4a7bd}.b-filter-buttons{display:flex;gap:8px;align-items:end}.b-btn:disabled{opacity:.5;cursor:not-allowed;transform:none}.b-export-actions [hidden]{display:none!important}@media(max-width:1150px){.b-filter,.b-export-grid{grid-template-columns:1fr 1fr}}@media(max-width:800px){.b-main{margin-left:0;padding:20px}.b-heading{flex-wrap:wrap}.b-stats,.b-filter,.b-export-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:480px){.b-stats,.b-filter,.b-form,.b-detail,.b-export-grid{grid-template-columns:1fr}}

</style></head><body>

<?php require_once __DIR__.'/sidebar.php'; ?>

<main class="b-main"><?php require_once __DIR__.'/topbar.php'; ?>

<div class="b-heading"><div><h1><?=bIcon('box')?> Barang</h1><p>Kelola seluruh data inventaris Jurusan Administrasi Niaga.</p></div><?php if($bAdd):?><button class="b-btn" type="button" onclick="bOpenForm()"><?=bIcon('plus')?> Tambah Data Barang</button><?php endif;?></div>

<?php if($bMsg):?><div class="b-alert"><?=bE($bMsg)?></div><?php endif;?><?php if($bErr):?><div class="b-alert error"><?=bE($bErr)?></div><?php endif;?>

<section class="b-stats" data-b-stats><?php foreach(['Total Barang'=>$bTotal,'Barang Tersedia'=>$bAvailable,'Barang Dipinjam'=>$bBorrowed,'Barang Bermasalah'=>$bProblem] as $k=>$v):?><div class="b-stat"><span><?=bE($k)?></span><strong><?=$v?></strong></div><?php endforeach;?></section>

<form method="get" class="b-filter"><?php foreach($bFilters as $k=>$f):?><div class="b-field"><label for="bF_<?=bE($k)?>"><?=bE($f[0])?></label><select class="b-input" id="bF_<?=bE($k)?>" name="<?=bE($k)?>"><option value="">Semua <?=bE($f[0])?></option><?php bOptions($f[2],$_GET[$k]??'');?></select></div><?php endforeach;?><div class="b-filter-buttons"><button class="b-btn">Filter</button><a href="barang.php" class="b-btn b-btn-light">Reset</a></div></form>

<div class="b-table-wrap"><table class="b-table"><thead><tr><?php foreach(['No.','ID Barang','Foto','Nama Barang','Kategori','Tahun','Sumber Perolehan','Spesifikasi','Jumlah','Status','Kondisi','Ruangan','Penanggung Jawab','Aksi'] as $h):?><th><?=bE($h)?></th><?php endforeach;?></tr></thead><tbody>

<?php if(!$bData):?><tr><td colspan="14" style="text-align:center;padding:35px">Belum ada data barang sesuai filter.</td></tr><?php endif;?>

<?php foreach($bData as $i=>$r):$json=bE(json_encode($r,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE));?><tr><td><?=$bOffset+$i+1?></td><td><strong><?=bE($r['id_barang'])?></strong></td><td><?php if($r['foto']):?><a href="barang.php?foto=<?=(int)$r['id']?>" target="_blank" rel="noopener"><img class="b-thumb" src="barang.php?foto=<?=(int)$r['id']?>" alt="Foto barang"></a><?php else:?>-<?php endif;?></td><td><?=bE($r['nama_barang'])?></td><td><?=bE($r['kategori_label'])?></td><td><?=bE($r['tahun_perolehan'])?></td><td><?=bE($r['sumber_perolehan'])?></td><td><?=bE($r['spesifikasi'])?></td><td><?=bE($r['jumlah'])?></td><td><span class="b-status <?=$r['status_barang']==='Tersedia'?'green':($r['status_barang']==='Dipinjam'?'yellow':'red')?>"><?=bE($r['status_barang'])?></span></td><td><span class="b-status <?=$r['kondisi_barang']==='Baik'?'green':($r['kondisi_barang']==='Perbaikan'?'yellow':'red')?>"><?=bE($r['kondisi_barang'])?></span></td><td><?=bE($r['nama_ruangan'])?></td><td><?=bE($r['nama_pj']??'Belum Ada PJ')?></td><td><div class="b-actions"><button type="button" class="b-action" title="Lihat Detail" data-row="<?=$json?>" onclick="bDetail(this)"><?=bIcon('eye')?></button><?php if($bEdit):?><button type="button" class="b-action" title="Edit" data-row="<?=$json?>" onclick="bOpenForm(this)"><?=bIcon('edit')?></button><?php endif;?><?php if($bArchive):?><button type="button" class="b-action" title="Arsip" data-row="<?=$json?>" onclick="bArchive(this)"><?=bIcon('archive')?></button><?php endif;?></div></td></tr><?php endforeach;?></tbody></table></div>

<div class="b-bottom"><span>Menampilkan <?=count($bData)?> dari <?=$bCount?> data barang.</span><div class="b-pages"><?php for($i=1;$i<=$bPages;$i++):$q=$_GET;unset($q['cari']);$q['page']=$i;?><a class="<?=$i===$bPage?'active':''?>" href="<?=bE('barang.php?'.http_build_query($q))?>"><?=$i?></a><?php endfor;?></div></div>

<?php if($bExport):?><section class="b-export"><h3><?=bIcon('export')?> Export Seluruh Data Barang</h3><p class="b-hint">Export semua data atau pilih berdasarkan kategori, ruangan, kondisi, tahun, status, dan penanggung jawab. Periksa hasil PDF terlebih dahulu sebelum mengunduh.</p><form method="get" id="bExportForm"><div class="b-export-grid"><?php foreach($bFilters as $k=>$f):?><div class="b-field"><label for="ex_<?=bE($k)?>"><?=bE($f[0])?></label><select class="b-input" name="ex_<?=bE($k)?>" id="ex_<?=bE($k)?>"><option value="">Semua <?=bE($f[0])?></option><?php bOptions($f[2]);?></select></div><?php endforeach;?></div><div class="b-export-actions"><button class="b-btn" type="submit" name="preview_pdf" value="pilihan"><?=bIcon('eye')?> Preview Data Pilihan</button><button class="b-btn b-btn-light" type="submit" name="preview_pdf" value="semua"><?=bIcon('eye')?> Preview Semua Data</button></div></form><div id="bExportPreview" hidden style="margin-top:20px;border-top:1px solid var(--b-border);padding-top:17px"><h3><?=bIcon('eye')?> Preview PDF Data Barang</h3><p class="b-hint" id="bExportInfo" role="status">Periksa seluruh halaman sebelum mengunduh.</p><iframe id="bPdfFrame" title="Pratinjau PDF Data Barang" style="width:100%;height:65vh;min-height:300px;border:1px solid var(--b-border);border-radius:10px;background:white"></iframe><div class="b-export-actions"><button type="button" class="b-btn b-btn-light" id="bCancelPreview">Tutup Preview</button><a id="bOpenPdf" class="b-btn b-btn-light" target="_blank" rel="noopener" hidden>Buka PDF di Tab Baru</a><button type="button" class="b-btn" id="bDownloadPdf" disabled><?=bIcon('export')?> Export PDF</button></div></div></section><?php endif;?>

</main>

<?php if($bAdd||$bEdit):?><div class="b-overlay" id="bModalForm"><div class="b-modal" role="dialog" aria-modal="true" aria-labelledby="bTitle"><div class="b-modal-head"><h2 id="bTitle">Tambah Data Barang</h2><button type="button" class="b-close" onclick="bClose('bModalForm')" aria-label="Tutup">&times;</button></div><form method="post" enctype="multipart/form-data" class="b-form" id="bForm"><input type="hidden" name="csrf" value="<?=bE($bCsrf)?>"><input type="hidden" name="aksi" value="tambah"><input type="hidden" name="id" value="0">

<div class="b-field"><label for="bF_id_barang">Kode Inventaris / ID Barang</label><input class="b-input" name="id_barang" id="bF_id_barang" maxlength="100" placeholder="Dibuat otomatis (BRG...)" disabled></div>
<div class="b-field"><label for="bF_nama_barang">Nama Barang</label><input class="b-input" name="nama_barang" id="bF_nama_barang" maxlength="150" required></div>
<div class="b-field"><label for="bF_kategori_barang">Kategori</label><select class="b-input" name="kategori_barang" id="bF_kategori_barang" required><?php bOptions($bCat);?></select></div>
<div class="b-field"><label for="bF_kategori_lainnya">Kategori Lainnya</label><input class="b-input" name="kategori_lainnya" id="bF_kategori_lainnya" maxlength="150"></div>
<div class="b-field"><label for="bF_tahun_perolehan">Tahun Perolehan</label><input class="b-input" type="number" name="tahun_perolehan" id="bF_tahun_perolehan" min="1901" max="<?=date('Y')?>" value="<?=date('Y')?>" required></div>
<div class="b-field"><label for="bF_sumber_perolehan">Sumber Perolehan</label><input class="b-input" name="sumber_perolehan" id="bF_sumber_perolehan" maxlength="150"></div>
<div class="b-field"><label for="bF_id_ruangan">Ruangan</label><select class="b-input" name="id_ruangan" id="bF_id_ruangan" required><option value="">Pilih Ruangan</option><?php bOptions($bRoomForm);?></select></div>
<div class="b-field"><label for="bF_jumlah">Jumlah</label><input class="b-input" type="number" name="jumlah" id="bF_jumlah" min="0" max="2147483647" value="0" required></div>
<div class="b-field"><label for="bF_kondisi_barang">Kondisi</label><select class="b-input" name="kondisi_barang" id="bF_kondisi_barang" required><?php bOptions($bCond);?></select></div>
<div class="b-field"><label for="bF_foto">Foto Barang (JPG/PNG/WEBP, maks. 2 MB)</label><input class="b-input" type="file" name="foto" id="bF_foto" accept="image/jpeg,image/png,image/webp"></div>
<div class="b-field b-full"><label for="bF_spesifikasi">Spesifikasi</label><textarea class="b-input" name="spesifikasi" id="bF_spesifikasi" maxlength="2000"></textarea></div>
<div class="b-full b-form-actions"><button type="button" class="b-btn b-btn-light" onclick="bClose('bModalForm')">Batal</button><button type="submit" class="b-btn" id="bSubmitBtn">Simpan Data</button></div>

</form></div></div><?php endif;?>

<div class="b-overlay" id="bModalDetail"><div class="b-modal" role="dialog" aria-modal="true"><div class="b-modal-head"><h2>Detail Barang</h2><button type="button" class="b-close" onclick="bClose('bModalDetail')" aria-label="Tutup">&times;</button></div><div class="b-detail" id="bDetailContent"></div></div></div>

<?php if($bArchive):?><div class="b-overlay" id="bModalArchive"><div class="b-modal b-confirm" role="dialog" aria-modal="true"><div class="b-confirm-icon"><?=bIcon('archive')?></div><h2>Arsipkan Barang?</h2><p id="bArchiveText">Barang yang diarsipkan akan disembunyikan dari daftar aktif.</p><form method="post" id="bArchiveForm"><input type="hidden" name="csrf" value="<?=bE($bCsrf)?>"><input type="hidden" name="aksi" value="arsip"><input type="hidden" name="id" id="bArchiveId" value="0"><div class="b-confirm-buttons"><button type="button" class="b-btn b-btn-light" onclick="bClose('bModalArchive')">Batal</button><button type="submit" class="b-btn">Arsipkan</button></div></form></div></div><?php endif;?>

<script>
document.querySelectorAll(".b-stats").forEach(el=>{requestAnimationFrame(()=>requestAnimationFrame(()=>el.classList.add("is-visible")));});
</script><script>

(function(){
 const box=document.querySelector('[data-b-stats]');
 if(!box)return;
 if(!('IntersectionObserver' in window)){box.classList.add('is-visible');return;}
 const obs=new IntersectionObserver(function(entries){
  entries.forEach(function(entry){
   if(entry.isIntersecting)entry.target.classList.add('is-visible');
   else entry.target.classList.remove('is-visible');
  });
 },{threshold:0.15});
 obs.observe(box);
})();

const bTimers=new WeakMap();
function bOpen(id){
 const m=document.getElementById(id);if(!m)return;
 const prev=bTimers.get(m);if(prev)clearTimeout(prev);
 m.classList.add('open');
 requestAnimationFrame(()=>requestAnimationFrame(()=>m.classList.add('show')));
}
function bClose(id){
 const m=document.getElementById(id);if(!m)return;
 const prev=bTimers.get(m);if(prev)clearTimeout(prev);
 m.classList.remove('show');
 const t=setTimeout(()=>{
  if(!m.classList.contains('show'))m.classList.remove('open');
 },320);
 bTimers.set(m,t);
}

const bCatSel=document.getElementById('bF_kategori_barang'),bOtherInp=document.getElementById('bF_kategori_lainnya');
function bSyncCat(){if(!bCatSel||!bOtherInp)return;const isOther=bCatSel.value==='Lainnya';bOtherInp.disabled=!isOther;if(!isOther)bOtherInp.value='';}
if(bCatSel)bCatSel.addEventListener('change',bSyncCat);

function bOpenForm(btn){
 const form=document.getElementById('bForm');if(!form)return;
 form.reset();
 const row=btn?.dataset?.row?JSON.parse(btn.dataset.row):null;
 form.querySelector('[name="aksi"]').value=row?'edit':'tambah';
 form.querySelector('[name="id"]').value=row?row.id:0;
 document.getElementById('bTitle').textContent=row?'Edit Data Barang':'Tambah Data Barang';
 const codeInp=document.getElementById('bF_id_barang');
 if(codeInp){codeInp.disabled=true;codeInp.value=row?(row.id_barang||''):'';codeInp.placeholder=row?'':'Dibuat otomatis (BRG...)';}
 if(row){
  ['nama_barang','kategori_barang','kategori_lainnya','tahun_perolehan','sumber_perolehan','id_ruangan','jumlah','kondisi_barang','spesifikasi'].forEach(k=>{
   const el=document.getElementById('bF_'+k);if(el&&row[k]!==undefined&&row[k]!==null)el.value=row[k];
  });
 }
 bSyncCat();
 bOpen('bModalForm');
}

function bDetail(btn){
 const row=JSON.parse(btn.dataset.row),box=document.getElementById('bDetailContent');
 const fields=[['id_barang','ID Barang'],['nama_barang','Nama Barang'],['kategori_label','Kategori'],['tahun_perolehan','Tahun Perolehan'],['sumber_perolehan','Sumber Perolehan'],['spesifikasi','Spesifikasi'],['jumlah','Jumlah'],['status_barang','Status'],['kondisi_barang','Kondisi'],['nama_ruangan','Ruangan'],['gedung','Gedung'],['nama_pj','Penanggung Jawab']];
 box.textContent='';
 fields.forEach(([k,label])=>{
  const d=document.createElement('div'),l=document.createElement('span'),v=document.createElement('strong');
  d.className='b-detail-item';l.textContent=label;
  v.textContent=(row[k]!==undefined&&row[k]!==null&&String(row[k])!=='')?row[k]:(k==='nama_pj'?'Belum Ada PJ':'-');
  d.append(l,v);box.append(d);
 });
 bOpen('bModalDetail');
}

function bArchive(btn){
 const row=JSON.parse(btn.dataset.row);
 const idEl=document.getElementById('bArchiveId'),txtEl=document.getElementById('bArchiveText');
 if(idEl)idEl.value=row.id;
 if(txtEl)txtEl.textContent='Arsipkan barang "'+(row.nama_barang||row.id_barang)+'"? Barang yang diarsipkan akan disembunyikan dari daftar aktif.';
 bOpen('bModalArchive');
}

document.querySelectorAll('.b-overlay').forEach(m=>m.addEventListener('click',e=>{if(e.target===m)bClose(m.id)}));
document.addEventListener('keydown',e=>{if(e.key==='Escape')document.querySelectorAll('.b-overlay.show').forEach(m=>bClose(m.id));});

// Preview dan unduh menggunakan byte PDF yang sama, tanpa mengambil ulang data.
</script><script>
(function(){
 const form=document.getElementById('bExportForm');if(!form)return;
 const panel=document.getElementById('bExportPreview'),frame=document.getElementById('bPdfFrame'),info=document.getElementById('bExportInfo'),download=document.getElementById('bDownloadPdf'),open=document.getElementById('bOpenPdf');
 let url=null,request=null,version=0;
 function clearPreview(){
  version++;if(request)request.abort();request=null;
  frame.removeAttribute('src');frame.hidden=true;download.disabled=true;open.hidden=true;open.removeAttribute('href');
  if(url){URL.revokeObjectURL(url);url=null;}panel.hidden=true;
 }
 form.addEventListener('change',clearPreview);
 document.getElementById('bCancelPreview').addEventListener('click',clearPreview);
 form.addEventListener('submit',async function(e){
  e.preventDefault();clearPreview();const current=version;
  const mode=e.submitter?.value==='semua'?'semua':'pilihan';
  const params=new URLSearchParams(new FormData(form));params.set('preview_pdf',mode);
  panel.hidden=false;info.textContent='Memuat preview PDF...';panel.scrollIntoView({behavior:'smooth',block:'start'});
  request=new AbortController();
  try{
   const res=await fetch('barang.php?'+params.toString(),{signal:request.signal,credentials:'same-origin',cache:'no-store'});
   if(!res.ok||!(res.headers.get('Content-Type')||'').includes('application/pdf'))throw new Error('Preview gagal. Periksa sesi login atau hak akses.');
   const blob=await res.blob();if(current!==version)return;
   url=URL.createObjectURL(blob);frame.src=url;frame.hidden=false;open.href=url;open.hidden=false;download.disabled=false;
   info.textContent=(mode==='semua'?'Seluruh data sesuai hak akses. ':'Data sesuai filter pilihan. ')+'Periksa seluruh halaman. File yang diunduh sama dengan preview ini.';
  }catch(err){if(current!==version||err.name==='AbortError')return;info.textContent=err.message||'Preview gagal dimuat.';}
 });
 download.addEventListener('click',function(){if(!url)return;const a=document.createElement('a');a.href=url;a.download='SIGATRA_Barang_'+new Date().toISOString().replace(/[:.]/g,'-')+'.pdf';document.body.appendChild(a);a.click();a.remove();});
 window.addEventListener('pagehide',clearPreview);
})();

</script></body></html>




