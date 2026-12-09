<?php
$cur = basename($_SERVER['PHP_SELF']);
$menu = [
    'index.php'    => ['🏠', 'Dashboard'],
    'anggota.php'  => ['👥', 'Anggota'],
    'pengurus.php' => ['🧑‍💼', 'Pengurus'],
    'jenis.php'    => ['🏷️', 'Jenis Simpanan'],
    'simpanan.php' => ['💰', 'Setoran'],
    'pinjaman.php' => ['🧾', 'Pinjaman'],
    'barang.php'   => ['📦', 'Barang'],
    'sembako.php'  => ['🛒', 'Belanja Sembako'],
];
$bulan = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
?><!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title ?? 'Kopdes') ?> - Koperasi Desa</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="style.css">
</head>
<body>
<div class="app">
<aside class="side">
  <div class="brand">
    <div class="logo">🌾</div>
    <div><b>Koperasi Desa</b><span>Merah Putih</span></div>
  </div>
  <div class="menu-label">Menu</div>
  <nav>
    <?php foreach ($menu as $file => [$icon, $label]): ?>
      <a href="<?= $file ?>" class="<?= $cur === $file ? 'active' : '' ?>"><i><?= $icon ?></i><?= $label ?></a>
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
  <h1><?= h($title ?? '') ?></h1>
  <div class="date"><?= date('j') . ' ' . $bulan[date('n') - 1] . ' ' . date('Y') ?></div>
</div>
