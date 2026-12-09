<?php
/*
 * CRUD generik untuk tabel master.
 * $c = [
 *   'table'=>'anggota', 'pk'=>'ID_Anggota', 'title'=>'Data Anggota',
 *   'fields'=>[ 'Kolom'=>['label'=>'Label','type'=>'text|number|money|select','opts'=>[],'ph'=>''], ... ]
 * ]
 * Panggil crud_handle() SEBELUM include header.php, lalu crud_view() sesudahnya.
 */
function crud_handle(array $c) {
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
    go($_SERVER['PHP_SELF']);
}

function crud_view(array $c) {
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
          <?php if ($edit): ?><a class="btn sec" href="<?= h($_SERVER['PHP_SELF']) ?>">Batal</a><?php endif; ?>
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
            <a class="btn sm sec" href="?edit=<?= urlencode($r[$pk]) ?>">Edit</a>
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
