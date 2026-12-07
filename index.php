<?php require 'config.php';
if(!empty($_SESSION['u'])){ header('Location: dashboard.php'); exit; }
// Instalasi baru: buat akun admin awal (wajib ganti password saat login pertama)
if(q("SELECT COUNT(*) FROM users")->fetch_row()[0]==0){
  q("INSERT INTO users(nama,jabatan,kategori,username,password,role,must_change) VALUES('Administrator','Admin','Kependidikan','admin',?,'admin',1)",'s',password_hash('admin123',PASSWORD_DEFAULT));
}
$err=isset($_GET['exp'])?'Sesi berakhir karena tidak ada aktivitas. Silakan masuk lagi.':'';
if($_SERVER['REQUEST_METHOD']=='POST'){
  csrf_check();
  $un=trim((string)($_POST['username']??'')); $pw=(string)($_POST['password']??'');
  $ip=(string)($_SERVER['REMOTE_ADDR']??'');
  // Pembatasan: 5x per (IP+username), 60x per IP (jaringan sekolah berbagi satu IP), 30x per username dari IP mana pun
  $g1=(int)q("SELECT COUNT(*) FROM login_gagal WHERE ip=? AND username=? AND waktu>(NOW()-INTERVAL 10 MINUTE)",'ss',$ip,$un)->fetch_row()[0];
  $g2=(int)q("SELECT COUNT(*) FROM login_gagal WHERE ip=? AND waktu>(NOW()-INTERVAL 10 MINUTE)",'s',$ip)->fetch_row()[0];
  $g3=(int)q("SELECT COUNT(*) FROM login_gagal WHERE username=? AND waktu>(NOW()-INTERVAL 10 MINUTE)",'s',$un)->fetch_row()[0];
  if($g1>=5||$g2>=60||$g3>=30) $err='Terlalu banyak percobaan gagal. Coba lagi dalam 10 menit.';
  else {
    $u=q("SELECT * FROM users WHERE username=?",'s',$un)->fetch_assoc();
    if($u && password_verify($pw,$u['password'])){
      if(!(int)$u['aktif']) $err='Akun Anda dinonaktifkan. Hubungi admin.';
      else {
        q("DELETE FROM login_gagal WHERE ip=? AND username=?",'ss',$ip,$un);
        if(in_array(strtolower($pw),LEMAH,true)){ $u['must_change']=1; q("UPDATE users SET must_change=1 WHERE id=?",'i',$u['id']); }
        unset($u['password']);
        session_regenerate_id(true);
        unset($_SESSION['csrf']);
        $_SESSION['u']=$u; $_SESSION['t']=time();
        header('Location: '.($u['must_change']?'password.php':'dashboard.php')); exit;
      }
    } else {
      q("INSERT INTO login_gagal(ip,username) VALUES(?,?)",'ss',$ip,mb_substr($un,0,50));
      q("DELETE FROM login_gagal WHERE waktu<(NOW()-INTERVAL 1 DAY)");
      $err='Username atau password salah.';
    }
  }
}
?><!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Login - Jurnal GTK</title><link rel="icon" href="assets/logo.png"><?=css()?></head>
<body class="login"><form method="post" class="card login-box"><?=csrf_field()?>
<img src="assets/logo.png" class="login-logo" alt="Logo"><h2>Jurnal Kegiatan Harian</h2><p>Guru &amp; Tenaga Kependidikan<br><b><?=e(SEKOLAH)?></b></p>
<?php if($err) echo '<div class="err">'.e($err).'</div>'; ?>
<label>Username<input name="username" required autofocus autocomplete="username"></label>
<label>Password<input type="password" name="password" required autocomplete="current-password"></label>
<button>Masuk</button></form></body></html>
