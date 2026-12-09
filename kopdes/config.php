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

// Membuat ID berikutnya, mis. nextId('transaksi_simpanan','No_Setoran','S',3) => S004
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
