<?php require 'config.php'; need(true);
$hal=max(1,(int)($_GET['hal']??1)); $per=50;
$total=(int)q("SELECT COUNT(*) FROM audit")->fetch_row()[0];
$hal=min($hal,max(1,(int)ceil($total/$per))); $off=($hal-1)*$per;
$rows=q("SELECT * FROM audit ORDER BY id DESC LIMIT $per OFFSET $off");
$lb=['jurnal_ubah'=>'Ubah jurnal','jurnal_hapus'=>'Hapus jurnal','pengguna_tambah'=>'Tambah pengguna','pengguna_ubah'=>'Ubah pengguna','pengguna_hapus'=>'Hapus pengguna','pengguna_aktif'=>'Aktifkan pengguna','pengguna_nonaktif'=>'Nonaktifkan pengguna','pengguna_impor'=>'Impor pengguna','pengaturan_ubah'=>'Ubah pengaturan','libur_tambah'=>'Tambah libur','libur_hapus'=>'Hapus libur','periode_kunci'=>'Kunci periode','periode_buka'=>'Buka kunci periode'];
head('Riwayat'); ?><h2>Riwayat Perubahan</h2>
<p class="muted">Mencatat perubahan/penghapusan jurnal serta perubahan pengguna dan pengaturan.</p>
<div class="card"><table><tr><th>Waktu</th><th>Oleh</th><th>Aksi</th><th>Keterangan</th></tr>
<?php $n=0; foreach($rows as $r): $n++; ?><tr><td><?=e(date('d/m/Y H:i',strtotime($r['waktu'])))?></td><td><?=e($r['nama'])?></td><td><?=e($lb[$r['aksi']]??$r['aksi'])?></td><td><?=e($r['detail'])?></td></tr>
<?php endforeach; if(!$n) echo '<tr><td colspan="4" class="c">Belum ada riwayat.</td></tr>'; ?></table></div>
<?=pager($total,$per,$hal,[])?><?php foot();
