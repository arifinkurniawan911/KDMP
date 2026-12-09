<?php
require 'config.php';
require 'crud.php';
$cfg = [
    'table' => 'barang_sembako', 'pk' => 'Kode_Barang', 'title' => 'Daftar Barang Sembako',
    'fields' => [
        'Kode_Barang'  => ['label' => 'Kode Barang', 'ph' => 'B04'],
        'Nama_Barang'  => ['label' => 'Nama Barang'],
        'Satuan'       => ['label' => 'Satuan', 'ph' => 'Karung / Botol / Bungkus'],
        'Harga_Satuan' => ['label' => 'Harga Satuan', 'type' => 'money'],
        'Stok'         => ['label' => 'Stok', 'type' => 'number', 'default' => 0],
    ],
];
crud_handle($cfg);
$title = 'Barang Sembako';
require 'header.php';
crud_view($cfg);
require 'footer.php';
