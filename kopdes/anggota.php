<?php
require 'config.php';
require 'crud.php';
$cfg = [
    'table' => 'anggota', 'pk' => 'ID_Anggota', 'title' => 'Daftar Anggota',
    'fields' => [
        'ID_Anggota'   => ['label' => 'ID Anggota', 'ph' => 'A003'],
        'Nama_Anggota' => ['label' => 'Nama Anggota'],
        'Alamat'       => ['label' => 'Alamat'],
        'Dusun'        => ['label' => 'Dusun'],
        'RW'           => ['label' => 'RW', 'ph' => '01'],
        'No_HP'        => ['label' => 'No. HP'],
    ],
];
crud_handle($cfg);
$title = 'Data Anggota';
require 'header.php';
crud_view($cfg);
require 'footer.php';
