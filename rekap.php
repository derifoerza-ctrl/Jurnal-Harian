<?php require 'config.php'; need(); if(!lihatSemua()) exit('Akses ditolak');
$bulan=valid_bulan($_GET['bulan']??'');
$dari=$bulan.'-01'; $sampai=date('Y-m-t',strtotime($dari));
$batas=min($sampai,date('Y-m-d')); $hk=$batas>=$dari?hari_kerja($dari,$batas):0;
$target=max(1.0,(float)set_('target_jam')); $dh=number_format(jam_kerja()['jam'],4,'.','');
// Tampilkan GTK aktif, serta pengguna lain (admin/atasan/nonaktif) yang punya jurnal pada bulan itu
$rows=[]; $T=['n'=>0,'hari'=>0,'jam'=>0.0];
foreach(q("SELECT u.id,u.nama,u.nip,u.jabatan,u.kategori,u.role,u.aktif,COUNT(j.id) n,COUNT(DISTINCT j.tanggal) hari,
 COUNT(DISTINCT j.tanggal)*$dh jam
 FROM users u LEFT JOIN jurnal j ON j.user_id=u.id AND j.tanggal BETWEEN ? AND ?
 GROUP BY u.id HAVING (u.role='gtk' AND u.aktif=1) OR n>0 ORDER BY u.nama",'ss',$dari,$sampai) as $r){
  $r['kep']=pct(min((int)$r['hari'],$hk),$hk); $rows[]=$r;
  $T['n']+=(int)$r['n']; $T['hari']+=min((int)$r['hari'],$hk); $T['jam']+=(float)$r['jam'];
}
if(isset($_GET['export'])){
  $o=[['No','Nama','NIP','Jabatan','Kategori','Jumlah Kegiatan','Hari Terisi','Hari Kerja','Kepatuhan (%)','Total Jam','Target Jam']]; $i=0;
  foreach($rows as $r){ $i++; $o[]=[$i,$r['nama'],$r['nip'],$r['jabatan'],$r['kategori'],(int)$r['n'],(int)$r['hari'],$hk,$r['kep'],number_format($r['jam'],1,',',''),number_format($hk*$target,1,',','')]; }
  csv_out('rekap-'.$bulan.'.csv',$o);
}
$qs=e(http_build_query(['dari'=>$dari,'sampai'=>$sampai]));
head('Rekap'); ?><h2>Rekap Jurnal per Pegawai</h2>
<form class="filter card" method="get"><label>Bulan <input type="month" name="bulan" value="<?=e($bulan)?>"></label><button>Tampilkan</button>
<a class="btn gray" href="?<?=e(http_build_query(['bulan'=>$bulan,'export'=>1]))?>">⬇ CSV</a></form>
<p class="muted">Hari kerja berjalan pada periode ini: <b><?=$hk?></b> hari · target <?=f1($target)?> jam/hari (<?=f1($hk*$target)?> jam)<?php if(periode_kunci($dari)) echo ' · 🔒 periode dikunci'; ?></p>
<div class="card"><table><tr><th>No</th><th>Nama</th><th>Jabatan</th><th>Kategori</th><th>Kegiatan</th><th>Hari Terisi</th><th>Kepatuhan</th><th>Total Jam</th><th></th></tr>
<?php $n=0; foreach($rows as $r): $n++; $c=$r['kep']>=80?'lime':($r['kep']>=50?'yellow':'red'); ?><tr><td><?=$n?></td><td><?=e($r['nama'])?><?=$r['aktif']?'':' <small class="muted">(nonaktif)</small>'?></td><td><?=e($r['jabatan'])?></td><td><?=e($r['kategori'])?></td>
<td class="c"><?=(int)$r['n']?></td><td class="c"><?=(int)$r['hari']?> / <?=$hk?></td><td class="c"><span class="bd c-<?=$c?>"><?=$r['kep']?>%</span></td><td class="c"><?=round($r['jam'],1)?></td>
<td><a href="cetak.php?<?=$qs?>&amp;user=<?=(int)$r['id']?>">Cetak</a> · <a href="jurnal.php?bulan=<?=e($bulan)?>&amp;user=<?=(int)$r['id']?>">Lihat</a></td></tr>
<?php endforeach; if(!$n): ?><tr><td colspan="9" class="c">Belum ada pengguna GTK.</td></tr><?php else: ?>
<tr><td></td><td colspan="3"><b>Total</b></td><td class="c"><b><?=$T['n']?></b></td><td class="c"><b><?=$T['hari']?></b></td><td class="c"><b><?=pct($T['hari'],$n*$hk)?>%</b></td><td class="c"><b><?=round($T['jam'],1)?></b></td><td></td></tr><?php endif; ?></table></div><?php foot();
