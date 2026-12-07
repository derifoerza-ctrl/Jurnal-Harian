<?php require 'config.php'; need();
$err=$ok=''; $wajib=(bool)me()['must_change'];
if($_SERVER['REQUEST_METHOD']=='POST'){
  $lama=(string)($_POST['lama']??''); $baru=(string)($_POST['baru']??''); $ulang=(string)($_POST['ulang']??'');
  $h=q("SELECT password FROM users WHERE id=?",'i',me()['id'])->fetch_row()[0];
  if(!password_verify($lama,$h)) $err='Password lama salah.';
  elseif(strlen($baru)<8) $err='Password baru minimal 8 karakter.';
  elseif($baru===$lama) $err='Password baru harus berbeda dari password lama.';
  elseif(in_array(strtolower($baru),LEMAH,true)||strtolower($baru)===strtolower(me()['username'])) $err='Password terlalu mudah ditebak. Gunakan yang lain.';
  elseif($baru!==$ulang) $err='Konfirmasi password tidak cocok.';
  else {
    q("UPDATE users SET password=?,must_change=0 WHERE id=?",'si',password_hash($baru,PASSWORD_DEFAULT),me()['id']);
    session_regenerate_id(true);
    if($wajib){ header('Location: dashboard.php'); exit; }
    $ok='Password berhasil diganti.';
  }
}
head('Ganti Password'); ?><h2>Ganti Password</h2>
<form method="post" class="card form"><?=csrf_field()?>
<?php if($wajib) echo '<div class="err">Anda masih memakai password bawaan. Silakan buat password baru sebelum melanjutkan.</div>';
if($err) echo '<div class="err">'.e($err).'</div>'; if($ok) echo '<div class="ok">'.e($ok).'</div>'; ?>
<label>Password Lama<input type="password" name="lama" required autocomplete="current-password"></label>
<label>Password Baru (min. 8 karakter)<input type="password" name="baru" required autocomplete="new-password"></label>
<label>Ulangi Password Baru<input type="password" name="ulang" required autocomplete="new-password"></label>
<button>Simpan</button></form><?php foot();
