<?php require 'config.php'; need();
$bulan=valid_bulan($_GET['bulan']??'');
$uid=lihatSemua()?(int)($_GET['user']??0):(int)me()['id'];
$kat=(string)($_GET['kategori']??''); if(!in_array($kat,KATEGORI,true)) $kat='';
$cari=mb_substr(trim((string)($_GET['cari']??'')),0,60);
$hal=max(1,(int)($_GET['hal']??1)); $per=25;
$qs=['bulan'=>$bulan,'user'=>$uid,'kategori'=>$kat,'cari'=>$cari];

if($_SERVER['REQUEST_METHOD']=='POST'){
  if(isset($_POST['hapus'])){
    $r=q("SELECT j.*,u.nama FROM jurnal j JOIN users u ON u.id=j.user_id WHERE j.id=?",'i',(int)$_POST['hapus'])->fetch_assoc();
    if($r){
      $a=boleh_ubah($r);
      if($a===''){
        audit('jurnal_hapus','ID '.$r['id'].' milik '.$r['nama'].' '.$r['tanggal'].' '.substr($r['jam_mulai'],0,5).'-'.substr($r['jam_selesai'],0,5).': '.$r['kegiatan']);
        q("DELETE FROM jurnal WHERE id=?",'i',$r['id']);
        flash('ok','Kegiatan dihapus.');
      } else flash('err',$a);
    }
  }
  header('Location: jurnal.php?'.http_build_query($qs+['hal'=>$hal])); exit;
}

$dari=$bulan.'-01'; $sampai=date('Y-m-t',strtotime($dari));
$w="j.tanggal BETWEEN ? AND ?"; $t='ss'; $p=[$dari,$sampai];
if($uid){ $w.=" AND j.user_id=?"; $t.='i'; $p[]=$uid; }
if($kat!==''){ $w.=" AND j.kategori=?"; $t.='s'; $p[]=$kat; }
if($cari!==''){ $lk='%'.addcslashes($cari,'%_\\').'%'; $w.=" AND (j.kegiatan LIKE ? OR j.hasil LIKE ? OR j.keterangan LIKE ?)"; $t.='sss'; array_push($p,$lk,$lk,$lk); }
$DUR="TIME_TO_SEC(TIMEDIFF(j.jam_selesai,j.jam_mulai))";

if(isset($_GET['export'])){ // unduh CSV sesuai filter
  $o=[['No','Tanggal','Nama','Jam Mulai','Jam Selesai','Kategori','Kegiatan','Hasil','Keterangan']]; $i=0;
  foreach(q("SELECT j.*,u.nama,$DUR dt FROM jurnal j JOIN users u ON u.id=j.user_id WHERE $w ORDER BY j.tanggal,j.jam_mulai LIMIT 20000",$t,...$p) as $r){
    $i++; $o[]=[$i,$r['tanggal'],$r['nama'],substr($r['jam_mulai'],0,5),substr($r['jam_selesai'],0,5),$r['kategori'],$r['kegiatan'],$r['hasil'],$r['keterangan']];
  }
  csv_out('jurnal-'.$bulan.'.csv',$o);
}

$total=(int)q("SELECT COUNT(*) FROM jurnal j WHERE $w",$t,...$p)->fetch_row()[0];
$detik=(int)q("SELECT COUNT(*) FROM (SELECT DISTINCT j.user_id,j.tanggal FROM jurnal j WHERE $w) x",$t,...$p)->fetch_row()[0]*(int)round(jam_kerja()['jam']*3600); // jam = hari terisi x jam kerja
$hal=min($hal,max(1,(int)ceil($total/$per))); $off=($hal-1)*$per;
$rows=q("SELECT j.*,u.nama FROM jurnal j JOIN users u ON u.id=j.user_id WHERE $w ORDER BY j.tanggal DESC,j.jam_mulai DESC,j.id DESC LIMIT $per OFFSET $off",$t,...$p);
head('Jurnal'); ?>
<h2>Jurnal Kegiatan Harian</h2>
<?php flash_show(); ?>
<form class="filter card" method="get">
<label>Bulan <input type="month" name="bulan" value="<?=e($bulan)?>"></label>
<?php if(lihatSemua()): ?><label>Pegawai <select name="user"><option value="0">Semua</option>
<?php foreach(q("SELECT id,nama,aktif FROM users ORDER BY nama") as $r) echo "<option value='".(int)$r['id']."'".($uid==$r['id']?' selected':'').">".e($r['nama']).($r['aktif']?'':' (nonaktif)')."</option>"; ?></select></label><?php endif; ?>
<label>Kategori <select name="kategori"><option value="">Semua</option><?php foreach(KATEGORI as $k) echo '<option'.($kat===$k?' selected':'').'>'.e($k).'</option>'; ?></select></label>
<label>Cari <input name="cari" maxlength="60" value="<?=e($cari)?>" placeholder="kata kunci"></label>
<button>Tampilkan</button>
<a class="btn" href="cetak.php?<?=e(http_build_query(['dari'=>$dari,'sampai'=>$sampai,'user'=>$uid]))?>">🖨 Cetak</a>
<a class="btn gray" href="?<?=e(http_build_query($qs+['export'=>1]))?>">⬇ CSV</a>
<?php if(me()['role']!='atasan') echo '<a class="btn" href="impor.php">⬆ Impor</a>'; ?></form>
<p class="muted"><?=$total?> kegiatan · total <?=e(jam_fmt($detik))?><?php if(periode_kunci($dari)) echo ' · 🔒 periode ini dikunci admin'; ?></p>
<div class="card"><table><tr><th>No</th><th>Tanggal</th><?php if(lihatSemua()) echo '<th>Nama</th>'; ?><th>Jam</th><th>Kategori</th><th>Kegiatan</th><th>Hasil</th><th>Ket.</th><th></th></tr>
<?php $n=$off; foreach($rows as $r): $n++; $milik=(int)$r['user_id']==(int)me()['id']; $a=boleh_ubah($r); ?>
<tr><td><?=$n?></td><td><?=tgl($r['tanggal'])?></td><?php if(lihatSemua()) echo '<td>'.e($r['nama']).'</td>'; ?>
<td><?=substr($r['jam_mulai'],0,5)?>–<?=substr($r['jam_selesai'],0,5)?></td><td><?=e($r['kategori'])?></td><td><?=nl2br(e($r['kegiatan']))?></td><td><?=e($r['hasil'])?></td><td><?=e($r['keterangan'])?></td>
<td class="aksi"><?php if($a===''): ?><a href="form.php?id=<?=(int)$r['id']?>">Edit</a>
<?php if($milik) echo '<a href="form.php?salin='.(int)$r['id'].'">Salin</a>'; ?>
<form method="post" onsubmit="return confirm('Hapus kegiatan ini?')"><?=csrf_field()?><button name="hapus" value="<?=(int)$r['id']?>" class="del">Hapus</button></form>
<?php elseif($milik && me()['role']!='atasan'): ?><?php if(me()['role']=='gtk') echo '<a href="form.php?salin='.(int)$r['id'].'">Salin</a> '; ?><span class="lock" title="<?=e($a)?>">🔒 Terkunci</span><?php endif; ?></td></tr>
<?php endforeach; if(!$total) echo '<tr><td colspan="9" class="c">Tidak ada kegiatan untuk filter ini.</td></tr>'; ?>
</table></div>
<?=pager($total,$per,$hal,$qs)?><?php foot();
