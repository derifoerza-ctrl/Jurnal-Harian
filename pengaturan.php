<?php require 'config.php'; need(true);
$err=''; $aksi=(string)($_POST['aksi']??'');
if($_SERVER['REQUEST_METHOD']=='POST'){
  if($aksi=='umum'){
    $v=[]; foreach(['sekolah','kop1','kop2','kota','kepsek','nip_kepsek'] as $k) $v[$k]=trim((string)($_POST[$k]??''));
    $jm=substr(trim((string)($_POST['jam_mulai']??'')),0,5); $js=substr(trim((string)($_POST['jam_selesai']??'')),0,5); $hk=(string)($_POST['hari_kerja']??''); $bm=trim((string)($_POST['batas_mundur']??''));
    foreach($v as $x) if(mb_strlen($x)>150) $err='Setiap isian teks maksimal 150 karakter.';
    if(!$err&&$v['sekolah']==='') $err='Nama sekolah wajib diisi.';
    $rj='/^([01]\d|2[0-3]):[0-5]\d$/';
    if(!$err&&(!preg_match($rj,$jm)||!preg_match($rj,$js))) $err='Jam mulai dan jam selesai tidak valid.';
    if(!$err&&$js<=$jm) $err='Jam selesai harus lebih besar dari jam mulai.';
    if(!$err&&!in_array($hk,['5','6'],true)) $err='Hari kerja harus 5 atau 6.';
    if(!$err&&(!ctype_digit($bm)||(int)$bm>365)) $err='Batas perubahan mundur harus angka 0–365 (0 = tanpa batas).';
    if(!$err){
      $v['jam_mulai']=$jm; $v['jam_selesai']=$js; $v['target_jam']=(string)round((jam_menit($js)-jam_menit($jm))/60,1); $v['hari_kerja']=$hk; $v['batas_mundur']=(string)(int)$bm;
      foreach($v as $k=>$x) q("REPLACE INTO pengaturan VALUES(?,?)",'ss',$k,$x);
      $ub=q("UPDATE jurnal SET jam_mulai=?,jam_selesai=? WHERE jam_mulai<>? OR jam_selesai<>?",'ssss',$jm,$js,$jm,$js)->affected_rows; // semua jurnal mengikuti jam kerja baru
      audit('pengaturan_ubah','Pengaturan umum diperbarui; jam kerja '.$jm.'-'.$js.($ub>0?' ('.$ub.' jurnal disesuaikan)':'')); header('Location: pengaturan.php?ok=1'); exit;
    }
  } elseif($aksi=='libur_tambah'){
    $a=valid_tgl((string)($_POST['dari']??''),''); $b=valid_tgl((string)($_POST['sampai']??''),$a);
    $ket=trim((string)($_POST['ket']??'')); if($ket==='') $ket='Libur';
    if($a==='') $err='Tanggal libur tidak valid.';
    elseif($b<$a) $err='Tanggal akhir tidak boleh sebelum tanggal mulai.';
    elseif((strtotime($b)-strtotime($a))/86400>60) $err='Rentang libur maksimal 61 hari per input.';
    elseif(mb_strlen($ket)>100) $err='Keterangan maksimal 100 karakter.';
    else {
      $d=new DateTime($a); $z=new DateTime($b);
      for(;$d<=$z;$d->modify('+1 day')) q("INSERT INTO libur(tanggal,keterangan) VALUES(?,?) ON DUPLICATE KEY UPDATE keterangan=VALUES(keterangan)",'ss',$d->format('Y-m-d'),$ket);
      audit('libur_tambah',$a.($b!==$a?' s.d. '.$b:'').': '.$ket); header('Location: pengaturan.php?ok=1'); exit;
    }
  } elseif($aksi=='libur_hapus'){
    $x=valid_tgl((string)($_POST['tgl']??''),'');
    if($x!==''){ q("DELETE FROM libur WHERE tanggal=?",'s',$x); audit('libur_hapus',$x); }
    header('Location: pengaturan.php?ok=1'); exit;
  } elseif($aksi=='kunci'||$aksi=='buka'){
    $bl=(string)($_POST['bulan']??'');
    if(!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/',$bl)) $err='Bulan tidak valid.';
    else {
      if($aksi=='kunci') q("INSERT IGNORE INTO periode_kunci(bulan,oleh) VALUES(?,?)",'si',$bl,me()['id']); else q("DELETE FROM periode_kunci WHERE bulan=?",'s',$bl);
      audit($aksi=='kunci'?'periode_kunci':'periode_buka',$bl); header('Location: pengaturan.php?ok=1'); exit;
    }
  }
}
$S=function($k) use($aksi){ return isset($_POST[$k])&&$aksi=='umum'?(string)$_POST[$k]:set_($k); };
head('Pengaturan'); ?><h2>Pengaturan</h2>
<?php if($err) echo '<div class="err">'.e($err).'</div>'; if(isset($_GET['ok'])) echo '<div class="ok">Tersimpan.</div>'; ?>
<form method="post" class="card form"><?=csrf_field()?><input type="hidden" name="aksi" value="umum"><h3>Umum &amp; Tanda Tangan</h3>
<label>Nama Sekolah<input name="sekolah" maxlength="150" value="<?=e($S('sekolah'))?>" required></label>
<div class="row"><label>Kop baris 1 (instansi)<input name="kop1" maxlength="150" value="<?=e($S('kop1'))?>"></label><label>Kop baris 2<input name="kop2" maxlength="150" value="<?=e($S('kop2'))?>"></label></div>
<div class="row"><label>Nama Kepala Sekolah<input name="kepsek" maxlength="150" value="<?=e($S('kepsek'))?>"></label><label>NIP Kepala Sekolah<input name="nip_kepsek" maxlength="150" value="<?=e($S('nip_kepsek'))?>"></label></div>
<label>Kota (untuk tanggal cetak)<input name="kota" maxlength="150" value="<?=e($S('kota'))?>"></label>
<div class="row"><label>Jam mulai kerja<input type="time" name="jam_mulai" value="<?=e(substr($S('jam_mulai'),0,5))?>" required></label>
<label>Jam selesai kerja<input type="time" name="jam_selesai" value="<?=e(substr($S('jam_selesai'),0,5))?>" required></label></div>
<div class="row"><label>Hari kerja per minggu<select name="hari_kerja"><option value="5"<?=$S('hari_kerja')=='5'?' selected':''?>>5 hari (Senin–Jumat)</option><option value="6"<?=$S('hari_kerja')=='6'?' selected':''?>>6 hari (Senin–Sabtu)</option></select></label>
<label>Batas ubah/isi mundur (hari)<input name="batas_mundur" inputmode="numeric" value="<?=e($S('batas_mundur'))?>"></label></div>
<small>Batas mundur: GTK tidak dapat menambah/mengubah/menghapus jurnal yang lebih lama dari jumlah hari ini (0 = tanpa batas). Admin tidak dibatasi.</small><br>
<small>Jam kerja berlaku untuk semua jurnal dan tidak dapat diubah guru. Menyimpan perubahan jam akan mengubah jam seluruh jurnal yang sudah ada.</small><br><br>
<button>Simpan</button></form>

<form method="post" class="card form"><?=csrf_field()?><input type="hidden" name="aksi" value="libur_tambah"><h3>Hari Libur</h3>
<p class="muted">Hari libur nasional, cuti bersama, atau libur sekolah tidak dihitung sebagai hari kerja pada target dan kepatuhan.</p>
<div class="row"><label>Mulai<input type="date" name="dari" required></label><label>Sampai (opsional)<input type="date" name="sampai"></label><label>Keterangan<input name="ket" maxlength="100" placeholder="mis. Hari Kemerdekaan"></label></div>
<button>Tambah Libur</button></form>
<div class="card"><table><tr><th>Tanggal</th><th>Keterangan</th><th></th></tr>
<?php $ada=0; foreach(q("SELECT tanggal,keterangan FROM libur WHERE tanggal>=? ORDER BY tanggal LIMIT 300",'s',date('Y-01-01')) as $r): $ada++; ?>
<tr><td><?=tgl($r['tanggal'])?></td><td><?=e($r['keterangan'])?></td><td class="aksi"><form method="post"><?=csrf_field()?><input type="hidden" name="aksi" value="libur_hapus"><input type="hidden" name="tgl" value="<?=e($r['tanggal'])?>"><button class="del">Hapus</button></form></td></tr>
<?php endforeach; if(!$ada) echo '<tr><td colspan="3" class="c">Belum ada hari libur tahun ini.</td></tr>'; ?></table></div>

<form method="post" class="card form"><?=csrf_field()?><input type="hidden" name="aksi" value="kunci"><h3>Kunci Periode</h3>
<p class="muted">Bulan yang dikunci tidak dapat ditambah, diubah, atau dihapus jurnalnya oleh GTK. Kunci setelah rekap dan cetak bulan itu selesai.</p>
<label>Bulan<input type="month" name="bulan" required></label><button>Kunci Bulan</button></form>
<div class="card"><table><tr><th>Bulan terkunci</th><th>Waktu</th><th></th></tr>
<?php $ada=0; foreach(q("SELECT bulan,waktu FROM periode_kunci ORDER BY bulan DESC LIMIT 36") as $r): $ada++; ?>
<tr><td>🔒 <?=bln((int)substr($r['bulan'],5,2))?> <?=substr($r['bulan'],0,4)?></td><td><?=e(date('d/m/Y H:i',strtotime($r['waktu'])))?></td><td class="aksi"><form method="post"><?=csrf_field()?><input type="hidden" name="aksi" value="buka"><input type="hidden" name="bulan" value="<?=e($r['bulan'])?>"><button class="gray">Buka Kunci</button></form></td></tr>
<?php endforeach; if(!$ada) echo '<tr><td colspan="3" class="c">Belum ada periode yang dikunci.</td></tr>'; ?></table></div><?php foot();
