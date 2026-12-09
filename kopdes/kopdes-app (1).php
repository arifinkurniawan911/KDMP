<?php
// ====== KONFIGURASI DATABASE (sesuaikan jika perlu) ======
const DB_HOST = '127.0.0.1';
const DB_NAME = 'kopdes';
const DB_USER = 'root';
const DB_PASS = '';

session_start();

try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
} catch (PDOException $e) {
    die('<h3>Koneksi database gagal</h3><p>Pastikan MySQL/MariaDB menyala dan database <b>kopdes</b> sudah diimpor.<br><small>'
        . htmlspecialchars($e->getMessage()) . '</small></p>');
}

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function rp($n) { return 'Rp ' . number_format((float)$n, 0, ',', '.'); }
function tgl($d) { return $d ? date('d-m-Y', strtotime($d)) : '-'; }
function go($url) { header('Location: ' . $url); exit; }
function flash($msg, $type = 'ok') { $_SESSION['flash'] = [$msg, $type]; }
function page_url(string $page, array $params = []): string {
    $q = array_merge(['page' => $page], $params);
    return '?' . http_build_query($q);
}

function nextId($table, $col, $prefix, $len) {
    global $pdo;
    $max = $pdo->query("SELECT MAX(`$col`) FROM `$table` WHERE `$col` LIKE '$prefix%'")->fetchColumn();
    $n = $max ? ((int)substr($max, strlen($prefix)) + 1) : 1;
    return $prefix . str_pad($n, $len, '0', STR_PAD_LEFT);
}

function fkError(PDOException $e) {
    return $e->getCode() == 23000
        ? 'Gagal: ID sudah ada atau data masih dipakai di tabel lain.'
        : 'Error: ' . $e->getMessage();
}

// ---------- CRUD generik untuk tabel master ----------
function crud_handle(array $c, string $selfUrl) {
    global $pdo;
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;
    $t = $c['table']; $pk = $c['pk'];
    try {
        $act = $_POST['act'] ?? '';
        if ($act === 'save') {
            $orig = $_POST['_orig'] ?? '';
            $v = [];
            foreach ($c['fields'] as $f => $d) $v[$f] = trim($_POST[$f] ?? '');
            if ($orig === '') {
                $cols = implode(',', array_map(fn($f) => "`$f`", array_keys($v)));
                $ph = implode(',', array_fill(0, count($v), '?'));
                $pdo->prepare("INSERT INTO `$t` ($cols) VALUES ($ph)")->execute(array_values($v));
                flash('Data berhasil ditambahkan.');
            } else {
                $set = implode(',', array_map(fn($f) => "`$f`=?", array_keys($v)));
                $pdo->prepare("UPDATE `$t` SET $set WHERE `$pk`=?")->execute([...array_values($v), $orig]);
                flash('Data berhasil diperbarui.');
            }
        } elseif ($act === 'del') {
            $pdo->prepare("DELETE FROM `$t` WHERE `$pk`=?")->execute([$_POST['id'] ?? '']);
            flash('Data berhasil dihapus.');
        }
    } catch (PDOException $e) {
        flash(fkError($e), 'err');
    }
    go($selfUrl);
}

function crud_view(array $c, string $selfUrl) {
    global $pdo;
    $t = $c['table']; $pk = $c['pk']; $F = $c['fields'];
    $edit = null;
    if (isset($_GET['edit'])) {
        $s = $pdo->prepare("SELECT * FROM `$t` WHERE `$pk`=?");
        $s->execute([$_GET['edit']]);
        $edit = $s->fetch() ?: null;
    }
    $rows = $pdo->query("SELECT * FROM `$t` ORDER BY `$pk`")->fetchAll();
    ?>
    <div class="card">
      <h2><?= $edit ? 'Edit Data' : 'Tambah Data' ?></h2>
      <form method="post">
        <input type="hidden" name="act" value="save">
        <input type="hidden" name="_orig" value="<?= $edit ? h($edit[$pk]) : '' ?>">
        <div class="form-grid">
        <?php foreach ($F as $f => $d): $val = $edit[$f] ?? ($d['default'] ?? ''); $type = $d['type'] ?? 'text'; ?>
          <div>
            <label><?= h($d['label']) ?></label>
            <?php if ($type === 'select'): ?>
              <select name="<?= $f ?>" required>
                <?php foreach ($d['opts'] as $o): ?>
                  <option <?= $val == $o ? 'selected' : '' ?>><?= h($o) ?></option>
                <?php endforeach; ?>
              </select>
            <?php else: ?>
              <input name="<?= $f ?>" required
                type="<?= in_array($type, ['number', 'money']) ? 'number' : 'text' ?>"
                <?= $type === 'money' ? 'step="0.01" min="0"' : ($type === 'number' ? 'min="0"' : '') ?>
                <?= ($f === $pk && $edit) ? 'readonly' : '' ?>
                placeholder="<?= h($d['ph'] ?? '') ?>" value="<?= h($val) ?>">
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
        </div>
        <div class="actions">
          <button class="btn"><?= $edit ? 'Simpan Perubahan' : 'Tambah' ?></button>
          <?php if ($edit): ?><a class="btn sec" href="<?= h($selfUrl) ?>">Batal</a><?php endif; ?>
        </div>
      </form>
    </div>

    <div class="card">
      <h2><?= h($c['title']) ?> (<?= count($rows) ?>)</h2>
      <table>
        <tr>
          <?php foreach ($F as $f => $d): ?><th class="<?= ($d['type'] ?? '') === 'money' ? 'r' : '' ?>"><?= h($d['label']) ?></th><?php endforeach; ?>
          <th class="noprint">Aksi</th>
        </tr>
        <?php foreach ($rows as $r): ?>
        <tr>
          <?php foreach ($F as $f => $d): $isM = ($d['type'] ?? '') === 'money'; ?>
            <td class="<?= $isM ? 'r' : '' ?>"><?= $isM ? rp($r[$f]) : h($r[$f]) ?></td>
          <?php endforeach; ?>
          <td class="noprint">
            <a class="btn sm sec" href="<?= h($selfUrl . '&edit=' . urlencode($r[$pk])) ?>">Edit</a>
            <form method="post" class="inline" onsubmit="return confirm('Hapus data ini?')">
              <input type="hidden" name="act" value="del">
              <input type="hidden" name="id" value="<?= h($r[$pk]) ?>">
              <button class="btn sm red">Hapus</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="<?= count($F) + 1 ?>" class="muted">Belum ada data.</td></tr><?php endif; ?>
      </table>
    </div>
    <?php
}

$allowedPages = ['dashboard', 'anggota', 'pengurus', 'jenis', 'simpanan', 'pinjaman', 'barang', 'sembako'];
$page = $_GET['page'] ?? 'dashboard';
if (!in_array($page, $allowedPages, true)) $page = 'dashboard';

$STATUS = ['Pending', 'Aktif', 'Lunas', 'Ditolak'];

$masterConfigs = [
    'anggota' => [
        'table' => 'anggota', 'pk' => 'ID_Anggota', 'title' => 'Daftar Anggota', 'page_title' => 'Data Anggota',
        'fields' => [
            'ID_Anggota'   => ['label' => 'ID Anggota', 'ph' => 'A003'],
            'Nama_Anggota' => ['label' => 'Nama Anggota'],
            'Alamat'       => ['label' => 'Alamat'],
            'Dusun'        => ['label' => 'Dusun'],
            'RW'           => ['label' => 'RW', 'ph' => '01'],
            'No_HP'        => ['label' => 'No. HP'],
        ],
    ],
    'pengurus' => [
        'table' => 'pengurus', 'pk' => 'ID_Pengurus', 'title' => 'Daftar Pengurus', 'page_title' => 'Data Pengurus',
        'fields' => [
            'ID_Pengurus'   => ['label' => 'ID Pengurus', 'ph' => 'G03'],
            'Nama_Pengurus' => ['label' => 'Nama Pengurus'],
            'Jabatan'       => ['label' => 'Jabatan', 'ph' => 'Ketua / Sekretaris / Bendahara'],
        ],
    ],
    'jenis' => [
        'table' => 'jenis_simpanan', 'pk' => 'Kode_Jenis', 'title' => 'Daftar Jenis Simpanan', 'page_title' => 'Jenis Simpanan',
        'fields' => [
            'Kode_Jenis' => ['label' => 'Kode Jenis', 'ph' => 'JS04'],
            'Nama_Jenis' => ['label' => 'Nama Jenis'],
        ],
    ],
    'barang' => [
        'table' => 'barang_sembako', 'pk' => 'Kode_Barang', 'title' => 'Daftar Barang Sembako', 'page_title' => 'Barang Sembako',
        'fields' => [
            'Kode_Barang'  => ['label' => 'Kode Barang', 'ph' => 'B04'],
            'Nama_Barang'  => ['label' => 'Nama Barang'],
            'Satuan'       => ['label' => 'Satuan', 'ph' => 'Karung / Botol / Bungkus'],
            'Harga_Satuan' => ['label' => 'Harga Satuan', 'type' => 'money'],
            'Stok'         => ['label' => 'Stok', 'type' => 'number', 'default' => 0],
        ],
    ],
];

// ---------- Proses POST ----------
if (in_array($page, ['anggota', 'pengurus', 'jenis', 'barang'], true)) {
    crud_handle($masterConfigs[$page], page_url($page));
} elseif ($page === 'simpanan' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['act'] ?? '';
    try {
        if ($act === 'add') {
            $items = [];
            foreach (($_POST['jumlah'] ?? []) as $kode => $val) {
                if ((float)$val > 0) $items[$kode] = (float)$val;
            }
            if (!$items) {
                flash('Isi minimal satu jenis simpanan dengan jumlah lebih dari 0.', 'err');
                go(page_url('simpanan'));
            }
            $pdo->beginTransaction();
            $no = nextId('transaksi_simpanan', 'No_Setoran', 'S', 3);
            $pdo->prepare("INSERT INTO transaksi_simpanan (No_Setoran, Tgl_Setor, ID_Anggota) VALUES (?,?,?)")
                ->execute([$no, $_POST['tgl'], $_POST['anggota']]);
            $ins = $pdo->prepare("INSERT INTO detail_transaksi_simpanan (No_Setoran, Kode_Jenis, Jumlah_Setor) VALUES (?,?,?)");
            foreach ($items as $kode => $jml) $ins->execute([$no, $kode, $jml]);
            $pdo->commit();
            flash("Setoran $no berhasil disimpan.");
            go(page_url('simpanan', ['bukti' => $no]));
        } elseif ($act === 'del') {
            $pdo->prepare("DELETE FROM transaksi_simpanan WHERE No_Setoran=?")->execute([$_POST['id']]);
            flash('Setoran berhasil dihapus.');
        }
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash(fkError($e), 'err');
    }
    go(page_url('simpanan'));
} elseif ($page === 'pinjaman' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['act'] ?? '';
    $back = page_url('pinjaman');
    try {
        if ($act === 'add') {
            $no = nextId('pengajuan_pinjaman', 'No_Pinjaman', 'P', 3);
            $pdo->prepare("INSERT INTO pengajuan_pinjaman
                (No_Pinjaman, Tgl_Pengajuan, ID_Anggota, ID_Pengurus, Jumlah_Pinjaman, Tenor_Bulan, Bunga_Persen, Status_Pinjaman)
                VALUES (?,?,?,?,?,?,?, 'Pending')")
                ->execute([$no, $_POST['tgl'], $_POST['anggota'], $_POST['pengurus'],
                           $_POST['jumlah'], $_POST['tenor'], $_POST['bunga']]);
            flash("Pengajuan $no berhasil dibuat (status Pending).");
            $back = page_url('pinjaman', ['kartu' => $no]);
        } elseif ($act === 'status') {
            $no = $_POST['no'];
            $tglK = $_POST['tgl_keputusan'] ?: null;
            $pdo->prepare("UPDATE pengajuan_pinjaman SET Status_Pinjaman=?, Tgl_Keputusan=?, ID_Pengurus=? WHERE No_Pinjaman=?")
                ->execute([$_POST['status'], $tglK, $_POST['pengurus'], $no]);
            flash('Status pinjaman diperbarui.');
            $back = page_url('pinjaman', ['kartu' => $no]);
        } elseif ($act === 'angsuran') {
            $no = $_POST['no'];
            $pdo->prepare("INSERT INTO angsuran (No_Pinjaman, Angsuran_Ke, Tgl_Bayar, Jumlah_Bayar) VALUES (?,?,?,?)")
                ->execute([$no, $_POST['ke'], $_POST['tgl_bayar'], $_POST['jumlah_bayar']]);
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
            $back = page_url('pinjaman', ['kartu' => $no]);
        } elseif ($act === 'del_angsuran') {
            $pdo->prepare("DELETE FROM angsuran WHERE No_Pinjaman=? AND Angsuran_Ke=?")->execute([$_POST['no'], $_POST['ke']]);
            flash('Angsuran dihapus.');
            $back = page_url('pinjaman', ['kartu' => $_POST['no']]);
        } elseif ($act === 'del') {
            $pdo->prepare("DELETE FROM pengajuan_pinjaman WHERE No_Pinjaman=?")->execute([$_POST['id']]);
            flash('Pinjaman (beserta angsurannya) berhasil dihapus.');
        }
    } catch (PDOException $e) {
        flash(fkError($e), 'err');
    }
    go($back);
} elseif ($page === 'sembako' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['act'] ?? '';
    try {
        if ($act === 'add') {
            $items = [];
            foreach (($_POST['qty'] ?? []) as $kode => $q) {
                if ((int)$q > 0) $items[$kode] = (int)$q;
            }
            if (!$items) {
                flash('Isi jumlah beli minimal satu barang.', 'err');
                go(page_url('sembako'));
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
            go(page_url('sembako', ['struk' => $no]));
        } elseif ($act === 'del') {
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
    go(page_url('sembako'));
}

// ---------- Judul halaman ----------
$pageTitles = [
    'dashboard' => 'Dashboard',
    'anggota'   => 'Data Anggota',
    'pengurus'  => 'Data Pengurus',
    'jenis'     => 'Jenis Simpanan',
    'simpanan'  => isset($_GET['bukti']) ? 'Bukti Setoran' : 'Setoran Simpanan',
    'pinjaman'  => isset($_GET['kartu']) ? 'Kartu Pinjaman' : 'Pinjaman Anggota',
    'barang'    => 'Barang Sembako',
    'sembako'   => isset($_GET['struk']) ? 'Struk Belanja' : 'Belanja Sembako',
];
$title = $pageTitles[$page] ?? 'Dashboard';

$menu = [
    'dashboard' => ['🏠', 'Dashboard'],
    'anggota'   => ['👥', 'Anggota'],
    'pengurus'  => ['🧑‍💼', 'Pengurus'],
    'jenis'     => ['🏷️', 'Jenis Simpanan'],
    'simpanan'  => ['💰', 'Setoran'],
    'pinjaman'  => ['🧾', 'Pinjaman'],
    'barang'    => ['📦', 'Barang'],
    'sembako'   => ['🛒', 'Belanja Sembako'],
];
$bulan = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
?><!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title) ?> - Koperasi Desa</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
:root{
  --red:#d90429;--red-d:#a4031f;--red-dd:#7a0217;--red-soft:#fff1f3;--red-line:#f3dde0;
  --bg:#faf6f6;--card:#fff;--txt:#2a2b30;--muted:#7b7d86;--radius:14px;
  --shadow:0 1px 2px rgba(122,2,23,.05),0 8px 24px rgba(122,2,23,.06);
}
*{box-sizing:border-box}
html{scroll-behavior:smooth}
body{margin:0;font-family:"Inter",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:var(--bg);color:var(--txt);font-size:14.5px;line-height:1.5}

/* ===== Layout ===== */
.app{display:flex;min-height:100vh}
.side{width:258px;flex-shrink:0;background:linear-gradient(175deg,var(--red) 0%,var(--red-d) 60%,var(--red-dd) 100%);color:#fff;padding:26px 16px;position:sticky;top:0;height:100vh;display:flex;flex-direction:column;overflow-y:auto}
.brand{display:flex;align-items:center;gap:12px;padding:0 10px 24px;border-bottom:1px solid rgba(255,255,255,.18);margin-bottom:18px}
.logo{width:42px;height:42px;border-radius:12px;background:#fff;color:var(--red);display:grid;place-items:center;font-size:22px;box-shadow:0 4px 14px rgba(0,0,0,.2)}
.logo.logo-img{width:48px;height:48px;padding:2px;overflow:hidden}
.logo.logo-img svg{width:100%;height:100%;display:block}
.brand b{display:block;font-size:16px;letter-spacing:.2px;line-height:1.2}
.brand span{font-size:12px;opacity:.8}
.menu-label{font-size:11px;text-transform:uppercase;letter-spacing:1.2px;opacity:.6;padding:10px 12px 6px}
.side nav{display:flex;flex-direction:column;gap:3px}
.side nav a{display:flex;align-items:center;gap:12px;color:rgba(255,255,255,.88);text-decoration:none;padding:10px 12px;border-radius:10px;font-weight:500;transition:.15s}
.side nav a i{font-style:normal;width:22px;text-align:center;font-size:16px}
.side nav a:hover{background:rgba(255,255,255,.14);color:#fff}
.side nav a.active{background:#fff;color:var(--red);font-weight:600;box-shadow:0 6px 16px rgba(0,0,0,.18)}
.side-foot{margin-top:auto;padding:16px 10px 0;font-size:12px;opacity:.7}
.content{flex:1;min-width:0;display:flex;flex-direction:column}
main{width:100%;max-width:1180px;margin:0 auto;padding:30px 32px;flex:1}
.page-head{display:flex;align-items:flex-end;justify-content:space-between;flex-wrap:wrap;gap:8px;margin-bottom:22px}
h1{font-size:26px;margin:0;letter-spacing:-.4px;font-weight:700}
h1::after{content:"";display:block;width:44px;height:4px;border-radius:4px;background:var(--red);margin-top:8px}
.date{color:var(--muted);font-size:13px}
h2{font-size:16px;margin:0 0 14px;font-weight:700;display:flex;align-items:center;gap:8px}
h2::before{content:"";width:4px;height:16px;border-radius:3px;background:var(--red)}

/* ===== Cards ===== */
.card{background:var(--card);border:1px solid var(--red-line);border-radius:var(--radius);padding:20px 22px;margin-bottom:20px;box-shadow:var(--shadow);overflow-x:auto}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:16px;margin-bottom:20px}
.stat{position:relative;background:var(--card);border:1px solid var(--red-line);border-radius:var(--radius);padding:18px 20px;box-shadow:var(--shadow);overflow:hidden}
.stat::before{content:"";position:absolute;left:0;top:0;bottom:0;width:5px;background:var(--red)}
.stat:first-child{background:linear-gradient(135deg,var(--red),var(--red-d));color:#fff;border:0}
.stat:first-child::before{display:none}
.stat:first-child small{color:rgba(255,255,255,.8)}
.stat small{color:var(--muted);display:block;font-size:12.5px;font-weight:500;margin-bottom:4px}
.stat b{font-size:22px;letter-spacing:-.3px}

/* ===== Table ===== */
table{width:100%;border-collapse:collapse}
th,td{padding:11px 12px;text-align:left;vertical-align:middle;border-bottom:1px solid #f5ebec}
th{background:var(--red-soft);color:var(--red-d);font-size:12px;text-transform:uppercase;letter-spacing:.6px;font-weight:700;white-space:nowrap}
th:first-child{border-radius:10px 0 0 10px}th:last-child{border-radius:0 10px 10px 0}
tbody tr:hover td,tr:hover>td{background:#fffafa}
tr:last-child td{border-bottom:0}
td.r,th.r{text-align:right}
form.inline{display:inline}

/* ===== Forms ===== */
.form-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px}
label{display:block;font-size:12.5px;font-weight:600;margin-bottom:5px;color:#4a4b52}
input,select{width:100%;padding:10px 12px;border:1.5px solid #ecd9dc;border-radius:10px;font:inherit;background:#fff;color:var(--txt);transition:.15s}
input:focus,select:focus{outline:0;border-color:var(--red);box-shadow:0 0 0 4px rgba(217,4,41,.12)}
input[readonly]{background:#f8f1f2;color:var(--muted)}
.actions{margin-top:18px;display:flex;gap:10px;flex-wrap:wrap}

/* ===== Buttons ===== */
.btn{display:inline-flex;align-items:center;gap:6px;background:var(--red);color:#fff;border:1.5px solid var(--red);padding:9px 18px;border-radius:10px;cursor:pointer;text-decoration:none;font:inherit;font-weight:600;font-size:14px;transition:.15s;box-shadow:0 4px 12px rgba(217,4,41,.22)}
.btn:hover{background:var(--red-d);border-color:var(--red-d);transform:translateY(-1px)}
.btn.sec{background:#fff;color:var(--red-d);border-color:#ecd0d4;box-shadow:none}
.btn.sec:hover{background:var(--red-soft);border-color:var(--red)}
.btn.red{background:#fff;color:var(--red);border-color:#f2b9c0;box-shadow:none}
.btn.red:hover{background:var(--red);color:#fff;border-color:var(--red)}
.btn.sm{padding:5px 12px;font-size:12.5px;border-radius:8px}

/* ===== Misc ===== */
.flash{padding:12px 16px;border-radius:12px;margin-bottom:18px;font-weight:500;display:flex;gap:10px;align-items:center}
.flash.ok{background:#ecfaf1;border:1px solid #a9e2bf;color:#176a3a}
.flash.err{background:var(--red-soft);border:1px solid #f3b4bc;color:var(--red-d)}
.badge{display:inline-block;padding:3px 11px;border-radius:99px;font-size:12px;font-weight:600;background:#eee;color:#555}
.badge.Aktif{background:var(--red-soft);color:var(--red);border:1px solid #f6c3ca}
.badge.Lunas{background:#e4f7ec;color:#17803f}
.badge.Pending{background:#fff4d6;color:#9a6a00}
.badge.Ditolak{background:#2a2b30;color:#fff}
.muted{color:var(--muted)}
.foot{text-align:center;color:var(--muted);padding:22px;font-size:12.5px;border-top:1px solid var(--red-line);background:#fff}

/* ===== Struk / Bukti ===== */
.struk{max-width:540px;margin:0 auto;font-family:"Courier New",monospace;border-top:6px solid var(--red)}
.struk h2{justify-content:center;text-align:center}.struk h2::before{display:none}
.struk hr{border:0;border-top:1px dashed #b9a3a6;margin:12px 0}
.struk table th{background:none;color:var(--txt)}

/* ===== Responsive ===== */
@media(max-width:860px){
  .app{flex-direction:column}
  .side{width:100%;height:auto;position:static;padding:14px}
  .brand{border:0;padding-bottom:10px;margin-bottom:6px}
  .menu-label,.side-foot{display:none}
  .side nav{flex-direction:row;overflow-x:auto;gap:6px;padding-bottom:4px}
  .side nav a{white-space:nowrap;padding:8px 12px}
  main{padding:20px 14px}
}
@media print{
  .side,.foot,.noprint{display:none!important}
  body{background:#fff}.card{box-shadow:none;border:0}.app{display:block}
}

</style>
</head>
<body>
<div class="app">
<aside class="side">
  <div class="brand">
    <div class="logo logo-img"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" width="44" height="44" role="img" aria-label="Logo Kopdes Merah Putih">
  <rect x="2" y="2" width="60" height="60" rx="14" fill="#ffffff"/>
  <!-- Tiang & Bendera Merah Putih -->
  <line x1="36" y1="6" x2="36" y2="24" stroke="#d90429" stroke-width="2.2" stroke-linecap="round"/>
  <path d="M36 7 C40 5.5, 44 8.5, 48 7 L48 11.5 C44 13, 40 10, 36 11.5 Z" fill="#d90429"/>
  <path d="M36 11.5 C40 10, 44 13, 48 11.5 L48 16 C44 17.5, 40 14.5, 36 16 Z" fill="#ffffff" stroke="#d90429" stroke-width="0.7"/>
  <!-- Atap & Bingkai Rumah Merah -->
  <path d="M10 31 L36 16 L36 48 L54 48" fill="none" stroke="#d90429" stroke-width="4.2" stroke-linecap="round" stroke-linejoin="round"/>
  <path d="M14 29 L14 52 L50 52" fill="none" stroke="#d90429" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"/>
  <!-- Jendela 4 kotak -->
  <rect x="19" y="34" width="5" height="5" rx="0.8" fill="#7b7d86"/>
  <rect x="26" y="34" width="5" height="5" rx="0.8" fill="#7b7d86"/>
  <rect x="19" y="41" width="5" height="5" rx="0.8" fill="#7b7d86"/>
  <rect x="26" y="41" width="5" height="5" rx="0.8" fill="#7b7d86"/>
  <!-- Tangkai Padi Emas -->
  <path d="M31 54 C35 45, 37 35, 37 25" fill="none" stroke="#c8961e" stroke-width="2" stroke-linecap="round"/>
  <ellipse cx="34.5" cy="29" rx="2.4" ry="1.3" transform="rotate(-35 34.5 29)" fill="#e0ad2b"/>
  <ellipse cx="39.5" cy="30" rx="2.4" ry="1.3" transform="rotate(35 39.5 30)" fill="#e0ad2b"/>
  <ellipse cx="34" cy="34.5" rx="2.4" ry="1.3" transform="rotate(-35 34 34.5)" fill="#e0ad2b"/>
  <ellipse cx="39" cy="35.5" rx="2.4" ry="1.3" transform="rotate(35 39 35.5)" fill="#e0ad2b"/>
  <ellipse cx="33.2" cy="40" rx="2.4" ry="1.3" transform="rotate(-35 33.2 40)" fill="#e0ad2b"/>
  <ellipse cx="38.2" cy="41" rx="2.4" ry="1.3" transform="rotate(35 38.2 41)" fill="#e0ad2b"/>
</svg></div>
    <div><b>KOPDES</b><span>Merah Putih</span></div>
  </div>
  <div class="menu-label">Menu</div>
  <nav>
    <?php foreach ($menu as $slug => [$icon, $label]): ?>
      <a href="<?= h(page_url($slug)) ?>" class="<?= $page === $slug ? 'active' : '' ?>"><i><?= $icon ?></i><?= $label ?></a>
    <?php endforeach; ?>
  </nav>
  <div class="side-foot">Simpan Pinjam &amp; Sembako</div>
</aside>
<div class="content">
<main>
<?php if (!empty($_SESSION['flash'])): [$fm, $ft] = $_SESSION['flash']; unset($_SESSION['flash']); ?>
  <div class="flash <?= $ft ?>"><?= $ft === 'ok' ? '✅' : '⚠️' ?> <?= h($fm) ?></div>
<?php endif; ?>
<div class="page-head">
  <h1><?= h($title) ?></h1>
  <div class="date"><?= date('j') . ' ' . $bulan[date('n') - 1] . ' ' . date('Y') ?></div>
</div>

<?php
if ($page === 'dashboard') {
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
            <td class="noprint"><a class="btn sm sec" href="<?= h(page_url('pinjaman', ['kartu' => $r['No_Pinjaman']])) ?>">Kartu</a></td>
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
    <?php
} elseif (in_array($page, ['anggota', 'pengurus', 'jenis', 'barang'], true)) {
    crud_view($masterConfigs[$page], page_url($page));
} elseif ($page === 'simpanan') {
    if (isset($_GET['bukti'])) {
        $s = $pdo->prepare("SELECT * FROM v_bukti_setoran WHERE No_Setoran=? ORDER BY Kode_Jenis");
        $s->execute([$_GET['bukti']]);
        $rows = $s->fetchAll();
        if (!$rows) { echo '<div class="card">Data tidak ditemukan.</div>'; }
        else {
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
                <a class="btn sec" href="<?= h(page_url('simpanan')) ?>">Kembali</a>
              </p>
            </div>
            <?php
        }
    } else {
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
                  <a class="btn sm sec" href="<?= h(page_url('simpanan', ['bukti' => $r['No_Setoran']])) ?>">Bukti</a>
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
        <?php
    }
} elseif ($page === 'pinjaman') {
    $pengurus = $pdo->query("SELECT * FROM pengurus ORDER BY ID_Pengurus")->fetchAll();
    if (isset($_GET['kartu'])) {
        $s = $pdo->prepare("SELECT * FROM v_kartu_pinjaman WHERE No_Pinjaman=? ORDER BY Angsuran_Ke");
        $s->execute([$_GET['kartu']]);
        $rows = $s->fetchAll();
        if (!$rows) { echo '<div class="card">Data tidak ditemukan.</div>'; }
        else {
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
                  <a class="btn sec" href="<?= h(page_url('pinjaman')) ?>">Kembali</a>
                </div>
              </form>
            </div>
            <?php
        }
    } else {
        $anggota = $pdo->query("SELECT ID_Anggota, Nama_Anggota FROM anggota ORDER BY Nama_Anggota")->fetchAll();
        $list = $pdo->query("
            SELECT pp.*, a.Nama_Anggota, g.Nama_Pengurus, COALESCE(SUM(an.Jumlah_Bayar),0) bayar
            FROM pengajuan_pinjaman pp
            JOIN anggota a ON a.ID_Anggota = pp.ID_Anggota
            JOIN pengurus g ON g.ID_Pengurus = pp.ID_Pengurus
            LEFT JOIN angsuran an ON an.No_Pinjaman = pp.No_Pinjaman
            GROUP BY pp.No_Pinjaman, a.Nama_Anggota, g.Nama_Pengurus
            ORDER BY pp.Tgl_Pengajuan DESC, pp.No_Pinjaman DESC")->fetchAll();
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
                  <a class="btn sm sec" href="<?= h(page_url('pinjaman', ['kartu' => $r['No_Pinjaman']])) ?>">Kartu</a>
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
        <?php
    }
} elseif ($page === 'sembako') {
    if (isset($_GET['struk'])) {
        $s = $pdo->prepare("SELECT * FROM v_struk_belanja WHERE No_Transaksi=? ORDER BY Kode_Barang");
        $s->execute([$_GET['struk']]);
        $rows = $s->fetchAll();
        if (!$rows) { echo '<div class="card">Data tidak ditemukan.</div>'; }
        else {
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
                <a class="btn sec" href="<?= h(page_url('sembako')) ?>">Kembali</a>
              </p>
            </div>
            <?php
        }
    } else {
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
                  <a class="btn sm sec" href="<?= h(page_url('sembako', ['struk' => $r['No_Transaksi']])) ?>">Struk</a>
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
        <?php
    }
}
?>
</main>
<footer class="foot">© <?= date('Y') ?> Koperasi Desa Merah Putih — Sistem Informasi Simpan Pinjam &amp; Sembako</footer>
</div><!-- /content -->
</div><!-- /app -->
</body>
</html>
