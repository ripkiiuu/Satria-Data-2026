<?php
/**
 * GLUCAST — Autentikasi demo & otorisasi berbasis peran.
 *
 * CATATAN KEAMANAN:
 * Ini adalah mekanisme akses DEMO untuk prototipe lokal. Kredensial disimpan
 * sebagai hash password di sisi server dan peran TIDAK pernah dibaca dari
 * parameter browser. Untuk produksi, ganti dengan identity provider / database
 * pengguna sungguhan, HTTPS, dan audit log.
 */

declare(strict_types=1);

const SESSION_IDLE_SECONDS = 3600;

const DEMO_ACCOUNTS = [
    'admin' => [
        'hash'       => '$2y$10$EGX1lJRAuCp7PpbH1qj3M.Q.tQnWvED0dnaJOGyIfnwpxeO.qPfkG', // glucast-admin
        'role'      => 'admin',
        'name'      => 'Dr. Rani Prameswari',
        'title'     => 'Administrator Monitoring',
        'patient_id'=> null,
    ],
    'pasien559' => [
        'hash'       => '$2y$10$w1o2HDJ5DDIm.P.Q0dsQdetzNtoeP9LF87df1UNJ2QFapCVvylPre', // glucast-pasien
        'role'      => 'patient',
        'name'      => 'Pasien 559',
        'title'     => 'Akun Pasien Demo',
        'patient_id'=> '559',
    ],
    'pasien563' => [
        'hash'       => '$2y$10$w1o2HDJ5DDIm.P.Q0dsQdetzNtoeP9LF87df1UNJ2QFapCVvylPre', // glucast-pasien
        'role'      => 'patient',
        'name'      => 'Pasien 563',
        'title'     => 'Akun Pasien Demo',
        'patient_id'=> '563',
    ],
];

function app_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name('glucast_demo');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();

    // Kedaluwarsa karena tidak ada aktivitas.
    if (isset($_SESSION['user'], $_SESSION['last_activity'])
        && (time() - (int) $_SESSION['last_activity']) > SESSION_IDLE_SECONDS) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['last_activity'] = time();
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function is_admin(): bool
{
    return (current_user()['role'] ?? null) === 'admin';
}

function is_patient(): bool
{
    return (current_user()['role'] ?? null) === 'patient';
}

function login_user(string $username, string $password): bool
{
    $now      = time();
    $key      = 'login_attempts';
    $attempts = array_values(array_filter(
        $_SESSION[$key] ?? [],
        static fn ($t) => ($now - (int) $t) < 300
    ));
    if (count($attempts) >= 8) {
        $_SESSION[$key] = $attempts;
        return false;
    }

    $username = strtolower(trim($username));
    $account  = DEMO_ACCOUNTS[$username] ?? null;

    if (!$account || !password_verify($password, $account['hash'])) {
        $attempts[]     = $now;
        $_SESSION[$key] = $attempts;
        return false;
    }

    session_regenerate_id(true);
    $_SESSION['user'] = [
        'username'   => $username,
        'role'       => $account['role'],
        'name'       => $account['name'],
        'title'      => $account['title'],
        'patient_id' => $account['patient_id'],
        'login_at'   => date('c'),
    ];
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    unset($_SESSION[$key]);
    return true;
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 42000,
            'path'     => $params['path'],
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    session_destroy();
}

function redirect(string $path): never
{
    header('Location: ' . $path);
    exit;
}

function require_login(): void
{
    if (!current_user()) {
        redirect('/login.php');
    }
}

function require_admin(): void
{
    require_login();
    if (!is_admin()) {
        abort_page(403, 'Akses ditolak', 'Halaman ini hanya tersedia untuk administrator rumah sakit.');
    }
}

function require_patient(): void
{
    require_login();
    if (!is_patient()) {
        redirect('/admin/dashboard.php');
    }
}

/** Pastikan pasien hanya dapat membuka record miliknya sendiri. */
function require_patient_scope(string $patientId): void
{
    require_login();
    if (is_patient() && (string) (current_user()['patient_id'] ?? '') !== $patientId) {
        abort_page(403, 'Akses ditolak', 'Anda hanya dapat mengakses data pasien yang terhubung dengan akun demo Anda.');
    }
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $sent = $_POST['csrf'] ?? '';
    if (!is_string($sent) || !hash_equals($_SESSION['csrf'] ?? '', $sent)) {
        abort_page(419, 'Sesi kedaluwarsa', 'Token keamanan formulir tidak valid. Silakan muat ulang halaman dan coba lagi.');
    }
}

function flash(string $key, ?string $message = null): ?string
{
    if ($message !== null) {
        $_SESSION['flash'][$key] = $message;
        return null;
    }
    $value = $_SESSION['flash'][$key] ?? null;
    unset($_SESSION['flash'][$key]);
    return $value;
}

function abort_page(int $code, string $title, string $message): never
{
    http_response_code($code);
    $user = current_user();
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<title><?= h($title) ?> — GLUCAST</title>
<link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
<link rel="preload" href="/assets/fonts/plus-jakarta-sans.woff2" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="/assets/fonts/bricolage-grotesque.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="/assets/glucast.css?v=<?= ASSET_VERSION ?>">
<meta name="theme-color" content="#F7F6F2">
</head>
<body class="standalone-page">
<main class="standalone-card" role="main">
    <div class="brand-lockup brand-lockup--sm">
        <span class="brand-mark" aria-hidden="true">
            <img src="/assets/glucast-mark.svg" width="44" height="44" alt="">
        </span>
        <span class="brand-word">GLUCAST</span>
    </div>
    <h1><?= h($title) ?></h1>
    <p><?= h($message) ?></p>
    <div class="standalone-actions">
        <a class="btn btn-primary" href="<?= $user ? (is_admin() ? '/admin/dashboard.php' : '/patient/dashboard.php') : '/login.php' ?>">
            <?= $user ? 'Kembali ke ruang kerja' : 'Ke halaman masuk' ?>
        </a>
    </div>
</main>
</body>
</html>
    <?php
    exit;
}

app_session_start();
