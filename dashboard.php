<?php require 'config.php'; need();
$bulan=valid_bulan($_GET['bulan']??'');
$dari=$bulan.'-01'; $sampai=date('Y-m-t',strtotime($dari));
$semua=lihatSemua(); $uid=(int)me()['id'];
$target=max(1.0,(float)set_('target_jam')); $dh=number_format(jam_kerja()['jam'],4,'.','');
$hoy=date('Y-m-d'); $batas=min($sampai,$hoy);
$hk=$batas>=$dari?hari_kerja($dari,$batas):0;   // hari kerja yang sudah berjalan pada periode
$jmlHari=(int)date('t',strtotime($dari));

// Tampilan admin/atasan = seluruh GTK aktif. Tampilan GTK = jurnal sendiri.
$F="jurnal j JOIN users u ON u.id=j.user_id"; $DUR="TIME_TO_SEC(TIMEDIFF(j.jam_selesai,j.jam_mulai))";
$w="j.tanggal BETWEEN ? AND ?"; $t='ss'; $p=[$dari,$sampai];
if($semua) $w.=" AND u.role='gtk' AND u.aktif=1"; else { $w.=" AND j.user_id=?"; $t.='i'; $p[]=$uid; }

$n=0; $jam=0.0; $hari=0; $sumHari=0; $sudah=0;
foreach(q("SELECT j.user_id,COUNT(*) c,COUNT(DISTINCT j.tanggal) hari,COUNT(DISTINCT j.tanggal)*$dh jam FROM $F WHERE $w GROUP BY j.user_id",$t,...$p) as $r){
  $n+=(int)$r['c']; $jam+=(float)$r['jam']; $hari+=(int)$r['hari']; $sumHari+=min((int)$r['hari'],$hk); $sudah++;
}
$ratajam=$hari?$jam/$hari:0;

// data per tanggal, per hari dalam minggu
$kegD=array_fill(1,$jmlHari,0); $jamD=array_fill(1,$jmlHari,0.0); $jamHari=array_fill(1,7,0.0);
foreach(q("SELECT DAY(j.tanggal) d,COUNT(*) c,COUNT(DISTINCT j.user_id)*$dh jam FROM $F WHERE $w GROUP BY j.tanggal",$t,...$p) as $r){
  $dd=(int)$r['d']; $kegD[$dd]=(int)$r['c']; $jamD[$dd]=(float)$r['jam'];
  $jamHari[(int)date('N',strtotime($bulan.'-'.sprintf('%02d',$dd)))]+=(float)$r['jam'];
}
// per blok minggu (tgl 1-7, 8-14, ...)
$mgg=[];
foreach([[1,7],[8,14],[15,21],[22,28],[29,31]] as $b){
  if($b[0]>$jmlHari) continue; $b[1]=min($b[1],$jmlHari); $c=0; $j=0.0;
  for($dd=$b[0];$dd<=$b[1];$dd++){ $c+=$kegD[$dd]; $j+=$jamD[$dd]; }
  $mgg[]=['lbl'=>$b[0].'–'.$b[1],'c'=>$c,'j'=>$j];
}

// pegawai (admin/atasan)
$belum=[]; $gtk=0;
if($semua){
  $gtk=(int)q("SELECT COUNT(*) FROM users WHERE role='gtk' AND aktif=1")->fetch_row()[0];
  foreach(q("SELECT nama,jabatan FROM users WHERE role='gtk' AND aktif=1 AND id NOT IN (SELECT DISTINCT user_id FROM jurnal WHERE tanggal BETWEEN ? AND ?) ORDER BY nama",'ss',$dari,$sampai) as $r) $belum[]=$r;
}

// komposisi jam per kategori
$sov=[];
foreach(q("SELECT j.kategori k,SUM($dh/n.c) jm FROM $F JOIN (SELECT user_id,tanggal,COUNT(*) c FROM jurnal GROUP BY user_id,tanggal) n ON n.user_id=j.user_id AND n.tanggal=j.tanggal WHERE $w GROUP BY j.kategori ORDER BY jm DESC",$t,...$p) as $r) $sov[]=[$r['k'],(float)$r['jm']];
$cyc=['orange','cyan','blue','purple','pink','yellow','lime','indigo'];

// KPI
if($semua){
  $kep=pct($sumHari,$gtk*$hk);
  $kpi=[['Pegawai Mengisi',$sudah.' / '.$gtk,pct($sudah,$gtk),'indigo','pegawai GTK aktif'],
        ['Total Kegiatan',$n,$kep,'orange','kepatuhan hari kerja'],
        ['Total Jam',f1($jam),pct($jam,$gtk*$hk*$target),'cyan','target '.f1($target).' jam / hari kerja'],
        ['Rata-rata Jam',f1($ratajam),pct($ratajam,$target),'blue','per pegawai per hari terisi'],
        ['Belum Mengisi',count($belum),pct(count($belum),$gtk),'red','dari '.$gtk.' pegawai GTK']];
  $progP=$kep; $progT='kepatuhan pengisian GTK ('.$sudah.' dari '.$gtk.' pegawai sudah mengisi)';
} else {
  $kep=pct($hari,$hk); $kosong=max(0,$hk-min($hari,$hk));
  $kpi=[['Total Kegiatan',$n,$kep,'orange',min($hari,$hk).' / '.$hk.' hari kerja terisi'],
        ['Total Jam',f1($jam),pct($jam,$hk*$target),'cyan','target '.f1($target).' jam / hari kerja'],
        ['Rata-rata Jam',f1($ratajam),pct($ratajam,$target),'blue','per hari terisi'],
        ['Hari Belum Terisi',$kosong,pct($kosong,$hk),'pink','hari kerja sampai hari ini']];
  $progP=$kep; $progT=min($hari,$hk).' dari '.$hk.' hari kerja terisi';
}

// grafik garis (SVG)
$W=620;$H=190;$pl=26;$pr=8;$pt=8;$pb=20;
$ymax=max(1,ceil(max(max($kegD),max($jamD))));
$px=function($d) use($W,$pl,$pr,$jmlHari){ return $pl+($d-1)*(($W-$pl-$pr)/max(1,$jmlHari-1)); };
$py=function($v) use($H,$pt,$pb,$ymax){ return $pt+(1-$v/$ymax)*($H-$pt-$pb); };
$ptsK=[];$ptsJ=[];
for($d=1;$d<=$jmlHari;$d++){ $ptsK[]=f1($px($d)).','.f1($py($kegD[$d])); $ptsJ[]=f1($px($d)).','.f1($py($jamD[$d])); }
$yb=f1($py(0)); $x0=f1($px(1)); $xn=f1($px($jmlHari));

// peringatan
$al=[];
if($semua && $gtk==0) $al[]=['yellow','Belum ada pegawai GTK','Tambahkan pengguna dengan hak akses GTK.',isAdmin()?'users.php':''];
if($semua && $belum){
  $nm=implode(', ',array_map(function($r){ return $r['nama']; },array_slice($belum,0,4)));
  $al[]=['yellow','Belum mengisi jurnal',count($belum).' pegawai: '.$nm.(count($belum)>4?', …':''),'rekap.php?bulan='.$bulan];
}
if(!$semua && $bulan==date('Y-m') && hari_kerja_ini($hoy) && $kegD[(int)date('j')]==0) $al[]=['yellow','Jurnal hari ini kosong','Anda belum mengisi kegiatan hari ini.','form.php'];
if(!$semua && isset($kosong) && $kosong>0) $al[]=['red','Hari kerja belum terisi',$kosong.' hari kerja belum ada jurnalnya.','jurnal.php?bulan='.$bulan];
if(periode_kunci($dari)) $al[]=['blue','Periode terkunci','Bulan ini sudah dikunci admin sehingga jurnal tidak dapat diubah.',''];
$al[]=$n>0?['blue','Rata-rata jam kerja',f1($ratajam).($semua?' jam per pegawai per hari terisi.':' jam per hari terisi.'),'']:['blue','Belum ada data','Belum ada kegiatan pada periode ini.',''];

// kegiatan terbaru
$terbaru=q("SELECT j.*,u.nama FROM $F WHERE $w ORDER BY j.tanggal DESC,j.jam_mulai DESC,j.id DESC LIMIT 6",$t,...$p);

$laporUrl=$semua?'rekap.php?'.http_build_query(['bulan'=>$bulan]):'cetak.php?'.http_build_query(['dari'=>$dari,'sampai'=>$sampai]);
$namaHari=['','Senin','Selasa','Rabu','Kamis','Jumat','Sabtu','Minggu'];
$mx=max(1,...array_column($mgg,'c')); $mj=max(0.1,max($jamHari));
$selesai=$sampai<date('Y-m-d');

ob_start(); ?>
<div class="goal"><small>Target Bulan Ini</small><b><?=$progP?>%</b>
<div class="prog"><i style="width:<?=$progP?>%"></i></div>
<em><?=e($progT)?></em></div>
<?php $side=ob_get_clean();
head('Dashboard',$side); ?>
<div class="dhead"><div><h2>Dashboard Jurnal Kegiatan</h2><small><?=e(SEKOLAH)?> · Periode <?=bln((int)substr($bulan,5,2))?> <?=substr($bulan,0,4)?> · <?=e(me()['nama'])?><?=$semua?' · seluruh GTK aktif':''?></small></div>
<form method="get" class="dfilter"><input type="month" name="bulan" value="<?=e($bulan)?>" onchange="this.form.submit()"><a class="btn" href="<?=e($laporUrl)?>"><?=$semua?'Buka Rekap':'Cetak Laporan'?></a></form></div>

<div class="kpis"><?php foreach($kpi as $k): ?>
<div class="dc kpi"><div class="ring c-<?=$k[3]?>" style="--p:<?=$k[2]?>"><span><?=$k[2]?>%</span></div>
<div><small><?=e($k[0])?></small><b><?=e($k[1])?></b><em><?=e($k[4])?></em></div></div>
<?php endforeach; ?></div>

<div class="g3">
<div class="dc"><h3>Tren Kegiatan Harian</h3>
<svg class="chart" viewBox="0 0 <?=$W?> <?=$H?>" role="img" aria-label="Grafik kegiatan dan jam per tanggal">
<defs><linearGradient id="gk" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ff7a1a" stop-opacity=".45"/><stop offset="1" stop-color="#ff7a1a" stop-opacity="0"/></linearGradient>
<linearGradient id="gj" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#22c1e8" stop-opacity=".4"/><stop offset="1" stop-color="#22c1e8" stop-opacity="0"/></linearGradient></defs>
<?php for($i=0;$i<=4;$i++): $yy=f1($py($ymax*$i/4)); ?><line x1="<?=$pl?>" x2="<?=$W-$pr?>" y1="<?=$yy?>" y2="<?=$yy?>" stroke="rgba(255,255,255,.1)"/><text x="<?=$pl-4?>" y="<?=f1($yy+3)?>" text-anchor="end" font-size="8" fill="#8dbb9f"><?=round($ymax*$i/4,1)?></text><?php endfor; ?>
<?php for($d=1;$d<=$jmlHari;$d++): if($d==1||$d%5==0): ?><text x="<?=f1($px($d))?>" y="<?=$H-5?>" text-anchor="middle" font-size="8" fill="#8dbb9f"><?=$d?></text><?php endif; endfor; ?>
<path d="M<?=$x0?>,<?=$yb?> L<?=implode(' L',$ptsJ)?> L<?=$xn?>,<?=$yb?> Z" fill="url(#gj)"/>
<path d="M<?=$x0?>,<?=$yb?> L<?=implode(' L',$ptsK)?> L<?=$xn?>,<?=$yb?> Z" fill="url(#gk)"/>
<polyline points="<?=implode(' ',$ptsJ)?>" fill="none" stroke="#22c1e8" stroke-width="2" stroke-linejoin="round"/>
<polyline points="<?=implode(' ',$ptsK)?>" fill="none" stroke="#ff7a1a" stroke-width="2" stroke-linejoin="round"/>
<?php for($d=1;$d<=$jmlHari;$d++): if($kegD[$d]>0): ?><circle cx="<?=f1($px($d))?>" cy="<?=f1($py($kegD[$d]))?>" r="2.5" fill="#ff7a1a"/><?php endif; endfor; ?>
</svg>
<div class="leg"><span><i class="dot c-orange"></i>Kegiatan</span><span><i class="dot c-cyan"></i>Jam kerja</span></div></div>

<div class="dc"><h3>Kegiatan per Minggu</h3><div class="vb"><?php foreach($mgg as $i=>$m): $h=$m['c']?max(6,(int)round($m['c']*100/$mx)):0; ?>
<div class="vc c-<?=$cyc[$i%count($cyc)]?>"><b><?=$m['c']?></b><i style="height:<?=$h?>%"></i><em>Tgl <?=e($m['lbl'])?></em></div><?php endforeach; ?></div></div>

<div class="dc"><h3>Komposisi Jam per Kategori</h3>
<?php $tot=array_sum(array_column($sov,1)); if($tot>0): ?>
<div class="sov"><?php foreach($sov as $i=>$r): ?><i class="c-<?=$cyc[$i%count($cyc)]?>" style="width:<?=f1($r[1]*100/$tot)?>%"></i><?php endforeach; ?></div>
<ul class="lg"><?php foreach($sov as $i=>$r): ?><li><i class="dot c-<?=$cyc[$i%count($cyc)]?>"></i><span class="n"><?=e($r[0])?></span><b><?=f1($r[1]*100/$tot)?>% · <?=f1($r[1])?> jam</b></li><?php endforeach; ?></ul>
<?php else: echo '<p class="c">Belum ada data.</p>'; endif; ?></div>
</div>

<div class="g3">
<div class="dc"><h3>Kegiatan Terbaru</h3><table class="dt"><tr><th>Tanggal</th><?php if($semua) echo '<th>Nama</th>'; ?><th>Jam</th><th>Kegiatan</th><th>Kategori</th></tr>
<?php $ada=0; foreach($terbaru as $r): $ada++; ?><tr><td><?=tgl($r['tanggal'])?></td><?php if($semua) echo '<td>'.e($r['nama']).'</td>'; ?>
<td><?=substr($r['jam_mulai'],0,5)?>–<?=substr($r['jam_selesai'],0,5)?></td><td><?=e(mb_strimwidth($r['kegiatan'],0,70,'…'))?></td><td><?=e($r['kategori'])?></td></tr>
<?php endforeach; if(!$ada) echo '<tr><td colspan="5" class="c">Belum ada kegiatan pada periode ini.</td></tr>'; ?></table></div>

<div class="dc"><h3>Jam Kerja per Hari dalam Minggu</h3>
<?php for($i=1;$i<=7;$i++): ?><div class="hb c-<?=$cyc[$i%count($cyc)]?>"><div><span><?=$namaHari[$i]?></span><b><?=f1($jamHari[$i])?> jam</b></div><div class="tr"><i style="width:<?=f1($jamHari[$i]*100/$mj)?>%"></i></div></div><?php endfor; ?></div>

<div class="dc"><h3>Peringatan &amp; Info</h3>
<?php foreach($al as $a): $tag=$a[3]?'a':'div'; ?><<?=$tag?> class="al c-<?=$a[0]?>"<?=$a[3]?' href="'.e($a[3]).'"':''?>><b><?=e($a[1])?></b><span><?=e($a[2])?></span></<?=$tag?>>
<?php endforeach; ?></div>
</div>

<div class="recap"><b>REKAP <?=strtoupper(bln((int)substr($bulan,5,2)))?> <?=substr($bulan,0,4)?></b>
<span>Total Kegiatan: <b><?=$n?></b></span><span>Total Jam: <b><?=f1($jam)?></b></span><span>Kepatuhan: <b><?=$kep?>%</b></span>
<span class="pill c-<?=$selesai?'lime':'orange'?>"><?=$selesai?'PERIODE SELESAI':'BERJALAN'?></span></div>
<?php foot();
