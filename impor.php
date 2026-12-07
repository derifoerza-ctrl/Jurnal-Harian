<?php require 'config.php'; need();
if(me()['role']=='atasan') exit('Akses ditolak');
const MAX_BARIS=500; const MAX_UKURAN=2097152; // 500 baris, 2 MB
$pemilik=(int)me()['id'];

if(isset($_GET['template'])) csv_out('templat-jurnal.csv',[
  ['Tanggal','Kategori','Kegiatan','Hasil','Keterangan'],
  [date('Y-m-01'),'Mengajar','Mengajar Matematika kelas X TKJ','Materi tersampaikan',''],
  [date('Y-m-01'),'Perencanaan & Administrasi','Menyusun modul ajar','Modul ajar 1 bab','']]);

/* ================= PEMBACA FILE ================= */
function norm($s){ return preg_replace('/[^a-z]/','',strtolower((string)$s)); }

// Mengenali baris judul kolom. Mengembalikan peta kolom ['tanggal'=>idx,...] atau null.
function peta_header($cells){
  $m=[];
  foreach($cells as $i=>$c){
    $h=norm($c); if($h==='') continue;
    if(preg_match('/^(no|nomor|nama|nip|hari|durasi.*)$/',$h)) continue;
    $f=null;
    if(strpos($h,'mulai')!==false) $f='mulai';
    elseif(strpos($h,'selesai')!==false||strpos($h,'akhir')!==false) $f='selesai';
    elseif(strpos($h,'kegiatan')!==false||strpos($h,'uraian')!==false||strpos($h,'aktivitas')!==false||strpos($h,'deskripsi')!==false) $f='kegiatan';
    elseif(strpos($h,'tanggal')!==false||$h==='tgl') $f='tanggal';
    elseif(strpos($h,'waktu')!==false||strpos($h,'jam')!==false||strpos($h,'pukul')!==false) $f='waktu';
    elseif(strpos($h,'hasil')!==false||strpos($h,'output')!==false||strpos($h,'luaran')!==false) $f='hasil';
    elseif(strpos($h,'ket')===0) $f='keterangan';
    elseif(strpos($h,'kategori')!==false||strpos($h,'jenis')!==false) $f='kategori';
    if($f!==null&&!isset($m[$f])) $m[$f]=$i;
  }
  return (isset($m['tanggal'])&&isset($m['kegiatan']))?$m:null;
}
function bln_no($s){
  static $m=['jan'=>1,'feb'=>2,'mar'=>3,'apr'=>4,'mei'=>5,'may'=>5,'jun'=>6,'jul'=>7,'agu'=>8,'agt'=>8,'aug'=>8,'sep'=>9,'okt'=>10,'oct'=>10,'nov'=>11,'des'=>12,'dec'=>12];
  return $m[substr(strtolower($s),0,3)]??0;
}
// Tanggal: 2026-11-20, 20/11/2026, 20-11-26, "Jumat, 20 November 2026", atau angka tanggal Excel.
function p_tgl($s){
  $s=trim((string)$s); if($s==='') return '';
  if(preg_match('/^\d{5}(\.\d+)?$/',$s)){ $n=(int)$s; return ($n>=30000&&$n<=80000)?gmdate('Y-m-d',($n-25569)*86400):''; }
  if(preg_match('/(\d{4})-(\d{1,2})-(\d{1,2})/',$s,$m)){ $y=(int)$m[1]; $mo=(int)$m[2]; $d=(int)$m[3]; }
  elseif(preg_match('/(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{2,4})/',$s,$m)){ $d=(int)$m[1]; $mo=(int)$m[2]; $y=(int)$m[3]; }
  elseif(preg_match('/(\d{1,2})\s*([A-Za-z]{3,})\.?,?\s*(\d{2,4})/',$s,$m)&&bln_no($m[2])){ $d=(int)$m[1]; $mo=bln_no($m[2]); $y=(int)$m[3]; }
  else return '';
  if($y<100) $y+=2000;
  return checkdate($mo,$d,$y)?sprintf('%04d-%02d-%02d',$y,$mo,$d):'';
}
// Jam: "07:30", "07.30 - 15.30 WIB", atau pecahan hari Excel (0.3125). Mengembalikan daftar 'HH:MM'.
function p_jam($s){
  $s=trim((string)$s); if($s==='') return [];
  if(preg_match('/^0?\.\d+$/',$s)){ $mm=(int)round((float)$s*1440); return [sprintf('%02d:%02d',intdiv($mm,60)%24,$mm%60)]; }
  $o=[];
  if(preg_match_all('/(?<!\d)([01]?\d|2[0-3])\s*[:.]\s*([0-5]\d)(?!\d)/',$s,$m,PREG_SET_ORDER)) foreach($m as $x) $o[]=sprintf('%02d:%s',$x[1],$x[2]);
  return $o;
}
function p_kat($v,$keg){
  $v=trim((string)$v);
  if($v!==''){ foreach(KATEGORI as $k){ if(strcasecmp($k,$v)===0||strcasecmp(str_replace(' ','',$k),str_replace(' ','',$v))===0||(strlen($v)>=5&&stripos($k,$v)===0)) return $k; } }
  $t=strtolower($keg);
  foreach([['/mengajar|pembelajaran|praktik|kbm|tatap muka/','Mengajar'],
           ['/penilaian|ujian|ulangan|remedial|koreksi|evaluasi|asesmen|nilai/','Penilaian & Evaluasi'],
           ['/rpp|modul ajar|perangkat|administrasi|perencanaan|rencana|laporan|arsip/','Perencanaan & Administrasi'],
           ['/bimbing|konseling|pendampingan|pkl|prakerin/','Pembimbingan'],
           ['/rapat|koordinasi|briefing|sosialisasi|upacara/','Rapat & Koordinasi'],
           ['/diklat|pelatihan|workshop|webinar|seminar|bimtek|pengembangan/','Pengembangan Diri'],
           ['/wali kelas|piket|pembina|ekstrakurikuler|panitia|tugas tambahan/','Tugas Tambahan']] as $x) if(preg_match($x[0],$t)) return $x[1];
  return 'Lainnya';
}

function buka_zip($path){
  if(!class_exists('ZipArchive')) throw new Exception('Ekstensi PHP "zip" belum aktif. Buka php.ini, hapus titik koma di depan extension=zip, lalu restart Apache.');
  $z=new ZipArchive;
  if($z->open($path)!==true) throw new Exception('File tidak dapat dibuka. Pastikan formatnya .docx atau .xlsx yang valid.');
  return $z;
}
function baca_bagian($z,$nama){
  $st=$z->statName($nama); if(!$st) return false;
  if($st['size']>20000000) throw new Exception('Isi file terlalu besar.');
  return $z->getFromName($nama);
}
function muat_xml($xml){
  $dom=new DOMDocument;
  if(!@$dom->loadXML($xml,LIBXML_NONET)) throw new Exception('Isi file rusak dan tidak dapat dibaca.');
  return $dom;
}

// Word: ambil semua tabel (tabel di dalam tabel diabaikan). Hasil: [tabel][baris][kolom] = teks.
function baca_docx($path){
  $z=buka_zip($path); $xml=baca_bagian($z,'word/document.xml'); $z->close();
  if($xml===false) throw new Exception('Ini bukan file Word (.docx) yang valid. Jika berformat .doc lama, simpan ulang sebagai .docx.');
  $x=new DOMXPath(muat_xml($xml)); $x->registerNamespace('w','http://schemas.openxmlformats.org/wordprocessingml/2006/main');
  $out=[];
  foreach($x->query('//w:tbl[not(ancestor::w:tbl)]') as $tbl){
    $tb=[];
    foreach($x->query('./w:tr',$tbl) as $tr){
      $row=[];
      foreach($x->query('./w:tc',$tr) as $tc){
        $ps=[];
        foreach($x->query('./w:p',$tc) as $p){
          $t='';
          foreach($x->query('.//w:r/w:t|.//w:r/w:tab|.//w:r/w:br',$p) as $n){
            $t.=$n->localName=='t'?$n->nodeValue:($n->localName=='tab'?' ':"\n");
          }
          $ps[]=trim($t);
        }
        $row[]=trim(implode("\n",$ps));
      }
      $tb[]=$row;
    }
    $out[]=$tb;
  }
  return $out;
}

function kol_idx($ref){ if(!preg_match('/^([A-Z]+)/',$ref,$m)) return 0; $n=0; foreach(str_split($m[1]) as $ch) $n=$n*26+ord($ch)-64; return $n-1; }
// Excel: lembar pertama.
function baca_xlsx($path){
  $z=buka_zip($path); $ns='http://schemas.openxmlformats.org/spreadsheetml/2006/main';
  $ss=[]; $s=baca_bagian($z,'xl/sharedStrings.xml');
  if($s!==false){ $x=new DOMXPath(muat_xml($s)); $x->registerNamespace('m',$ns);
    foreach($x->query('//m:si') as $si){ $t=''; foreach($x->query('.//m:t',$si) as $n) $t.=$n->nodeValue; $ss[]=$t; } }
  $nama=null; $daftar=[];
  for($i=0;$i<$z->numFiles;$i++){ $n=$z->getNameIndex($i); if(preg_match('#^xl/worksheets/sheet\d+\.xml$#',$n)) $daftar[]=$n; }
  natsort($daftar); $nama=reset($daftar);
  if(!$nama){ $z->close(); throw new Exception('Ini bukan file Excel (.xlsx) yang valid.'); }
  $xml=baca_bagian($z,$nama); $z->close();
  $x=new DOMXPath(muat_xml($xml)); $x->registerNamespace('m',$ns);
  $tb=[];
  foreach($x->query('//m:sheetData/m:row') as $tr){
    $row=[]; $maks=-1;
    foreach($x->query('./m:c',$tr) as $c){
      $i=kol_idx($c->getAttribute('r')); $t=$c->getAttribute('t'); $v='';
      $vn=$x->query('./m:v',$c)->item(0);
      if($t=='inlineStr'){ foreach($x->query('.//m:t',$c) as $n) $v.=$n->nodeValue; }
      elseif($vn){ $v=($t=='s')?($ss[(int)$vn->nodeValue]??''):$vn->nodeValue; }
      $row[$i]=trim($v); if($i>$maks) $maks=$i;
    }
    $r=[]; for($i=0;$i<=$maks;$i++) $r[]=$row[$i]??'';
    $tb[]=$r;
  }
  return [$tb];
}
function baca_csv($path){
  $c=(string)file_get_contents($path); $c=preg_replace('/^\xEF\xBB\xBF/','',$c);
  if(!mb_check_encoding($c,'UTF-8')) $c=mb_convert_encoding($c,'UTF-8','Windows-1252');
  $first=(string)strtok($c,"\n"); $best=';'; $bn=-1;
  foreach([';',',',"\t"] as $d){ $n=substr_count($first,$d); if($n>$bn){ $bn=$n; $best=$d; } }
  $h=fopen('php://temp','r+'); fwrite($h,$c); rewind($h); $tb=[];
  while(($r=fgetcsv($h,0,$best))!==false){ if(count($r)==1&&trim((string)$r[0])==='') continue; $tb[]=array_map('trim',array_map('strval',$r)); }
  fclose($h);
  return [$tb];
}

// Mengubah tabel hasil baca menjadi daftar baris kegiatan.
function susun_baris($tables){
  $out=[]; $peta=null; $tglAkhir=''; $adaWaktu=false;
  foreach($tables as $rows){
    $mulai=0; $p=null;
    foreach($rows as $i=>$c){ if($i>=10) break; $p=peta_header($c); if($p){ $peta=$p; $mulai=$i+1; break; } }
    if(!$p&&!$peta){ // tanpa judul kolom: anggap format cetak aplikasi (No, Tanggal, Waktu, Uraian, Hasil, Ket.)
      $a=$rows[0]??[];
      if(count($a)>=5&&preg_match('/^\d+\.?$/',trim((string)($a[0]??'')))) $peta=['tanggal'=>1,'waktu'=>2,'kegiatan'=>3,'hasil'=>4,'keterangan'=>5];
      else continue;
    }
    if(isset($peta['mulai'])||isset($peta['selesai'])||isset($peta['waktu'])) $adaWaktu=true;
    for($i=$mulai;$i<count($rows);$i++){
      $c=$rows[$i]; if(peta_header($c)) continue; // judul yang berulang di tiap halaman
      $g=function($f) use($c,$peta){ return isset($peta[$f])?trim((string)($c[$peta[$f]]??'')):''; };
      $tRaw=$g('tanggal'); $keg=$g('kegiatan');
      if($keg===''&&$tRaw==='') continue;
      if($tRaw===''){ $tgl=$tglAkhir; } else { $tgl=p_tgl($tRaw); if($tgl!=='') $tglAkhir=$tgl; } // sel tanggal yang digabung
      $a=$b='';
      if(isset($peta['mulai'])||isset($peta['selesai'])){ $x=p_jam($g('mulai')); $y=p_jam($g('selesai')); $a=$x[0]??''; $b=$y[0]??''; }
      if(($a===''||$b==='')&&isset($peta['waktu'])){ $w=p_jam($g('waktu')); if($a==='') $a=$w[0]??''; if($b==='') $b=$w[1]??''; }
      $out[]=['ok'=>1,'tanggal'=>$tgl,'mulai'=>$a,'selesai'=>$b,'kategori'=>p_kat($g('kategori'),$keg),
              'kegiatan'=>$keg,'hasil'=>$g('hasil'),'keterangan'=>$g('keterangan'),'asal'=>($tgl===''?mb_substr($tRaw,0,60):'')];
    }
  }
  // Jam selalu mengikuti jam kerja yang diatur admin (isi kolom jam di file diabaikan).
  $jk=jam_kerja(); foreach($out as $i=>$r){ $out[$i]['mulai']=$jk['mulai']; $out[$i]['selesai']=$jk['selesai']; }
  return $out;
}

/* ================= VALIDASI (sama dengan form Tambah Kegiatan) ================= */
function bersih($d){
  $s=function($k,$n) use($d){ return mb_substr(trim((string)($d[$k]??'')),0,$n); };
  $kt=$s('kategori',40); if(!in_array($kt,KATEGORI,true)) $kt='Lainnya';
  return ['ok'=>!empty($d['ok'])?1:0,'tanggal'=>$s('tanggal',10),'mulai'=>$s('mulai',5),'selesai'=>$s('selesai',5),'kategori'=>$kt,
          'kegiatan'=>$s('kegiatan',2100),'hasil'=>$s('hasil',300),'keterangan'=>$s('keterangan',300),'asal'=>$s('asal',60)];
}
function cek_baris($f,$pemilik,&$batch){
  $re='/^([01]\d|2[0-3]):[0-5]\d$/';
  if(valid_tgl($f['tanggal'],'')==='') return 'Tanggal tidak terbaca'.($f['asal']!==''?' ("'.$f['asal'].'")':'').'. Isi manual.';
  if($f['tanggal']>date('Y-m-d')) return 'Tanggal tidak boleh melebihi hari ini.';
  if($f['kegiatan']==='') return 'Uraian kegiatan wajib diisi.';
  if(mb_strlen($f['kegiatan'])>2000) return 'Uraian maksimal 2000 karakter (saat ini '.mb_strlen($f['kegiatan']).').';
  if(mb_strlen($f['hasil'])>255||mb_strlen($f['keterangan'])>255) return 'Hasil dan Keterangan maksimal 255 karakter.';
  $a=boleh_ubah(['user_id'=>$pemilik,'tanggal'=>$f['tanggal']]); if($a!=='') return $a;
  $kk=$f['tanggal'].'|'.mb_strtolower($f['kegiatan']);
  if(isset($batch[$kk])) return 'Sama dengan baris lain di file ini.';
  $b=q("SELECT 1 FROM jurnal WHERE user_id=? AND tanggal=? AND kegiatan=? LIMIT 1",'iss',$pemilik,$f['tanggal'],$f['kegiatan'])->fetch_row();
  if($b) return 'Kegiatan yang sama sudah ada pada tanggal ini.';
  $batch[$kk]=1;
  return '';
}

/* ================= PROSES ================= */
$err=''; $rows=null; $errs=[]; $nama='';
if($_SERVER['REQUEST_METHOD']=='POST'){
  if(isset($_POST['simpan'])){
    $nama=mb_substr((string)($_POST['nama']??''),0,100);
    $data=json_decode((string)($_POST['data']??''),true);
    if(!is_array($data)||!$data) $err='Data tidak terbaca. Silakan unggah file lagi.';
    elseif(count($data)>MAX_BARIS) $err='Maksimal '.MAX_BARIS.' baris per impor.';
    else {
      $rows=[]; $jk=jam_kerja(); foreach($data as $d){ if(is_array($d)){ $b2=bersih($d); $b2['mulai']=$jk['mulai']; $b2['selesai']=$jk['selesai']; $rows[]=$b2; } }
      $batch=[]; $jml=0;
      foreach($rows as $i=>$r){ if(!$r['ok']) continue; $jml++; $m=cek_baris($r,$pemilik,$batch); if($m!=='') $errs[$i]=$m; }
      if(!$jml) $err='Tidak ada baris yang dicentang.';
      elseif($errs) $err=count($errs).' baris bermasalah (berwarna merah). Perbaiki isinya atau hilangkan centangnya, lalu simpan lagi. Belum ada data yang tersimpan.';
      else {
        $db->begin_transaction(); $tgls=[];
        foreach($rows as $r){ if(!$r['ok']) continue; $tgls[]=$r['tanggal'];
          q("INSERT INTO jurnal(user_id,tanggal,jam_mulai,jam_selesai,kegiatan,hasil,keterangan,kategori) VALUES(?,?,?,?,?,?,?,?)",'isssssss',$pemilik,$r['tanggal'],$r['mulai'],$r['selesai'],$r['kegiatan'],$r['hasil'],$r['keterangan'],$r['kategori']); }
        $db->commit();
        sort($tgls);
        audit('jurnal_impor',$jml.' kegiatan dari file "'.$nama.'" ('.$tgls[0].' s.d. '.$tgls[count($tgls)-1].')');
        flash('ok',$jml.' kegiatan berhasil diimpor.');
        header('Location: jurnal.php?bulan='.substr($tgls[0],0,7)); exit;
      }
    }
  } else {
    $fl=$_FILES['berkas']??null;
    if(!$fl||$fl['error']!==UPLOAD_ERR_OK||!is_uploaded_file($fl['tmp_name'])) $err='Pilih file terlebih dahulu (maksimal 2 MB).';
    elseif($fl['size']>MAX_UKURAN) $err='Ukuran file maksimal 2 MB.';
    else {
      $ext=strtolower(pathinfo($fl['name'],PATHINFO_EXTENSION)); $nama=mb_substr(basename($fl['name']),0,100);
      try{
        if($ext=='doc'||$ext=='xls') throw new Exception('Format lama (.'.$ext.') tidak didukung. Buka di '.($ext=='doc'?'Word':'Excel').', lalu Simpan Sebagai .'.$ext.'x.');
        if($ext=='docx') $tb=baca_docx($fl['tmp_name']);
        elseif($ext=='xlsx') $tb=baca_xlsx($fl['tmp_name']);
        elseif($ext=='csv') $tb=baca_csv($fl['tmp_name']);
        else throw new Exception('Format file tidak didukung. Gunakan .docx, .xlsx, atau .csv.');
        $rows=susun_baris($tb);
        if(!$rows) throw new Exception('Tidak ada kegiatan yang terbaca. Pastikan data berbentuk TABEL dengan judul kolom Tanggal dan Uraian Kegiatan.');
        if(count($rows)>MAX_BARIS) throw new Exception('Terbaca '.count($rows).' baris; maksimal '.MAX_BARIS.' per impor. Pecah file menjadi beberapa bagian.');
        $batch=[];
        foreach($rows as $i=>$r){ $m=cek_baris($r,$pemilik,$batch); if($m!==''){ $errs[$i]=$m; $rows[$i]['ok']=0; } }
      } catch(Exception $x){ $err=$x->getMessage(); $rows=null; }
    }
  }
}

head('Impor Jurnal'); ?>
<h2>Impor Jurnal Kegiatan</h2>
<?php if($err) echo '<div class="err">'.e($err).'</div>'; ?>

<?php if($rows===null): ?>
<form method="post" enctype="multipart/form-data" class="card form"><?=csrf_field()?>
<h3>Unggah File</h3>
<label>File jurnal (.docx, .xlsx, atau .csv, maksimal 2 MB)<input type="file" name="berkas" accept=".docx,.xlsx,.csv" required></label>
<button>Baca &amp; Pratinjau</button> <a class="btn gray" href="jurnal.php">Kembali</a>
<p class="muted">Data belum tersimpan sampai Anda menekan Simpan di halaman pratinjau. Di pratinjau, setiap baris masih bisa diedit atau dibuang.</p>
</form>
<div class="card">
<h3>Format yang dibaca</h3>
<p>Data harus berupa <b>tabel</b> (di Word, Excel, atau CSV) dengan baris judul kolom. Urutan kolom bebas, nama judul dikenali otomatis:</p>
<table><tr><th>Kolom</th><th>Judul yang dikenali</th><th>Contoh isi</th></tr>
<tr><td>Tanggal (wajib)</td><td>Tanggal, Tgl, Hari/Tanggal</td><td>2026-11-20, 20/11/2026, Jumat, 20 November 2026</td></tr>
<tr><td>Uraian (wajib)</td><td>Kegiatan, Uraian Kegiatan, Aktivitas</td><td>Mengajar Matematika kelas X</td></tr>
<tr><td>Hasil</td><td>Hasil, Output</td><td>Materi tersampaikan</td></tr>
<tr><td>Keterangan</td><td>Keterangan, Ket.</td><td></td></tr>
<tr><td>Kategori</td><td>Kategori, Jenis</td><td>Mengajar. Jika kosong, ditebak dari uraian dan bisa diubah di pratinjau.</td></tr></table>
<p class="muted">Jam tidak perlu ada di file: semua jurnal otomatis memakai jam kerja yang diatur admin di menu Pengaturan. Kolom No, Nama, Durasi, dan Jam diabaikan. File hasil <b>Ekspor CSV</b> dan tabel dari halaman <b>Cetak</b> aplikasi ini juga bisa dibaca. Sel tanggal yang digabung di Word dibaca berlaku untuk baris di bawahnya. Format .doc dan .xls lama harus disimpan ulang sebagai .docx / .xlsx.</p>
<p><a class="btn" href="assets/templat-jurnal.docx">⬇ Templat Word</a> <a class="btn gray" href="?template=1">⬇ Templat CSV</a></p>
</div>

<?php else: $bad=count($errs); ?>
<form method="post" class="card" id="fimp"><?=csrf_field()?>
<input type="hidden" name="simpan" value="1"><input type="hidden" name="nama" value="<?=e($nama)?>"><input type="hidden" name="data" id="data">
<h3>Pratinjau: <?=e($nama)?></h3>
<p class="muted"><?=count($rows)?> baris terbaca<?=$bad?', <b style="color:#ffc9c9">'.$bad.' perlu diperbaiki</b> (merah)':', semuanya valid'?>. Baris bercentang akan disimpan sebagai jurnal Anda. Periksa dan edit bila perlu.</p>
<table class="imp"><tr><th><input type="checkbox" id="semua" title="Pilih semua" style="width:auto;margin:0"></th><th>No</th><th>Tanggal</th><th>Kategori</th><th>Uraian Kegiatan</th><th>Hasil</th><th>Ket.</th></tr>
<?php foreach($rows as $i=>$r): ?>
<tr data-r="1"<?=isset($errs[$i])?' class="bad"':''?>>
<td><input type="checkbox" data-f="ok" style="width:auto;margin:0"<?=$r['ok']?' checked':''?>></td><td><?=$i+1?></td>
<td><input type="date" data-f="tanggal" value="<?=e($r['tanggal'])?>"><input type="hidden" data-f="asal" value="<?=e($r['asal'])?>"><input type="hidden" data-f="mulai" value="<?=e($r['mulai'])?>"><input type="hidden" data-f="selesai" value="<?=e($r['selesai'])?>"></td>
<td><select data-f="kategori"><?php foreach(KATEGORI as $k) echo '<option'.($r['kategori']==$k?' selected':'').'>'.e($k).'</option>'; ?></select></td>
<td><textarea data-f="kegiatan" rows="2"><?=e($r['kegiatan'])?></textarea><?php if(isset($errs[$i])) echo '<small class="msg">⚠ '.e($errs[$i]).'</small>'; ?></td>
<td><input data-f="hasil" value="<?=e($r['hasil'])?>"></td><td><input data-f="keterangan" value="<?=e($r['keterangan'])?>"></td></tr>
<?php endforeach; ?></table><br>
<button>Simpan yang Dicentang</button> <a class="btn gray" href="impor.php">Batal</a>
</form>
<style>.imp td:nth-child(3) input{min-width:135px}.imp td:nth-child(4) select{min-width:150px}.imp td:nth-child(5){min-width:260px}.imp td:nth-child(6) input,.imp td:nth-child(7) input{min-width:130px}.imp tr.bad td{background:#4a1d22}.imp .msg{display:block;color:#ffc9c9;margin-top:4px}</style>
<script>
document.getElementById('semua').addEventListener('change',function(){var v=this.checked;document.querySelectorAll('#fimp [data-f=ok]').forEach(function(c){c.checked=v;});});
document.getElementById('fimp').addEventListener('submit',function(){
  var out=[];
  document.querySelectorAll('#fimp tr[data-r]').forEach(function(tr){
    var o={ok:tr.querySelector('[data-f=ok]').checked?1:0};
    ['tanggal','mulai','selesai','kategori','kegiatan','hasil','keterangan','asal'].forEach(function(k){o[k]=tr.querySelector('[data-f='+k+']').value;});
    out.push(o);
  });
  document.getElementById('data').value=JSON.stringify(out);
});
</script>
<?php endif; foot();
