<?php
require 'config.php';
require 'crud.php';
$cfg = [
    'table' => 'pengurus', 'pk' => 'ID_Pengurus', 'title' => 'Daftar Pengurus',
    'fields' => [
        'ID_Pengurus'   => ['label' => 'ID Pengurus', 'ph' => 'G03'],
        'Nama_Pengurus' => ['label' => 'Nama Pengurus'],
        'Jabatan'       => ['label' => 'Jabatan', 'ph' => 'Ketua / Sekretaris / Bendahara'],
    ],
];
crud_handle($cfg);
$title = 'Data Pengurus';
require 'header.php';
crud_view($cfg);
require 'footer.php';
