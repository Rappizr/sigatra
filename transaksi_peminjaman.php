
<?php

require_once __DIR__.'/hak_akses.php';

wajibAkses('transaksi_peminjaman','lihat');

$pmA=wajibLogin();$pmUid=(int)$pmA['id'];$pmRole=(int)$pmA['id_role'];

$pmAdd=bolehAkses('transaksi_peminjaman','tambah');$pmApprove=bolehAkses('transaksi_peminjaman','approve');$pmExport=bolehAkses('transaksi_peminjaman','export');

if(sigScopePJ('transaksi_peminjaman')){$pmAdd=false;$pmApprove=false;}
$pmProdi=['D-III Administrasi Bisnis', 'D-IV Manajemen Pemasaran', 'D-IV Usaha Perjalanan Wisata', 'D-IV Bahasa Inggris untuk Komunikasi Bisnis dan Profesional', 'D-IV Bahasa Inggris untuk Industri Pariwisata', 'D-IV Pengelolaan Arsip dan Rekaman Informasi', 'Lainnya'];
function bE($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}

function pmQ($sql,$p=[]){global $db;$s=$db->prepare($sql);$s->execute($p);return $s;}

function pmFail($s){throw new RuntimeException($s);}

function pmPJ($id){return pmQ("SELECT pj.id,pj.nama_pj FROM penugasan_ruangan p JOIN penanggung_jawab pj ON pj.id=p.id_pj WHERE p.id_ruangan=? AND p.status='Aktif' AND pj.status='Aktif' AND pj.deleted_at IS NULL",[$id])->fetch();}

function val($k,$max,$required=true){$v=trim((string)($_POST[$k]??''));if(($required&&$v==='')||mb_strlen($v)>$max)pmFail('Periksa isian '.$k);return $v;}

function validDate($v){$d=DateTime::createFromFormat('!Y-m-d',$v);return $d&&$d->format('Y-m-d')===$v;}

if(empty($_SESSION['csrf_tp']))$_SESSION['csrf_tp']=bin2hex(random_bytes(32));

$pmErr='';$pmMsg=$_SESSION['pesan_tp']??'';unset($_SESSION['pesan_tp']);

if($_SERVER['REQUEST_METHOD']==='POST'){try{

if(!hash_equals($_SESSION['csrf_tp'],(string)($_POST['csrf']??'')))pmFail('Token tidak valid.');

$act=$_POST['aksi']??'';if(!($act==='tambah'&&$pmAdd)&&!($act==='proses'&&$pmApprove))pmFail('Akses ditolak.');

$db->beginTransaction();pmQ("SELECT id FROM users WHERE id_user='USR0001' FOR UPDATE")->fetch();

$actor=pmQ('SELECT id_role,status,nama_lengkap FROM users WHERE id=? FOR UPDATE',[$pmUid])->fetch();if(!$actor||(int)$actor['id_role']!==$pmRole||$actor['status']!=='Aktif')pmFail('Akun tidak valid.');if(sigScopePJ('transaksi_peminjaman') || !bolehAkses('transaksi_peminjaman',(['tambah'=>'tambah','status'=>'edit','proses'=>'approve','approve'=>'approve','selesai'=>'edit'][$act]??''))) pmFail('Hak akses tidak berlaku lagi.');

if($act==='tambah'){

$id=(int)($_POST['id_barang']??0);$qty=filter_var($_POST['jumlah_pinjam']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]]);

$tgl=val('tanggal_pinjam',10);$end=val('tanggal_rencana_kembali',10);if(!validDate($tgl)||!validDate($end)||$end<$tgl||$qty===false)pmFail('Tanggal atau jumlah tidak valid.');

$d=[];foreach(['nama_kegiatan'=>255,'nama_peminjam'=>150,'jenis_kelamin'=>20,'kategori_peminjam'=>30,'no_identitas'=>100,'kategori_identitas'=>20,'email'=>150,'no_telp'=>30,'program_studi'=>150,'jenis_peminjam'=>20,'keterangan'=>2000] as $k=>$max)$d[$k]=val($k,$max,!in_array($k,['keterangan'],true));

foreach(['jenis_kelamin'=>['Laki-laki','Perempuan'],'kategori_peminjam'=>['Mahasiswa','Dosen','Tenaga Kependidikan','Lainnya'],'kategori_identitas'=>['NIM','NIP','NIK','Lainnya'],'jenis_peminjam'=>['Internal','Eksternal']] as $k=>$opts)if(!in_array($d[$k],$opts,true))pmFail('Pilihan tidak valid.');

if(!in_array($d['program_studi'],$pmProdi,true))pmFail('Pilih program studi yang tersedia.');
$d['jabatan']=''; // kolom lama dipertahankan untuk kompatibilitas
if(!filter_var($d['email'],FILTER_VALIDATE_EMAIL))pmFail('Email tidak valid.');

$f=$_FILES['surat']??null;$data=null;$mime=null;$filename=null;if($f&&$f['error']!==UPLOAD_ERR_NO_FILE){if($f['error']!==UPLOAD_ERR_OK||$f['size']<1||$f['size']>5*1024*1024||!is_uploaded_file($f['tmp_name']))pmFail('Surat maksimal 5 MB.');$mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);$ext=['application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png'];if(!isset($ext[$mime]))pmFail('Surat harus PDF, JPG atau PNG.');$data=file_get_contents($f['tmp_name']);if($data===false)pmFail('Surat gagal dibaca.');$filename='Surat-peminjaman.'.$ext[$mime];}if($d['jenis_peminjam']==='Eksternal'&&$data===null)pmFail('Surat eksternal wajib diunggah.');

$b=pmQ("SELECT b.*,r.nama_ruangan FROM barang b JOIN ruangan r ON r.id=b.id_ruangan WHERE b.id=? AND b.deleted_at IS NULL AND r.deleted_at IS NULL AND r.status='Aktif' FOR UPDATE",[$id])->fetch();if(!$b||$b['kondisi_barang']!=='Baik'||!in_array($b['status_barang'],['Tersedia','Dipinjam'],true)||$qty>(int)$b['jumlah'])pmFail('Stok tidak tersedia.');

$pj=pmPJ($b['id_ruangan']);$cat=$b['kategori_barang']==='Lainnya'?($b['kategori_lainnya']?:'Lainnya'):$b['kategori_barang'];

$d+=['id_transaksi_peminjaman'=>'TMP'.bin2hex(random_bytes(8)),'id_barang'=>$id,'tanggal_pinjam'=>$tgl,'tanggal_rencana_kembali'=>$end,'jumlah_pinjam'=>$qty,'id_ruangan'=>$b['id_ruangan'],'id_pj'=>$pj['id']??null,'kondisi_pinjam'=>$b['kondisi_barang'],'kode_barang_snapshot'=>$b['id_barang'],'nama_barang_snapshot'=>$b['nama_barang'],'kategori_snapshot'=>$cat,'nama_ruangan_snapshot'=>$b['nama_ruangan'],'nama_pj_snapshot'=>$pj['nama_pj']??null,'dicatat_oleh'=>$pmUid,'nama_petugas_snapshot'=>$actor['nama_lengkap'],'surat_peminjaman'=>$data,'surat_nama'=>$filename,'surat_mime'=>$mime];

pmQ('INSERT INTO transaksi_peminjaman ('.implode(',',array_keys($d)).') VALUES ('.implode(',',array_fill(0,count($d),'?')).')',array_values($d));$tid=(int)$db->lastInsertId();pmQ('UPDATE transaksi_peminjaman SET id_transaksi_peminjaman=? WHERE id=?',['PJM'.str_pad((string)$tid,4,'0',STR_PAD_LEFT),$tid]);$msg='Peminjaman tersimpan. Menunggu pemeriksaan.';

}else{

$tid=(int)($_POST['id']??0);$m=pmQ('SELECT id,id_barang,id_ruangan,jumlah_pinjam,status,stok_diterapkan,tanggal_pinjam FROM transaksi_peminjaman WHERE id=? FOR UPDATE',[$tid])->fetch();if(!$m||$m['status']!=='Menunggu'||$m['stok_diterapkan'])pmFail('Transaksi sudah diproses atau tidak valid.');$next=$_POST['status']??'';if(!in_array($next,['Dipinjam','Ditolak'],true))pmFail('Keputusan tidak valid.');

if($next==='Ditolak'){$note=val('alasan_penolakan',2000);pmQ("UPDATE transaksi_peminjaman SET status='Ditolak',alasan_penolakan=?,diproses_oleh=?,tanggal_diproses=NOW() WHERE id=?",[$note,$pmUid,$tid]);$msg='Peminjaman ditolak.';}else{

$b=pmQ('SELECT * FROM barang WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$m['id_barang']])->fetch();$qty=(int)$m['jumlah_pinjam'];if(!$b||$m['tanggal_pinjam']>date('Y-m-d')||$b['kondisi_barang']!=='Baik'||!in_array($b['status_barang'],['Tersedia','Dipinjam'],true)||(int)$b['id_ruangan']!==(int)$m['id_ruangan']||$qty<1||$qty>(int)$b['jumlah'])pmFail('Stok, lokasi atau tanggal tidak valid.');

$before=(int)$b['jumlah'];$after=$before-$qty;pmQ("UPDATE barang SET jumlah=?,status_barang='Dipinjam' WHERE id=?",[$after,$b['id']]);pmQ("UPDATE transaksi_peminjaman SET status='Dipinjam',stok_diterapkan=1,stok_sebelum=?,stok_sesudah=?,diproses_oleh=?,nama_petugas_snapshot=?,tanggal_diproses=NOW() WHERE id=?",[$before,$after,$pmUid,$actor['nama_lengkap'],$tid]);$msg='Peminjaman berhasil. Nota PDF tersedia.';}}

$db->commit();$_SESSION['csrf_tp']=bin2hex(random_bytes(32));$_SESSION['pesan_tp']=$msg;header('Location: transaksi_peminjaman.php');exit;

}catch(Throwable $e){if($db->inTransaction())$db->rollBack();if($e instanceof PDOException){error_log($e->getMessage());$pmErr='Transaksi gagal. Periksa database.';}else $pmErr=$e->getMessage();}}

$scope='';$params=[];if(sigScopePJ('transaksi_peminjaman')){$scope=" WHERE EXISTS (SELECT 1 FROM penugasan_ruangan p JOIN penanggung_jawab pj ON pj.id=p.id_pj JOIN ruangan r ON r.id=p.id_ruangan WHERE p.id_ruangan=m.id_ruangan AND p.status='Aktif' AND pj.id_user=? AND pj.status='Aktif' AND pj.deleted_at IS NULL AND r.status='Aktif' AND r.deleted_at IS NULL)";$params=[$pmUid];}

$pmAll=pmQ('SELECT m.id,m.id_transaksi_peminjaman,m.id_barang,m.nama_kegiatan,m.nama_peminjam,m.jenis_kelamin,m.kategori_peminjam,m.no_identitas,m.kategori_identitas,m.email,m.no_telp,m.program_studi,m.jenis_peminjam,m.surat_nama,m.tanggal_pinjam,m.tanggal_rencana_kembali,m.jumlah_pinjam,m.jumlah_dikembalikan,m.id_ruangan,m.kondisi_pinjam,m.kode_barang_snapshot,m.nama_barang_snapshot,m.kategori_snapshot,m.nama_ruangan_snapshot,m.nama_pj_snapshot,m.status,m.nama_petugas_snapshot,m.keterangan,m.alasan_penolakan,m.stok_sebelum,m.stok_sesudah FROM transaksi_peminjaman m'.$scope.' ORDER BY m.id DESC',$params)->fetchAll();

if(isset($_GET['surat'])){$id=(int)$_GET['surat'];$allowed=false;foreach($pmAll as $r)if((int)$r['id']===$id)$allowed=true;if(!$allowed){http_response_code(404);exit;}$f=pmQ('SELECT surat_peminjaman,surat_nama,surat_mime FROM transaksi_peminjaman WHERE id=?',[$id])->fetch();if(!$f||!$f['surat_peminjaman']){http_response_code(404);exit;}header('X-Content-Type-Options: nosniff');header('Content-Type: '.$f['surat_mime']);header('Content-Disposition: attachment; filename="'.$f['surat_nama'].'"');echo $f['surat_peminjaman'];exit;}

$pmChoices=$pmAdd?pmQ("SELECT b.id,b.id_barang,b.nama_barang,b.jumlah,b.id_ruangan,b.kondisi_barang,r.nama_ruangan FROM barang b JOIN ruangan r ON r.id=b.id_ruangan WHERE b.deleted_at IS NULL AND r.deleted_at IS NULL AND r.status='Aktif' AND b.status_barang IN ('Tersedia','Dipinjam') AND b.kondisi_barang='Baik' AND b.jumlah>0 ORDER BY b.nama_barang")->fetchAll():[];foreach($pmChoices as &$b){$pj=pmPJ($b['id_ruangan']);$b['pj']=$pj['nama_pj']??'Belum ada PJ';}unset($b);

$pmFilters=['prodi'=>['Program Studi','program_studi',array_combine($pmProdi,$pmProdi)],'status'=>['Status Peminjaman','status',array_combine(['Menunggu','Dipinjam','Dikembalikan','Ditolak'],['Menunggu','Dipinjam','Dikembalikan','Ditolak'])],'jenis'=>['Jenis Peminjam','jenis_peminjam',['Internal'=>'Internal','Eksternal'=>'Eksternal']],'bulan'=>['Bulan','bulan',[]],'tahun'=>['Tahun','tahun',[]]];

foreach(['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'] as $i=>$m)$pmFilters['bulan'][2][sprintf('%02d',$i+1)]=$m;

foreach($pmAll as &$r){$r['bulan']=substr($r['tanggal_pinjam'],5,2);$r['tahun']=substr($r['tanggal_pinjam'],0,4);if($r['program_studi'])$pmFilters['prodi'][2][$r['program_studi']]=$r['program_studi'];$pmFilters['tahun'][2][$r['tahun']]=$r['tahun'];}unset($r);

function pmFilter($rows,$prefix){global $pmFilters;return array_values(array_filter($rows,function($r)use($prefix,$pmFilters){foreach($pmFilters as $k=>$f){if($prefix===''&&in_array($k,['bulan','tahun']))continue;$v=(string)($_GET[$prefix.$k]??'');if($v!==''&&(string)$r[$f[1]]!==$v)return false;}return true;}));}

function pmFields($prefix){global $pmFilters;foreach($pmFilters as $k=>$f){if($prefix===''&&in_array($k,['bulan','tahun']))continue;echo '<div class="b-field"><label>'.bE($f[0]).'</label><select class="b-input" name="'.bE($prefix.$k).'"><option value="">Semua '.bE($f[0]).'</option>';foreach($f[2] as $v=>$label)echo '<option value="'.bE($v).'"'.((string)($_GET[$prefix.$k]??'')===(string)$v?' selected':'').'>'.bE($label).'</option>';echo '</select></div>';}}

function bPdfText($v){$s=(string)$v;if(function_exists('iconv')){$c=iconv('UTF-8','Windows-1252//TRANSLIT//IGNORE',$s);if($c!==false)$s=$c;}return str_replace(['\\','(',')',"\r","\n"],['\\\\','\\(','\\)',' ',' '],$s);}

function bPdf($rows,$subtitle){
 if(is_file(__DIR__.'/export_template.php')){require_once __DIR__.'/export_template.php';if(function_exists('sigatraExportPDF')){global $pmUid;$officer=pmQ('SELECT nama_lengkap FROM users WHERE id=?',[$pmUid])->fetchColumn()?:'-';$headers=['No.','ID Pinjam','Tanggal','Nama Barang','Jumlah','Ruangan','Peminjam','Program Studi','Status','Petugas'];$widths=[25,65,65,100,40,90,105,125,65,105];$columns=[];foreach($headers as $i=>$label)$columns[]=['key'=>$i===0?'__no':(string)$i,'label'=>$label,'width'=>$widths[$i],'align'=>in_array($label,['No.','Jumlah'])?'center':'left'];$data=[];foreach($rows as $r)$data[]=[0,$r['id_transaksi_peminjaman']??'-',$r['tanggal_pinjam']??'-',$r['nama_barang_snapshot']??'-',$r['jumlah_pinjam']??'-',$r['nama_ruangan_snapshot']??'-',$r['nama_peminjam']??'-',$r['program_studi']??'-',$r['status']??'-',$r['nama_petugas_snapshot']??'-'];return sigatraExportPDF(['title'=>'Rekap Transaksi Peminjaman','subtitle'=>$subtitle,'columns'=>$columns,'rows'=>$data,'identity'=>['Jurusan'=>'Administrasi Niaga','Cakupan'=>$subtitle],'summary'=>['Jumlah data'=>count($rows),'Total unit'=>array_sum(array_column($rows,'jumlah_pinjam'))],'officer'=>$officer,'orientation'=>'landscape']);}}


 $objects=[];$pages=[];$widths=[25,65,65,100,40,90,105,125,65,105];$headers=['No.','ID Pinjam','Tanggal','Nama Barang','Jumlah','Ruangan','Peminjam','Program Studi','Status','Petugas'];

 $txt=function($x,$y,$s,$size=9,$bold=false){return 'BT /'.($bold?'F2':'F1').' '.$size.' Tf 1 0 0 1 '.$x.' '.$y.' Tm ('.bPdfText($s).") Tj ET\n";};

 $wrap=function($s,$w){$s=preg_replace('/\s+/u',' ',(string)$s);$max=max(4,(int)(($w-10)/5.5));$lines=[];while(mb_strlen($s)>$max){$chunk=mb_substr($s,0,$max+1);$pos=mb_strrpos($chunk,' ');if($pos===false||$pos===0||$pos>$max)$pos=$max;$lines[]=mb_substr($s,0,$pos);$s=ltrim(mb_substr($s,$pos));}$lines[]=$s;return $lines;};

 $new=function()use($txt,$headers,$widths,$subtitle){$c="0.28 0.06 0.20 rg\n".$txt(28,560,'SIGATRA',18,true).$txt(28,542,'Laporan Transaksi Peminjaman | Jurusan Administrasi Niaga',10).$txt(28,526,$subtitle,9).$txt(28,512,'Tanggal cetak: '.date('d/m/Y H:i'),9);$x=28;$c.="0.98 0.86 0.91 rg\n28 480 780 23 re f\n0.35 0.08 0.23 RG 0.5 w\n";foreach($headers as $i=>$h){$w=$widths[$i];$c.="$x 480 $w 23 re S\n0.28 0.06 0.20 rg\n".$txt($x+4,488,$h,7,true);$x+=$w;}return $c;};

 $c=$new();$y=480;$no=0;

 foreach($rows as $r){$vals=[++$no,$r['id_transaksi_peminjaman'],$r['tanggal_pinjam'],$r['kode_barang_snapshot'].' / '.$r['nama_barang_snapshot'],$r['jumlah_pinjam'],$r['nama_ruangan_snapshot'],$r['nama_peminjam'],$r['program_studi'],$r['status'],$r['nama_petugas_snapshot']];$lines=[];$max=1;foreach($vals as $i=>$v){$lines[$i]=$wrap($v,$widths[$i]);$max=max($max,count($lines[$i]));}$h=max(24,12*$max+10);if($y-$h<40){$pages[]=$c;$c=$new();$y=480;}$y-=$h;$x=28;foreach($lines as $i=>$ll){$w=$widths[$i];$c.="0.78 0.65 0.70 RG 0.5 w\n$x $y $w $h re S\n0.15 0.10 0.13 rg\n";foreach($ll as $j=>$v)$c.=$txt($x+5,$y+$h-13-$j*12,$v);$x+=$w;}}

 if(!$rows)$c.=$txt(35,460,'Tidak ada data peminjaman sesuai pilihan.',10);$pages[]=$c;

 $objects[1]='<< /Type /Catalog /Pages 2 0 R >>';$objects[3]='<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';$objects[4]='<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';$kids=[];

 foreach($pages as $i=>$stream){$pid=5+$i*2;$sid=$pid+1;$kids[]="$pid 0 R";$stream.=$txt(28,22,'Jumlah data: '.count($rows),9).$txt(720,22,'Halaman '.($i+1).' / '.count($pages),9);$objects[$pid]="<< /Type /Page /Parent 2 0 R /MediaBox [0 0 842 595] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents $sid 0 R >>";$objects[$sid]='<< /Length '.strlen($stream)." >>\nstream\n".$stream."endstream";}

 $objects[2]='<< /Type /Pages /Kids ['.implode(' ',$kids).'] /Count '.count($pages).' >>';ksort($objects);$pdf="%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";$offset=[0];foreach($objects as $id=>$obj){$offset[$id]=strlen($pdf);$pdf.="$id 0 obj\n$obj\nendobj\n";}$xref=strlen($pdf);$pdf.='xref' . "\n0 ".(count($objects)+1)."\n0000000000 65535 f \n";foreach($objects as $id=>$obj)$pdf.=sprintf("%010d 00000 n \n",$offset[$id]);$pdf.='trailer' . "\n<< /Size ".(count($objects)+1)." /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";return $pdf;

}



function nota($r){
    // Reproduksi tata letak nota SIGATRA pertama, tanpa kop atau nomor surat.
    $pages=[];$c='';$y=0;
    $text=function($x,$y,$s,$size=10,$bold=false){return 'BT /'.($bold?'F2':'F1').' '.$size.' Tf 1 0 0 1 '.$x.' '.$y.' Tm ('.bPdfText($s).") Tj ET\n";};
    $wrap=function($v,$max){$v=trim(preg_replace('/\s+/u',' ',(string)$v));if($v==='')$v='-';$a=[];while(mb_strlen($v)>$max){$chunk=mb_substr($v,0,$max+1);$pos=mb_strrpos($chunk,' ');if(!$pos||$pos>$max)$pos=$max;$a[]=mb_substr($v,0,$pos);$v=ltrim(mb_substr($v,$pos));}$a[]=$v;return $a;};
    $new=function()use(&$c,&$y,$text){$c="0.52 0.047 0.267 rg\n".$text(141,785,'BUKTI TRANSAKSI PEMINJAMAN',17,true)."0.52 0.047 0.267 RG 1.5 w 42 765 m 553 765 l S\n";$y=741;};
    $ensure=function($h)use(&$c,&$pages,&$y,$new){if($y-$h<52){$pages[]=$c;$new();}};
    $new();
    $info=['jenis_peminjam'=>'Jenis Peminjam','nama_kegiatan'=>'Nama Kegiatan','program_studi'=>'Program Studi','nama_peminjam'=>'Nama Peminjam','no_identitas'=>'No. Identitas','email'=>'Email','no_telp'=>'No. Telepon','nama_ruangan_snapshot'=>'Tempat Pelaksanaan','tanggal_pinjam'=>'Tanggal Peminjaman'];
    foreach($info as $k=>$label){$lines=$wrap($r[$k]??'',56);$h=max(21,count($lines)*14+6);$ensure($h);$c.="0.286 0.192 0.255 rg\n".$text(45,$y,$label,10,true).$text(198,$y,':');foreach($lines as $i=>$line)$c.=$text(210,$y-14*$i,$line);$y-=$h;}
    $ensure(110);$y-=12;$c.="0.52 0.047 0.267 rg\n".$text(42,$y,'Barang / Ruangan yang Dipinjam',12,true);$y-=13;
    $headers=['No.','Nama Barang / Ruangan','Jumlah','Kondisi Awal','Penanggung Jawab'];$widths=[30,181,49,96,155];$vals=['1',($r['nama_barang_snapshot']??''). ' / '.($r['nama_ruangan_snapshot']??''),$r['jumlah_pinjam']??'', $r['kondisi_pinjam']??'', $r['nama_pj_snapshot']??'-'];$maxs=[4,30,7,15,24];$ll=[];$n=1;foreach($vals as $i=>$v){$ll[$i]=$wrap($v,$maxs[$i]);$n=max($n,count($ll[$i]));}$h=14*$n+16;$ensure($h+24);$x=42;$c.="0.976 0.875 0.922 rg\n42 ".($y-24)." 511 24 re f\n0.874 0.694 0.773 RG 0.8 w\n";foreach($headers as $i=>$label){$w=$widths[$i];$c.="$x ".($y-24)." $w 24 re S\n0.48 0.098 0.259 rg\n".$text($x+5,$y-15,$label,9,true);$x+=$w;}$y-=24;$x=42;foreach($ll as $i=>$lines){$w=$widths[$i];$c.="$x ".($y-$h)." $w $h re S\n0.286 0.192 0.255 rg\n";foreach($lines as $j=>$v)$c.=$text($x+5,$y-14-$j*14,$v,9);$x+=$w;}$y-=$h+22;
    $ensure(78);$c.="1 0.941 0.965 rg\n42 ".($y-65)." 511 65 re f\n0.663 0.114 0.341 rg\n42 ".($y-65)." 4 65 re f\n".$text(55,$y-16,'RENCANA PENGEMBALIAN',10,true).$text(55,$y-32,'Barang / ruangan wajib dikembalikan paling lambat:',10).$text(55,$y-49,$r['tanggal_rencana_kembali']??'-',12,true);$y-=85;
    if(!empty($r['keterangan'])){foreach($wrap('Keterangan: '.$r['keterangan'],85) as $v){$ensure(16);$c.="0.286 0.192 0.255 rg\n".$text(42,$y,$v);$y-=15;}}
    $ensure(245);$c.="0.286 0.192 0.255 rg\n".$text(42,$y,'Peminjam bertanggung jawab menjaga dan mengembalikan inventaris',10).$text(42,$y-15,'sesuai tanggal yang ditentukan.',10);$y-=42;
    // Dua kolom tanda tangan dengan pusat tetap dan lebar teks Helvetica.
    $center=function($cx,$yy,$v,$size=10,$bold=false)use($text){
        $raw=iconv('UTF-8','Windows-1252//TRANSLIT',(string)$v);if($raw===false)$raw=(string)$v;
        $width=0;foreach(str_split($raw) as $ch){$width+=strpos(' ilI.,:;!|',$ch)!==false?278:(strpos('MWmw',$ch)!==false?833:(ctype_upper($ch)?667:556));}
        return $text(round($cx-$width*$size/2000,2),$yy,$v,$size,$bold);
    };
    $left=169;$right=426;
    $c.=$center($left,$y,'Mengetahui,').$center($left,$y-15,'Petugas SIGATRA').$center($right,$y,'Malang, '.($r['tanggal_pinjam']??'-')).$center($right,$y-15,'Peminjam');
    $names1=$wrap($r['nama_petugas_snapshot']??'-',32);$names2=$wrap($r['nama_peminjam']??'-',32);$yy=$y-90;
    foreach($names1 as $i=>$v)$c.=$center($left,$yy-13*$i,$v,10,true);
    foreach($names2 as $i=>$v)$c.=$center($right,$yy-13*$i,$v,10,true);
    $c.=$center($right,$yy-13*count($names2),$r['no_identitas']??'-',9);
    $pages[]=$c;
    $o=[1=>'<< /Type /Catalog /Pages 2 0 R >>',3=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',4=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>'];$kids=[];
    foreach($pages as $i=>$stream){$p=5+2*$i;$q=$p+1;$kids[]="$p 0 R";$stream.="0.52 0.047 0.267 rg\n".$text(42,27,'Dokumen dibuat melalui SIGATRA',8);$o[$p]="<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents $q 0 R >>";$o[$q]='<< /Length '.strlen($stream).">>\nstream\n".$stream.'endstream';}
    $o[2]='<< /Type /Pages /Kids ['.implode(' ',$kids).'] /Count '.count($pages).' >>';ksort($o);$pdf="%PDF-1.4\n";$offset=[];foreach($o as $i=>$v){$offset[$i]=strlen($pdf);$pdf.="$i 0 obj\n$v\nendobj\n";}$x=strlen($pdf);$pdf.="xref\n0 ".(count($o)+1)."\n0000000000 65535 f \n";foreach($offset as $v)$pdf.=sprintf("%010d 00000 n \n",$v);return $pdf.'trailer'."\n<< /Size ".(count($o)+1)." /Root 1 0 R >>\nstartxref\n$x\n%%EOF\n";
}

if(isset($_GET['preview_pdf'])||isset($_GET['export'])){if(!$pmExport){http_response_code(403);exit('Akses ditolak.');}$preview=isset($_GET['preview_pdf']);$mode=$_GET[$preview?'preview_pdf':'export'];if($preview&&!in_array($mode,['semua','pilihan'],true)){http_response_code(400);exit;}if($mode==='nota'){$r=null;foreach($pmAll as $v)if((int)$v['id']===(int)($_GET['id']??0))$r=$v;if(!$r||!in_array($r['status'],['Dipinjam','Dikembalikan'],true)){http_response_code(404);exit;}$out=nota($r);}elseif(in_array($mode,['semua','pilihan'],true)){$out=bPdf($mode==='semua'?$pmAll:pmFilter($pmAll,'ex_'),'Data '.$mode);}else{http_response_code(400);exit;}header('Content-Type: application/pdf');header('Content-Disposition: '.($preview?'inline':'attachment').'; filename="SIGATRA_Peminjaman_'.date('Ymd_His').'.pdf"');echo $out;exit;}

$all=pmFilter($pmAll,'');$count=count($all);$pages=max(1,(int)ceil($count/10));$page=max(1,min($pages,(int)($_GET['page']??1)));$offset=($page-1)*10;$rows=array_slice($all,$offset,10);

$cols=['id_transaksi_peminjaman'=>'ID Peminjaman','kode_barang_snapshot'=>'ID Barang','nama_barang_snapshot'=>'Nama Barang','nama_kegiatan'=>'Nama Kegiatan','nama_peminjam'=>'Nama Peminjam','jenis_kelamin'=>'Jenis Kelamin','kategori_peminjam'=>'Kategori Peminjam','no_identitas'=>'No. Identitas','kategori_identitas'=>'Kategori Identitas','email'=>'Email','no_telp'=>'No. Telepon','program_studi'=>'Program Studi','jenis_peminjam'=>'Jenis Peminjam','surat_nama'=>'Surat','tanggal_pinjam'=>'Tanggal Pinjam','tanggal_rencana_kembali'=>'Rencana Kembali','jumlah_pinjam'=>'Jumlah','jumlah_dikembalikan'=>'Dikembalikan','nama_ruangan_snapshot'=>'Ruangan','nama_pj_snapshot'=>'Penanggung Jawab','kondisi_pinjam'=>'Kondisi','status'=>'Status','keterangan'=>'Keterangan','nama_petugas_snapshot'=>'Petugas'];

?>

<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Transaksi Peminjaman | SIGATRA</title><style>

:root{--b-dark:#4C1035;--b-marun:#710D3D;--b-pink:#FC789A;--b-soft:#FFF0F3;--b-bg:#FFF8FA;--b-border:#E4A7BD;--b-shadow:0 4px 14px rgba(76,16,53,.08)}*{box-sizing:border-box}body{margin:0;font-family:Arial,Helvetica,sans-serif;background:var(--b-bg);color:var(--b-dark)}button,input,select,textarea{font-family:inherit}button{cursor:pointer}[hidden]{display:none!important}.b-main{margin-left:245px;padding:22px 25px;min-height:100vh}.b-heading{display:flex;align-items:center;justify-content:space-between;gap:15px;margin-bottom:22px}.b-heading h1{display:flex;align-items:center;gap:10px;margin:0 0 7px;color:var(--b-marun);font-size:26px}.b-heading h1 svg{width:28px;height:28px}.b-heading p{margin:0;color:#97657D;font-size:12px}.b-btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;padding:12px 17px;background:linear-gradient(120deg,#D7296C,#710D3D);border:none;border-radius:9px;color:white;font-size:12px;font-weight:bold;text-decoration:none;white-space:nowrap}.b-btn svg{width:16px;height:16px}.b-btn-light{background:white;border:1px solid var(--b-border);color:var(--b-marun)}.b-btn:hover{filter:brightness(.95)}.b-stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin-bottom:20px}.b-stat{padding:19px;background:white;border:1px solid var(--b-border);border-radius:14px;box-shadow:var(--b-shadow)}.b-stat span{display:block;font-size:12px;color:#97657D;margin-bottom:9px}.b-stat strong{font-size:28px;color:var(--b-marun)}.b-field label{display:block;margin-bottom:8px;font-size:12px;font-weight:bold;color:var(--b-marun)}.b-input{width:100%;min-height:42px;padding:10px 12px;background:white;border:1px solid var(--b-border);border-radius:8px;outline:none;color:var(--b-dark);font-size:12px}.b-input:focus{border-color:var(--b-marun)}.b-input:disabled{background:#F6EFF3;color:#97657D}textarea.b-input{resize:vertical;min-height:75px}.b-filter{display:grid;grid-template-columns:minmax(0,1.3fr) minmax(0,1fr) minmax(0,1fr) auto auto;gap:12px;align-items:end;padding:17px;margin-bottom:20px;background:var(--b-soft);border:1px solid var(--b-border);border-radius:14px}.b-table-wrap{overflow-x:auto;background:white;border:1px solid var(--b-border);border-radius:13px;box-shadow:var(--b-shadow)}.b-table{width:100%;min-width:1000px;border-collapse:collapse;font-size:12px}.b-table th,.b-table td{padding:15px 12px;border:1px solid var(--b-border);vertical-align:middle;text-align:left;line-height:1.5}.b-table th{background:#FADCE7;color:var(--b-marun);white-space:nowrap}.b-table tbody tr:nth-child(even){background:#FFF8FA}.b-table tbody tr:hover{background:#FFF0F3}.b-actions{display:flex;align-items:center;gap:6px}.b-action{display:flex;align-items:center;justify-content:center;width:34px;height:34px;padding:7px;background:#FFF0F3;border:1px solid var(--b-border);border-radius:7px;color:var(--b-marun)}.b-action svg{width:17px;height:17px}.b-action:hover{background:#FFD7E5}.b-status{display:inline-block;padding:6px 10px;margin:3px 0;border-radius:20px;font-size:10px;font-weight:bold}.b-status.yellow{background:#FFF1CD;color:#946500}.b-status.red{background:#FFE0E9;color:#A02051}.b-alert{padding:14px;margin-bottom:20px;background:#DDF5E9;border:1px solid #A6DCC0;color:#187451;border-radius:9px;font-size:13px}.b-alert.error{background:#FFE0E9;border-color:var(--b-pink);color:#A02051}.b-hint{font-size:11px;color:#97657D;line-height:1.7}.b-bottom{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:15px;margin-top:20px}.b-pages{display:flex;flex-wrap:wrap;gap:5px}.b-pages a{padding:8px 11px;background:white;border:1px solid var(--b-border);border-radius:6px;color:var(--b-marun);font-size:12px;text-decoration:none}.b-pages a.active{background:var(--b-marun);color:white}.b-export{margin-top:20px;padding:17px;background:var(--b-soft);border:1px solid var(--b-pink);border-radius:14px;box-shadow:var(--b-shadow)}.b-export h3{display:flex;align-items:center;gap:7px;margin:0 0 6px;color:var(--b-marun);font-size:15px}.b-export h3 svg{width:18px;height:18px}.b-export p{margin:0 0 14px}.b-export-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}.b-export-actions{display:flex;justify-content:flex-end;gap:10px;flex-wrap:wrap;margin-top:12px}.b-overlay{display:none;position:fixed;inset:0;z-index:5000;padding:20px;background:rgba(50,17,38,.48);backdrop-filter:blur(5px);align-items:center;justify-content:center}.b-overlay.show{display:flex}.b-modal{width:650px;max-width:100%;max-height:90vh;overflow-y:auto;padding:25px;background:white;border:1px solid var(--b-border);border-radius:17px;box-shadow:0 12px 35px rgba(76,16,53,.2)}.b-modal-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:22px}.b-modal-head h2{margin:0;color:var(--b-marun);font-size:20px}.b-close{border:none;background:transparent;color:var(--b-marun);font-size:26px}.b-form,.b-detail{display:grid;grid-template-columns:1fr 1fr;gap:18px}.b-full{grid-column:1/-1}.b-form-actions{display:flex;justify-content:flex-end;gap:10px;margin-top:10px}.b-confirm{width:430px;text-align:center;background:#FFF5F8;padding:30px}.b-confirm-icon{width:80px;height:80px;display:flex;align-items:center;justify-content:center;margin:0 auto 20px;border-radius:22px;background:#FFD7E5;color:var(--b-marun)}.b-confirm-icon svg{width:40px;height:40px}.b-confirm h2{color:var(--b-marun);font-size:20px}.b-confirm p{font-size:14px;line-height:1.7}.b-confirm-buttons{display:flex;justify-content:center;gap:10px;margin-top:25px}.b-confirm-buttons .b-btn{min-width:120px;border-radius:25px}.b-detail-item{padding:15px;border:1px solid var(--b-border);border-radius:9px;background:#FFF8FA}.b-detail-item span{display:block;color:#97657D;font-size:11px;margin-bottom:8px}.b-detail-item strong{display:block;color:var(--b-marun);font-size:13px;overflow-wrap:anywhere}@media(max-width:1150px){.b-filter,.b-export-grid{grid-template-columns:1fr 1fr}.b-search-field{grid-column:1/-1}}@media(max-width:800px){.b-main{margin-left:0;padding:20px}.b-heading{flex-wrap:wrap}}@media(max-width:480px){.b-stats,.b-filter,.b-form,.b-detail,.b-export-grid{grid-template-columns:1fr}}

 .b-filter,.b-export-grid{grid-template-columns:repeat(3,minmax(0,1fr))}.b-table{min-width:1600px}.b-filter-buttons{display:flex;gap:8px}@media(max-width:800px){.b-filter,.b-export-grid,.b-stats{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:480px){.b-filter,.b-export-grid,.b-stats{grid-template-columns:1fr}}

.pm-status{padding:6px 10px;border-radius:20px;background:#FFF1CD;color:#946500;white-space:nowrap}.pm-status.Selesai{background:#DDF5E9;color:#187451}.pm-status.Diproses{background:#DFEAFE;color:#24538A}.pm-status.Disetujui{background:#DFEAFE;color:#24538A}.pm-status.Ditolak{background:#FCE2E5;color:#B42338}

:root{--b-dark:#4C1035;--b-marun:#710D3D;--b-pink:#FC789A;--b-soft:#FFF0F3;--b-bg:#ffffff;--b-border:#e8c7d5;--b-shadow:0 6px 20px -10px rgba(113,13,61,.16);--b-ease:cubic-bezier(.22,1,.36,1)}*{box-sizing:border-box}body{margin:0;font-family:Arial,Helvetica,sans-serif;background:#ffffff;color:var(--b-dark)}button,input,select,textarea{font-family:inherit}button{cursor:pointer}[hidden]{display:none!important}.b-main{margin-left:245px;padding:22px 25px;min-height:100vh;background:#ffffff}.b-heading{display:flex;align-items:center;justify-content:space-between;gap:15px;margin-bottom:22px}.b-heading h1{display:flex;align-items:center;gap:10px;margin:0 0 7px;color:var(--b-marun);font-size:26px}.b-heading h1 svg{width:28px;height:28px}.b-heading p{margin:0;color:#8b5d74;font-size:12px}.b-btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;padding:12px 17px;background:linear-gradient(120deg,#D7296C,#710D3D);border:none;border-radius:10px;color:white;font-size:12px;font-weight:bold;text-decoration:none;white-space:nowrap;box-shadow:0 6px 14px -6px rgba(113,13,61,.45);transition:transform .2s var(--b-ease),filter .18s ease,box-shadow .22s var(--b-ease)}.b-btn svg{width:16px;height:16px}.b-btn-light{background:#ffffff;border:1px solid var(--b-border);color:var(--b-marun);box-shadow:0 4px 12px -8px rgba(113,13,61,.25)}.b-btn:hover:not(:disabled){filter:brightness(.97);transform:translateY(-1px)}.b-btn:active:not(:disabled){transform:scale(.97)}.b-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin-bottom:20px}.b-stat{padding:19px;background:#ffffff;border:1px solid #f0dbe4;border-left:5px solid #f48fb1;border-radius:16px;box-shadow:0 6px 18px -8px rgba(113,13,61,.14);opacity:0;transform:translateY(10px);transition:opacity .55s var(--b-ease),transform .55s var(--b-ease),box-shadow .22s ease}.b-stat span{display:block;font-size:12px;color:#6e4f60;margin-bottom:9px}.b-stat strong{display:block;font-size:28px;color:#9d174d;opacity:0;transform:translateY(5px);transition:opacity .5s var(--b-ease),transform .5s var(--b-ease)}.b-stats.is-visible .b-stat{opacity:1;transform:translateY(0)}.b-stats.is-visible .b-stat:nth-child(1){transition-delay:.05s;border-left-color:#f48fb1}.b-stats.is-visible .b-stat:nth-child(2){transition-delay:.12s;border-left-color:#ec407a}.b-stats.is-visible .b-stat:nth-child(3){transition-delay:.19s;border-left-color:#c2185b}.b-stats.is-visible .b-stat:nth-child(4){transition-delay:.26s;border-left-color:#710d3d}.b-stats.is-visible .b-stat:hover{transform:translateY(-3px);box-shadow:0 12px 24px -10px rgba(113,13,61,.22)}.b-stats.is-visible .b-stat strong{opacity:1;transform:translateY(0)}.b-stats.is-visible .b-stat:nth-child(1) strong{transition-delay:.12s;color:#9d174d}.b-stats.is-visible .b-stat:nth-child(2) strong{transition-delay:.19s;color:#be185d}.b-stats.is-visible .b-stat:nth-child(3) strong{transition-delay:.26s;color:#9d174d}.b-stats.is-visible .b-stat:nth-child(4) strong{transition-delay:.33s;color:#710d3d}@media(prefers-reduced-motion:reduce){.b-stat,.b-stat strong,.b-overlay,.b-modal,.b-btn{opacity:1!important;transform:none!important;transition:none!important}}.b-field label{display:block;margin-bottom:8px;font-size:12px;font-weight:bold;color:var(--b-marun)}.b-input{width:100%;min-height:42px;padding:10px 12px;background:#ffffff;border:1px solid var(--b-border);border-radius:9px;outline:none;color:var(--b-dark);font-size:12px;transition:border-color .15s ease,box-shadow .15s ease}.b-input:focus{border-color:var(--b-marun);box-shadow:0 0 0 3px rgba(215,41,108,.12)}.b-input:disabled{background:#F6EFF3;color:#97657D}textarea.b-input{resize:vertical;min-height:75px}.b-filter{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;align-items:end;padding:17px;margin-bottom:20px;background:#ffffff;border:1px solid var(--b-border);border-radius:16px;box-shadow:var(--b-shadow)}.b-table-wrap{overflow-x:auto;background:#ffffff;border:1px solid var(--b-border);border-radius:16px;box-shadow:var(--b-shadow)}.b-table{width:100%;min-width:1650px;border-collapse:collapse;font-size:12px}.b-table th,.b-table td{padding:15px 12px;border:1px solid var(--b-border);vertical-align:middle;text-align:left;line-height:1.5}.b-table th{background:#FADCE7;color:var(--b-marun);white-space:nowrap}.b-table tbody tr:nth-child(even){background:#FFF8FA}.b-table tbody tr{transition:background-color .15s ease}.b-table tbody tr:hover{background:#fdebf2}.b-actions{display:flex;align-items:center;gap:6px}.b-action{display:flex;align-items:center;justify-content:center;width:34px;height:34px;padding:7px;background:#FFF0F3;border:1px solid var(--b-border);border-radius:8px;color:var(--b-marun);transition:background-color .15s ease,transform .15s ease}.b-action svg{width:17px;height:17px}.b-action:hover{background:#FFD7E5;transform:translateY(-1px)}.b-status{display:inline-block;padding:6px 10px;margin:3px 0;border-radius:20px;font-size:10px;font-weight:bold;background:#E6F7EE;color:#187451}.b-status.yellow{background:#FFF1CD;color:#946500}.b-status.red{background:#FFE0E9;color:#A02051}.b-alert{padding:14px;margin-bottom:20px;background:#DDF5E9;border:1px solid #A6DCC0;color:#187451;border-radius:12px;font-size:13px;box-shadow:var(--b-shadow)}.b-alert.error{background:#FFE0E9;border-color:var(--b-pink);color:#A02051}.b-hint{font-size:11px;color:#8b5d74;line-height:1.7}.b-bottom{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:15px;margin-top:20px;font-size:12px;color:#8b5d74}.b-pages{display:flex;flex-wrap:wrap;gap:5px}.b-pages a{padding:8px 11px;background:#ffffff;border:1px solid var(--b-border);border-radius:8px;color:var(--b-marun);font-size:12px;text-decoration:none;transition:background-color .15s ease}.b-pages a:hover{background:#fadce7}.b-pages a.active{background:var(--b-marun);color:white;border-color:var(--b-marun)}.b-export{margin-top:22px;padding:17px;background:#ffffff;border:1px solid var(--b-border);border-radius:16px;box-shadow:var(--b-shadow)}.b-export h3{display:flex;align-items:center;gap:7px;margin:0 0 6px;color:var(--b-marun);font-size:15px}.b-export h3 svg{width:18px;height:18px;vertical-align:middle}.b-export p{margin:0 0 14px}.b-export-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}.b-export-actions{display:flex;justify-content:flex-end;gap:10px;flex-wrap:wrap;margin-top:12px}.b-overlay{display:none;position:fixed;inset:0;z-index:5000;padding:20px;background:rgba(50,17,38,.48);backdrop-filter:blur(5px);align-items:center;justify-content:center;opacity:0;transition:opacity .28s var(--b-ease)}.b-overlay.open{display:flex}.b-overlay.show{opacity:1}.b-modal{width:750px;max-width:100%;max-height:90vh;overflow-y:auto;padding:25px;background:#ffffff;border:1px solid var(--b-border);border-radius:17px;box-shadow:0 18px 42px rgba(76,16,53,.24);opacity:0;transform:translateY(14px) scale(.975);transition:opacity .32s var(--b-ease),transform .34s var(--b-ease);will-change:transform,opacity}.b-overlay.show .b-modal{opacity:1;transform:translateY(0) scale(1)}.b-modal-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:22px}.b-modal-head h2{margin:0;color:var(--b-marun);font-size:20px}.b-close{border:none;background:transparent;color:var(--b-marun);font-size:26px;line-height:1;border-radius:8px;padding:2px 8px;transition:background-color .18s ease,transform .18s var(--b-ease)}.b-close:hover{background:#FFF0F3;transform:rotate(90deg)}.b-form,.b-detail{display:grid;grid-template-columns:1fr 1fr;gap:18px}.b-full{grid-column:1/-1}.b-form input[type=file]{height:auto}.b-form-actions{display:flex;justify-content:flex-end;gap:10px;margin-top:10px}.b-confirm{width:430px;text-align:center;background:#FFF5F8;padding:30px}.b-confirm-icon{width:80px;height:80px;display:flex;align-items:center;justify-content:center;margin:0 auto 20px;border-radius:22px;background:#FFD7E5;color:var(--b-marun)}.b-confirm-icon svg{width:40px;height:40px}.b-confirm h2{color:var(--b-marun);font-size:20px}.b-confirm p{font-size:14px;line-height:1.7}.b-confirm-buttons{display:flex;justify-content:center;gap:10px;margin-top:25px}.b-confirm-buttons .b-btn{min-width:120px;border-radius:25px}.b-detail-item{padding:15px;border:1px solid var(--b-border);border-radius:12px;background:#FFF8FA}.b-detail-item span{display:block;color:#8b5d74;font-size:11px;margin-bottom:8px}.b-detail-item strong{display:block;color:var(--b-marun);font-size:13px;overflow-wrap:anywhere;white-space:pre-wrap}.b-thumb{width:54px;height:54px;object-fit:cover;border-radius:9px;border:1px solid #e4a7bd}.b-filter-buttons{display:flex;gap:8px;align-items:end}.b-btn:disabled{opacity:.5;cursor:not-allowed;transform:none}.b-export-actions [hidden]{display:none!important}@media(max-width:1150px){.b-filter,.b-export-grid{grid-template-columns:1fr 1fr}}@media(max-width:800px){.b-main{margin-left:0;padding:20px}.b-heading{flex-wrap:wrap}.b-stats,.b-filter,.b-export-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:480px){.b-stats,.b-filter,.b-form,.b-detail,.b-export-grid{grid-template-columns:1fr}}


.b-stats{grid-template-columns:repeat(3,minmax(0,1fr))}@media(max-width:800px){.b-stats{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:480px){.b-stats{grid-template-columns:1fr}}

/* SIGATRA: kartu statistik putih, animasi mandiri */
.b-stats .b-stat{background:#fff!important;opacity:1;transform:none;border:1px solid #f0dbe4;border-left:5px solid #f48fb1;border-radius:16px;animation:sigStatEnter .55s ease backwards;transition:transform .22s ease,box-shadow .22s ease!important}
.b-stats .b-stat strong{opacity:1;transform:none;color:#9d174d;animation:sigStatEnter .55s ease backwards}
.b-stats .b-stat:nth-child(2){border-left-color:#ec407a;animation-delay:.07s}
.b-stats .b-stat:nth-child(3){border-left-color:#c2185b;animation-delay:.14s}
.b-stats .b-stat:nth-child(4){border-left-color:#710d3d;animation-delay:.21s}
.b-stats .b-stat:hover{transform:translateY(-3px)!important;box-shadow:0 12px 24px -10px rgba(113,13,61,.22)}
@keyframes sigStatEnter{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:translateY(0)}}
@media(prefers-reduced-motion:reduce){.b-stats .b-stat,.b-stats .b-stat strong{animation:none!important;transition:none!important}}
</style></head><body>

<?php require_once __DIR__.'/sidebar.php';?><main class="b-main"><?php require_once __DIR__.'/topbar.php';?>

<div class="b-heading"><div><h1>Transaksi Peminjaman</h1><p>Kelola transaksi peminjaman inventaris.</p></div><?php if($pmAdd):?><button class="b-btn" onclick="pmOpen('pmForm')">+ Tambah Data Peminjaman</button><?php endif;?></div>

<?php if($pmErr):?><div class="b-alert error"><?=bE($pmErr)?></div><?php endif;?><?php if($pmMsg):?><div class="b-alert"><?=bE($pmMsg)?></div><?php endif;?>

<section class="b-stats"><?php foreach(['Total Transaksi'=>count($pmAll),'Menunggu'=>count(array_filter($pmAll,fn($r)=>$r['status']==='Menunggu')),'Dipinjam'=>count(array_filter($pmAll,fn($r)=>$r['status']==='Dipinjam'))] as $k=>$v):?><div class="b-stat"><span><?=bE($k)?></span><strong><?=$v?></strong></div><?php endforeach;?></section>

<?php $pmWaitingCount=count(array_filter($pmAll,fn($r)=>$r['status']==='Menunggu')); if($pmWaitingCount):?><div class="b-alert" style="background:#FFF0F3;border-color:#E4A7BD;color:#710D3D">Ada <?=$pmWaitingCount?> pengajuan peminjaman menunggu persetujuan. <a href="#persetujuan-peminjaman" style="color:inherit;font-weight:bold">Lihat pengajuan</a></div><?php endif;?>
<form class="b-filter" method="get"><?php pmFields('');?><div class="b-filter-buttons"><button class="b-btn">Filter</button><a class="b-btn b-btn-light" href="transaksi_peminjaman.php">Reset</a></div></form>

<div class="b-table-wrap"><table class="b-table"><thead><tr><th>No.</th><?php foreach($cols as $label):?><th><?=bE($label)?></th><?php endforeach;?><th>Aksi</th></tr></thead><tbody><?php if(!$rows):?><tr><td colspan="<?=count($cols)+2?>" style="text-align:center;padding:35px">Belum ada data peminjaman.</td></tr><?php endif;?><?php foreach($rows as $i=>$r):?><tr><td><?=$offset+$i+1?></td><?php foreach($cols as $k=>$label):?><td><?php if($k==='status'):?><span class="pm-status <?=bE($r[$k])?>"><?=bE($r[$k])?></span><?php else:?><?=bE($r[$k]??'-')?><?php endif;?></td><?php endforeach;?><td><div class="b-actions"><button type="button" class="b-btn b-btn-light" data-row="<?=bE(json_encode($r,JSON_INVALID_UTF8_SUBSTITUTE))?>" onclick="pmDetail(this)">Lihat</button><?php if($pmExport&&in_array($r['status'],['Dipinjam','Dikembalikan'],true)):?><a class="b-btn" href="?export=nota&amp;id=<?=(int)$r['id']?>">Nota PDF</a><?php endif;?><?php if($r['surat_nama']):?><a class="b-btn b-btn-light" href="?surat=<?=(int)$r['id']?>">Surat</a><?php endif;?></div></td></tr><?php endforeach;?></tbody></table></div>

<div class="b-bottom"><span class="b-hint">Menampilkan <?=count($rows)?> dari <?=$count?> transaksi</span><div class="b-pages"><?php for($i=1;$i<=$pages;$i++):?><a class="<?=$i===$page?'active':''?>" href="?<?=bE(http_build_query(array_merge($_GET,['page'=>$i])))?>"><?=$i?></a><?php endfor;?></div></div>

<?php $pmPending=array_values(array_filter($pmAll,fn($r)=>$r['status']==='Menunggu')); ?>
<section class="b-export" id="persetujuan-peminjaman" style="margin-bottom:20px">
<h3>Persetujuan Peminjaman (<?=count($pmPending)?> Menunggu)</h3>
<p class="b-hint"><?= $pmApprove?'Periksa pengajuan, kemudian pilih ACC atau Tolak. Stok berkurang hanya setelah ACC berhasil.':'Pengajuan menunggu keputusan pengguna yang memiliki izin ACC.' ?></p>
<?php if(!$pmPending):?><p class="b-hint">Tidak ada pengajuan yang menunggu persetujuan.</p><?php else:?>
<div class="b-table-wrap"><table class="b-table" style="min-width:790px"><thead><tr><th>ID</th><th>Peminjam</th><th>Barang</th><th>Jumlah</th><th>Tanggal Pinjam</th><th>Rencana Kembali</th><th>Aksi</th></tr></thead><tbody>
<?php foreach($pmPending as $r):?><tr><td><?=bE($r['id_transaksi_peminjaman'])?></td><td><?=bE($r['nama_peminjam'])?></td><td><?=bE($r['nama_barang_snapshot'])?></td><td><?=bE($r['jumlah_pinjam'])?></td><td><?=bE($r['tanggal_pinjam'])?></td><td><?=bE($r['tanggal_rencana_kembali'])?></td><td><div class="b-actions"><button type="button" class="b-btn b-btn-light" data-row="<?=bE(json_encode($r,JSON_INVALID_UTF8_SUBSTITUTE))?>" onclick="pmDetail(this)">Lihat</button><?php if($r['surat_nama']):?><a class="b-btn b-btn-light" href="?surat=<?=(int)$r['id']?>">Surat</a><?php endif;?><?php if($pmApprove):?><button type="button" class="b-btn" style="background:#187451" onclick="pmDecision(<?=(int)$r['id']?>,'Dipinjam')">ACC</button><button type="button" class="b-btn" style="background:#A02051" onclick="pmDecision(<?=(int)$r['id']?>,'Ditolak')">Tolak</button><?php endif;?></div></td></tr><?php endforeach;?>
</tbody></table></div><?php endif;?></section>
<?php
$pmToday = new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta'));
$pmLate = [];
foreach ($pmAll as $pmLoan) {
    $pmRemaining = (int)$pmLoan['jumlah_pinjam'] - (int)$pmLoan['jumlah_dikembalikan'];
    if ($pmLoan['status'] !== 'Dipinjam' || $pmRemaining <= 0) continue;
    $pmDue = DateTimeImmutable::createFromFormat('!Y-m-d', substr((string)$pmLoan['tanggal_rencana_kembali'],0,10), $pmToday->getTimezone());
    if (!$pmDue || $pmDue->format('Y-m-d') !== substr((string)$pmLoan['tanggal_rencana_kembali'],0,10) || $pmDue >= $pmToday) continue;
    $pmLoan['warning_days'] = (int)$pmDue->diff($pmToday)->days;
    $pmLoan['warning_remaining'] = $pmRemaining;
    $pmLate[] = $pmLoan;
}
usort($pmLate, static fn($a,$b) => $b['warning_days'] <=> $a['warning_days']);
?>
<style>
.pm-warning{margin:20px 0;padding:20px;background:#fff;border:1px solid #E4A7BD;border-left:5px solid #C2185B;border-radius:14px;box-shadow:0 4px 14px rgba(76,16,53,.08);animation:pmWarningIn .45s ease-out}
.pm-warning-head{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}.pm-warning-head h3{margin:0;color:#A02051;font-size:16px}.pm-warning-count,.pm-warning-status{display:inline-block;background:#FFE0E9;color:#A02051;padding:6px 11px;border-radius:20px;font-size:11px;font-weight:bold}.pm-warning .b-hint{margin:8px 0 15px}.pm-warning .b-table{min-width:850px}.pm-warning .b-table th{background:#FADCE7}.pm-warning-days{color:#A02051;font-weight:bold}.pm-warning-empty{padding:14px;border-radius:9px;background:#E8F6EF;color:#187451;font-size:13px}.pm-warning .b-table td:nth-child(5),.pm-warning .b-table td:nth-child(7){text-align:center}@keyframes pmWarningIn{from{transform:translateY(8px)}to{transform:translateY(0)}}@media(prefers-reduced-motion:reduce){.pm-warning{animation:none}}
</style>
<section class="pm-warning" aria-labelledby="pmWarningTitle">
<div class="pm-warning-head"><h3 id="pmWarningTitle">Warning Keterlambatan Peminjaman</h3><span class="pm-warning-count"><?=count($pmLate)?> transaksi terlambat</span></div>
<p class="b-hint">Daftar peminjaman yang melewati batas pengembalian dan masih memiliki sisa barang. Diurutkan dari keterlambatan terlama.</p>
<?php if (!$pmLate): ?>
<div class="pm-warning-empty">Tidak ada peminjaman yang terlambat.</div>
<?php else: ?>
<div class="b-table-wrap"><table class="b-table"><thead><tr><th>No.</th><th>ID Peminjaman</th><th>Nama Peminjam</th><th>Nama Barang</th><th>Sisa Barang</th><th>Batas Pengembalian</th><th>Keterlambatan</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
<?php foreach ($pmLate as $pmIndex => $pmLoan): ?>
<tr><td><?=$pmIndex+1?></td><td><?=bE($pmLoan['id_transaksi_peminjaman'])?></td><td><?=bE($pmLoan['nama_peminjam'])?></td><td><?=bE($pmLoan['nama_barang_snapshot'])?></td><td><?=$pmLoan['warning_remaining']?></td><td><?=bE($pmLoan['tanggal_rencana_kembali'])?></td><td class="pm-warning-days"><?=$pmLoan['warning_days']?> hari</td><td><span class="pm-warning-status">Terlambat</span></td><td><button type="button" class="b-btn b-btn-light" data-row="<?=bE(json_encode($pmLoan,JSON_INVALID_UTF8_SUBSTITUTE))?>" onclick="pmDetail(this)">Lihat</button></td></tr>
<?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
</section>

<?php if($pmExport):?><section class="b-export"><h3>Export Seluruh Data Transaksi Peminjaman</h3><p class="b-hint">Export seluruh riwayat atau berdasarkan filter pilihan. Periksa preview sebelum mengunduh PDF.</p><form method="get" id="bExportForm"><div class="b-export-grid"><?php pmFields('ex_');?></div><div class="b-export-actions"><button class="b-btn" type="submit" name="preview_pdf" value="pilihan"> Preview Data Pilihan</button><button class="b-btn b-btn-light" type="submit" name="preview_pdf" value="semua"> Preview Semua Data</button></div></form><div id="bExportPreview" hidden style="margin-top:20px;border-top:1px solid var(--b-border);padding-top:17px"><h3> Preview PDF Transaksi</h3><p class="b-hint" id="bExportInfo" role="status">Periksa seluruh halaman sebelum mengunduh.</p><iframe id="bPdfFrame" title="Pratinjau PDF Transaksi" style="width:100%;height:65vh;min-height:300px;border:1px solid var(--b-border);border-radius:10px;background:white"></iframe><div class="b-export-actions"><button type="button" class="b-btn b-btn-light" id="bCancelPreview">Tutup Preview</button><a id="bOpenPdf" class="b-btn b-btn-light" target="_blank" rel="noopener" hidden>Buka PDF di Tab Baru</a><button type="button" class="b-btn" id="bDownloadPdf" disabled> Export PDF</button></div></div></section><?php endif;?></main>

<?php if($pmAdd):?><div class="b-overlay" id="pmForm"><div class="b-modal" role="dialog" aria-modal="true"><div class="b-modal-head"><h2>Tambah Data Peminjaman</h2><button type="button" class="b-close" onclick="pmClose('pmForm')">&times;</button></div><form method="post" enctype="multipart/form-data" class="b-form"><input type="hidden" name="csrf" value="<?=bE($_SESSION['csrf_tp'])?>"><input type="hidden" name="aksi" value="tambah"><div class="b-field"><label>ID Peminjaman</label><input class="b-input" value="Dibuat otomatis" disabled></div><div class="b-field"><label>ID Barang</label><select class="b-input" name="id_barang" id="pmBarang" required><option value="">Pilih Barang</option><?php foreach($pmChoices as $r):?><option value="<?=(int)$r['id']?>" data-qty="<?=(int)$r['jumlah']?>" data-name="<?=bE($r['nama_barang'])?>" data-location="<?=bE($r['nama_ruangan'])?>" data-condition="<?=bE($r['kondisi_barang'])?>" data-pj="<?=bE($r['pj'])?>"><?=bE($r['id_barang'].' - '.$r['nama_barang'])?></option><?php endforeach;?></select></div><?php foreach(['Name'=>'Nama Barang','Stock'=>'Stok Tersedia','Origin'=>'Ruangan','Condition'=>'Kondisi','PJA'=>'Penanggung Jawab'] as $k=>$label):?><div class="b-field"><label><?=$label?></label><input class="b-input" id="pm<?=$k?>" disabled></div><?php endforeach;?>

<?php foreach(['nama_kegiatan'=>'Nama Kegiatan','nama_peminjam'=>'Nama Peminjam','no_identitas'=>'No. Identitas','email'=>'Email','no_telp'=>'No. Telepon'] as $k=>$label):?><div class="b-field"><label><?=$label?></label><input class="b-input" name="<?=$k?>" type="<?=$k==='email'?'email':($k==='no_telp'?'tel':'text')?>" maxlength="<?=$k==='nama_kegiatan'?255:($k==='no_identitas'?100:($k==='no_telp'?30:150))?>" required></div><?php endforeach;?>

<?php foreach(['jenis_kelamin'=>['Jenis Kelamin','Laki-laki','Perempuan'],'kategori_peminjam'=>['Kategori Peminjam','Mahasiswa','Dosen','Tenaga Kependidikan','Lainnya'],'kategori_identitas'=>['Kategori Identitas','NIM','NIP','NIK','Lainnya'],'jenis_peminjam'=>['Jenis Peminjam','Internal','Eksternal']] as $k=>$opts):?><div class="b-field"><label><?=array_shift($opts)?></label><select class="b-input" name="<?=$k?>" id="<?=$k?>" required><option value="">Pilih</option><?php foreach($opts as $v):?><option><?=bE($v)?></option><?php endforeach;?></select></div><?php endforeach;?>

<div class="b-field"><label>Program Studi</label><select class="b-input" name="program_studi" id="prodi" required><option value="">Pilih Program Studi</option><?php foreach($pmProdi as $p):?><option><?=bE($p)?></option><?php endforeach;?></select></div><div class="b-field"><label>Surat Peminjaman (wajib eksternal, maks. 5 MB)</label><input class="b-input" type="file" id="surat" name="surat" accept="application/pdf,image/jpeg,image/png"></div>

<div class="b-field"><label>Tanggal Pinjam</label><input class="b-input" type="date" name="tanggal_pinjam" id="tglPinjam" value="<?=date('Y-m-d')?>" required></div><div class="b-field"><label>Rencana Kembali</label><input class="b-input" type="date" name="tanggal_rencana_kembali" id="tglKembali" required></div><div class="b-field"><label>Jumlah Pinjam</label><input class="b-input" type="number" name="jumlah_pinjam" id="pmQty" min="1" required></div><div class="b-field"><label>Status</label><input class="b-input" value="Menunggu" disabled></div><div class="b-field"><label>Petugas</label><input class="b-input" value="<?=bE($pmA['nama_lengkap'])?>" disabled></div><div class="b-field b-full"><label>Keterangan</label><textarea class="b-input" name="keterangan" maxlength="2000"></textarea></div><div class="b-full b-form-actions"><button type="button" class="b-btn b-btn-light" onclick="pmClose('pmForm')">Batal</button><button class="b-btn">Simpan</button></div></form></div></div><?php endif;?>

<?php if($pmApprove):?><div class="b-overlay" id="process"><div class="b-modal"><div class="b-modal-head"><h2>Proses Peminjaman</h2><button class="b-close" onclick="pmClose('process')">&times;</button></div><form method="post" class="b-form"><input type="hidden" name="csrf" value="<?=bE($_SESSION['csrf_tp'])?>"><input type="hidden" name="aksi" value="proses"><input type="hidden" name="id" id="processId"><div class="b-field b-full"><label>Keputusan</label><input type="hidden" name="status" id="processStatus"><p id="processPrompt" class="b-hint"></p></div><div class="b-field b-full" id="processReason" hidden><label>Alasan Penolakan (wajib)</label><textarea class="b-input" id="processNote" name="alasan_penolakan" maxlength="2000"></textarea></div><div class="b-full b-form-actions"><button type="button" class="b-btn b-btn-light" onclick="pmClose('process')">Batal</button><button class="b-btn" id="processSubmit">Simpan Keputusan</button></div></form></div></div><?php endif;?>

<div class="b-overlay" id="pmDetail"><div class="b-modal"><div class="b-modal-head"><h2>Detail Peminjaman</h2><button class="b-close" onclick="pmClose('pmDetail')">&times;</button></div><div class="b-detail" id="pmDetailContent"></div></div></div>

<script>
document.querySelectorAll(".b-stats").forEach(el=>{requestAnimationFrame(()=>requestAnimationFrame(()=>el.classList.add("is-visible")));});
</script><script>const pmEl=id=>document.getElementById(id);function pmOpen(id){const m=pmEl(id);clearTimeout(m.closeTimer);m.classList.add('open');requestAnimationFrame(()=>requestAnimationFrame(()=>{if(m.classList.contains('open')&&!m.closing)m.classList.add('show')}));m.closing=false;}function pmClose(id){const m=pmEl(id);m.closing=true;m.classList.remove('show');clearTimeout(m.closeTimer);m.closeTimer=setTimeout(()=>m.classList.remove('open'),350);}function pmDecision(id,status){const reject=status==='Ditolak';pmEl('processId').value=id;pmEl('processStatus').value=status;pmEl('processPrompt').textContent=reject?'Tolak pengajuan peminjaman ini?':'Setujui peminjaman ini? Stok barang akan dikurangi.';pmEl('processReason').hidden=!reject;pmEl('processNote').required=reject;pmEl('processNote').value='';pmEl('processSubmit').textContent=reject?'Tolak':'ACC';pmOpen('process')}function pmDetail(btn){const r=JSON.parse(btn.dataset.row),cols=<?=json_encode($cols+['stok_sebelum'=>'Stok Sebelum','stok_sesudah'=>'Stok Sesudah','alasan_penolakan'=>'Alasan Penolakan'])?>,box=pmEl('pmDetailContent');box.textContent='';for(const k in cols){const d=document.createElement('div'),l=document.createElement('span'),v=document.createElement('strong');d.className='b-detail-item';l.textContent=cols[k];v.textContent=r[k]??'-';d.append(l,v);box.append(d)}pmOpen('pmDetail')}if(pmEl('pmBarang')){pmEl('pmBarang').addEventListener('change',()=>{const d=pmEl('pmBarang').selectedOptions[0].dataset;for(const [k,v] of Object.entries({Name:'name',Stock:'qty',Origin:'location',Condition:'condition',PJA:'pj'}))pmEl('pm'+k).value=d[v]||'';pmEl('pmQty').max=d.qty||2147483647});pmEl('jenis_peminjam').addEventListener('change',()=>pmEl('surat').required=pmEl('jenis_peminjam').value==='Eksternal');const dates=()=>pmEl('tglKembali').min=pmEl('tglPinjam').value;pmEl('tglPinjam').addEventListener('change',dates);dates()}document.querySelectorAll('.b-overlay').forEach(m=>m.addEventListener('click',e=>{if(e.target===m)pmClose(m.id)}));document.addEventListener('keydown',e=>{if(e.key==='Escape')document.querySelectorAll('.b-overlay.show').forEach(m=>pmClose(m.id))});
requestAnimationFrame(()=>requestAnimationFrame(()=>document.querySelectorAll('.b-stats').forEach(e=>e.classList.add('is-visible'))));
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
   const res=await fetch('transaksi_peminjaman.php?'+params.toString(),{signal:request.signal,credentials:'same-origin',cache:'no-store'});
   if(!res.ok||!(res.headers.get('Content-Type')||'').includes('application/pdf'))throw new Error('Preview gagal. Periksa sesi login atau hak akses.');
   const blob=await res.blob();if(current!==version)return;
   url=URL.createObjectURL(blob);frame.src=url;frame.hidden=false;open.href=url;open.hidden=false;download.disabled=false;
   info.textContent=(mode==='semua'?'Seluruh data sesuai hak akses. ':'Data sesuai filter pilihan. ')+'Periksa seluruh halaman. File yang diunduh sama dengan preview ini.';
  }catch(err){if(current!==version||err.name==='AbortError')return;info.textContent=err.message||'Preview gagal dimuat.';}
 });
 download.addEventListener('click',function(){if(!url)return;const a=document.createElement('a');a.href=url;a.download='SIGATRA_Peminjaman_'+new Date().toISOString().replace(/[:.]/g,'-')+'.pdf';document.body.appendChild(a);a.click();a.remove();});
 window.addEventListener('pagehide',clearPreview);
})();


</script></body></html>
