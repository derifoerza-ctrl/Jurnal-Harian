<?php
ini_set('display_errors','0'); ini_set('log_errors','1'); error_reporting(E_ALL);
ini_set('session.use_strict_mode','1');
$https=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')||(($_SERVER['HTTP_X_FORWARDED_PROTO']??'')==='https');
session_name('JURNALGTK');
session_set_cookie_params(['lifetime'=>0,'path'=>'/','httponly'=>true,'samesite'=>'Lax','secure'=>$https]);
session_start();
date_default_timezone_set('Asia/Jakarta');
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
if($https) header('Strict-Transport-Security: max-age=2592000');

const IDLE=7200; // detik tanpa aktivitas sebelum sesi berakhir (2 jam)
const KATEGORI=['Mengajar','Perencanaan & Administrasi','Penilaian & Evaluasi','Pembimbingan','Rapat & Koordinasi','Pengembangan Diri','Tugas Tambahan','Lainnya'];
const LEMAH=['admin123','123456','12345678','password','11111111','qwerty123','abcd1234'];

// ---- Koneksi database (bisa diganti lewat config.local.php agar tidak tertimpa saat upgrade) ----
$cfgdb=['host'=>'localhost','user'=>'root','pass'=>'','name'=>'jurnal_gtk'];
if(is_file(__DIR__.'/config.local.php')){ $loc=include __DIR__.'/config.local.php'; if(is_array($loc)) $cfgdb=array_merge($cfgdb,$loc); }
mysqli_report(MYSQLI_REPORT_OFF);
$dberrno=0;
$db=@new mysqli($cfgdb['host'],$cfgdb['user'],$cfgdb['pass'],$cfgdb['name']);
if($db->connect_errno){ error_log('Jurnal GTK koneksi: '.$db->connect_error); die('Database belum siap. Import database.sql lewat phpMyAdmin, atau periksa config.local.php.'); }
$db->set_charset('utf8mb4');
define('SEKOLAH', set_('sekolah')!==''?set_('sekolah'):'SMKN PP Padang Mengatas');

function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

// Query berparameter. Error 1062 (data ganda) tidak menghentikan program: cek dengan dup().
function q($sql,$t='',...$p){
  global $db,$dberrno; $dberrno=0;
  $s=$db->prepare($sql);
  if(!$s){ error_log('Jurnal GTK prepare: '.$db->error); exit('Terjadi kesalahan database. Jika baru upgrade, import migrasi.sql lewat phpMyAdmin.'); }
  if($t) $s->bind_param($t,...$p);
  if(!$s->execute()){
    $dberrno=$s->errno;
    if($dberrno!=1062){ error_log('Jurnal GTK execute: '.$s->error); exit('Terjadi kesalahan database.'); }
    return $s;
  }
  $r=$s->get_result();
  return $r===false?$s:$r;
}
function dup(){ return $GLOBALS['dberrno']==1062; }

// ---- Pengaturan (dibaca sekali per permintaan; nilai bawaan bila belum ada di database) ----
function set_($k){
  static $c=null; static $d=['sekolah'=>'SMKN PP Padang Mengatas','kop1'=>'PEMERINTAH PROVINSI SUMATERA BARAT','kop2'=>'DINAS PENDIDIKAN','kota'=>'Padang Mengatas','kepsek'=>'','nip_kepsek'=>'','target_jam'=>'8','hari_kerja'=>'5','batas_mundur'=>'0','jam_mulai'=>'07:30','jam_selesai'=>'15:30'];
  if($k==='target_jam') return (string)round(jam_kerja()['jam'],1); // target = lama jam kerja yang diatur admin
  if($c===null){ $c=[]; foreach(q("SELECT k,v FROM pengaturan") as $r) $c[$r['k']]=(string)$r['v']; }
  return $c[$k]??($d[$k]??'');
}

// ---- Jam kerja (diatur admin di Pengaturan; berlaku untuk semua jurnal) ----
function jam_menit($s){ return preg_match('/^(\d{1,2}):(\d{2})/',(string)$s,$m)?((int)$m[1]*60+(int)$m[2]):0; }
function jam_kerja(){
  $re='/^([01]\d|2[0-3]):[0-5]\d$/'; $a=substr(set_('jam_mulai'),0,5); $b=substr(set_('jam_selesai'),0,5);
  if(!preg_match($re,$a)||!preg_match($re,$b)||$b<=$a){ $a='07:30'; $b='15:30'; }
  return ['mulai'=>$a,'selesai'=>$b,'jam'=>(jam_menit($b)-jam_menit($a))/60];
}

// ---- CSRF ----
function csrf(){ if(empty($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function csrf_field(){ return '<input type="hidden" name="csrf" value="'.csrf().'">'; }
function csrf_check(){
  $t=$_SESSION['csrf']??'';
  if($t===''||!hash_equals($t,(string)($_POST['csrf']??''))){
    http_response_code(419);
    exit('Sesi kedaluwarsa atau permintaan tidak valid. <a href="index.php">Kembali</a>');
  }
}

// ---- Validasi input ----
function valid_bulan($s){ return (is_string($s)&&preg_match('/^\d{4}-(0[1-9]|1[0-2])$/',$s))?$s:date('Y-m'); }
function valid_tgl($s,$def){
  if(is_string($s)&&preg_match('/^(\d{4})-(\d{2})-(\d{2})$/',$s,$m)&&checkdate((int)$m[2],(int)$m[3],(int)$m[1])) return $s;
  return $def;
}

// ---- Login & hak akses (data pengguna dibaca ulang dari DB di setiap halaman) ----
function need($admin=false){
  if(empty($_SESSION['u'])){ header('Location: index.php'); exit; }
  if(time()-(int)($_SESSION['t']??0)>IDLE){ $_SESSION=[]; session_destroy(); header('Location: index.php?exp=1'); exit; }
  $_SESSION['t']=time();
  $r=q("SELECT id,nama,nip,jabatan,kategori,username,role,must_change,aktif FROM users WHERE id=?",'i',(int)$_SESSION['u']['id'])->fetch_assoc();
  if(!$r||!(int)$r['aktif']){ $_SESSION=[]; session_destroy(); header('Location: index.php'); exit; }
  $_SESSION['u']=$r;
  if($_SERVER['REQUEST_METHOD']=='POST') csrf_check();
  if($r['must_change'] && basename($_SERVER['SCRIPT_NAME'])!='password.php'){ header('Location: password.php'); exit; }
  if($admin && $r['role']!='admin') exit('Akses ditolak');
}
function me(){ return $_SESSION['u']; }
function isAdmin(){ return me()['role']=='admin'; }
function lihatSemua(){ return in_array(me()['role'],['admin','atasan']); }
function bln($m){ return ['','Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'][(int)$m]; }
function tgl($d){ $t=strtotime($d); return date('d',$t).' '.bln(date('n',$t)).' '.date('Y',$t); }
function pct($a,$b){ return $b>0?min(100,(int)round($a*100/$b)):0; }
function f1($v){ return number_format((float)$v,1,'.',''); }
function jam_fmt($detik){ $m=(int)round($detik/60); return intdiv($m,60).' jam'.($m%60?' '.($m%60).' mnt':''); }

// ---- Hari kerja (Senin-Jumat atau Senin-Sabtu, dikurangi hari libur yang diisi admin) ----
function libur_set($dari,$sampai){ $o=[]; foreach(q("SELECT tanggal FROM libur WHERE tanggal BETWEEN ? AND ?",'ss',$dari,$sampai) as $r) $o[$r['tanggal']]=1; return $o; }
function hari_kerja($dari,$sampai){
  if($sampai<$dari) return 0;
  $maks=((int)set_('hari_kerja')==6)?6:5; $lib=libur_set($dari,$sampai); $n=0;
  $d=new DateTime($dari); $z=new DateTime($sampai);
  for(;$d<=$z;$d->modify('+1 day')){ if((int)$d->format('N')<=$maks && !isset($lib[$d->format('Y-m-d')])) $n++; }
  return $n;
}
function hari_kerja_ini($ymd){ return hari_kerja($ymd,$ymd)>0; }

// ---- Periode terkunci & hak ubah jurnal ----
function periode_kunci($tgl){
  static $c=[]; $b=substr($tgl,0,7);
  if(!isset($c[$b])) $c[$b]=(bool)q("SELECT 1 FROM periode_kunci WHERE bulan=?",'s',$b)->fetch_row();
  return $c[$b];
}
// Mengembalikan '' bila boleh, atau alasan penolakan. $row butuh: user_id, tanggal.
function boleh_ubah($row){
  if(isAdmin()) return '';
  if((int)$row['user_id']!=(int)me()['id']) return 'Bukan jurnal Anda.';
  if(me()['role']=='atasan') return 'Peran Atasan hanya dapat melihat data.';
  if(periode_kunci($row['tanggal'])) return 'Periode '.bln(substr($row['tanggal'],5,2)).' '.substr($row['tanggal'],0,4).' sudah dikunci oleh admin.';
  $b=(int)set_('batas_mundur');
  if($b>0 && $row['tanggal']<date('Y-m-d',strtotime('-'.$b.' days'))) return 'Batas perubahan jurnal mundur ('.$b.' hari) terlampaui.';
  return '';
}

// ---- Riwayat perubahan ----
function audit($aksi,$detail=''){
  $id=(int)($_SESSION['u']['id']??0); $nm=mb_substr((string)($_SESSION['u']['nama']??''),0,100);
  q("INSERT INTO audit(user_id,nama,aksi,detail) VALUES(?,?,?,?)",'isss',$id,$nm,$aksi,mb_substr((string)$detail,0,255));
}
function flash($tipe,$msg){ $_SESSION['flash']=[$tipe,$msg]; }
function flash_show(){ if(!empty($_SESSION['flash'])){ $f=$_SESSION['flash']; unset($_SESSION['flash']); echo '<div class="'.($f[0]=='ok'?'ok':'err').'">'.e($f[1]).'</div>'; } }

// ---- CSV (titik koma + BOM agar terbaca benar di Excel Indonesia; sel diamankan dari rumus) ----
function csv_safe($s){ $s=(string)$s; return preg_match('/^[=+\-@\t\r]/',$s)?"'".$s:$s; }
function csv_out($nama,$rows){
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="'.$nama.'"');
  echo "\xEF\xBB\xBF"; $f=fopen('php://output','w');
  foreach($rows as $r) fputcsv($f,array_map('csv_safe',$r),';','"','');
  fclose($f); exit;
}

// ---- Pagination ----
function pager($total,$per,$hal,$qs){
  $n=(int)max(1,ceil($total/$per)); if($n<2) return '';
  $a=function($h,$txt) use($qs){ return '<a href="?'.e(http_build_query($qs+['hal'=>$h])).'">'.$txt.'</a>'; };
  $o='<div class="pg">';
  if($hal>1) $o.=$a($hal-1,'‹ Sebelumnya');
  $s=max(1,$hal-2); $z=min($n,$hal+2);
  if($s>1){ $o.=$a(1,'1'); if($s>2) $o.='<span class="gap">…</span>'; }
  for($i=$s;$i<=$z;$i++) $o.=($i==$hal)?'<span class="on">'.$i.'</span>':$a($i,(string)$i);
  if($z<$n){ if($z<$n-1) $o.='<span class="gap">…</span>'; $o.=$a($n,(string)$n); }
  if($hal<$n) $o.=$a($hal+1,'Berikutnya ›');
  return $o.'<small>Halaman '.$hal.' dari '.$n.' · '.$total.' data</small></div>';
}

// ---- Ikon (SVG inline, tanpa internet) ----
function ic($n){
  static $p=[
   'home'=>'<path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>',
   'book'=>'<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>',
   'plus'=>'<circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/>',
   'printer'=>'<polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>',
   'chart'=>'<line x1="12" y1="20" x2="12" y2="10"/><line x1="18" y1="20" x2="18" y2="4"/><line x1="6" y1="20" x2="6" y2="16"/>',
   'users'=>'<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
   'sliders'=>'<line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/>',
   'key'=>'<path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/>',
   'logout'=>'<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
   'list'=>'<path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><rect x="8" y="2" width="8" height="4" rx="1"/><line x1="9" y1="12" x2="15" y2="12"/><line x1="9" y1="16" x2="15" y2="16"/>',
   'calendar'=>'<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
   'clock'=>'<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
   'check'=>'<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>',
   'alert'=>'<circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>',
   'xcircle'=>'<circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/>',
   'menu'=>'<line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/>',
  ];
  return '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.($p[$n]??'').'</svg>';
}
function menuItem($file,$label,$icon,$warna){
  $on=basename($_SERVER['SCRIPT_NAME'])==$file;
  return '<a href="'.$file.'" class="mi'.($on?' on':'').'"><span class="ico c-'.$warna.'">'.ic($icon).'</span>'.e($label).'</a>';
}
// Tautan CSS bernomor versi (berdasarkan waktu ubah file) agar browser selalu memakai CSS terbaru
function css(){ $f=__DIR__.'/assets/style.css'; return '<link rel="stylesheet" href="assets/style.css?v='.(is_file($f)?filemtime($f):1).'">'; }
function head($judul,$sideExtra=''){
  $u=me();
  $peran=['admin'=>'Administrator','gtk'=>'Guru / Tendik','atasan'=>'Atasan'][$u['role']]??'';
  $m=menuItem('dashboard.php','Dashboard','home','blue').menuItem('jurnal.php','Jurnal Kegiatan','book','orange');
  if($u['role']!='atasan') $m.=menuItem('form.php','Tambah Kegiatan','plus','cyan');
  $m.=menuItem('cetak.php','Cetak','printer','purple');
  if(lihatSemua()) $m.=menuItem('rekap.php','Rekap','chart','pink');
  if(isAdmin()) $m.=menuItem('users.php','Pengguna','users','indigo').menuItem('pengaturan.php','Pengaturan','sliders','yellow').menuItem('audit.php','Riwayat','clock','lime');
?>
<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=e($judul)?> - Jurnal GTK</title><link rel="icon" href="assets/logo.png"><?=css()?></head><body>
<div class="app"><aside class="side" id="side">
<div class="brand"><img src="assets/logo.png" alt="Logo"><div><b><?=e(SEKOLAH)?></b><small>Jurnal Harian GTK</small></div></div>
<nav class="menu"><?=$m?></nav>
<?=$sideExtra?>
<div class="bawah"><div class="who"><b><?=e($u['nama'])?></b><small><?=e($peran)?></small></div>
<?=menuItem('password.php','Ganti Password','key','orange')?>
<form method="post" action="logout.php"><?=csrf_field()?><button class="mi"><span class="ico c-red"><?=ic('logout')?></span>Keluar</button></form></div>
</aside>
<div class="content"><div class="topbar"><button type="button" class="burger" aria-label="Menu" onclick="document.getElementById('side').classList.toggle('open')"><?=ic('menu')?></button><b><?=e($judul)?></b></div>
<main>
<?php }
function foot(){ echo '</main></div></div></body></html>'; }
