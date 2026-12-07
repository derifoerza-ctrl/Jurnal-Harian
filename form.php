<?php require 'config.php'; need();
if(me()['role']=='atasan') exit('Akses ditolak');
$id=(int)($_GET['id']??0); $salin=(int)($_GET['salin']??0);
$d=['tanggal'=>date('Y-m-d'),'jam_mulai'=>'07:30','jam_selesai'=>'15:30','kegiatan'=>'','hasil'=>'','keterangan'=>'',
    'kategori'=>(me()['kategori']=='Pendidik'?'Mengajar':'Lainnya'),'user_id'=>me()['id']];
$info='';
if($id){
  $d=q("SELECT * FROM jurnal WHERE id=?",'i',$id)->fetch_assoc();
  if(!$d||(!isAdmin()&&$d['user_id']!=me()['id'])) exit('Data tidak ditemukan');
  $alasan=boleh_ubah($d);
  if($alasan!=='') exit(e($alasan).' <a href="jurnal.php">Kembali</a>');
} elseif($salin){
  $s=q("SELECT * FROM jurnal WHERE id=? AND user_id=?",'ii',$salin,me()['id'])->fetch_assoc();
  if($s){
    foreach(['jam_mulai','jam_selesai'] as $k) $d[$k]=substr($s[$k],0,5);
    foreach(['kegiatan','hasil','keterangan','kategori'] as $k) $d[$k]=$s[$k];
    $info='Kegiatan disalin dari '.tgl($s['tanggal']).'. Sesuaikan tanggal dan jam bila perlu, lalu simpan.';
  }
}
$err=''; $jk=jam_kerja();
if($_SERVER['REQUEST_METHOD']=='POST'){
  $f=['tanggal'=>trim((string)($_POST['tanggal']??'')),'jam_mulai'=>$jk['mulai'],'jam_selesai'=>$jk['selesai'],
      'kegiatan'=>trim((string)($_POST['kegiatan']??'')),'hasil'=>trim((string)($_POST['hasil']??'')),'keterangan'=>trim((string)($_POST['keterangan']??'')),
      'kategori'=>trim((string)($_POST['kategori']??''))];
  $re='/^([01]\d|2[0-3]):[0-5]\d$/';
  $pemilik=$id?(int)$d['user_id']:(int)me()['id'];
  if(valid_tgl($f['tanggal'],'')==='') $err='Format tanggal tidak valid.';
  elseif($f['tanggal']>date('Y-m-d')) $err='Tanggal tidak boleh melebihi hari ini.';
  elseif($f['kegiatan']==='') $err='Uraian kegiatan wajib diisi.';
  elseif(mb_strlen($f['kegiatan'])>2000) $err='Uraian kegiatan maksimal 2000 karakter (saat ini '.mb_strlen($f['kegiatan']).').';
  elseif(!in_array($f['kategori'],KATEGORI,true)) $err='Kategori tidak valid.';
  elseif(mb_strlen($f['hasil'])>255||mb_strlen($f['keterangan'])>255) $err='Hasil dan Keterangan maksimal 255 karakter.';
  else {
    $err=boleh_ubah(['user_id'=>$pemilik,'tanggal'=>$f['tanggal']]); // periode terkunci / batas mundur untuk tanggal baru
    if($err===''){
      $b=q("SELECT 1 FROM jurnal WHERE user_id=? AND tanggal=? AND id<>? AND kegiatan=? LIMIT 1",'isis',$pemilik,$f['tanggal'],$id,$f['kegiatan'])->fetch_row();
      if($b) $err='Kegiatan yang sama sudah ada pada tanggal ini.';
    }
  }
  if($err) $d=array_merge($d,$f);
  else {
    if($id){
      $on=''; if($pemilik!=(int)me()['id']) $on=' (milik '.q("SELECT nama FROM users WHERE id=?",'i',$pemilik)->fetch_row()[0].')';
      audit('jurnal_ubah','ID '.$id.$on.' semula '.$d['tanggal'].' '.substr($d['jam_mulai'],0,5).'-'.substr($d['jam_selesai'],0,5).': '.$d['kegiatan']);
      q("UPDATE jurnal SET tanggal=?,jam_mulai=?,jam_selesai=?,kegiatan=?,hasil=?,keterangan=?,kategori=? WHERE id=?",'sssssssi',$f['tanggal'],$f['jam_mulai'],$f['jam_selesai'],$f['kegiatan'],$f['hasil'],$f['keterangan'],$f['kategori'],$id);
    } else q("INSERT INTO jurnal(user_id,tanggal,jam_mulai,jam_selesai,kegiatan,hasil,keterangan,kategori) VALUES(?,?,?,?,?,?,?,?)",'isssssss',me()['id'],$f['tanggal'],$f['jam_mulai'],$f['jam_selesai'],$f['kegiatan'],$f['hasil'],$f['keterangan'],$f['kategori']);
    header('Location: jurnal.php?bulan='.substr($f['tanggal'],0,7)); exit;
  }
}
head($id?'Edit':'Tambah'); ?>
<h2><?=$id?'Edit':'Tambah'?> Kegiatan</h2>
<form method="post" class="card form"><?=csrf_field()?>
<?php if($err) echo '<div class="err">'.e($err).'</div>'; if($info&&!$err) echo '<div class="ok">'.e($info).'</div>'; ?>
<label>Tanggal<input type="date" name="tanggal" max="<?=date('Y-m-d')?>" value="<?=e($d['tanggal'])?>" required></label>
<div class="row"><label>Kategori<select name="kategori"><?php foreach(KATEGORI as $k) echo '<option'.($d['kategori']==$k?' selected':'').'>'.e($k).'</option>'; ?></select></label></div>
<p class="muted">Jam kerja: <b><?=e($jk['mulai'])?>–<?=e($jk['selesai'])?></b> (diatur oleh admin).</p>
<label>Uraian Kegiatan<textarea name="kegiatan" rows="4" maxlength="2000" required><?=e($d['kegiatan'])?></textarea></label>
<label>Hasil / Output<input name="hasil" maxlength="255" value="<?=e($d['hasil'])?>"></label>
<label>Keterangan<input name="keterangan" maxlength="255" value="<?=e($d['keterangan'])?>"></label>
<button>Simpan</button> <a class="btn gray" href="jurnal.php">Batal</a></form><?php foot();
