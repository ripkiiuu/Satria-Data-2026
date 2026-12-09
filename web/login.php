<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

if (current_user()) {
    redirect(is_admin() ? '/admin/dashboard.php' : '/patient/dashboard.php');
}

$error    = null;
$username = '';
$mode     = (($_POST['mode'] ?? $_GET['mode'] ?? 'patient') === 'admin') ? 'admin' : 'patient';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $mode     = $_POST['mode'] === 'admin' ? 'admin' : 'patient';

    if ($username === '' || $password === '') {
        $error = 'Masukkan nama pengguna dan kata sandi.';
    } elseif (login_user($username, $password)) {
        redirect(is_admin() ? '/admin/dashboard.php' : '/patient/dashboard.php');
    } else {
        $error = 'Nama pengguna atau kata sandi tidak cocok. Periksa kembali kredensial demo.';
    }
}

$patientRejected = $mode === 'patient' && $username !== '' && str_starts_with(strtolower($username), 'admin');
$adminRejected   = $mode === 'admin' && $username !== '' && str_starts_with(strtolower($username), 'pasien');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>Masuk — GLUCAST</title>
    <link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
    <link rel="preload" href="/assets/fonts/plus-jakarta-sans.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="/assets/fonts/bricolage-grotesque.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="/assets/glucast.css?v=<?= ASSET_VERSION ?>">
    <meta name="theme-color" content="#F7F6F2">
</head>
<body class="login-body">

<main class="login-shell">
    <section class="login-intro" aria-labelledby="login-brand">
        <div class="login-intro-top">
            <a class="brand" id="login-brand" href="/">
                <span class="brand-mark" aria-hidden="true">
                    <img src="/assets/glucast-mark.svg" width="34" height="34" alt="">
                </span>
                <span class="brand-text">
                    <span class="brand-word">GLUCAST</span>
                    <span class="brand-tagline">Memahami gula darah</span>
                </span>
            </a>

            <a class="login-back" href="/">← Kembali ke beranda</a>
            <h1>Gula darah Anda, <em>30 menit lebih awal.</em></h1>
            <p class="login-lede">
                Masuk dengan akun demo untuk melihat pembacaan terakhir, perkiraan 30 menit,
                dan alasan di balik setiap angka.
            </p>
        </div>

        <div class="login-intro-foot">
            <span>Prototipe riset · Dataset OhioT1DM</span>
            <span>Bukan alat diagnosis</span>
        </div>
    </section>

    <section class="login-panel" aria-labelledby="login-title">
        <div class="login-card">
            <div class="login-head">
                <h2 id="login-title">Masuk</h2>
                <p>Pilih peran, lalu pakai salah satu akun demo di bawah.</p>
            </div>

            <div class="login-tabs" role="group" aria-label="Pilih peran demo">
                <button type="button" class="login-tab<?= $mode !== 'admin' ? ' is-active' : '' ?>"
                        aria-pressed="<?= $mode !== 'admin' ? 'true' : 'false' ?>" data-login-mode="patient">
                    <?= icon('users', 16) ?> Pasien
                </button>
                <button type="button" class="login-tab<?= $mode === 'admin' ? ' is-active' : '' ?>"
                        aria-pressed="<?= $mode === 'admin' ? 'true' : 'false' ?>" data-login-mode="admin">
                    <?= icon('shield', 16) ?> Admin
                </button>
            </div>

            <?php if ($error): ?>
            <div class="notice notice--danger" role="alert">
                <?= icon('alert', 17) ?>
                <div><strong>Gagal masuk</strong><p><?= h($error) ?></p></div>
            </div>
            <?php endif; ?>

            <form method="post" action="/login.php" class="login-form" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="mode" id="loginMode" value="<?= h($mode) ?>">

                <div class="field">
                    <label class="field-label" for="username">Username</label>
                    <input class="input" type="text" id="username" name="username" autocomplete="username"
                           value="<?= h($username) ?>" placeholder="<?= $mode === 'admin' ? 'admin…' : 'pasien559…' ?>" spellcheck="false" autocapitalize="none" required>
                </div>

                <div class="field">
                    <label class="field-label" for="password">Password</label>
                    <input class="input" type="password" id="password" name="password"
                            autocomplete="current-password" placeholder="Masukkan password…" required>
                    <button class="password-toggle" type="button" id="show-password" aria-pressed="false">Tampilkan password</button>
                </div>

                <?php if ($patientRejected || $adminRejected): ?>
                <p class="field-hint field-hint--warning">Akun ini bukan akun <?= $mode === 'admin' ? 'administrator' : 'pasien' ?>. Pilih tab peran yang sesuai.</p>
                <?php endif; ?>

                <button type="submit" class="btn btn-primary btn-lg btn-block">Masuk ke GLUCAST <?= icon('arrow', 17) ?></button>
            </form>

            <div class="demo-box">
                <div class="demo-box-head">
                    <strong>Tiga akun demo</strong>
                    <span>Tidak perlu mendaftar</span>
                </div>
                <div class="demo-account" data-demo-user="pasien559" data-demo-pass="glucast-pasien" data-demo-mode="patient">
                    <div>
                        <span class="demo-role">Pasien 559 · data milik sendiri</span>
                        <span class="credential-line">Username <code>pasien559</code></span>
                        <span class="credential-line">Password <code>glucast-pasien</code></span>
                    </div>
                    <button type="button" class="btn btn-secondary btn-sm" data-fill-demo aria-label="Gunakan akun pasien 559">Gunakan akun</button>
                </div>
                <div class="demo-account" data-demo-user="pasien563" data-demo-pass="glucast-pasien" data-demo-mode="patient">
                    <div>
                        <span class="demo-role">Pasien 563 · data milik sendiri</span>
                        <span class="credential-line">Username <code>pasien563</code></span>
                        <span class="credential-line">Password <code>glucast-pasien</code></span>
                    </div>
                    <button type="button" class="btn btn-secondary btn-sm" data-fill-demo aria-label="Gunakan akun pasien 563">Gunakan akun</button>
                </div>
                <div class="demo-account" data-demo-user="admin" data-demo-pass="glucast-admin" data-demo-mode="admin">
                    <div>
                        <span class="demo-role">Admin · seluruh pasien demo</span>
                        <span class="credential-line">Username <code>admin</code></span>
                        <span class="credential-line">Password <code>glucast-admin</code></span>
                    </div>
                    <button type="button" class="btn btn-secondary btn-sm" data-fill-demo aria-label="Gunakan akun admin">Gunakan akun</button>
                </div>
                <p class="demo-fill-note" data-demo-feedback role="status" aria-live="polite"></p>
                <p class="demo-note">Riwayat prediksi tiap pasien terpisah. Data admin mencakup seluruh pasien demo.</p>
            </div>
        </div>

        <p class="login-legal">
            Lingkungan demonstrasi. Jangan gunakan data pasien nyata. Prediksi model bukan diagnosis
            dan tidak menggantikan penilaian tenaga medis.
        </p>
    </section>
</main>

<script>
(function () {
    const modeInput = document.getElementById('loginMode');
    const username  = document.getElementById('username');
    const password  = document.getElementById('password');
    const tabs      = document.querySelectorAll('[data-login-mode]');
    const feedback  = document.querySelector('[data-demo-feedback]');
    document.getElementById('show-password').addEventListener('click', function () {
        const show = password.type === 'password';
        password.type = show ? 'text' : 'password';
        this.textContent = show ? 'Sembunyikan password' : 'Tampilkan password';
        this.setAttribute('aria-pressed', String(show));
    });

    function setMode(mode) {
        modeInput.value = mode;
        tabs.forEach(function (tab) {
            const active = tab.dataset.loginMode === mode;
            tab.classList.toggle('is-active', active);
            tab.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
        username.placeholder = mode === 'admin' ? 'admin…' : 'pasien559…';
    }

    tabs.forEach(function (tab) {
        tab.addEventListener('click', function () { setMode(tab.dataset.loginMode); });
    });

    document.querySelectorAll('[data-fill-demo]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const row = btn.closest('.demo-account');
            const role = row.querySelector('.demo-role').textContent.split('·')[0].trim();
            setMode(row.dataset.demoMode);
            username.value = row.dataset.demoUser;
            password.value = row.dataset.demoPass;
            if (feedback) {
                feedback.textContent = 'Akun ' + role + ' sudah diisi. Tekan “Masuk ke GLUCAST”.';
            }
            password.focus();
        });
    });
})();
</script>
</body>
</html>
