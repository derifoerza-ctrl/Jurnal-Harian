<?php require 'config.php'; need();
$dari=valid_tgl($_GET['dari']??'',date('Y-m-01')); $sampai=valid_tgl($_GET['sampai']??'',date('Y-m-t'));
if($dari>$sampai){ [$dari,$sampai]=[$sampai,$dari]; }
$ttd=valid_tgl($_GET['ttd']??'',date('Y-m-d'));
$uid=lihatSemua()?(int)($_GET['user']??0):(int)me()['id'];
$u=$uid?q("SELECT * FROM users WHERE id=?",'i',$uid)->fetch_assoc():null;
$kepsek=trim(set_('kepsek')); if($kepsek===''||$kepsek==='Nama Kepala Sekolah') $kepsek='.............................';
$nk=trim(set_('nip_kepsek')); if($nk===''||strpos($nk,'...')!==false) $nk='NIP. ......................'; elseif(stripos($nk,'NIP')!==0) $nk='NIP. '.$nk;
$rows=[]; $detik=0;
if($u){ foreach(q("SELECT * FROM jurnal WHERE user_id=? AND tanggal BETWEEN ? AND ? ORDER BY tanggal,jam_mulai",'iss',$uid,$dari,$sampai) as $r){ $rows[]=$r; $detik+=max(0,strtotime($r['jam_selesai'])-strtotime($r['jam_mulai'])); } }
?><!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Jurnal Harian Pendidik dan Tenaga Kependidikan</title><link rel="icon" href="assets/logo.png"><?=css()?></head>
<body class="print"><div class="noprint bar"><form method="get" class="filter">
<label>Dari <input type="date" name="dari" value="<?=e($dari)?>"></label><label>Sampai <input type="date" name="sampai" value="<?=e($sampai)?>"></label>
<?php if(lihatSemua()): ?><label>Pegawai <select name="user" required><option value="">-- pilih --</option>
<?php foreach(q("SELECT id,nama FROM users WHERE (role='gtk' AND aktif=1) OR id IN (SELECT DISTINCT user_id FROM jurnal) ORDER BY nama") as $r) echo "<option value='".(int)$r['id']."'".($uid==$r['id']?' selected':'').">".e($r['nama'])."</option>"; ?></select></label><?php endif; ?>
<label>Tanggal TTD <input type="date" name="ttd" value="<?=e($ttd)?>"></label>
<button>Tampilkan</button><?php if($u) echo '<button type="button" onclick="print()">🖨 Cetak / Simpan PDF</button>'; ?><a class="btn gray" href="jurnal.php">Kembali</a></form></div>
<?php if(!$u){ echo '<p class="c">Pilih pegawai terlebih dahulu.</p></body></html>'; exit; } ?>
<div class="pjudul pf">Jurnal Harian Pendidik dan Tenaga Kependidikan</div>
<table class="hal"><thead><tr><td></td></tr></thead><tfoot><tr><td></td></tr></tfoot><tbody><tr><td>
<div class="kertas">
<h3 class="c">JURNAL KEGIATAN HARIAN <?=$u['kategori']=='Pendidik'?'TENAGA PENDIDIK':'TENAGA KEPENDIDIKAN'?></h3>
<table class="biodata"><tr><td>Nama</td><td>: <?=e($u['nama'])?></td></tr><tr><td>NIP</td><td>: <?=e($u['nip']?:'-')?></td></tr>
<tr><td>Jabatan</td><td>: <?=e($u['jabatan'])?></td></tr><tr><td>Periode</td><td>: <?=tgl($dari)?> s.d. <?=tgl($sampai)?></td></tr></table>
<table class="lap"><thead><tr><th>No</th><th>Hari/Tanggal</th><th>Uraian Kegiatan</th><th>Hasil</th><th>Ket.</th></tr></thead><tbody>
<?php $n=0; foreach($rows as $r): $n++; ?><tr><td class="c"><?=$n?></td><td><?=tgl($r['tanggal'])?></td><td><?=nl2br(e($r['kegiatan']))?></td><td><?=e($r['hasil'])?></td><td><?=e($r['keterangan'])?></td></tr><?php endforeach;
if(!$n) echo '<tr><td colspan="5" class="c">Tidak ada data.</td></tr>'; ?></tbody></table>
<div class="ttd"><div>Mengetahui,<br>Kepala Sekolah<br><br><br><br><b><u><?=e($kepsek)?></u></b><br><?=e($nk)?></div>
<div><?=e(set_('kota'))?>, <?=tgl($ttd)?><br><?=e($u['jabatan'])?><br><br><br><br><b><u><?=e($u['nama'])?></u></b><br>NIP. <?=e($u['nip']?:'-')?></div></div>
</div>
</td></tr></tbody></table></body></html>
