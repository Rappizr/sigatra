







<?php
ob_start();

require_once __DIR__.'/hak_akses.php';

wajibAkses('penanggung_jawab','lihat');

$pjAkun=wajibLogin();$pjUid=(int)$pjAkun['id'];$pjRole=(int)$pjAkun['id_role'];

$pjAdd=bolehAkses('penanggung_jawab','tambah');$pjEdit=bolehAkses('penanggung_jawab','edit');$pjArchive=bolehAkses('penanggung_jawab','hapus');$pjApprove=bolehAkses('penanggung_jawab','approve');$pjExport=bolehAkses('penanggung_jawab','export');



function pjE($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}

function pjQuery($sql,$params=[]){global $db;$s=$db->prepare($sql);$s->execute($params);return $s;}

function pjFail($msg){throw new RuntimeException($msg);}

function pjOptions($items,$selected=''){foreach($items as $v=>$label)echo '<option value="'.pjE($v).'"'.((string)$v===(string)$selected?' selected':'').'>'.pjE($label).'</option>';}

$pjStatuses=['Aktif'=>'Aktif','Tidak Aktif'=>'Tidak Aktif','Cuti'=>'Cuti'];

$pjFields=['nama_pj'=>'Nama Penanggung Jawab','jenis_kelamin'=>'Jenis Kelamin','jabatan'=>'Jabatan','nip'=>'NIP','email'=>'Email','tanggal_bertugas'=>'Tanggal Bertugas','status'=>'Status','keterangan'=>'Keterangan','id_user'=>'Akun User'];

if(empty($_SESSION['csrf_pj_v2']))$_SESSION['csrf_pj_v2']=bin2hex(random_bytes(32));$pjCsrf=$_SESSION['csrf_pj_v2'];$pjError='';$pjSuccess=$_SESSION['pesan_pj_v2']??'';unset($_SESSION['pesan_pj_v2']);

function pjValidate($d,$target=0){

 global $pjStatuses;

 if(trim($d['nama_pj'])===''||mb_strlen($d['nama_pj'])>150)pjFail('Nama PJ tidak valid.');

 foreach(['jabatan'=>150,'nip'=>50,'email'=>150,'keterangan'=>255] as $k=>$max)if(mb_strlen($d[$k])>$max)pjFail('Isian terlalu panjang: '.$k);

 if($d['email']!==''&&!filter_var($d['email'],FILTER_VALIDATE_EMAIL))pjFail('Email tidak valid.');

 if(!in_array($d['jenis_kelamin'],['Laki-laki','Perempuan'],true)||!isset($pjStatuses[$d['status']]))pjFail('Jenis kelamin atau status tidak valid.');

 if($d['tanggal_bertugas']!==null){$dt=DateTime::createFromFormat('!Y-m-d',$d['tanggal_bertugas']);if(!$dt||$dt->format('Y-m-d')!==$d['tanggal_bertugas'])pjFail('Tanggal bertugas tidak valid.');}

 if($d['id_user']!==null){if(!pjQuery("SELECT id FROM users WHERE id=? AND id_role=4 AND status='Aktif' FOR UPDATE",[$d['id_user']])->fetch())pjFail('Akun PJ tidak aktif atau role tidak sesuai.');if(pjQuery('SELECT id FROM penanggung_jawab WHERE id_user=? AND id<>?',[$d['id_user'],$target])->fetch())pjFail('Akun sudah terhubung dengan data PJ lain.');}

}

if(isset($_GET['foto'])){

 $id=(int)$_GET['foto'];$row=pjQuery("SELECT q.foto_baru,q.foto_mime FROM pengajuan_pj q WHERE q.id=? AND (q.status='Disetujui' OR ?=1 OR q.diajukan_oleh=?)",[$id,(int)$pjApprove,$pjUid])->fetch();

 if(!$row||!in_array($row['foto_mime'],['image/jpeg','image/png','image/webp'],true)||!$row['foto_baru']){http_response_code(404);exit;}

 header('Content-Type: '.$row['foto_mime']);header('X-Content-Type-Options: nosniff');header('Cache-Control: private, no-store');echo $row['foto_baru'];exit;

}

if($_SERVER['REQUEST_METHOD']==='POST')try{

 if(!hash_equals($pjCsrf,(string)($_POST['csrf']??'')))pjFail('Token keamanan tidak valid.');

 $action=(string)($_POST['aksi']??'');$id=(int)($_POST['id']??0);$db->beginTransaction();

 // Kunci admin utama sebagai mutex untuk perubahan PJ dan ruangan.

 pjQuery("SELECT id FROM users WHERE id_user='USR0001' FOR UPDATE")->fetch();

 $actor=pjQuery("SELECT id_role,status FROM users WHERE id=? FOR UPDATE",[$pjUid])->fetch();if(!$actor||$actor['status']!=='Aktif'||(int)$actor['id_role']!==$pjRole)pjFail('Sesi tidak valid.');

 if(in_array($action,['Tambah','Edit','Arsip'],true)){

  if(!['Tambah'=>$pjAdd,'Edit'=>$pjEdit,'Arsip'=>$pjArchive][$action] || !bolehAkses('penanggung_jawab',['Tambah'=>'tambah','Edit'=>'edit','Arsip'=>'hapus'][$action]))pjFail('Akses ditolak.');

  $target=null;if($action!=='Tambah'){$target=pjQuery('SELECT * FROM penanggung_jawab WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$id])->fetch();if(!$target)pjFail('Data PJ tidak ditemukan.');if(pjQuery("SELECT id FROM pengajuan_pj WHERE target_id=? AND status='Menunggu'",[$id])->fetch())pjFail('Masih ada pengajuan menunggu ACC.');}

  $d=[];$foto=null;$mime=null;

  if($action!=='Arsip'){

   foreach(['nama_pj','jenis_kelamin','jabatan','nip','email','tanggal_bertugas','status','keterangan'] as $k)$d[$k]=trim((string)($_POST[$k]??''));$d['tanggal_bertugas']=$d['tanggal_bertugas']?:null;$d['id_user']=(int)($_POST['id_user']??0)?:null;pjValidate($d,$id);

   if(isset($_FILES['foto'])&&$_FILES['foto']['error']!==UPLOAD_ERR_NO_FILE){$f=$_FILES['foto'];if($f['error']!==UPLOAD_ERR_OK||$f['size']>2097152||!is_uploaded_file($f['tmp_name']))pjFail('Foto maksimal 2 MB.');$info=@getimagesize($f['tmp_name']);$mime=$info['mime']??'';if(!$info||!in_array($mime,['image/jpeg','image/png','image/webp'],true)||$info[0]>4000||$info[1]>4000)pjFail('Foto tidak valid.');$foto=file_get_contents($f['tmp_name']);if(!$foto)pjFail('Foto gagal dibaca.');}

  }

  if(!sigAdaPemberiACC('penanggung_jawab',$pjUid))pjFail('Tidak ada pengguna lain yang memiliki izin ACC.');

  pjQuery('INSERT INTO pengajuan_pj(jenis,target_id,diajukan_oleh,data_baru,foto_baru,foto_mime) VALUES(?,?,?,?,?,?)',[$action,$target?$id:null,$pjUid,json_encode($d,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$foto,$mime]);$msg='Pengajuan data PJ dikirim kepada pengguna berwenang.';

 }elseif(in_array($action,['acc_pj','tolak_pj','acc_ruang','tolak_ruang'],true)){

  if(!$pjApprove || !bolehAkses('penanggung_jawab','approve'))pjFail('Anda tidak memiliki izin ACC.');$note=trim((string)($_POST['catatan']??''));$reject=strpos($action,'tolak')===0;if(mb_strlen($note)>1000||($reject&&$note===''))pjFail('Alasan penolakan wajib diisi, maksimal 1000 karakter.');

  if(substr($action,-2)==='pj'){

   $q=pjQuery("SELECT * FROM pengajuan_pj WHERE id=? AND status='Menunggu' FOR UPDATE",[$id])->fetch();if(!$q|| (int)$q['diajukan_oleh']===$pjUid)pjFail('Pengajuan tidak tersedia.');

   if(!$reject){$target=(int)$q['target_id'];$d=json_decode($q['data_baru'],true,512,JSON_THROW_ON_ERROR);$old=null;if($q['jenis']!=='Tambah'){$old=pjQuery('SELECT * FROM penanggung_jawab WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$target])->fetch();if(!$old)pjFail('Data PJ sudah tidak tersedia.');}

    if($q['jenis']==='Arsip'||($old&&($d['status']!=='Aktif'||(int)$old['id_user']!==(int)$d['id_user']))){if(pjQuery("SELECT id FROM penugasan_ruangan WHERE id_pj=? AND status IN ('Aktif','Menunggu') LIMIT 1",[$target])->fetch())pjFail('Pindahkan seluruh penugasan PJ dahulu sebelum menonaktifkan, mengarsipkan atau mengganti akun.');}

    if($q['jenis']==='Arsip'){pjQuery("UPDATE penanggung_jawab SET status='Tidak Aktif',deleted_at=NOW(),id_user=NULL WHERE id=?",[$target]);}

    else{pjValidate($d,$target);$keys=['nama_pj','jenis_kelamin','jabatan','nip','email','tanggal_bertugas','status','keterangan','id_user'];$vals=[];foreach($keys as $k)$vals[]=$d[$k];if($q['foto_baru']!==null){$keys[]='foto';$vals[]='pengajuan:'.$id;}

      if($q['jenis']==='Tambah'){$keys[]='id_pj';$vals[]='TMP'.bin2hex(random_bytes(8));pjQuery('INSERT INTO penanggung_jawab('.implode(',',$keys).') VALUES('.implode(',',array_fill(0,count($keys),'?')).')',$vals);$target=(int)$db->lastInsertId();pjQuery('UPDATE penanggung_jawab SET id_pj=? WHERE id=?',['PMB'.str_pad((string)$target,4,'0',STR_PAD_LEFT),$target]);pjQuery('UPDATE pengajuan_pj SET target_id=? WHERE id=?',[$target,$id]);}

      else{$vals[]=$target;pjQuery('UPDATE penanggung_jawab SET '.implode('=?,',$keys).'=? WHERE id=?',$vals);}

    }

   }

   pjQuery('UPDATE pengajuan_pj SET status=?,catatan=?,disetujui_oleh=?,tanggal_keputusan=NOW() WHERE id=?',[$reject?'Ditolak':'Disetujui',$note,$pjUid,$id]);

  }else{

   $q=pjQuery("SELECT * FROM penugasan_ruangan WHERE id=? AND status='Menunggu' FOR UPDATE",[$id])->fetch();if(!$q||(int)$q['diajukan_oleh']===$pjUid)pjFail('Pengajuan penugasan tidak tersedia.');

   if(!$reject){if(!pjQuery("SELECT id FROM ruangan WHERE id=? AND deleted_at IS NULL AND status='Aktif' FOR UPDATE",[$q['id_ruangan']])->fetch()||!pjQuery("SELECT id FROM penanggung_jawab WHERE id=? AND deleted_at IS NULL AND status='Aktif' FOR UPDATE",[$q['id_pj']])->fetch())pjFail('Ruangan atau PJ sudah tidak aktif.');pjQuery("UPDATE penugasan_ruangan SET status='Diganti',tanggal_selesai=NOW() WHERE id_ruangan=? AND status='Aktif'",[$q['id_ruangan']]);}

   pjQuery("UPDATE penugasan_ruangan SET status=?,disetujui_oleh=?,tanggal_persetujuan=NOW(),tanggal_mulai=IF(?='Aktif',NOW(),NULL),catatan=? WHERE id=?",[$reject?'Ditolak':'Aktif',$pjUid,$reject?'Ditolak':'Aktif',$note,$id]);

  }$msg=$reject?'Pengajuan ditolak.':'Pengajuan disetujui.';

 }else pjFail('Aksi tidak valid.');

 $db->commit();$_SESSION['pesan_pj_v2']=$msg;header('Location: penanggung_jawab.php');exit;

}catch(Throwable $e){if($db->inTransaction())$db->rollBack();if($e instanceof PDOException){error_log($e->getMessage());$pjError='Data gagal diproses. Periksa struktur database.';}else $pjError=$e->getMessage();}

$pjAll=pjQuery('SELECT p.*,u.username FROM penanggung_jawab p LEFT JOIN users u ON u.id=p.id_user WHERE p.deleted_at IS NULL ORDER BY p.id')->fetchAll();

$pjRooms=[];$pjAssigned=[];foreach(pjQuery("SELECT r.id,r.nama_ruangan,r.id_ruangan,a.id_pj FROM ruangan r LEFT JOIN penugasan_ruangan a ON a.id_ruangan=r.id AND a.status='Aktif' WHERE r.deleted_at IS NULL ORDER BY r.nama_ruangan")->fetchAll() as $r){$pjRooms[$r['id']]=$r['id_ruangan'].' - '.$r['nama_ruangan'];if($r['id_pj'])$pjAssigned[$r['id_pj']][$r['id']]=$r['nama_ruangan'];}

$pjJobs=[];foreach($pjAll as &$r){$r['rooms']=$pjAssigned[$r['id']]??[];$r['daftar_ruangan']=implode(', ',$r['rooms']);if($r['jabatan'])$pjJobs[$r['jabatan']]=$r['jabatan'];}unset($r);

function pjFilter($rows,$prefix='',$search=false){$room=(string)($_GET[$prefix.'ruangan']??'');$status=(string)($_GET[$prefix.'status']??'');$job=(string)($_GET[$prefix.'jabatan']??'');$c=$search?trim((string)($_GET['cari']??'')):'';return array_values(array_filter($rows,function($r)use($room,$status,$job,$c){return ($room===''||isset($r['rooms'][$room]))&&($status===''||$r['status']===$status)&&($job===''||$r['jabatan']===$job)&&($c===''||mb_stripos(implode(' ',[$r['id_pj'],$r['nama_pj'],$r['nip'],$r['jabatan'],$r['daftar_ruangan']]),$c)!==false);}));}

function pjPdf($rows,$subtitle){
 require_once __DIR__.'/export_template.php';
 global $db,$pjUid;
 $q=$db->prepare('SELECT nama_lengkap FROM users WHERE id=?');$q->execute([$pjUid]);$officer=$q->fetchColumn() ?: '-';
 $headers=['No.', 'ID PJ', 'Nama PJ', 'Jenis Kelamin', 'Jabatan', 'NIP', 'Ruangan', 'Status'];$widths=[28, 65, 140, 80, 110, 120, 175, 75];$columns=[];
 foreach($headers as $i=>$label)$columns[]=['key'=>$i===0?'__no':(string)$i,'label'=>$label,'width'=>$widths[$i],'align'=>in_array($label,['No.','Lantai','Gedung','Status'])?'center':'left'];
 $data=[];foreach($rows as $r)$data[]=[0,$r['id_pj'],$r['nama_pj'],$r['jenis_kelamin'],$r['jabatan'],$r['nip'],$r['daftar_ruangan'],$r['status']];
 return sigatraExportPDF(['title'=>'Rekap Data Penanggung Jawab','subtitle'=>$subtitle,'columns'=>$columns,'rows'=>$data,'identity'=>['Jurusan'=>'Administrasi Niaga','Cakupan'=>$subtitle],'summary'=>['Jumlah data'=>count($rows),'PJ aktif'=>count(array_filter($rows,function($r){return $r['status']==='Aktif';}))],'officer'=>$officer,'orientation'=>'landscape']);
}
if(isset($_GET['preview_pdf']) || isset($_GET['export'])){if(!$pjExport){http_response_code(403);exit('Akses ditolak.');}$preview=isset($_GET['preview_pdf']);$mode=(string)$_GET[$preview?'preview_pdf':'export'];if(!in_array($mode,['pilihan','semua'],true)){http_response_code(400);exit;}$pdf=pjPdf($mode==='semua'?$pjAll:pjFilter($pjAll,'ex_'),'Data Penanggung Jawab - '.$mode);while(ob_get_level()>0)ob_end_clean();header('Content-Type: application/pdf');header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');header('Content-Disposition: '.($preview?'inline':'attachment').'; filename="SIGATRA_PJ_'.$mode.'.pdf"');echo $pdf;exit;}

$pjFiltered=pjFilter($pjAll,'');$pjCount=count($pjFiltered);$pjPages=max(1,(int)ceil($pjCount/10));$pjPage=max(1,min($pjPages,(int)($_GET['page']??1)));$pjData=array_slice($pjFiltered,($pjPage-1)*10,10);

$pjAccounts=[];if($pjAdd||$pjEdit)foreach(pjQuery("SELECT id,id_user,nama_lengkap,username FROM users WHERE id_role=4 AND status='Aktif' ORDER BY nama_lengkap")->fetchAll() as $u)$pjAccounts[$u['id']]=$u['id_user'].' - '.$u['nama_lengkap'].' ('.$u['username'].')';

$pjRequests=[];$pjAssignments=[];if($pjAdd||$pjEdit||$pjArchive||$pjApprove){$pjRequests=pjQuery('SELECT q.id,q.jenis,q.target_id,q.data_baru,q.status,q.catatan,q.tanggal_pengajuan,q.foto_baru IS NOT NULL AS ada_foto,p.nama_pj AS nama_lama FROM pengajuan_pj q LEFT JOIN penanggung_jawab p ON p.id=q.target_id '.($pjApprove?'':'WHERE q.diajukan_oleh=? ').'ORDER BY q.id DESC',$pjApprove?[]:[$pjUid])->fetchAll();$pjAssignments=pjQuery('SELECT a.*,r.nama_ruangan,p.nama_pj FROM penugasan_ruangan a JOIN ruangan r ON r.id=a.id_ruangan JOIN penanggung_jawab p ON p.id=a.id_pj ORDER BY a.id DESC')->fetchAll();}

function pjFilters($prefix=''){global $pjRooms,$pjStatuses,$pjJobs;foreach(['ruangan'=>['Ruangan',$pjRooms],'status'=>['Status',$pjStatuses],'jabatan'=>['Jabatan',$pjJobs]] as $k=>$v){echo '<div class="pj-field"><label>'.pjE($v[0]).'</label><select class="pj-input" name="'.$prefix.$k.'"><option value="">Semua '.pjE($v[0]).'</option>';pjOptions($v[1],$_GET[$prefix.$k]??'');echo '</select></div>';}}

function pjDecision($id,$type){global $pjCsrf;?><form method="post" style="min-width:220px"><input type="hidden" name="csrf" value="<?=pjE($pjCsrf)?>"><input type="hidden" name="id" value="<?=$id?>"><input class="pj-input" name="catatan" maxlength="1000" placeholder="Catatan / alasan tolak"><div class="pj-form-actions"><button class="pj-btn pj-btn-light" name="aksi" value="tolak_<?=$type?>">Tolak</button><button class="pj-btn" name="aksi" value="acc_<?=$type?>">Setujui</button></div></form><?php }

?>

<!doctype html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Data Penanggung Jawab | SIGATRA</title><style>

:root{--pj-dark:#4C1035;--pj-marun:#710D3D;--pj-pink:#FC789A;--pj-soft:#FFF0F3;--pj-bg:#FFF8FA;--pj-border:#E4A7BD;--pj-shadow:0 4px 14px rgba(76,16,53,.08)}*{box-sizing:border-box}body{margin:0;font-family:Arial,Helvetica,sans-serif;background:var(--pj-bg);color:var(--pj-dark)}button,input,select,textarea{font-family:inherit}button{cursor:pointer}[hidden]{display:none!important}.pj-main{margin-left:245px;padding:22px 25px;min-height:100vh}.pj-heading{display:flex;align-items:center;justify-content:space-between;gap:15px;margin-bottom:22px}.pj-heading h1{display:flex;align-items:center;gap:10px;margin:0 0 7px;color:var(--pj-marun);font-size:26px}.pj-heading h1 svg{width:28px;height:28px}.pj-heading p{margin:0;color:#97657D;font-size:12px}.pj-btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;padding:12px 17px;background:linear-gradient(120deg,#D7296C,#710D3D);border:none;border-radius:9px;color:white;font-size:12px;font-weight:bold;text-decoration:none;white-space:nowrap}.pj-btn svg{width:16px;height:16px}.pj-btn-light{background:white;border:1px solid var(--pj-border);color:var(--pj-marun)}.pj-btn:hover{filter:brightness(.95)}.pj-stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin-bottom:20px}.pj-stat{padding:19px;background:white;border:1px solid var(--pj-border);border-radius:14px;box-shadow:var(--pj-shadow)}.pj-stat span{display:block;font-size:12px;color:#97657D;margin-bottom:9px}.pj-stat strong{font-size:28px;color:var(--pj-marun)}.pj-field label{display:block;margin-bottom:8px;font-size:12px;font-weight:bold;color:var(--pj-marun)}.pj-input{width:100%;min-height:42px;padding:10px 12px;background:white;border:1px solid var(--pj-border);border-radius:8px;outline:none;color:var(--pj-dark);font-size:12px}.pj-input:focus{border-color:var(--pj-marun)}.pj-input:disabled{background:#F6EFF3;color:#97657D}textarea.pj-input{resize:vertical;min-height:75px}.pj-filter{display:grid;grid-template-columns:minmax(0,1.3fr) minmax(0,1fr) minmax(0,1fr) auto auto;gap:12px;align-items:end;padding:17px;margin-bottom:20px;background:var(--pj-soft);border:1px solid var(--pj-border);border-radius:14px}.pj-table-wrap{overflow-x:auto;background:white;border:1px solid var(--pj-border);border-radius:13px;box-shadow:var(--pj-shadow)}.pj-table{width:100%;min-width:1000px;border-collapse:collapse;font-size:12px}.pj-table th,.pj-table td{padding:15px 12px;border:1px solid var(--pj-border);vertical-align:middle;text-align:left;line-height:1.5}.pj-table th{background:#FADCE7;color:var(--pj-marun);white-space:nowrap}.pj-table tbody tr:nth-child(even){background:#FFF8FA}.pj-table tbody tr:hover{background:#FFF0F3}.pj-actions{display:flex;align-items:center;gap:6px}.pj-action{display:flex;align-items:center;justify-content:center;width:34px;height:34px;padding:7px;background:#FFF0F3;border:1px solid var(--pj-border);border-radius:7px;color:var(--pj-marun)}.pj-action svg{width:17px;height:17px}.pj-action:hover{background:#FFD7E5}.pj-status{display:inline-block;padding:6px 10px;margin:3px 0;border-radius:20px;font-size:10px;font-weight:bold}.pj-status.yellow{background:#FFF1CD;color:#946500}.pj-status.red{background:#FFE0E9;color:#A02051}.pj-alert{padding:14px;margin-bottom:20px;background:#DDF5E9;border:1px solid #A6DCC0;color:#187451;border-radius:9px;font-size:13px}.pj-alert.error{background:#FFE0E9;border-color:var(--pj-pink);color:#A02051}.pj-hint{font-size:11px;color:#97657D;line-height:1.7}.pj-bottom{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:15px;margin-top:20px}.pj-pages{display:flex;flex-wrap:wrap;gap:5px}.pj-pages a{padding:8px 11px;background:white;border:1px solid var(--pj-border);border-radius:6px;color:var(--pj-marun);font-size:12px;text-decoration:none}.pj-pages a.active{background:var(--pj-marun);color:white}.pj-export{margin-top:20px;padding:17px;background:var(--pj-soft);border:1px solid var(--pj-pink);border-radius:14px;box-shadow:var(--pj-shadow)}.pj-export h3{display:flex;align-items:center;gap:7px;margin:0 0 6px;color:var(--pj-marun);font-size:15px}.pj-export h3 svg{width:18px;height:18px}.pj-export p{margin:0 0 14px}.pj-export-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}.pj-export-actions{display:flex;justify-content:flex-end;gap:10px;flex-wrap:wrap;margin-top:12px}.pj-overlay{display:none;position:fixed;inset:0;z-index:5000;padding:20px;background:rgba(50,17,38,.48);backdrop-filter:blur(5px);align-items:center;justify-content:center}.pj-overlay.show{display:flex}.pj-modal{width:650px;max-width:100%;max-height:90vh;overflow-y:auto;padding:25px;background:white;border:1px solid var(--pj-border);border-radius:17px;box-shadow:0 12px 35px rgba(76,16,53,.2)}.pj-modal-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:22px}.pj-modal-head h2{margin:0;color:var(--pj-marun);font-size:20px}.pj-close{border:none;background:transparent;color:var(--pj-marun);font-size:26px}.pj-form,.pj-detail{display:grid;grid-template-columns:1fr 1fr;gap:18px}.pj-full{grid-column:1/-1}.pj-form-actions{display:flex;justify-content:flex-end;gap:10px;margin-top:10px}.pj-confirm{width:430px;text-align:center;background:#FFF5F8;padding:30px}.pj-confirm-icon{width:80px;height:80px;display:flex;align-items:center;justify-content:center;margin:0 auto 20px;border-radius:22px;background:#FFD7E5;color:var(--pj-marun)}.pj-confirm-icon svg{width:40px;height:40px}.pj-confirm h2{color:var(--pj-marun);font-size:20px}.pj-confirm p{font-size:14px;line-height:1.7}.pj-confirm-buttons{display:flex;justify-content:center;gap:10px;margin-top:25px}.pj-confirm-buttons .pj-btn{min-width:120px;border-radius:25px}.pj-detail-item{padding:15px;border:1px solid var(--pj-border);border-radius:9px;background:#FFF8FA}.pj-detail-item span{display:block;color:#97657D;font-size:11px;margin-bottom:8px}.pj-detail-item strong{display:block;color:var(--pj-marun);font-size:13px;overflow-wrap:anywhere}@media(max-width:1150px){.pj-filter,.pj-export-grid{grid-template-columns:1fr 1fr}.pj-search-field{grid-column:1/-1}}@media(max-width:800px){.pj-main{margin-left:0;padding:20px}.pj-heading{flex-wrap:wrap}}@media(max-width:480px){.pj-stats,.pj-filter,.pj-form,.pj-detail,.pj-export-grid{grid-template-columns:1fr}}

 .pj-table{min-width:1250px}.pj-table img{width:42px;height:42px;object-fit:cover;border-radius:50%}.pj-filter{grid-template-columns:repeat(3,minmax(0,1fr)) auto auto}.pj-export-grid{grid-template-columns:repeat(3,minmax(0,1fr))}.pj-card{background:white;border:1px solid #E4A7BD;border-radius:14px;padding:18px;margin-top:20px}.pj-card h3{color:#710D3D;margin:0 0 15px}.pj-status.green{background:#DDF5E9;color:#187451}@media(max-width:1150px){.pj-filter{grid-template-columns:1fr 1fr}} 
body{--pj-bg:#fff;--pj-border:#ead3df} .pj-filter,.pj-export{background:white;border-color:#ead3df} .pj-stat{background:white;border:1px solid #f0dbe4;border-left:5px solid #f48fb1;border-radius:16px;box-shadow:0 6px 18px -8px rgba(113,13,61,.14);animation:pjAppear .55s both;transition:transform .22s,box-shadow .22s} .pj-stat span{color:#6e4f60} .pj-stat strong{color:#9d174d} .pj-stat:nth-child(2){border-left-color:#ec407a;animation-delay:.08s} .pj-stat:nth-child(3){border-left-color:#c2185b;animation-delay:.16s} .pj-stat:nth-child(4){border-left-color:#710d3d;animation-delay:.24s} .pj-stat:hover{transform:translateY(-3px);box-shadow:0 12px 24px -10px rgba(113,13,61,.22)} .pj-btn,.pj-action{transition:transform .2s,box-shadow .2s} .pj-btn:hover,.pj-action:hover{transform:translateY(-2px)} .pj-overlay.show .pj-modal{animation:pjAppear .25s both} @keyframes pjAppear{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:translateY(0)}} @media(prefers-reduced-motion:reduce){.pj-stat,.pj-overlay.show .pj-modal{animation:none}}
 .pj-stats{grid-template-columns:repeat(4,minmax(0,1fr))}@media(max-width:1150px){.pj-stats{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:480px){.pj-stats{grid-template-columns:1fr}}</style></head><body><?php require_once __DIR__.'/sidebar.php';?><main class="pj-main"><?php require_once __DIR__.'/topbar.php';?>

<div class="pj-heading"><div><h1><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><circle cx="9" cy="7" r="3"/><path d="M3 21v-4a6 6 0 0 1 12 0v4M16 4a3 3 0 0 1 0 6M17 13a5 5 0 0 1 4 5v3"/></svg>Data Penanggung Jawab</h1><p>Kelola data Penanggung Jawab Jurusan Administrasi Niaga.</p></div><?php if($pjAdd):?><button class="pj-btn" onclick="pjOpen('Tambah')">+ Tambah Data Penanggung Jawab</button><?php endif;?></div>

<?php if($pjSuccess):?><div class="pj-alert"><?=pjE($pjSuccess)?></div><?php endif;?><?php if($pjError):?><div class="pj-alert error"><?=pjE($pjError)?></div><?php endif;?>

<section class="pj-stats"><?php foreach(['Total Penanggung Jawab'=>count($pjAll),'PJ Aktif'=>count(array_filter($pjAll,function($r){return $r['status']==='Aktif';})),'PJ Tidak Aktif'=>count(array_filter($pjAll,function($r){return $r['status']==='Tidak Aktif';})),'PJ Cuti'=>count(array_filter($pjAll,function($r){return $r['status']==='Cuti';}))] as $label=>$value):?><div class="pj-stat"><span><?=pjE($label)?></span><strong><?=$value?></strong></div><?php endforeach;?></section>
<form method="get" class="pj-filter"><?php pjFilters();?><button class="pj-btn">Filter</button><a class="pj-btn pj-btn-light" href="penanggung_jawab.php">Reset</a></form>

<div class="pj-table-wrap"><table class="pj-table"><thead><tr><?php foreach(['No.','ID Penanggung Jawab','Nama Penanggung Jawab','Jenis Kelamin','Jabatan','NIP','Email','Tanggal Bertugas','Ruangan','Status','Foto','Keterangan','Aksi'] as $h):?><th><?=pjE($h)?></th><?php endforeach;?></tr></thead><tbody><?php if(!$pjData):?><tr><td colspan="13" style="text-align:center;padding:35px">Belum ada data Penanggung Jawab.</td></tr><?php endif;?><?php foreach($pjData as $i=>$r):?><tr><td><?=($pjPage-1)*10+$i+1?></td><?php foreach(['id_pj','nama_pj','jenis_kelamin','jabatan','nip','email','tanggal_bertugas','daftar_ruangan'] as $k):?><td><?=pjE($r[$k]?:'-')?></td><?php endforeach;?><td><span class="pj-status <?=$r['status']==='Aktif'?'green':($r['status']==='Cuti'?'yellow':'red')?>"><?=pjE($r['status'])?></span></td><td><?php if(preg_match('/^pengajuan:([0-9]+)$/',(string)$r['foto'],$m)):?><img src="?foto=<?=(int)$m[1]?>" alt="Foto PJ"><?php else:?>-<?php endif;?></td><td><?=pjE($r['keterangan']?:'-')?></td><td><div class="pj-actions"><button class="pj-btn pj-btn-light" data-row="<?=pjE(json_encode($r,JSON_UNESCAPED_UNICODE))?>" onclick="pjOpen('Lihat',this)">View</button><?php if($pjEdit):?><button class="pj-btn pj-btn-light" data-row="<?=pjE(json_encode($r,JSON_UNESCAPED_UNICODE))?>" onclick="pjOpen('Edit',this)">Edit</button><?php endif;?><?php if($pjArchive):?><button class="pj-btn pj-btn-light" data-row="<?=pjE(json_encode($r,JSON_UNESCAPED_UNICODE))?>" onclick="pjOpen('Arsip',this)">Arsip</button><?php endif;?></div></td></tr><?php endforeach;?></tbody></table></div>

<div class="pj-bottom"><span class="pj-hint">Menampilkan <?=count($pjData)?> dari <?=$pjCount?> data PJ</span><div class="pj-pages"><?php for($n=1;$n<=$pjPages;$n++):?><a class="<?=$n===$pjPage?'active':''?>" href="?<?=pjE(http_build_query(array_merge(array_diff_key($_GET,['cari'=>true]),['page'=>$n])))?>"><?=$n?></a><?php endfor;?></div></div>

<?php if($pjAdd||$pjEdit||$pjArchive||$pjApprove):?><section class="pj-card"><h3>Riwayat Pengajuan Data PJ</h3><div class="pj-table-wrap"><table class="pj-table" style="min-width:700px"><thead><tr><th>Jenis</th><th>Data Diajukan</th><th>Status</th><th>Catatan</th><th>Aksi</th></tr></thead><tbody><?php foreach($pjRequests as $q):$d=json_decode($q['data_baru'],true)?:[];?><tr><td><?=pjE($q['jenis'])?></td><td><?=pjE($q['nama_lama']??'')?><?php foreach($pjFields as $k=>$label):if(isset($d[$k])):?><div><strong><?=pjE($label)?>:</strong> <?=pjE($d[$k])?></div><?php endif;endforeach;?><?php if($q['ada_foto']):?><a href="?foto=<?=(int)$q['id']?>" target="_blank" rel="noopener">Lihat foto</a><?php endif;?></td><td><?=pjE($q['status'])?></td><td><?=pjE($q['catatan'])?></td><td><?php if($pjApprove&&$q['status']==='Menunggu')pjDecision((int)$q['id'],'pj');?></td></tr><?php endforeach;?><?php if(!$pjRequests):?><tr><td colspan="5">Belum ada pengajuan.</td></tr><?php endif;?></tbody></table></div></section>

<section class="pj-card"><h3>Riwayat dan Persetujuan Penugasan Ruangan</h3><div class="pj-table-wrap"><table class="pj-table" style="min-width:700px"><thead><tr><th>Ruangan</th><th>PJ</th><th>Status</th><th>Tanggal Mulai</th><th>Tanggal Selesai</th><th>Catatan</th><th>Aksi</th></tr></thead><tbody><?php foreach($pjAssignments as $q):?><tr><?php foreach(['nama_ruangan','nama_pj','status','tanggal_mulai','tanggal_selesai','catatan'] as $k):?><td><?=pjE($q[$k]?:'-')?></td><?php endforeach;?><td><?php if($pjApprove&&$q['status']==='Menunggu')pjDecision((int)$q['id'],'ruang');?></td></tr><?php endforeach;?><?php if(!$pjAssignments):?><tr><td colspan="7">Belum ada penugasan.</td></tr><?php endif;?></tbody></table></div></section><?php endif;?>

<?php if($pjExport):?><section class="pj-export"><h3>Export Seluruh Data Penanggung Jawab</h3><p class="pj-hint">Export semua data atau pilih berdasarkan ruangan, status dan jabatan. Periksa hasil PDF terlebih dahulu sebelum mengunduh.</p><form id="pjExportForm" method="get"><div class="pj-export-grid"><?php pjFilters('ex_');?></div><div class="pj-export-actions"><button class="pj-btn" name="preview_pdf" value="pilihan">Preview Data Pilihan</button><button class="pj-btn pj-btn-light" name="preview_pdf" value="semua">Preview Semua Data</button></div></form><div id="pjExportPreview" hidden style="margin-top:20px;border-top:1px solid var(--pj-border);padding-top:17px"><h3>Preview PDF Data Data Penanggung Jawab</h3><p class="pj-hint" id="pjExportInfo" role="status">Periksa seluruh halaman sebelum mengunduh.</p><iframe id="pjPdfFrame" title="Pratinjau PDF Data Data Penanggung Jawab" style="width:100%;height:65vh;min-height:300px;border:1px solid var(--pj-border);border-radius:10px;background:white"></iframe><div class="pj-export-actions"><button type="button" class="pj-btn pj-btn-light" id="pjCancelPreview">Tutup Preview</button><a id="pjOpenPdf" class="pj-btn pj-btn-light" target="_blank" rel="noopener" hidden>Buka PDF di Tab Baru</a><button type="button" class="pj-btn" id="pjDownloadPdf" disabled>Export PDF</button></div></div></section><?php endif;?>

</main>

<div class="pj-overlay" id="pjModal"><div class="pj-modal" role="dialog" aria-modal="true"><div class="pj-modal-head"><h2 id="pjTitle"></h2><button class="pj-close" type="button" onclick="pjClose()">&times;</button></div><form method="post" enctype="multipart/form-data" class="pj-form" id="pjForm"><input type="hidden" name="csrf" value="<?=pjE($pjCsrf)?>"><input type="hidden" name="aksi" id="pjAction"><input type="hidden" name="id" id="pjId"><div class="pj-field pj-full"><label>ID PJ</label><input class="pj-input" id="pjCode" disabled></div><?php foreach($pjFields as $k=>$label):?><div class="pj-field <?=$k==='nama_pj'||$k==='keterangan'||$k==='id_user'?'pj-full':''?>"><label for="pj_<?=$k?>"><?=pjE($label)?></label><?php if(in_array($k,['jenis_kelamin','status','id_user'],true)):?><select class="pj-input" name="<?=$k?>" id="pj_<?=$k?>"><?php if($k==='id_user'):?><option value="">Belum dihubungkan</option><?php pjOptions($pjAccounts);elseif($k==='status'):pjOptions($pjStatuses);else:pjOptions(['Laki-laki'=>'Laki-laki','Perempuan'=>'Perempuan']);endif;?></select><?php else:?><input class="pj-input" type="<?=$k==='tanggal_bertugas'?'date':($k==='email'?'email':'text')?>" name="<?=$k?>" id="pj_<?=$k?>" <?=$k==='nama_pj'?'required maxlength="150"':''?>><?php endif;?></div><?php endforeach;?><div class="pj-field pj-full"><label>Ruangan (diatur melalui menu Ruangan)</label><input class="pj-input" id="pjRoom" disabled></div><div class="pj-field pj-full"><label>Foto (JPG/PNG/WEBP, maksimal 2 MB)</label><input class="pj-input" type="file" name="foto" id="pjPhoto" accept="image/jpeg,image/png,image/webp"></div><p class="pj-hint pj-full" id="pjNote">Perubahan memerlukan ACC Sekjur.</p><div class="pj-form-actions pj-full"><button type="button" class="pj-btn pj-btn-light" onclick="pjClose()">Tutup</button><button class="pj-btn" id="pjSubmit">Ajukan ke Sekjur</button></div></form></div></div>

<script>const pjEl=id=>document.getElementById(id);function pjOpen(mode,button){const r=button?JSON.parse(button.dataset.row):{};pjEl('pjForm').reset();pjEl('pjTitle').textContent=mode+' Data Penanggung Jawab';pjEl('pjAction').value=mode;pjEl('pjId').value=r.id||0;pjEl('pjCode').value=r.id_pj||'Dibuat otomatis';pjEl('pjRoom').value=r.daftar_ruangan||'Belum ada ruangan';for(const k of <?=json_encode(array_keys($pjFields))?>){const el=pjEl('pj_'+k);if(r[k]!=null){if(el.tagName==='SELECT'&& !Array.from(el.options).some(o=>o.value===String(r[k]))){const o=new Option(k==='id_user'?(r.username||r[k]):r[k],r[k]);el.add(o);}el.value=r[k];}el.disabled=mode==='Lihat'||mode==='Arsip';}pjEl('pjPhoto').disabled=mode==='Lihat'||mode==='Arsip';pjEl('pjSubmit').hidden=mode==='Lihat';pjEl('pjNote').textContent=mode==='Arsip'?'Ajukan arsip PJ kepada Sekjur. Data tidak dihapus permanen.':'Perubahan memerlukan ACC Sekjur.';pjEl('pjModal').classList.add('show');}function pjClose(){pjEl('pjModal').classList.remove('show');}document.addEventListener('keydown',e=>{if(e.key==='Escape')pjClose();});pjEl('pjModal').addEventListener('click',e=>{if(e.target===pjEl('pjModal'))pjClose();});</script><script>(function(){const form=document.getElementById("pjExportForm");if(!form)return;
 const panel=document.getElementById('pjExportPreview'),frame=document.getElementById('pjPdfFrame'),info=document.getElementById('pjExportInfo'),download=document.getElementById('pjDownloadPdf'),open=document.getElementById('pjOpenPdf');
 let url=null,request=null,version=0;
 function clearPreview(){
  version++;if(request)request.abort();request=null;
  frame.removeAttribute('src');frame.hidden=true;download.disabled=true;open.hidden=true;open.removeAttribute('href');
  if(url){URL.revokeObjectURL(url);url=null;}panel.hidden=true;
 }
 form.addEventListener('change',clearPreview);
 document.getElementById('pjCancelPreview').addEventListener('click',clearPreview);
 form.addEventListener('submit',async function(e){
  e.preventDefault();clearPreview();const current=version;
  const mode=e.submitter?.value==='semua'?'semua':'pilihan';
  const params=new URLSearchParams(new FormData(form));params.set('preview_pdf',mode);
  panel.hidden=false;info.textContent='Memuat preview PDF...';panel.scrollIntoView({behavior:'smooth',block:'start'});
  request=new AbortController();
  try{
   const res=await fetch('penanggung_jawab.php?'+params.toString(),{signal:request.signal,credentials:'same-origin',cache:'no-store'});
   if(!res.ok||!(res.headers.get('Content-Type')||'').includes('application/pdf'))throw new Error('Preview gagal. Periksa sesi login atau hak akses.');
   const blob=await res.blob();if(await blob.slice(0,5).text()!=='%PDF-')throw new Error('Respons bukan PDF valid.');if(current!==version)return;
   url=URL.createObjectURL(blob);frame.src=url;frame.hidden=false;open.href=url;open.hidden=false;download.disabled=false;
   info.textContent=(mode==='semua'?'Seluruh data sesuai hak akses. ':'Data sesuai filter pilihan. ')+'Periksa seluruh halaman. File yang diunduh sama dengan preview ini.';
  }catch(err){if(current!==version||err.name==='AbortError')return;info.textContent=err.message||'Preview gagal dimuat.';}
 });
 download.addEventListener('click',function(){if(!url)return;const a=document.createElement('a');a.href=url;a.download='SIGATRA_Data_Penanggung_Jawab_'+new Date().toISOString().replace(/[:.]/g,'-')+'.pdf';document.body.appendChild(a);a.click();a.remove();});
 window.addEventListener('pagehide',clearPreview);
})();</script></body></html>
