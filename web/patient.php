<?php
declare(strict_types=1);
/**
 * Kompatibilitas URL lama.
 * Halaman detail pasien telah dipindahkan ke /admin/patient.php (administrator)
 * dan /patient/dashboard.php (pasien). Tidak ada data yang ditampilkan di sini.
 */
require_once __DIR__ . '/bootstrap.php';
require_login();

$pid = trim((string) ($_GET['id'] ?? ''));
if (is_admin()) {
    redirect($pid !== '' ? '/admin/patient.php?id=' . rawurlencode($pid) : '/admin/patients.php');
}
redirect('/patient/dashboard.php');
