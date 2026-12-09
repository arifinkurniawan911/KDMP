<?php
require 'config.php';

$STATUS = ['Pending', 'Aktif', 'Lunas', 'Ditolak'];

// ---------- Proses form ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['act'] ?? '';
    $back = 'pinjaman.php';
    try {
        if ($act === 'add') {
            $no = nextId('pengajuan_pinjaman', 'No_Pinjaman', 'P', 3);
            $pdo->prepare("INSERT INTO pengajuan_pinjaman
                (No_Pinjaman, Tgl_Pengajuan, ID_Anggota, ID_Pengurus, Jumlah_Pinjaman, Tenor_Bulan, Bunga_Persen, Status_Pinjaman)
                VALUES (?,?,?,?,?,?,?, 'Pending')")
                ->execute([$no, $_POST['tgl'], $_POST['anggota'], $_POST['pengurus'],
                           $_POST['jumlah'], $_POST['tenor'], $_POST['bunga']]);
            flash("Pengajuan $no berhasil dibuat (status Pending).");
            $back = 'pinjaman.php?kartu=' . $no;
        } elseif ($act === 'status') {
            $no = $_POST['no'];
            $tglK = $_POST['tgl_keputusan'] ?: null;
            $pdo->prepare("UPDATE pengajuan_pinjaman SET Status_Pinjaman=?, Tgl_Keputusan=?, ID_Pengurus=? WHERE No_Pinjaman=?")
                ->execute([$_POST['status'], $tglK, $_POST['pengurus'], $no]);
            flash('Status pinjaman diperbarui.');
            $back = 'pinjaman.php?kartu=' . $no;
        } elseif ($act === 'angsuran') {
            $no = $_POST['no'];
            $pdo->prepare("INSERT INTO angsuran (No_Pinjaman, Angsuran_Ke, Tgl_Bayar, Jumlah_Bayar) VALUES (?,?,?,?)")
                ->execute([$no, $_POST['ke'], $_POST['tgl_bayar'], $_POST['jumlah_bayar']]);
            // Otomatis Lunas jika total bayar >= pokok pinjaman
            $c = $pdo->prepare("SELECT pp.Jumlah_Pinjaman, pp.Status_Pinjaman, COALESCE(SUM(a.Jumlah_Bayar),0) bayar
                FROM pengajuan_pinjaman pp LEFT JOIN angsuran a ON a.No_Pinjaman = pp.No_Pinjaman
                WHERE pp.No_Pinjaman=? GROUP BY pp.No_Pinjaman, pp.Jumlah_Pinjaman, pp.Status_Pinjaman");
            $c->execute([$no]);
            $x = $c->fetch();
            if ($x && $x['Status_Pinjaman'] === 'Aktif' && $x['bayar'] >= $x['Jumlah_Pinjaman']) {
                $pdo->prepare("UPDATE pengajuan_pinjaman SET Status_Pinjaman='Lunas' WHERE No_Pinjaman=?")->execute([$no]);
                flash('Angsuran dicatat. Pinjaman otomatis berstatus LUNAS.');
            } else {
                flash('Angsuran berhasil dicatat.');
            }
            $back = 'pinjaman.php?kartu=' . $no;
        } elseif ($act === 'del_angsuran') {
            $pdo->prepare("DELETE FROM angsuran WHERE No_Pinjaman=? AND Angsuran_Ke=?")->execute([$_POST['no'], $_POST['ke']]);
            flash('Angsuran dihapus.');
            $back = 'pinjaman.php?kartu=' . $_POST['no'];
        } elseif ($act === 'del') {
            $pdo->prepare("DELETE FROM pengajuan_pinjaman WHERE No_Pinjaman=?")->execute([$_POST['id']]);
            flash('Pinjaman (beserta angsurannya) berhasil dihapus.');
        }
    } catch (PDOException $e) {
        flash(fkError($e), 'err');
    }
    go($back);
}

$pengurus = $pdo->query("SELECT * FROM pengurus ORDER BY ID_Pengurus")->fetchAll();

// ---------- Halaman kartu pinjaman ----------
if (isset($_GET['kartu'])) {
    $s = $pdo->prepare("SELECT * FROM v_kartu_pinjaman WHERE No_Pinjaman=? ORDER BY Angsuran_Ke");
    $s->execute([$_GET['kartu']]);
    $rows = $s->fetchAll();
    $title = 'Kartu Pinjaman';
    require 'header.php';
    if (!$rows) { echo '<div class="card">Data tidak ditemukan.</div>'; require 'footer.php'; exit; }
    $p = $rows[0];
    $angs = array_values(array_filter($rows, fn($r) => $r['Angsuran_Ke'] !== null));
    $bayar = array_sum(array_column($angs, 'Jumlah_Bayar'));
    $sisa = $p['Jumlah_Pinjaman'] - $bayar;
    $nextKe = $angs ? max(array_column($angs, 'Angsuran_Ke')) + 1 : 1;
    $pokokBulan = $p['Jumlah_Pinjaman'] / $p['Tenor_Bulan'];
    ?>
    <div class="card">
      <h2>No. Pinjaman <?= h($p['No_Pinjaman']) ?>
        <span class="badge <?= h($p['Status_Pinjaman']) ?>"><?= h($p['Status_Pinjaman']) ?></span></h2>
      <table>
        <tr><th style="width:200px">Anggota</th><td><?= h($p['ID_Anggota']) ?> - <?= h($p['Nama_Anggota']) ?></td></tr>
        <tr><th>Alamat</th><td><?= h($p['Alamat']) ?>, <?= h($p['Dusun']) ?>, RW <?= h($p['RW']) ?></td></tr>
        <tr><th>No. HP</th><td><?= h($p['No_HP']) ?></td></tr>
        <tr><th>Tgl Pengajuan</th><td><?= tgl($p['Tgl_Pengajuan']) ?></td></tr>
        <tr><th>Jumlah Pinjaman</th><td><?= rp($p['Jumlah_Pinjaman']) ?></td></tr>
        <tr><th>Tenor / Bunga</th><td><?= $p['Tenor_Bulan'] ?> bulan / <?= h($p['Bunga_Persen']) ?>%</td></tr>
        <tr><th>Angsuran Pokok / Bulan</th><td><?= rp($pokokBulan) ?></td></tr>
        <tr><th>Diputuskan Oleh</th><td><?= h($p['Nama_Pengurus']) ?> (<?= h($p['Jabatan']) ?>) — <?= tgl($p['Tgl_Keputusan']) ?></td></tr>
        <tr><th>Total Dibayar</th><td><?= rp($bayar) ?></td></tr>
        <tr><th>Sisa Pokok</th><td><b><?= rp(max($sisa, 0)) ?></b></td></tr>
      </table>
    </div>

    <div class="card">
      <h2>Riwayat Angsuran</h2>
      <table>
        <tr><th>Angsuran Ke</th><th>Tgl Bayar</th><th class="r">Jumlah</th><th class="noprint">Aksi</th></tr>
        <?php foreach ($angs as $a): ?>
          <tr><td><?= $a['Angsuran_Ke'] ?></td><td><?= tgl($a['Tgl_Bayar']) ?></td><td class="r"><?= rp($a['Jumlah_Bayar']) ?></td>
            <td class="noprint">
              <form method="post" class="inline" onsubmit="return confirm('Hapus angsuran ini?')">
                <input type="hidden" name="act" value="del_angsuran">
                <input type="hidden" name="no" value="<?= h($p['No_Pinjaman']) ?>">
                <input type="hidden" name="ke" value="<?= $a['Angsuran_Ke'] ?>">
                <button class="btn sm red">Hapus</button>
              </form></td></tr>
        <?php endforeach; ?>
        <?php if (!$angs): ?><tr><td colspan="4" class="muted">Belum ada angsuran.</td></tr><?php endif; ?>
      </table>
    </div>

    <div class="card noprint">
      <h2>Catat Angsuran</h2>
      <form method="post">
        <input type="hidden" name="act" value="angsuran"><input type="hidden" name="no" value="<?= h($p['No_Pinjaman']) ?>">
        <div class="form-grid">
          <div><label>Angsuran Ke</label><input type="number" name="ke" min="1" value="<?= $nextKe ?>" required></div>
          <div><label>Tanggal Bayar</label><input type="date" name="tgl_bayar" value="<?= date('Y-m-d') ?>" required></div>
          <div><label>Jumlah Bayar (Rp)</label><input type="number" name="jumlah_bayar" min="1" step="1000" value="<?= round($pokokBulan) ?>" required></div>
        </div>
        <div class="actions"><button class="btn">Simpan Angsuran</button></div>
      </form>
    </div>

    <div class="card noprint">
      <h2>Keputusan Pengurus</h2>
      <form method="post">
        <input type="hidden" name="act" value="status"><input type="hidden" name="no" value="<?= h($p['No_Pinjaman']) ?>">
        <div class="form-grid">
          <div><label>Status</label>
            <select name="status"><?php foreach ($STATUS as $st): ?>
              <option <?= $p['Status_Pinjaman'] === $st ? 'selected' : '' ?>><?= $st ?></option><?php endforeach; ?></select></div>
          <div><label>Tanggal Keputusan</label><input type="date" name="tgl_keputusan" value="<?= h($p['Tgl_Keputusan']) ?>"></div>
          <div><label>Pengurus</label>
            <select name="pengurus"><?php foreach ($pengurus as $g): ?>
              <option value="<?= h($g['ID_Pengurus']) ?>" <?= $p['ID_Pengurus'] === $g['ID_Pengurus'] ? 'selected' : '' ?>>
                <?= h($g['Nama_Pengurus']) ?> (<?= h($g['Jabatan']) ?>)</option><?php endforeach; ?></select></div>
        </div>
        <div class="actions">
          <button class="btn">Perbarui Status</button>
          <button type="button" class="btn sec" onclick="window.print()">Cetak Kartu</button>
          <a class="btn sec" href="pinjaman.php">Kembali</a>
        </div>
      </form>
    </div>
    <?php
    require 'footer.php';
    exit;
}

// ---------- Halaman utama ----------
$anggota = $pdo->query("SELECT ID_Anggota, Nama_Anggota FROM anggota ORDER BY Nama_Anggota")->fetchAll();
$list = $pdo->query("
    SELECT pp.*, a.Nama_Anggota, g.Nama_Pengurus, COALESCE(SUM(an.Jumlah_Bayar),0) bayar
    FROM pengajuan_pinjaman pp
    JOIN anggota a ON a.ID_Anggota = pp.ID_Anggota
    JOIN pengurus g ON g.ID_Pengurus = pp.ID_Pengurus
    LEFT JOIN angsuran an ON an.No_Pinjaman = pp.No_Pinjaman
    GROUP BY pp.No_Pinjaman, a.Nama_Anggota, g.Nama_Pengurus
    ORDER BY pp.Tgl_Pengajuan DESC, pp.No_Pinjaman DESC")->fetchAll();

$title = 'Pinjaman Anggota';
require 'header.php';
?>
<div class="card">
  <h2>Pengajuan Pinjaman Baru</h2>
  <form method="post">
    <input type="hidden" name="act" value="add">
    <div class="form-grid">
      <div><label>Anggota</label>
        <select name="anggota" required><?php foreach ($anggota as $a): ?>
          <option value="<?= h($a['ID_Anggota']) ?>"><?= h($a['ID_Anggota']) ?> - <?= h($a['Nama_Anggota']) ?></option><?php endforeach; ?></select></div>
      <div><label>Pengurus Penerima</label>
        <select name="pengurus" required><?php foreach ($pengurus as $g): ?>
          <option value="<?= h($g['ID_Pengurus']) ?>"><?= h($g['Nama_Pengurus']) ?> (<?= h($g['Jabatan']) ?>)</option><?php endforeach; ?></select></div>
      <div><label>Tanggal Pengajuan</label><input type="date" name="tgl" value="<?= date('Y-m-d') ?>" required></div>
      <div><label>Jumlah Pinjaman (Rp)</label><input type="number" name="jumlah" min="1" step="1000" required></div>
      <div><label>Tenor (bulan)</label><input type="number" name="tenor" min="1" required></div>
      <div><label>Bunga (%)</label><input type="number" name="bunga" min="0" step="0.01" value="1.50" required></div>
    </div>
    <div class="actions"><button class="btn">Ajukan Pinjaman</button></div>
  </form>
</div>

<div class="card">
  <h2>Daftar Pinjaman (<?= count($list) ?>)</h2>
  <table>
    <tr><th>No</th><th>Tgl</th><th>Anggota</th><th class="r">Pinjaman</th><th>Tenor</th><th class="r">Dibayar</th><th class="r">Sisa</th><th>Status</th><th class="noprint">Aksi</th></tr>
    <?php foreach ($list as $r): ?>
      <tr>
        <td><?= h($r['No_Pinjaman']) ?></td><td><?= tgl($r['Tgl_Pengajuan']) ?></td><td><?= h($r['Nama_Anggota']) ?></td>
        <td class="r"><?= rp($r['Jumlah_Pinjaman']) ?></td><td><?= $r['Tenor_Bulan'] ?> bln</td>
        <td class="r"><?= rp($r['bayar']) ?></td><td class="r"><?= rp(max($r['Jumlah_Pinjaman'] - $r['bayar'], 0)) ?></td>
        <td><span class="badge <?= h($r['Status_Pinjaman']) ?>"><?= h($r['Status_Pinjaman']) ?></span></td>
        <td class="noprint">
          <a class="btn sm sec" href="?kartu=<?= urlencode($r['No_Pinjaman']) ?>">Kartu</a>
          <form method="post" class="inline" onsubmit="return confirm('Hapus pinjaman beserta angsurannya?')">
            <input type="hidden" name="act" value="del"><input type="hidden" name="id" value="<?= h($r['No_Pinjaman']) ?>">
            <button class="btn sm red">Hapus</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$list): ?><tr><td colspan="9" class="muted">Belum ada pinjaman.</td></tr><?php endif; ?>
  </table>
</div>
<?php require 'footer.php'; ?>
