<?php
require 'config.php';
require 'crud.php';
$cfg = [
    'table' => 'jenis_simpanan', 'pk' => 'Kode_Jenis', 'title' => 'Daftar Jenis Simpanan',
    'fields' => [
        'Kode_Jenis' => ['label' => 'Kode Jenis', 'ph' => 'JS04'],
        'Nama_Jenis' => ['label' => 'Nama Jenis'],
    ],
];
crud_handle($cfg);
$title = 'Jenis Simpanan';
require 'header.php';
crud_view($cfg);
require 'footer.php';
