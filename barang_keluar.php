
<?php

// SIGATRA V2 - Barang Keluar

require_once __DIR__.'/hak_akses.php';

wajibAkses('barang_keluar','lihat');

$bkA=wajibLogin();$bkUid=(int)$bkA['id'];$bkRole=(int)$bkA['id_role'];

$bkAdd=bolehAkses('barang_keluar','tambah');$bkExport=bolehAkses('barang_keluar','export');

if(sigScopePJ('barang_keluar')){$bkAdd=false;}
function bE($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}

function bkQ($sql,$p=[]){global $db;$s=$db->prepare($sql);$s->execute($p);return $s;}

function bkFail($s){throw new RuntimeException($s);}

if(empty($_SESSION['csrf_bk']))$_SESSION['csrf_bk']=bin2hex(random_bytes(32));

$bkErr='';$bkMsg=$_SESSION['pesan_bk']??'';unset($_SESSION['pesan_bk']);

if($_SERVER['REQUEST_METHOD']==='POST'){

 try{

 if(!$bkAdd||!hash_equals($_SESSION['csrf_bk'],(string)($_POST['csrf']??'')))bkFail('Akses atau token tidak valid.');

 $id=(int)($_POST['id_barang']??0);$tgl=(string)($_POST['tanggal']??'');$dt=DateTime::createFromFormat('!Y-m-d',$tgl);

 $qty=filter_var($_POST['jumlah']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]]);

 $src=trim((string)($_POST['tujuan']??''));$note=trim((string)($_POST['keterangan']??''));

 if(!$dt||$dt->format('Y-m-d')!==$tgl||$tgl>date('Y-m-d')||$qty===false||mb_strlen($src)>255||mb_strlen($note)>2000)bkFail('Periksa tanggal, jumlah dan isian.');

 $db->beginTransaction();

 bkQ("SELECT id FROM users WHERE id_user='USR0001' FOR UPDATE")->fetch();

 $actor=bkQ('SELECT id_role,status,nama_lengkap FROM users WHERE id=? FOR UPDATE',[$bkUid])->fetch();

 if(!$actor||(int)$actor['id_role']!==$bkRole||$actor['status']!=='Aktif')bkFail('Identitas admin tidak valid.');if(sigScopePJ('barang_keluar') || !bolehAkses('barang_keluar','tambah')) bkFail('Hak akses tidak berlaku lagi.');

 $b=bkQ('SELECT * FROM barang WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$id])->fetch();if(!$b)bkFail('Barang tidak ditemukan.');

 if($b['kondisi_barang']!=='Baik'||$b['status_barang']!=='Tersedia')bkFail('Barang keluar hanya untuk barang kondisi baik dan tidak sedang dipinjam.');

 $r=bkQ("SELECT * FROM ruangan WHERE id=? AND deleted_at IS NULL AND status='Aktif' FOR UPDATE",[$b['id_ruangan']])->fetch();if(!$r)bkFail('Ruangan tidak aktif.');

 $pj=bkQ("SELECT pj.id,pj.nama_pj FROM penugasan_ruangan p JOIN penanggung_jawab pj ON pj.id=p.id_pj WHERE p.id_ruangan=? AND p.status='Aktif' AND pj.status='Aktif' AND pj.deleted_at IS NULL",[$r['id']])->fetch();

 $before=(int)$b['jumlah'];if($qty>$before)bkFail('Jumlah keluar melebihi stok tersedia.');$after=$before-$qty;

 $cat=$b['kategori_barang']==='Lainnya'?($b['kategori_lainnya']?:'Lainnya'):$b['kategori_barang'];

 bkQ('INSERT INTO barang_keluar (id_barang_keluar,tanggal_keluar,id_barang,jumlah_keluar,stok_sebelum,stok_sesudah,tujuan_pengeluaran,id_ruangan,id_pj,kode_barang_snapshot,nama_barang_snapshot,kategori_snapshot,nama_ruangan_snapshot,nama_pj_snapshot,dicatat_oleh,nama_petugas_snapshot,keterangan) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',['TMP'.bin2hex(random_bytes(8)),$tgl,$id,$qty,$before,$after,$src,$r['id'],$pj['id']??null,$b['id_barang'],$b['nama_barang'],$cat,$r['nama_ruangan'],$pj['nama_pj']??null,$bkUid,$actor['nama_lengkap'],$note]);

 $tid=(int)$db->lastInsertId();bkQ('UPDATE barang_keluar SET id_barang_keluar=? WHERE id=?',['BKLR'.str_pad((string)$tid,4,'0',STR_PAD_LEFT),$tid]);

 bkQ("UPDATE barang SET jumlah=?,status_barang=? WHERE id=?",[$after,$after===0?'Tidak Tersedia':'Tersedia',$id]);

 $db->commit();$_SESSION['csrf_bk']=bin2hex(random_bytes(32));$_SESSION['pesan_bk']='Barang keluar berhasil disimpan. Stok berkurang '.$qty.' unit.';header('Location: barang_keluar.php');exit;

 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();if($e instanceof PDOException){error_log($e->getMessage());$bkErr='Transaksi gagal disimpan. Periksa database.';}else $bkErr=$e->getMessage();}

}

$bkScope='';$bkParams=[];

if(sigScopePJ('barang_keluar')){$bkScope=" WHERE EXISTS (SELECT 1 FROM penugasan_ruangan p JOIN penanggung_jawab pj ON pj.id=p.id_pj JOIN ruangan r ON r.id=p.id_ruangan WHERE p.id_ruangan=m.id_ruangan AND p.status='Aktif' AND pj.id_user=? AND pj.status='Aktif' AND pj.deleted_at IS NULL AND r.status='Aktif' AND r.deleted_at IS NULL)";$bkParams=[$bkUid];}

$bkAll=bkQ('SELECT m.* FROM barang_keluar m'.$bkScope.' ORDER BY m.id DESC',$bkParams)->fetchAll();

$bkChoices=[];if($bkAdd)$bkChoices=bkQ("SELECT b.id,b.id_barang,b.nama_barang,b.jumlah,r.nama_ruangan,CASE WHEN b.kategori_barang='Lainnya' THEN COALESCE(b.kategori_lainnya,'Lainnya') ELSE b.kategori_barang END AS kategori, (SELECT pj.nama_pj FROM penugasan_ruangan p JOIN penanggung_jawab pj ON pj.id=p.id_pj WHERE p.id_ruangan=r.id AND p.status='Aktif' AND pj.status='Aktif' AND pj.deleted_at IS NULL LIMIT 1) AS nama_pj FROM barang b JOIN ruangan r ON r.id=b.id_ruangan WHERE b.deleted_at IS NULL AND r.deleted_at IS NULL AND r.status='Aktif' AND b.kondisi_barang='Baik' AND b.status_barang='Tersedia' AND b.jumlah>0 ORDER BY b.nama_barang")->fetchAll();

$bkFilters=['kategori'=>['Kategori','kategori_snapshot',[]],'ruangan'=>['Ruangan','id_ruangan',[]],'pj'=>['Penanggung Jawab','id_pj',['none'=>'Belum ada PJ']],'bulan'=>['Bulan','bulan',[]],'tahun'=>['Tahun','tahun',[]],'barang'=>['Nama Barang','id_barang',[]]];

foreach(['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'] as $i=>$m)$bkFilters['bulan'][2][sprintf('%02d',$i+1)]=$m;

foreach($bkAll as &$r){$r['bulan']=substr($r['tanggal_keluar'],5,2);$r['tahun']=substr($r['tanggal_keluar'],0,4);$bkFilters['kategori'][2][$r['kategori_snapshot']]=$r['kategori_snapshot'];$bkFilters['ruangan'][2][$r['id_ruangan']]=$r['nama_ruangan_snapshot'];if($r['id_pj'])$bkFilters['pj'][2][$r['id_pj']]=$r['nama_pj_snapshot'];$bkFilters['tahun'][2][$r['tahun']]=$r['tahun'];$bkFilters['barang'][2][$r['id_barang']]=$r['nama_barang_snapshot'].' - '.$r['kode_barang_snapshot'];}unset($r);

function bkFilter($rows,$prefix){global $bkFilters;return array_values(array_filter($rows,function($r)use($prefix,$bkFilters){foreach($bkFilters as $k=>$f){$v=(string)($_GET[$prefix.$k]??'');if($v==='')continue;if($k==='pj'&&$v==='none'){if($r['id_pj'])return false;}elseif((string)$r[$f[1]]!==$v)return false;}return true;}));}

function bkFields($prefix){global $bkFilters;foreach($bkFilters as $k=>$f){echo '<div class="b-field"><label for="'.bE($prefix.$k).'">'.bE($f[0]).'</label><select class="b-input" id="'.bE($prefix.$k).'" name="'.bE($prefix.$k).'"><option value="">Semua '.bE($f[0]).'</option>';foreach($f[2] as $v=>$label)echo '<option value="'.bE($v).'"'.((string)($_GET[$prefix.$k]??'')===(string)$v?' selected':'').'>'.bE($label).'</option>';echo '</select></div>';}}

function bPdfText($v){$s=(string)$v;if(function_exists('iconv')){$c=iconv('UTF-8','Windows-1252//TRANSLIT//IGNORE',$s);if($c!==false)$s=$c;}return str_replace(['\\','(',')',"\r","\n"],['\\\\','\\(','\\)',' ',' '],$s);}

function bPdf($rows,$subtitle){
 require_once __DIR__.'/export_template.php';
 global $bkA;
 $officer=bkQ('SELECT nama_lengkap FROM users WHERE id=?',[(int)$bkA['id']])->fetchColumn() ?: '-';
 $headers=['No.','ID Keluar','Tanggal','ID Barang','Nama Barang','Kategori','Keluar','Awal','Akhir','Ruangan','PJ','Petugas']; $widths=[25,75,65,80,90,55,40,40,40,100,100,75];
 $columns=[]; foreach($headers as $i=>$label) $columns[]=['key'=>$i===0?'__no':(string)$i,'label'=>$label,'width'=>$widths[$i],'align'=>in_array($label,['No.','Jumlah','Masuk','Keluar','Awal','Akhir','Tahun'])?'center':'left'];
 $data=[]; foreach($rows as $r) $data[]=[0,$r['id_barang_keluar'],$r['tanggal_keluar'],$r['kode_barang_snapshot'],$r['nama_barang_snapshot'],$r['kategori_snapshot'],$r['jumlah_keluar'],$r['stok_sebelum'],$r['stok_sesudah'],$r['nama_ruangan_snapshot'],$r['nama_pj_snapshot']??'-',$r['nama_petugas_snapshot']];
 return sigatraExportPDF(['title'=>'Rekap Barang Keluar','subtitle'=>$subtitle,'columns'=>$columns,'rows'=>$data,'identity'=>['Jurusan'=>'Administrasi Niaga','Cakupan'=>$subtitle],'summary'=>['Jumlah data'=>count($rows),'Total unit'=>array_sum(array_column($rows,'jumlah_keluar'))],'officer'=>$officer,'orientation'=>'landscape']);
}



if(isset($_GET['preview_pdf']) || isset($_GET['export'])){
 if(!$bkExport){http_response_code(403);exit('Akses ditolak.');}
 $preview=isset($_GET['preview_pdf']);
 $mode=(string)($_GET[$preview?'preview_pdf':'export']??'');
 if(!in_array($mode,['pilihan','semua'],true)){http_response_code(400);exit('Mode tidak valid.');}
 $rows=$mode==='semua'?$bkAll:bkFilter($bkAll,'ex_');
 $pdf=bPdf($rows,$mode==='semua'?'Seluruh riwayat sesuai hak akses':'Data berdasarkan filter export');
 header('Content-Type: application/pdf');
 header('Cache-Control: private, no-store');
 header('X-Content-Type-Options: nosniff');
 header('Content-Disposition: '.($preview?'inline':'attachment').'; filename="SIGATRA_Barang_Keluar_'.date('Ymd_His').'.pdf"');
 header('Content-Length: '.strlen($pdf));echo $pdf;exit;
}


$bkFiltered=bkFilter($bkAll,'');$bkCount=count($bkFiltered);$bkPages=max(1,(int)ceil($bkCount/10));$bkPage=max(1,min($bkPages,(int)($_GET['page']??1)));$bkOffset=($bkPage-1)*10;$bkRows=array_slice($bkFiltered,$bkOffset,10);

$bkCols=['id_barang_keluar'=>'ID Barang Keluar','tanggal_keluar'=>'Tanggal Keluar','kode_barang_snapshot'=>'ID Barang','nama_barang_snapshot'=>'Nama Barang','kategori_snapshot'=>'Kategori','jumlah_keluar'=>'Jumlah Keluar','stok_sebelum'=>'Stok Sebelum','stok_sesudah'=>'Stok Sesudah','tujuan_pengeluaran'=>'Tujuan Pengeluaran','nama_ruangan_snapshot'=>'Ruangan','nama_pj_snapshot'=>'Penanggung Jawab','nama_petugas_snapshot'=>'Petugas','keterangan'=>'Keterangan'];

?>

<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Barang Keluar | SIGATRA</title><style>

:root{--b-dark:#4C1035;--b-marun:#710D3D;--b-pink:#FC789A;--b-soft:#FFF0F3;--b-bg:#FFF8FA;--b-border:#E4A7BD;--b-shadow:0 4px 14px rgba(76,16,53,.08);--b-ease:cubic-bezier(.22,1,.36,1)}*{box-sizing:border-box}body{margin:0;font-family:Arial,Helvetica,sans-serif;background:var(--b-bg);color:var(--b-dark)}button,input,select,textarea{font-family:inherit}button{cursor:pointer}[hidden]{display:none!important}.b-main{margin-left:245px;padding:22px 25px;min-height:100vh}.b-heading{display:flex;align-items:center;justify-content:space-between;gap:15px;margin-bottom:22px}.b-heading h1{display:flex;align-items:center;gap:10px;margin:0 0 7px;color:var(--b-marun);font-size:26px}.b-heading h1 svg{width:28px;height:28px}.b-heading p{margin:0;color:#97657D;font-size:12px}.b-btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;padding:12px 17px;background:linear-gradient(120deg,#D7296C,#710D3D);border:none;border-radius:9px;color:white;font-size:12px;font-weight:bold;text-decoration:none;white-space:nowrap;transition:transform .2s var(--b-ease),filter .2s ease,box-shadow .22s var(--b-ease)}.b-btn svg{width:16px;height:16px}.b-btn-light{background:white;border:1px solid var(--b-border);color:var(--b-marun)}.b-btn:hover:not(:disabled){filter:brightness(.96);transform:translateY(-1px);box-shadow:0 6px 16px -6px rgba(113,13,61,.35)}.b-btn:active:not(:disabled){transform:scale(.97)}.b-stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin-bottom:20px}.b-stat{padding:19px;background:#ffffff;border:1px solid #f0dbe4;border-left:5px solid #f48fb1;border-radius:16px;box-shadow:0 6px 18px -8px rgba(113,13,61,.14);opacity:0;transform:translateY(10px);transition:opacity .55s var(--b-ease),transform .55s var(--b-ease),box-shadow .22s ease}.b-stat span{display:block;font-size:12px;color:#6e4f60;margin-bottom:9px}.b-stat strong{display:block;font-size:28px;color:#9d174d;opacity:0;transform:translateY(5px);transition:opacity .5s var(--b-ease),transform .5s var(--b-ease)}.b-stats.is-visible .b-stat{opacity:1;transform:translateY(0)}.b-stats.is-visible .b-stat:nth-child(1){transition-delay:.05s}.b-stats.is-visible .b-stat:nth-child(2){transition-delay:.12s}.b-stats.is-visible .b-stat:nth-child(3){transition-delay:.19s}.b-stats.is-visible .b-stat:hover{transform:translateY(-3px);box-shadow:0 12px 24px -10px rgba(113,13,61,.22)}.b-stats.is-visible .b-stat strong{opacity:1;transform:translateY(0)}.b-stats.is-visible .b-stat:nth-child(1) strong{transition-delay:.12s;color:#9d174d}.b-stats.is-visible .b-stat:nth-child(2) strong{transition-delay:.19s;color:#be185d}.b-stats.is-visible .b-stat:nth-child(3) strong{transition-delay:.26s;color:#710d3d}@media(prefers-reduced-motion:reduce){.b-stat,.b-stat strong,.b-overlay,.b-modal,.b-btn{opacity:1!important;transform:none!important;transition:none!important}}.b-field label{display:block;margin-bottom:8px;font-size:12px;font-weight:bold;color:var(--b-marun)}.b-input{width:100%;min-height:42px;padding:10px 12px;background:white;border:1px solid var(--b-border);border-radius:8px;outline:none;color:var(--b-dark);font-size:12px;transition:border-color .18s ease,box-shadow .2s var(--b-ease)}.b-input:focus{border-color:var(--b-marun);box-shadow:0 0 0 3px rgba(215,41,108,.12)}.b-input:disabled{background:#F6EFF3;color:#97657D}textarea.b-input{resize:vertical;min-height:75px}.b-filter{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;align-items:end;padding:17px;margin-bottom:20px;background:var(--b-soft);border:1px solid var(--b-border);border-radius:14px}.b-table-wrap{overflow-x:auto;background:white;border:1px solid var(--b-border);border-radius:13px;box-shadow:var(--b-shadow)}.b-table{width:100%;min-width:1600px;border-collapse:collapse;font-size:12px}.b-table th,.b-table td{padding:15px 12px;border:1px solid var(--b-border);vertical-align:middle;text-align:left;line-height:1.5}.b-table th{background:#FADCE7;color:var(--b-marun);white-space:nowrap}.b-table tbody tr:nth-child(even){background:#FFF8FA}.b-table tbody tr:hover{background:#FFF0F3}.b-actions{display:flex;align-items:center;gap:6px}.b-action{display:flex;align-items:center;justify-content:center;width:34px;height:34px;padding:7px;background:#FFF0F3;border:1px solid var(--b-border);border-radius:7px;color:var(--b-marun);transition:background-color .18s ease,transform .18s var(--b-ease)}.b-action svg{width:17px;height:17px}.b-action:hover{background:#FFD7E5;transform:translateY(-1px)}.b-status{display:inline-block;padding:6px 10px;margin:3px 0;border-radius:20px;font-size:10px;font-weight:bold}.b-status.yellow{background:#FFF1CD;color:#946500}.b-status.red{background:#FFE0E9;color:#A02051}.b-alert{padding:14px;margin-bottom:20px;background:#DDF5E9;border:1px solid #A6DCC0;color:#187451;border-radius:9px;font-size:13px}.b-alert.error{background:#FFE0E9;border-color:var(--b-pink);color:#A02051}.b-hint{font-size:11px;color:#97657D;line-height:1.7}.b-bottom{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:15px;margin-top:20px}.b-pages{display:flex;flex-wrap:wrap;gap:5px}.b-pages a{padding:8px 11px;background:white;border:1px solid var(--b-border);border-radius:6px;color:var(--b-marun);font-size:12px;text-decoration:none}.b-pages a.active{background:var(--b-marun);color:white}.b-export{margin-top:20px;padding:17px;background:var(--b-soft);border:1px solid var(--b-pink);border-radius:14px;box-shadow:var(--b-shadow)}.b-export h3{display:flex;align-items:center;gap:7px;margin:0 0 6px;color:var(--b-marun);font-size:15px}.b-export h3 svg{width:18px;height:18px}.b-export p{margin:0 0 14px}.b-export-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}.b-export-actions{display:flex;justify-content:flex-end;gap:10px;flex-wrap:wrap;margin-top:12px}.b-overlay{display:none;position:fixed;inset:0;z-index:5000;padding:20px;background:rgba(50,17,38,.48);backdrop-filter:blur(5px);align-items:center;justify-content:center;opacity:0;transition:opacity .28s var(--b-ease)}.b-overlay.open{display:flex}.b-overlay.show{opacity:1}.b-modal{width:650px;max-width:100%;max-height:90vh;overflow-y:auto;padding:25px;background:white;border:1px solid var(--b-border);border-radius:17px;box-shadow:0 18px 42px rgba(76,16,53,.24);opacity:0;transform:translateY(14px) scale(.975);transition:opacity .32s var(--b-ease),transform .34s var(--b-ease);will-change:transform,opacity}.b-overlay.show .b-modal{opacity:1;transform:translateY(0) scale(1)}.b-modal-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:22px}.b-modal-head h2{margin:0;color:var(--b-marun);font-size:20px}.b-close{border:none;background:transparent;color:var(--b-marun);font-size:26px;line-height:1;border-radius:8px;padding:2px 8px;transition:background-color .18s ease,transform .18s var(--b-ease)}.b-close:hover{background:#FFF0F3;transform:rotate(90deg)}.b-form,.b-detail{display:grid;grid-template-columns:1fr 1fr;gap:18px}.b-full{grid-column:1/-1}.b-form-actions{display:flex;justify-content:flex-end;gap:10px;margin-top:10px}.b-confirm{width:430px;text-align:center;background:#FFF5F8;padding:30px}.b-confirm-icon{width:80px;height:80px;display:flex;align-items:center;justify-content:center;margin:0 auto 20px;border-radius:22px;background:#FFD7E5;color:var(--b-marun)}.b-confirm-icon svg{width:40px;height:40px}.b-confirm h2{color:var(--b-marun);font-size:20px}.b-confirm p{font-size:14px;line-height:1.7}.b-confirm-buttons{display:flex;justify-content:center;gap:10px;margin-top:25px}.b-confirm-buttons .b-btn{min-width:120px;border-radius:25px}.b-detail-item{padding:15px;border:1px solid var(--b-border);border-radius:9px;background:#FFF8FA}.b-detail-item span{display:block;color:#97657D;font-size:11px;margin-bottom:8px}.b-detail-item strong{display:block;color:var(--b-marun);font-size:13px;overflow-wrap:anywhere}.b-filter-buttons{display:flex;gap:8px}.b-stat:nth-child(1){background:#ffffff;border-left-color:#f48fb1}.b-stat:nth-child(2){background:#ffffff;border-left-color:#ec407a}.b-stat:nth-child(3){background:#ffffff;border-left-color:#710d3d}.b-btn:disabled{opacity:.5;cursor:not-allowed}.b-export-actions [hidden]{display:none!important}@media(max-width:1150px){.b-filter,.b-export-grid{grid-template-columns:1fr 1fr}.b-search-field{grid-column:1/-1}}@media(max-width:800px){.b-main{margin-left:0;padding:20px}.b-heading{flex-wrap:wrap}.b-filter,.b-export-grid,.b-stats{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:480px){.b-stats,.b-filter,.b-form,.b-detail,.b-export-grid{grid-template-columns:1fr}}




:root{--b-dark:#4C1035;--b-marun:#710D3D;--b-pink:#FC789A;--b-soft:#FFF0F3;--b-bg:#ffffff;--b-border:#e8c7d5;--b-shadow:0 6px 20px -10px rgba(113,13,61,.16);--b-ease:cubic-bezier(.22,1,.36,1)}*{box-sizing:border-box}body{margin:0;font-family:Arial,Helvetica,sans-serif;background:#ffffff;color:var(--b-dark)}button,input,select,textarea{font-family:inherit}button{cursor:pointer}[hidden]{display:none!important}.b-main{margin-left:245px;padding:22px 25px;min-height:100vh;background:#ffffff}.b-heading{display:flex;align-items:center;justify-content:space-between;gap:15px;margin-bottom:22px}.b-heading h1{display:flex;align-items:center;gap:10px;margin:0 0 7px;color:var(--b-marun);font-size:26px}.b-heading h1 svg{width:28px;height:28px}.b-heading p{margin:0;color:#8b5d74;font-size:12px}.b-btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;padding:12px 17px;background:linear-gradient(120deg,#D7296C,#710D3D);border:none;border-radius:10px;color:white;font-size:12px;font-weight:bold;text-decoration:none;white-space:nowrap;box-shadow:0 6px 14px -6px rgba(113,13,61,.45);transition:transform .2s var(--b-ease),filter .18s ease,box-shadow .22s var(--b-ease)}.b-btn svg{width:16px;height:16px}.b-btn-light{background:#ffffff;border:1px solid var(--b-border);color:var(--b-marun);box-shadow:0 4px 12px -8px rgba(113,13,61,.25)}.b-btn:hover:not(:disabled){filter:brightness(.97);transform:translateY(-1px)}.b-btn:active:not(:disabled){transform:scale(.97)}.b-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin-bottom:20px}.b-stat{padding:19px;background:#ffffff;border:1px solid #f0dbe4;border-left:5px solid #f48fb1;border-radius:16px;box-shadow:0 6px 18px -8px rgba(113,13,61,.14);opacity:0;transform:translateY(10px);transition:opacity .55s var(--b-ease),transform .55s var(--b-ease),box-shadow .22s ease}.b-stat span{display:block;font-size:12px;color:#6e4f60;margin-bottom:9px}.b-stat strong{display:block;font-size:28px;color:#9d174d;opacity:0;transform:translateY(5px);transition:opacity .5s var(--b-ease),transform .5s var(--b-ease)}.b-stats.is-visible .b-stat{opacity:1;transform:translateY(0)}.b-stats.is-visible .b-stat:nth-child(1){transition-delay:.05s;border-left-color:#f48fb1}.b-stats.is-visible .b-stat:nth-child(2){transition-delay:.12s;border-left-color:#ec407a}.b-stats.is-visible .b-stat:nth-child(3){transition-delay:.19s;border-left-color:#c2185b}.b-stats.is-visible .b-stat:nth-child(4){transition-delay:.26s;border-left-color:#710d3d}.b-stats.is-visible .b-stat:hover{transform:translateY(-3px);box-shadow:0 12px 24px -10px rgba(113,13,61,.22)}.b-stats.is-visible .b-stat strong{opacity:1;transform:translateY(0)}.b-stats.is-visible .b-stat:nth-child(1) strong{transition-delay:.12s;color:#9d174d}.b-stats.is-visible .b-stat:nth-child(2) strong{transition-delay:.19s;color:#be185d}.b-stats.is-visible .b-stat:nth-child(3) strong{transition-delay:.26s;color:#9d174d}.b-stats.is-visible .b-stat:nth-child(4) strong{transition-delay:.33s;color:#710d3d}@media(prefers-reduced-motion:reduce){.b-stat,.b-stat strong,.b-overlay,.b-modal,.b-btn{opacity:1!important;transform:none!important;transition:none!important}}.b-field label{display:block;margin-bottom:8px;font-size:12px;font-weight:bold;color:var(--b-marun)}.b-input{width:100%;min-height:42px;padding:10px 12px;background:#ffffff;border:1px solid var(--b-border);border-radius:9px;outline:none;color:var(--b-dark);font-size:12px;transition:border-color .15s ease,box-shadow .15s ease}.b-input:focus{border-color:var(--b-marun);box-shadow:0 0 0 3px rgba(215,41,108,.12)}.b-input:disabled{background:#F6EFF3;color:#97657D}textarea.b-input{resize:vertical;min-height:75px}.b-filter{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;align-items:end;padding:17px;margin-bottom:20px;background:#ffffff;border:1px solid var(--b-border);border-radius:16px;box-shadow:var(--b-shadow)}.b-table-wrap{overflow-x:auto;background:#ffffff;border:1px solid var(--b-border);border-radius:16px;box-shadow:var(--b-shadow)}.b-table{width:100%;min-width:1650px;border-collapse:collapse;font-size:12px}.b-table th,.b-table td{padding:15px 12px;border:1px solid var(--b-border);vertical-align:middle;text-align:left;line-height:1.5}.b-table th{background:#FADCE7;color:var(--b-marun);white-space:nowrap}.b-table tbody tr:nth-child(even){background:#FFF8FA}.b-table tbody tr{transition:background-color .15s ease}.b-table tbody tr:hover{background:#fdebf2}.b-actions{display:flex;align-items:center;gap:6px}.b-action{display:flex;align-items:center;justify-content:center;width:34px;height:34px;padding:7px;background:#FFF0F3;border:1px solid var(--b-border);border-radius:8px;color:var(--b-marun);transition:background-color .15s ease,transform .15s ease}.b-action svg{width:17px;height:17px}.b-action:hover{background:#FFD7E5;transform:translateY(-1px)}.b-status{display:inline-block;padding:6px 10px;margin:3px 0;border-radius:20px;font-size:10px;font-weight:bold;background:#E6F7EE;color:#187451}.b-status.yellow{background:#FFF1CD;color:#946500}.b-status.red{background:#FFE0E9;color:#A02051}.b-alert{padding:14px;margin-bottom:20px;background:#DDF5E9;border:1px solid #A6DCC0;color:#187451;border-radius:12px;font-size:13px;box-shadow:var(--b-shadow)}.b-alert.error{background:#FFE0E9;border-color:var(--b-pink);color:#A02051}.b-hint{font-size:11px;color:#8b5d74;line-height:1.7}.b-bottom{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:15px;margin-top:20px;font-size:12px;color:#8b5d74}.b-pages{display:flex;flex-wrap:wrap;gap:5px}.b-pages a{padding:8px 11px;background:#ffffff;border:1px solid var(--b-border);border-radius:8px;color:var(--b-marun);font-size:12px;text-decoration:none;transition:background-color .15s ease}.b-pages a:hover{background:#fadce7}.b-pages a.active{background:var(--b-marun);color:white;border-color:var(--b-marun)}.b-export{margin-top:22px;padding:17px;background:#ffffff;border:1px solid var(--b-border);border-radius:16px;box-shadow:var(--b-shadow)}.b-export h3{display:flex;align-items:center;gap:7px;margin:0 0 6px;color:var(--b-marun);font-size:15px}.b-export h3 svg{width:18px;height:18px;vertical-align:middle}.b-export p{margin:0 0 14px}.b-export-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}.b-export-actions{display:flex;justify-content:flex-end;gap:10px;flex-wrap:wrap;margin-top:12px}.b-overlay{display:none;position:fixed;inset:0;z-index:5000;padding:20px;background:rgba(50,17,38,.48);backdrop-filter:blur(5px);align-items:center;justify-content:center;opacity:0;transition:opacity .28s var(--b-ease)}.b-overlay.open{display:flex}.b-overlay.show{opacity:1}.b-modal{width:750px;max-width:100%;max-height:90vh;overflow-y:auto;padding:25px;background:#ffffff;border:1px solid var(--b-border);border-radius:17px;box-shadow:0 18px 42px rgba(76,16,53,.24);opacity:0;transform:translateY(14px) scale(.975);transition:opacity .32s var(--b-ease),transform .34s var(--b-ease);will-change:transform,opacity}.b-overlay.show .b-modal{opacity:1;transform:translateY(0) scale(1)}.b-modal-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:22px}.b-modal-head h2{margin:0;color:var(--b-marun);font-size:20px}.b-close{border:none;background:transparent;color:var(--b-marun);font-size:26px;line-height:1;border-radius:8px;padding:2px 8px;transition:background-color .18s ease,transform .18s var(--b-ease)}.b-close:hover{background:#FFF0F3;transform:rotate(90deg)}.b-form,.b-detail{display:grid;grid-template-columns:1fr 1fr;gap:18px}.b-full{grid-column:1/-1}.b-form input[type=file]{height:auto}.b-form-actions{display:flex;justify-content:flex-end;gap:10px;margin-top:10px}.b-confirm{width:430px;text-align:center;background:#FFF5F8;padding:30px}.b-confirm-icon{width:80px;height:80px;display:flex;align-items:center;justify-content:center;margin:0 auto 20px;border-radius:22px;background:#FFD7E5;color:var(--b-marun)}.b-confirm-icon svg{width:40px;height:40px}.b-confirm h2{color:var(--b-marun);font-size:20px}.b-confirm p{font-size:14px;line-height:1.7}.b-confirm-buttons{display:flex;justify-content:center;gap:10px;margin-top:25px}.b-confirm-buttons .b-btn{min-width:120px;border-radius:25px}.b-detail-item{padding:15px;border:1px solid var(--b-border);border-radius:12px;background:#FFF8FA}.b-detail-item span{display:block;color:#8b5d74;font-size:11px;margin-bottom:8px}.b-detail-item strong{display:block;color:var(--b-marun);font-size:13px;overflow-wrap:anywhere;white-space:pre-wrap}.b-thumb{width:54px;height:54px;object-fit:cover;border-radius:9px;border:1px solid #e4a7bd}.b-filter-buttons{display:flex;gap:8px;align-items:end}.b-btn:disabled{opacity:.5;cursor:not-allowed;transform:none}.b-export-actions [hidden]{display:none!important}@media(max-width:1150px){.b-filter,.b-export-grid{grid-template-columns:1fr 1fr}}@media(max-width:800px){.b-main{margin-left:0;padding:20px}.b-heading{flex-wrap:wrap}.b-stats,.b-filter,.b-export-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:480px){.b-stats,.b-filter,.b-form,.b-detail,.b-export-grid{grid-template-columns:1fr}}


.b-stats{grid-template-columns:repeat(3,minmax(0,1fr))}.b-filter,.b-export-grid{grid-template-columns:repeat(3,minmax(0,1fr))}.b-table{min-width:1600px}@media(max-width:800px){.b-stats,.b-filter,.b-export-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:520px){.b-stats,.b-filter,.b-export-grid{grid-template-columns:1fr}}</style></head><body>

<?php require_once __DIR__.'/sidebar.php';?><main class="b-main"><?php require_once __DIR__.'/topbar.php';?>

<div class="b-heading"><div><h1>Barang Keluar</h1><p>Kelola riwayat pengeluaran stok inventaris Jurusan Administrasi Niaga.</p></div><?php if($bkAdd):?><button class="b-btn" type="button" onclick="bkOpen('bkForm')">+ Tambah Data Barang Keluar</button><?php endif;?></div>

<?php if($bkErr):?><div class="b-alert error"><?=bE($bkErr)?></div><?php endif;?><?php if($bkMsg):?><div class="b-alert"><?=bE($bkMsg)?></div><?php endif;?>

<section class="b-stats" data-bk-stats><?php foreach(['Total Transaksi'=>count($bkAll),'Total Unit Keluar'=>array_sum(array_column($bkAll,'jumlah_keluar')),'Barang Keluar Bulan Ini'=>array_sum(array_map(function($r){return substr($r['tanggal_keluar'],0,7)===date('Y-m')?(int)$r['jumlah_keluar']:0;},$bkAll))] as $k=>$v):?><div class="b-stat"><span><?=bE($k)?></span><strong><?=bE($v)?></strong></div><?php endforeach;?></section>

<form class="b-filter" method="get"><?php bkFields('');?><div class="b-filter-buttons"><button class="b-btn">Filter</button><a href="barang_keluar.php" class="b-btn b-btn-light">Reset</a></div></form>

<div class="b-table-wrap"><table class="b-table"><thead><tr><th>No.</th><?php foreach($bkCols as $label):?><th><?=bE($label)?></th><?php endforeach;?><th>Aksi</th></tr></thead><tbody><?php if(!$bkRows):?><tr><td colspan="15" style="text-align:center;padding:35px">Belum ada data barang keluar.</td></tr><?php endif;?><?php foreach($bkRows as $i=>$r):?><tr><td><?=$bkOffset+$i+1?></td><?php foreach($bkCols as $k=>$label):?><td><?=bE($r[$k]??'-')?></td><?php endforeach;?><td><button class="b-action" type="button" title="Lihat Detail" aria-label="Lihat Detail" data-row="<?=bE(json_encode($r,JSON_INVALID_UTF8_SUBSTITUTE))?>" onclick="bkDetail(this)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg></button></td></tr><?php endforeach;?></tbody></table></div>

<div class="b-bottom"><span class="b-hint">Menampilkan <?=count($bkRows)?> dari <?=$bkCount?> transaksi</span><div class="b-pages"><?php for($i=1;$i<=$bkPages;$i++):?><a class="<?=$i===$bkPage?'active':''?>" href="?<?=bE(http_build_query(array_merge($_GET,['page'=>$i])))?>"><?=$i?></a><?php endfor;?></div></div>

<?php if($bkExport):?><section class="b-export"><h3>Export Seluruh Data Barang Keluar</h3><p class="b-hint">Export seluruh riwayat atau berdasarkan filter pilihan. Periksa hasil PDF terlebih dahulu sebelum mengunduh.</p><form method="get" id="bExportForm"><div class="b-export-grid"><?php bkFields('ex_');?></div><div class="b-export-actions"><button class="b-btn" type="submit" name="preview_pdf" value="pilihan">Preview Data Pilihan</button><button class="b-btn b-btn-light" type="submit" name="preview_pdf" value="semua">Preview Semua Data</button></div></form><div id="bExportPreview" hidden style="margin-top:20px;border-top:1px solid var(--b-border);padding-top:17px"><h3>Preview PDF Data Barang Keluar</h3><p class="b-hint" id="bExportInfo" role="status">Periksa seluruh halaman sebelum mengunduh.</p><iframe id="bPdfFrame" title="Pratinjau PDF Data Barang Keluar" style="width:100%;height:65vh;min-height:300px;border:1px solid var(--b-border);border-radius:10px;background:white"></iframe><div class="b-export-actions"><button type="button" class="b-btn b-btn-light" id="bCancelPreview">Tutup Preview</button><a id="bOpenPdf" class="b-btn b-btn-light" target="_blank" rel="noopener" hidden>Buka PDF di Tab Baru</a><button type="button" class="b-btn" id="bDownloadPdf" disabled>Export PDF</button></div></div></section><?php endif;?></main>

<?php if($bkAdd):?><div class="b-overlay" id="bkForm"><div class="b-modal" role="dialog" aria-modal="true"><div class="b-modal-head"><h2>Tambah Data Barang Keluar</h2><button type="button" class="b-close" onclick="bkClose('bkForm')">&times;</button></div><form method="post" class="b-form"><input type="hidden" name="csrf" value="<?=bE($_SESSION['csrf_bk'])?>"><div class="b-field"><label>ID Barang Keluar</label><input class="b-input" value="Dibuat otomatis" disabled></div><div class="b-field"><label>Tanggal Keluar</label><input class="b-input" type="date" name="tanggal" value="<?=date('Y-m-d')?>" max="<?=date('Y-m-d')?>" required></div><div class="b-field b-full"><label>ID Barang</label><select class="b-input" name="id_barang" id="bkBarang" required><option value="">Pilih Barang</option><?php foreach($bkChoices as $r):?><option value="<?=$r['id']?>" data-qty="<?=$r['jumlah']?>" data-room="<?=bE($r['nama_ruangan'])?>" data-cat="<?=bE($r['kategori'])?>" data-pj="<?=bE($r['nama_pj']??'Belum ada PJ')?>" data-name="<?=bE($r['nama_barang'])?>"><?=bE($r['id_barang'].' - '.$r['nama_barang'])?></option><?php endforeach;?></select></div><div class="b-field"><label>Nama Barang</label><input class="b-input" id="bkName" disabled></div><div class="b-field"><label>Kategori</label><input class="b-input" id="bkCat" disabled></div><div class="b-field"><label>Penanggung Jawab</label><input class="b-input" id="bkPJ" disabled></div><div class="b-field"><label>Ruangan</label><input class="b-input" id="bkRoom" disabled></div><div class="b-field"><label>Jumlah Keluar</label><input class="b-input" type="number" name="jumlah" id="bkQty" min="1" max="2147483647" required></div><div class="b-field"><label>Stok Sebelum</label><input class="b-input" id="bkBefore" disabled></div><div class="b-field"><label>Stok Sesudah</label><input class="b-input" id="bkAfter" disabled></div><div class="b-field b-full"><label>Tujuan Pengeluaran</label><input class="b-input" name="tujuan" maxlength="255"></div><div class="b-field b-full"><label>Petugas</label><input class="b-input" value="<?=bE($bkA['nama_lengkap'])?>" disabled></div><div class="b-field b-full"><label>Keterangan</label><textarea class="b-input" name="keterangan" maxlength="2000"></textarea></div><div class="b-full b-form-actions"><button type="button" class="b-btn b-btn-light" onclick="bkClose('bkForm')">Batal</button><button class="b-btn" type="submit">Simpan Barang Keluar</button></div></form></div></div><?php endif;?>

<div class="b-overlay" id="bkDetail"><div class="b-modal" role="dialog" aria-modal="true"><div class="b-modal-head"><h2>Detail Barang Keluar</h2><button type="button" class="b-close" onclick="bkClose('bkDetail')">&times;</button></div><div class="b-detail" id="bkDetailContent"></div></div></div>

<script>
document.querySelectorAll(".b-stats").forEach(el=>{requestAnimationFrame(()=>requestAnimationFrame(()=>el.classList.add("is-visible")));});
</script><script>

(function(){
 const box=document.querySelector('[data-bk-stats]');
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

const bkTimers=new WeakMap();
function bkOpen(id){
 const m=document.getElementById(id);if(!m)return;
 const prev=bkTimers.get(m);if(prev)clearTimeout(prev);
 m.classList.add('open');
 requestAnimationFrame(()=>requestAnimationFrame(()=>m.classList.add('show')));
}
function bkClose(id){
 const m=document.getElementById(id);if(!m)return;
 const prev=bkTimers.get(m);if(prev)clearTimeout(prev);
 m.classList.remove('show');
 const t=setTimeout(()=>{
  if(!m.classList.contains('show'))m.classList.remove('open');
 },320);
 bkTimers.set(m,t);
}
function bkDetail(btn){const row=JSON.parse(btn.dataset.row),cols=<?=json_encode($bkCols)?>,box=document.getElementById('bkDetailContent');box.textContent='';for(const k in cols){const d=document.createElement('div'),l=document.createElement('span'),v=document.createElement('strong');d.className='b-detail-item';l.textContent=cols[k];v.textContent=row[k]??'-';d.append(l,v);box.append(d);}bkOpen('bkDetail');}const bkSel=document.getElementById('bkBarang'),bkQty=document.getElementById('bkQty');if(bkSel){function bkPreview(){const o=bkSel.selectedOptions[0];document.getElementById('bkRoom').value=o.dataset.room||'';document.getElementById('bkName').value=o.dataset.name||'';document.getElementById('bkCat').value=o.dataset.cat||'';document.getElementById('bkPJ').value=o.dataset.pj||'';document.getElementById('bkBefore').value=o.dataset.qty||'';bkQty.max=bkSel.value?o.dataset.qty:'2147483647';document.getElementById('bkAfter').value=bkSel.value?(Number(bkQty.value)>Number(o.dataset.qty)?'Stok tidak cukup':Number(o.dataset.qty)-Number(bkQty.value)):'';}bkSel.addEventListener('change',bkPreview);bkQty.addEventListener('input',bkPreview);}document.querySelectorAll('.b-overlay').forEach(m=>m.addEventListener('click',e=>{if(e.target===m)bkClose(m.id)}));document.addEventListener('keydown',e=>{if(e.key==='Escape')document.querySelectorAll('.b-overlay.show').forEach(m=>bkClose(m.id));});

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
   const res=await fetch('barang_keluar.php?'+params.toString(),{signal:request.signal,credentials:'same-origin',cache:'no-store'});
   if(!res.ok||!(res.headers.get('Content-Type')||'').includes('application/pdf'))throw new Error('Preview gagal. Periksa sesi login atau hak akses.');
   const blob=await res.blob();if(current!==version)return;
   url=URL.createObjectURL(blob);frame.src=url;frame.hidden=false;open.href=url;open.hidden=false;download.disabled=false;
   info.textContent=(mode==='semua'?'Seluruh data sesuai hak akses. ':'Data sesuai filter pilihan. ')+'Periksa seluruh halaman. File yang diunduh sama dengan preview ini.';
  }catch(err){if(current!==version||err.name==='AbortError')return;info.textContent=err.message||'Preview gagal dimuat.';}
 });
 download.addEventListener('click',function(){if(!url)return;const a=document.createElement('a');a.href=url;a.download='SIGATRA_Barang_Keluar_'+new Date().toISOString().replace(/[:.]/g,'-')+'.pdf';document.body.appendChild(a);a.click();a.remove();});
 window.addEventListener('pagehide',clearPreview);
})();


</script></body></html>
