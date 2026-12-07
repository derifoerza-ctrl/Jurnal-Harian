<?php require 'config.php'; need(true);
if(isset($_GET['template'])) csv_out('template-pengguna.csv',[['nama','nip','jabatan','kategori','username','peran'],['Budi Santoso','198001012005011001','Guru Mapel','Pendidik','budi.s','gtk'],['Siti Aminah','','Staf TU','Kependidikan','siti.a','gtk']]);
$id=(int)($_GET['edit']??0);
$d=['nama'=>'','nip'=>'','jabatan'=>'','kategori'=>'Pendidik','username'=>'','role'=>'gtk'];
if($id){ $d=q("SELECT * FROM users WHERE id=?",'i',$id)->fetch_assoc(); if(!$d){ header('Location: users.php'); exit; } }
function jmlAdmin(){ return (int)q("SELECT COUNT(*) FROM users WHERE role='admin' AND aktif=1")->fetch_row()[0]; }
function cek_user($n,$pw){
  if($n['nama']===''||mb_strlen($n['nama'])>100) return 'Nama wajib diisi (maksimal 100 karakter).';
  if(mb_strlen($n['nip'])>30) return 'NIP maksimal 30 karakter.';
  if(mb_strlen($n['jabatan'])>100) return 'Jabatan maksimal 100 karakter.';
  if(!in_array($n['kategori'],['Pendidik','Kependidikan'],true)) return 'Kategori tidak valid.';
  if(!in_array($n['role'],['gtk','admin','atasan'],true)) return 'Hak akses tidak valid.';
  if(!preg_match('/^[A-Za-z0-9._-]{3,50}$/',$n['username'])) return 'Username 3–50 karakter: huruf, angka, titik, strip, atau garis bawah.';
  if($pw!==''&&strlen($pw)<8) return 'Password minimal 8 karakter.';
  return '';
}
$err=''; $ok=isset($_GET['ok'])?'Tersimpan.':''; $lewati=[];
if($_SERVER['REQUEST_METHOD']=='POST'){
  $f=$_POST;
  if(isset($f['hapus'])||isset($f['toggle'])){
    $hid=(int)($f['hapus']??$f['toggle']);
    $t=q("SELECT nama,role,aktif FROM users WHERE id=?",'i',$hid)->fetch_assoc();
    if(!$t){}
    elseif($hid==me()['id']) $err='Anda tidak dapat mengubah status atau menghapus akun sendiri.';
    elseif($t['role']=='admin' && $t['aktif'] && jmlAdmin()<=1) $err='Admin aktif terakhir tidak dapat dinonaktifkan atau dihapus.';
    elseif(isset($f['hapus'])){
      $nj=(int)q("SELECT COUNT(*) FROM jurnal WHERE user_id=?",'i',$hid)->fetch_row()[0];
      if($nj>0) $err='Pengguna ini memiliki '.$nj.' jurnal. Nonaktifkan saja agar arsip jurnalnya tetap aman.';
      else { q("DELETE FROM users WHERE id=?",'i',$hid); audit('pengguna_hapus',$t['nama']); header('Location: users.php?ok=1'); exit; }
    } else {
      $baru=$t['aktif']?0:1; q("UPDATE users SET aktif=? WHERE id=?",'ii',$baru,$hid);
      audit($baru?'pengguna_aktif':'pengguna_nonaktif',$t['nama']); header('Location: users.php?ok=1'); exit;
    }
  } elseif(isset($f['impor'])){
    $fl=$_FILES['csv']??null;
    if(!$fl||$fl['error']!==UPLOAD_ERR_OK||!is_uploaded_file($fl['tmp_name'])) $err='Pilih file CSV terlebih dahulu.';
    elseif($fl['size']>204800) $err='Ukuran file maksimal 200 KB.';
    else {
      $h=fopen($fl['tmp_name'],'r'); $first=(string)fgets($h); rewind($h);
      $delim=substr_count($first,';')>=substr_count($first,',')?';':',';
      $baris=0; $sukses=0;
      while(($r=fgetcsv($h,0,$delim,'"',''))!==false){
        $baris++;
        if($baris==1) $r[0]=preg_replace('/^\xEF\xBB\xBF/','',(string)($r[0]??''));
        if(count($r)==1&&trim((string)$r[0])==='') continue;
        if($baris==1&&strtolower(trim((string)$r[0]))==='nama') continue;
        if($baris>501){ $lewati[]='Baris di atas 500 diabaikan.'; break; }
        $kt=(string)($r[3]??''); $pr=strtolower(trim((string)($r[5]??'')));
        $n=['nama'=>trim((string)($r[0]??'')),'nip'=>trim((string)($r[1]??'')),'jabatan'=>trim((string)($r[2]??'')),
            'kategori'=>(stripos($kt,'kependidikan')!==false||stripos($kt,'tendik')!==false)?'Kependidikan':'Pendidik',
            'username'=>trim((string)($r[4]??'')),'role'=>in_array($pr,['gtk','atasan'],true)?$pr:'gtk'];
        $m=cek_user($n,'');
        if($m!==''){ $lewati[]='Baris '.$baris.': '.$m; continue; }
        q("INSERT INTO users(nama,nip,jabatan,kategori,username,password,role,must_change) VALUES(?,?,?,?,?,?,?,1)",'sssssss',$n['nama'],$n['nip'],$n['jabatan'],$n['kategori'],$n['username'],password_hash('123456',PASSWORD_DEFAULT),$n['role']);
        if(dup()) $lewati[]='Baris '.$baris.': username "'.$n['username'].'" sudah dipakai.'; else $sukses++;
      }
      fclose($h);
      audit('pengguna_impor',$sukses.' ditambahkan, '.count($lewati).' dilewati');
      $ok='Impor selesai: '.$sukses.' pengguna ditambahkan, '.count($lewati).' baris dilewati. Password awal 123456 (wajib diganti saat login pertama).';
    }
  } else {
    $n=['nama'=>trim((string)($f['nama']??'')),'nip'=>trim((string)($f['nip']??'')),'jabatan'=>trim((string)($f['jabatan']??'')),
        'kategori'=>(string)($f['kategori']??''),'username'=>trim((string)($f['username']??'')),'role'=>(string)($f['role']??'')];
    $pw=(string)($f['password']??'');
    $err=cek_user($n,$pw);
    if($err===''&&$id && $d['role']=='admin' && $n['role']!='admin' && jmlAdmin()<=1) $err='Admin terakhir tidak boleh diturunkan hak aksesnya.';
    if(!$err){
      if($id){
        q("UPDATE users SET nama=?,nip=?,jabatan=?,kategori=?,username=?,role=? WHERE id=?",'ssssssi',$n['nama'],$n['nip'],$n['jabatan'],$n['kategori'],$n['username'],$n['role'],$id);
        if(dup()) $err='Username sudah dipakai pengguna lain.';
        elseif($pw!==''){ $mc=($id==me()['id'])?0:1; q("UPDATE users SET password=?,must_change=? WHERE id=?",'sii',password_hash($pw,PASSWORD_DEFAULT),$mc,$id); }
      } else {
        q("INSERT INTO users(nama,nip,jabatan,kategori,username,password,role,must_change) VALUES(?,?,?,?,?,?,?,1)",'sssssss',$n['nama'],$n['nip'],$n['jabatan'],$n['kategori'],$n['username'],password_hash($pw!==''?$pw:'123456',PASSWORD_DEFAULT),$n['role']);
        if(dup()) $err='Username sudah dipakai pengguna lain.';
      }
      if(!$err){ audit($id?'pengguna_ubah':'pengguna_tambah',$n['nama'].' ('.$n['username'].', '.$n['role'].')'); header('Location: users.php?ok=1'); exit; }
    }
    $d=array_merge($d,$n);
  }
}
head('Pengguna'); ?><h2>Data Guru &amp; Tendik</h2>
<form method="post" class="card form"><?=csrf_field()?><h3><?=$id?'Edit':'Tambah'?> Pengguna</h3>
<?php if($err) echo '<div class="err">'.e($err).'</div>'; if($ok) echo '<div class="ok">'.e($ok).'</div>'; if($lewati){ echo '<div class="err">'.implode('<br>',array_map('e',array_slice($lewati,0,20))).(count($lewati)>20?'<br>…dan '.(count($lewati)-20).' lainnya':'').'</div>'; } ?>
<div class="row"><label>Nama<input name="nama" maxlength="100" value="<?=e($d['nama'])?>" required></label><label>NIP<input name="nip" maxlength="30" value="<?=e($d['nip'])?>"></label></div>
<div class="row"><label>Jabatan<input name="jabatan" maxlength="100" value="<?=e($d['jabatan'])?>" placeholder="Guru Mapel / Staf TU"></label>
<label>Kategori<select name="kategori"><?php foreach(['Pendidik','Kependidikan'] as $k) echo "<option".($d['kategori']==$k?' selected':'').">$k</option>"; ?></select></label></div>
<div class="row"><label>Username<input name="username" maxlength="50" value="<?=e($d['username'])?>" required></label>
<label>Password<input name="password" autocomplete="new-password" placeholder="<?=$id?'kosongkan jika tidak diubah':'default 123456'?>"></label>
<label>Hak Akses<select name="role"><option value="gtk"<?=$d['role']=='gtk'?' selected':''?>>GTK</option><option value="admin"<?=$d['role']=='admin'?' selected':''?>>Admin</option><option value="atasan"<?=$d['role']=='atasan'?' selected':''?>>Atasan</option></select></label></div>
<small>Pengguna baru atau yang password-nya direset wajib menggantinya saat login berikutnya. Password minimal 8 karakter.</small><br><br>
<button>Simpan</button> <?php if($id) echo '<a class="btn gray" href="users.php">Batal</a>'; ?></form>

<form method="post" enctype="multipart/form-data" class="card form"><?=csrf_field()?><h3>Impor Pengguna dari CSV</h3>
<p class="muted">Kolom: nama; nip; jabatan; kategori (Pendidik/Kependidikan); username; peran (gtk/atasan, boleh kosong). Maksimal 500 baris. <a href="?template=1">Unduh templat</a></p>
<label>File CSV<input type="file" name="csv" accept=".csv,text/csv" required></label>
<button name="impor" value="1">Impor</button></form>

<div class="card"><table><tr><th>Nama</th><th>NIP</th><th>Jabatan</th><th>Kategori</th><th>Username</th><th>Status</th><th>Jurnal</th><th></th></tr>
<?php foreach(q("SELECT u.*,(SELECT COUNT(*) FROM jurnal j WHERE j.user_id=u.id) nj FROM users u ORDER BY u.aktif DESC,u.nama") as $r): $diri=$r['id']==me()['id']; ?>
<tr><td><?=e($r['nama'])?></td><td><?=e($r['nip'])?></td><td><?=e($r['jabatan'])?></td><td><?=e($r['kategori'])?></td><td><?=e($r['username'])?> (<?=e($r['role'])?>)</td>
<td><?=$r['aktif']?'<span class="bd c-lime">Aktif</span>':'<span class="bd c-red">Nonaktif</span>'?></td><td class="c"><?=(int)$r['nj']?></td>
<td class="aksi"><a href="?edit=<?=(int)$r['id']?>">Edit</a>
<?php if(!$diri): ?><form method="post"><?=csrf_field()?><button name="toggle" value="<?=(int)$r['id']?>" class="gray"><?=$r['aktif']?'Nonaktifkan':'Aktifkan'?></button></form>
<?php if((int)$r['nj']==0): ?><form method="post" onsubmit="return confirm('Hapus pengguna ini?')"><?=csrf_field()?><button name="hapus" value="<?=(int)$r['id']?>" class="del">Hapus</button></form><?php endif; endif; ?></td></tr><?php endforeach; ?></table></div><?php foot();
