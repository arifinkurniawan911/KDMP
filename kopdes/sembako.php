<?php
require 'config.php';

// ---------- Proses form ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['act'] ?? '';
    try {
        if ($act === 'add') {
            $items = [];
            foreach (($_POST['qty'] ?? []) as $kode => $q) {
                if ((int)$q > 0) $items[$kode] = (int)$q;
            }
            if (!$items) {
                flash('Isi jumlah beli minimal satu barang.', 'err');
                go('sembako.php');
            }
            $pdo->beginTransaction();
            $no = nextId('transaksi_sembako', 'No_Transaksi', 'T', 3);
            $pdo->prepare("INSERT INTO transaksi_sembako (No_Transaksi, Tgl_Transaksi, ID_Anggota) VALUES (?,?,?)")
                ->execute([$no, $_POST['tgl'], $_POST['anggota']]);
            $ins = $pdo->prepare("INSERT INTO detail_transaksi_sembako (No_Transaksi, Kode_Barang, Jumlah_Beli) VALUES (?,?,?)");
            $stk = $pdo->prepare("SELECT Nama_Barang, Stok FROM barang_sembako WHERE Kode_Barang=? FOR UPDATE");
            $upd = $pdo->prepare("UPDATE barang_sembako SET Stok = Stok - ? WHERE Kode_Barang=?");
            foreach ($items as $kode => $qty) {
                $stk->execute([$kode]);
                $b = $stk->fetch();
                if (!$b || $b['Stok'] < $qty) {
                    throw new RuntimeException('Stok ' . ($b['Nama_Barang'] ?? $kode) . ' tidak cukup (sisa ' . ($b['Stok'] ?? 0) . ').');
                }
                $ins->execute([$no, $kode, $qty]);
                $upd->execute([$qty, $kode]);
            }
            $pdo->commit();
            flash("Transaksi $no berhasil disimpan.");
            go('sembako.php?struk=' . $no);
        } elseif ($act === 'del') {
            // Kembalikan stok sebelum transaksi dihapus
            $pdo->beginTransaction();
            $pdo->prepare("UPDATE barang_sembako b JOIN detail_transaksi_sembako d ON d.Kode_Barang = b.Kode_Barang
                           SET b.Stok = b.Stok + d.Jumlah_Beli WHERE d.No_Transaksi=?")->execute([$_POST['id']]);
            $pdo->prepare("DELETE FROM transaksi_sembako WHERE No_Transaksi=?")->execute([$_POST['id']]);
            $pdo->commit();
            flash('Transaksi dihapus dan stok dikembalikan.');
        }
    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash($e->getMessage(), 'err');
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash(fkError($e), 'err');
    }
    go('sembako.php');
}

// ---------- Halaman struk ----------
if (isset($_GET['struk'])) {
    $s = $pdo->prepare("SELECT * FROM v_struk_belanja WHERE No_Transaksi=? ORDER BY Kode_Barang");
    $s->execute([$_GET['struk']]);
    $rows = $s->fetchAll();
    $title = 'Struk Belanja';
    require 'header.php';
    if (!$rows) { echo '<div class="card">Data tidak ditemukan.</div>'; require 'footer.php'; exit; }
    $r0 = $rows[0]; $total = 0;
    ?>
    <div class="card struk">
      <h2>KOPERASI DESA<br><small>STRUK BELANJA SEMBAKO</small></h2>
      <hr>
      <div>No. Transaksi : <?= h($r0['No_Transaksi']) ?></div>
      <div>Tanggal       : <?= tgl($r0['Tgl_Transaksi']) ?></div>
      <div>Anggota       : <?= h($r0['ID_Anggota']) ?> - <?= h($r0['Nama_Anggota']) ?></div>
      <div>Alamat        : <?= h($r0['Dusun']) ?>, RW <?= h($r0['RW']) ?></div>
      <hr>
      <table>
        <?php foreach ($rows as $r): $total += $r['Subtotal']; ?>
          <tr><td><?= h($r['Nama_Barang']) ?><br>
              <small class="muted"><?= $r['Jumlah_Beli'] ?> <?= h($r['Satuan']) ?> x <?= rp($r['Harga_Satuan']) ?></small></td>
              <td class="r"><?= rp($r['Subtotal']) ?></td></tr>
        <?php endforeach; ?>
        <tr><th>TOTAL</th><th class="r"><?= rp($total) ?></th></tr>
      </table>
      <hr>
      <p class="noprint actions">
        <button class="btn" onclick="window.print()">Cetak</button>
        <a class="btn sec" href="sembako.php">Kembali</a>
      </p>
    </div>
    <?php
    require 'footer.php';
    exit;
}

// ---------- Halaman utama ----------
$anggota = $pdo->query("SELECT ID_Anggota, Nama_Anggota FROM anggota ORDER BY Nama_Anggota")->fetchAll();
$barang  = $pdo->query("SELECT * FROM barang_sembako ORDER BY Kode_Barang")->fetchAll();
$list = $pdo->query("
    SELECT t.No_Transaksi, t.Tgl_Transaksi, a.Nama_Anggota,
           COUNT(*) AS item, SUM(b.Harga_Satuan * d.Jumlah_Beli) AS total
    FROM transaksi_sembako t
    JOIN anggota a ON a.ID_Anggota = t.ID_Anggota
    JOIN detail_transaksi_sembako d ON d.No_Transaksi = t.No_Transaksi
    JOIN barang_sembako b ON b.Kode_Barang = d.Kode_Barang
    GROUP BY t.No_Transaksi, t.Tgl_Transaksi, a.Nama_Anggota
    ORDER BY t.Tgl_Transaksi DESC, t.No_Transaksi DESC")->fetchAll();

$title = 'Belanja Sembako';
require 'header.php';
?>
<div class="card">
  <h2>Transaksi Baru</h2>
  <form method="post">
    <input type="hidden" name="act" value="add">
    <div class="form-grid" style="margin-bottom:14px">
      <div><label>Anggota</label>
        <select name="anggota" required><?php foreach ($anggota as $a): ?>
          <option value="<?= h($a['ID_Anggota']) ?>"><?= h($a['ID_Anggota']) ?> - <?= h($a['Nama_Anggota']) ?></option><?php endforeach; ?></select></div>
      <div><label>Tanggal Transaksi</label><input type="date" name="tgl" value="<?= date('Y-m-d') ?>" required></div>
    </div>
    <table>
      <tr><th>Barang</th><th class="r">Harga</th><th class="r">Stok</th><th style="width:140px">Jumlah Beli</th></tr>
      <?php foreach ($barang as $b): ?>
        <tr>
          <td><?= h($b['Nama_Barang']) ?> <span class="muted">/ <?= h($b['Satuan']) ?></span></td>
          <td class="r"><?= rp($b['Harga_Satuan']) ?></td>
          <td class="r"><?= $b['Stok'] ?></td>
          <td><input type="number" name="qty[<?= h($b['Kode_Barang']) ?>]" min="0" max="<?= $b['Stok'] ?>" placeholder="0"></td>
        </tr>
      <?php endforeach; ?>
    </table>
    <div class="actions"><button class="btn">Simpan Transaksi</button></div>
  </form>
</div>

<div class="card">
  <h2>Riwayat Transaksi (<?= count($list) ?>)</h2>
  <table>
    <tr><th>No</th><th>Tanggal</th><th>Anggota</th><th>Item</th><th class="r">Total</th><th class="noprint">Aksi</th></tr>
    <?php foreach ($list as $r): ?>
      <tr>
        <td><?= h($r['No_Transaksi']) ?></td><td><?= tgl($r['Tgl_Transaksi']) ?></td>
        <td><?= h($r['Nama_Anggota']) ?></td><td><?= $r['item'] ?> jenis</td>
        <td class="r"><?= rp($r['total']) ?></td>
        <td class="noprint">
          <a class="btn sm sec" href="?struk=<?= urlencode($r['No_Transaksi']) ?>">Struk</a>
          <form method="post" class="inline" onsubmit="return confirm('Hapus transaksi ini? Stok akan dikembalikan.')">
            <input type="hidden" name="act" value="del"><input type="hidden" name="id" value="<?= h($r['No_Transaksi']) ?>">
            <button class="btn sm red">Hapus</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$list): ?><tr><td colspan="6" class="muted">Belum ada transaksi.</td></tr><?php endif; ?>
  </table>
</div>
<?php require 'footer.php'; ?>
