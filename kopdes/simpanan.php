<?php
require 'config.php';

// ---------- Proses form ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['act'] ?? '';
    try {
        if ($act === 'add') {
            $items = [];
            foreach (($_POST['jumlah'] ?? []) as $kode => $val) {
                if ((float)$val > 0) $items[$kode] = (float)$val;
            }
            if (!$items) {
                flash('Isi minimal satu jenis simpanan dengan jumlah lebih dari 0.', 'err');
                go('simpanan.php');
            }
            $pdo->beginTransaction();
            $no = nextId('transaksi_simpanan', 'No_Setoran', 'S', 3);
            $pdo->prepare("INSERT INTO transaksi_simpanan (No_Setoran, Tgl_Setor, ID_Anggota) VALUES (?,?,?)")
                ->execute([$no, $_POST['tgl'], $_POST['anggota']]);
            $ins = $pdo->prepare("INSERT INTO detail_transaksi_simpanan (No_Setoran, Kode_Jenis, Jumlah_Setor) VALUES (?,?,?)");
            foreach ($items as $kode => $jml) $ins->execute([$no, $kode, $jml]);
            $pdo->commit();
            flash("Setoran $no berhasil disimpan.");
            go('simpanan.php?bukti=' . $no);
        } elseif ($act === 'del') {
            $pdo->prepare("DELETE FROM transaksi_simpanan WHERE No_Setoran=?")->execute([$_POST['id']]);
            flash('Setoran berhasil dihapus.');
        }
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash(fkError($e), 'err');
    }
    go('simpanan.php');
}

// ---------- Halaman bukti setoran ----------
if (isset($_GET['bukti'])) {
    $s = $pdo->prepare("SELECT * FROM v_bukti_setoran WHERE No_Setoran=? ORDER BY Kode_Jenis");
    $s->execute([$_GET['bukti']]);
    $rows = $s->fetchAll();
    $title = 'Bukti Setoran';
    require 'header.php';
    if (!$rows) { echo '<div class="card">Data tidak ditemukan.</div>'; require 'footer.php'; exit; }
    $r0 = $rows[0]; $total = 0;
    ?>
    <div class="card struk">
      <h2>KOPERASI DESA<br><small>BUKTI SETORAN SIMPANAN</small></h2>
      <hr>
      <div>No. Setoran : <?= h($r0['No_Setoran']) ?></div>
      <div>Tanggal     : <?= tgl($r0['Tgl_Setor']) ?></div>
      <div>Anggota     : <?= h($r0['ID_Anggota']) ?> - <?= h($r0['Nama_Anggota']) ?></div>
      <div>Alamat      : <?= h($r0['Dusun']) ?>, RW <?= h($r0['RW']) ?></div>
      <hr>
      <table>
        <?php foreach ($rows as $r): $total += $r['Jumlah_Setor']; ?>
          <tr><td><?= h($r['Nama_Jenis']) ?></td><td class="r"><?= rp($r['Jumlah_Setor']) ?></td></tr>
        <?php endforeach; ?>
        <tr><th>TOTAL</th><th class="r"><?= rp($total) ?></th></tr>
      </table>
      <hr>
      <p class="noprint actions">
        <button class="btn" onclick="window.print()">Cetak</button>
        <a class="btn sec" href="simpanan.php">Kembali</a>
      </p>
    </div>
    <?php
    require 'footer.php';
    exit;
}

// ---------- Halaman utama ----------
$anggota = $pdo->query("SELECT ID_Anggota, Nama_Anggota FROM anggota ORDER BY Nama_Anggota")->fetchAll();
$jenis   = $pdo->query("SELECT * FROM jenis_simpanan ORDER BY Kode_Jenis")->fetchAll();
$list = $pdo->query("
    SELECT ts.No_Setoran, ts.Tgl_Setor, a.Nama_Anggota,
           GROUP_CONCAT(js.Nama_Jenis ORDER BY js.Kode_Jenis SEPARATOR ', ') AS jenis,
           SUM(d.Jumlah_Setor) AS total
    FROM transaksi_simpanan ts
    JOIN anggota a ON a.ID_Anggota = ts.ID_Anggota
    JOIN detail_transaksi_simpanan d ON d.No_Setoran = ts.No_Setoran
    JOIN jenis_simpanan js ON js.Kode_Jenis = d.Kode_Jenis
    GROUP BY ts.No_Setoran, ts.Tgl_Setor, a.Nama_Anggota
    ORDER BY ts.Tgl_Setor DESC, ts.No_Setoran DESC")->fetchAll();
$rekap = $pdo->query("
    SELECT a.ID_Anggota, a.Nama_Anggota, COALESCE(SUM(d.Jumlah_Setor),0) total
    FROM anggota a
    LEFT JOIN transaksi_simpanan ts ON ts.ID_Anggota = a.ID_Anggota
    LEFT JOIN detail_transaksi_simpanan d ON d.No_Setoran = ts.No_Setoran
    GROUP BY a.ID_Anggota, a.Nama_Anggota ORDER BY a.ID_Anggota")->fetchAll();

$title = 'Setoran Simpanan';
require 'header.php';
?>
<div class="card">
  <h2>Setoran Baru</h2>
  <form method="post">
    <input type="hidden" name="act" value="add">
    <div class="form-grid">
      <div><label>Anggota</label>
        <select name="anggota" required>
          <?php foreach ($anggota as $a): ?>
            <option value="<?= h($a['ID_Anggota']) ?>"><?= h($a['ID_Anggota']) ?> - <?= h($a['Nama_Anggota']) ?></option>
          <?php endforeach; ?>
        </select></div>
      <div><label>Tanggal Setor</label><input type="date" name="tgl" value="<?= date('Y-m-d') ?>" required></div>
      <?php foreach ($jenis as $j): ?>
        <div><label><?= h($j['Nama_Jenis']) ?> (Rp)</label>
          <input type="number" min="0" step="1000" name="jumlah[<?= h($j['Kode_Jenis']) ?>]" placeholder="0"></div>
      <?php endforeach; ?>
    </div>
    <div class="actions"><button class="btn">Simpan Setoran</button></div>
  </form>
</div>

<div class="card">
  <h2>Total Simpanan per Anggota</h2>
  <table>
    <tr><th>ID</th><th>Nama</th><th class="r">Total Simpanan</th></tr>
    <?php foreach ($rekap as $r): ?>
      <tr><td><?= h($r['ID_Anggota']) ?></td><td><?= h($r['Nama_Anggota']) ?></td><td class="r"><?= rp($r['total']) ?></td></tr>
    <?php endforeach; ?>
  </table>
</div>

<div class="card">
  <h2>Riwayat Setoran (<?= count($list) ?>)</h2>
  <table>
    <tr><th>No</th><th>Tanggal</th><th>Anggota</th><th>Jenis</th><th class="r">Total</th><th class="noprint">Aksi</th></tr>
    <?php foreach ($list as $r): ?>
      <tr>
        <td><?= h($r['No_Setoran']) ?></td><td><?= tgl($r['Tgl_Setor']) ?></td>
        <td><?= h($r['Nama_Anggota']) ?></td><td><?= h($r['jenis']) ?></td>
        <td class="r"><?= rp($r['total']) ?></td>
        <td class="noprint">
          <a class="btn sm sec" href="?bukti=<?= urlencode($r['No_Setoran']) ?>">Bukti</a>
          <form method="post" class="inline" onsubmit="return confirm('Hapus setoran ini?')">
            <input type="hidden" name="act" value="del"><input type="hidden" name="id" value="<?= h($r['No_Setoran']) ?>">
            <button class="btn sm red">Hapus</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$list): ?><tr><td colspan="6" class="muted">Belum ada setoran.</td></tr><?php endif; ?>
  </table>
</div>
<?php require 'footer.php'; ?>
