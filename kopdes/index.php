<?php
require 'config.php';

$q = fn($sql) => $pdo->query($sql)->fetchColumn();
$jmlAnggota   = $q("SELECT COUNT(*) FROM anggota");
$totalSimpan  = $q("SELECT COALESCE(SUM(Jumlah_Setor),0) FROM detail_transaksi_simpanan");
$pinjamAktif  = $q("SELECT COALESCE(SUM(Jumlah_Pinjaman),0) FROM pengajuan_pinjaman WHERE Status_Pinjaman='Aktif'");
$totalBayar   = $q("SELECT COALESCE(SUM(Jumlah_Bayar),0) FROM angsuran");
$omzet        = $q("SELECT COALESCE(SUM(Subtotal),0) FROM v_struk_belanja");
$jmlPending   = $q("SELECT COUNT(*) FROM pengajuan_pinjaman WHERE Status_Pinjaman='Pending'");

$simpananJenis = $pdo->query("
    SELECT js.Nama_Jenis, COALESCE(SUM(d.Jumlah_Setor),0) total
    FROM jenis_simpanan js LEFT JOIN detail_transaksi_simpanan d ON d.Kode_Jenis = js.Kode_Jenis
    GROUP BY js.Kode_Jenis, js.Nama_Jenis ORDER BY js.Kode_Jenis")->fetchAll();
$stokBarang = $pdo->query("SELECT * FROM barang_sembako ORDER BY Stok ASC LIMIT 5")->fetchAll();
$pinjamTerbaru = $pdo->query("
    SELECT pp.*, a.Nama_Anggota FROM pengajuan_pinjaman pp
    JOIN anggota a ON a.ID_Anggota = pp.ID_Anggota
    ORDER BY pp.Tgl_Pengajuan DESC, pp.No_Pinjaman DESC LIMIT 5")->fetchAll();

$title = 'Dashboard';
require 'header.php';
?>
<div class="grid">
  <div class="stat"><small>Jumlah Anggota</small><b><?= $jmlAnggota ?></b></div>
  <div class="stat"><small>Total Simpanan</small><b><?= rp($totalSimpan) ?></b></div>
  <div class="stat"><small>Pinjaman Aktif</small><b><?= rp($pinjamAktif) ?></b></div>
  <div class="stat"><small>Total Angsuran Masuk</small><b><?= rp($totalBayar) ?></b></div>
  <div class="stat"><small>Omzet Sembako</small><b><?= rp($omzet) ?></b></div>
  <div class="stat"><small>Pengajuan Pending</small><b><?= $jmlPending ?></b></div>
</div>

<div class="card">
  <h2>Simpanan per Jenis</h2>
  <table>
    <tr><th>Jenis</th><th class="r">Total</th></tr>
    <?php foreach ($simpananJenis as $r): ?>
      <tr><td><?= h($r['Nama_Jenis']) ?></td><td class="r"><?= rp($r['total']) ?></td></tr>
    <?php endforeach; ?>
  </table>
</div>

<div class="card">
  <h2>Pengajuan Pinjaman Terbaru</h2>
  <table>
    <tr><th>No</th><th>Tanggal</th><th>Anggota</th><th class="r">Jumlah</th><th>Status</th><th class="noprint"></th></tr>
    <?php foreach ($pinjamTerbaru as $r): ?>
      <tr>
        <td><?= h($r['No_Pinjaman']) ?></td><td><?= tgl($r['Tgl_Pengajuan']) ?></td>
        <td><?= h($r['Nama_Anggota']) ?></td><td class="r"><?= rp($r['Jumlah_Pinjaman']) ?></td>
        <td><span class="badge <?= h($r['Status_Pinjaman']) ?>"><?= h($r['Status_Pinjaman']) ?></span></td>
        <td class="noprint"><a class="btn sm sec" href="pinjaman.php?kartu=<?= urlencode($r['No_Pinjaman']) ?>">Kartu</a></td>
      </tr>
    <?php endforeach; ?>
  </table>
</div>

<div class="card">
  <h2>Stok Barang Paling Sedikit</h2>
  <table>
    <tr><th>Kode</th><th>Barang</th><th class="r">Harga</th><th class="r">Stok</th></tr>
    <?php foreach ($stokBarang as $r): ?>
      <tr><td><?= h($r['Kode_Barang']) ?></td><td><?= h($r['Nama_Barang']) ?></td>
          <td class="r"><?= rp($r['Harga_Satuan']) ?></td><td class="r"><?= $r['Stok'] ?> <?= h($r['Satuan']) ?></td></tr>
    <?php endforeach; ?>
  </table>
</div>
<?php require 'footer.php'; ?>
