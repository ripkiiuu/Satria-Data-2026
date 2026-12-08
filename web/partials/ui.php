<?php
declare(strict_types=1);

function icon(string $name, int $size = 18): string
{
    $paths = [
        'grid'      => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        'users'     => '<circle cx="9" cy="8" r="3.2"/><path d="M3 20c0-3.2 2.7-5.5 6-5.5s6 2.3 6 5.5"/><path d="M16 5.2a3.2 3.2 0 010 6.1"/><path d="M18 20c0-2.6-1-4.6-2.8-5.6"/>',
        'pulse'     => '<polyline points="2 12 6 12 8.5 6 11.5 18 14 12 22 12"/>',
        'cpu'       => '<rect x="6" y="6" width="12" height="12" rx="2"/><rect x="10" y="10" width="4" height="4" rx="1"/><path d="M9 2v3M15 2v3M9 19v3M15 19v3M2 9h3M2 15h3M19 9h3M19 15h3"/>',
        'info'      => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5"/><circle cx="12" cy="8" r=".8" fill="currentColor" stroke="none"/>',
        'clock'     => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3.5 2"/>',
        'history'   => '<path d="M3 12a9 9 0 109-9 9 9 0 00-6.4 2.6L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l3.5 2"/>',
        'logout'    => '<path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 7"/><path d="M21 12H9"/>',
        'menu'      => '<path d="M3 6h18M3 12h18M3 18h18"/>',
        'close'     => '<path d="M18 6L6 18M6 6l12 12"/>',
        'arrow'     => '<path d="M5 12h14"/><path d="M13 6l6 6-6 6"/>',
        'search'    => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/>',
        'plus'      => '<path d="M12 5v14M5 12h14"/>',
        'alert'     => '<path d="M10.3 3.9L1.8 18a2 2 0 001.7 3h16.9a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z"/><path d="M12 9v4"/><circle cx="12" cy="17" r=".8" fill="currentColor" stroke="none"/>',
        'check'     => '<path d="M20 6L9 17l-5-5"/>',
        'shield'    => '<path d="M12 3l8 3v5c0 5-3.4 8.5-8 10-4.6-1.5-8-5-8-10V6l8-3z"/><path d="M9 12l2 2 4-4"/>',
        'activity'  => '<path d="M3 12h4l2.5-7 4 14 2.5-7H21"/>',
        'chart'     => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
        'chevron'   => '<path d="M9 6l6 6-6 6"/>',
        'download'  => '<path d="M12 3v12"/><path d="M7 10l5 5 5-5"/><path d="M4 21h16"/>',
        'filter'    => '<path d="M3 5h18l-7 8v6l-4 2v-8L3 5z"/>',
        'eye'       => '<path d="M2 12s3.5-6.5 10-6.5S22 12 22 12s-3.5 6.5-10 6.5S2 12 2 12z"/><circle cx="12" cy="12" r="2.6"/>',
        'drop'      => '<path d="M12 3s6 6.4 6 10.5A6 6 0 016 13.5C6 9.4 12 3 12 3z"/>',
        'trend'     => '<path d="M3 17l6-6 4 4 8-8"/><path d="M15 7h6v6"/>',
    ];
    $d = $paths[$name] ?? $paths['info'];
    return '<svg class="icon" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $d . '</svg>';
}

function user_initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    if (count($parts) >= 2) {
        return strtoupper(substr($parts[0], 0, 1) . substr($parts[1], 0, 1));
    }
    return strtoupper(substr($name, 0, 2));
}

function ui_role_label(): string
{
    return is_admin() ? 'Administrator rumah sakit' : 'Pasien';
}

function ui_start(string $title, string $active, string $bodyClass = '', ?array $apiStatus = null): void
{
    $user  = current_user();
    $nav   = nav_items();
    $items = [];
    foreach ($nav as $key => $item) {
        $items[$item['section']][] = ['key' => $key] + $item;
    }
    $current = $nav[$active] ?? null;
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
<body class="app-body <?= h($bodyClass) ?>">
<a class="skip-link" href="#main-content">Lewati ke konten utama</a>
<div class="app-shell">
    <aside class="sidebar" id="app-sidebar" aria-label="Navigasi utama">
        <div class="sidebar-head">
            <a class="brand" href="<?= is_admin() ? '/admin/dashboard.php' : '/patient/dashboard.php' ?>">
                <span class="brand-mark" aria-hidden="true">
                    <img src="/assets/glucast-mark.svg" width="44" height="44" alt="">
                </span>
                <span class="brand-text">
                    <span class="brand-word">GLUCAST</span>
                    <span class="brand-tagline"><?= is_admin() ? 'Monitoring klinis' : 'Ruang pasien' ?></span>
                </span>
            </a>
        </div>

        <div class="sidebar-scroll">
            <nav class="nav">
                <?php foreach ($items as $section => $links): ?>
                <div class="nav-section">
                    <div class="nav-label"><?= h($section) ?></div>
                    <?php foreach ($links as $link): ?>
                    <a class="nav-link<?= $link['key'] === $active ? ' is-active' : '' ?>"
                       href="<?= h($link['href']) ?>"
                       <?= $link['key'] === $active ? 'aria-current="page"' : '' ?>>
                        <?= icon($link['icon']) ?>
                        <span><?= h($link['label']) ?></span>
                    </a>
                    <?php endforeach; ?>
                </div>
                <?php endforeach; ?>
            </nav>

            <div class="sidebar-note">
                <div class="sidebar-note-title"><?= icon('shield', 14) ?> Lingkungan demo</div>
                <p>Data berasal dari dataset riset OhioT1DM. Bukan rekam medis nyata dan bukan alat diagnosis.</p>
            </div>
        </div>

        <div class="sidebar-foot">
            <div class="user-card">
                <span class="avatar" aria-hidden="true"><?= h(user_initials($user['name'] ?? 'GL')) ?></span>
                <span class="user-meta">
                    <strong><?= h($user['name'] ?? 'Pengguna') ?></strong>
                    <span><?= h($user['title'] ?? '') ?></span>
                </span>
            </div>
            <form method="post" action="/logout.php" class="logout-form">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-ghost btn-sm btn-block"><?= icon('logout', 16) ?> Keluar</button>
            </form>
        </div>
    </aside>

    <div class="sidebar-scrim" data-sidebar-close></div>

    <div class="app-main">
        <header class="topbar">
            <button type="button" class="icon-btn topbar-menu" data-sidebar-toggle aria-label="Buka menu navigasi" aria-expanded="false" aria-controls="app-sidebar">
                <?= icon('menu', 20) ?>
            </button>
            <div class="topbar-context">
                <span><?= h(ui_role_label()) ?></span>
                <?php if ($current): ?><span class="topbar-sep" aria-hidden="true">/</span><strong><?= h($current['label']) ?></strong><?php endif; ?>
            </div>
            <div class="topbar-right">
                <?php if ($apiStatus !== null): ?>
                <span class="api-chip <?= !empty($apiStatus['online']) ? 'api-chip--on' : 'api-chip--off' ?>" title="<?= !empty($apiStatus['online']) ? 'Server AI terhubung' : 'Server AI tidak terhubung' ?>">
                    <span class="api-dot" aria-hidden="true"></span>
                    <?= !empty($apiStatus['online']) ? 'Server terhubung' : 'Server terputus' ?>
                </span>
                <?php endif; ?>
                <span class="demo-chip">Demo</span>
            </div>
        </header>

        <main id="main-content" class="page <?= h($bodyClass) ?>">
    <?php
}

function ui_end(): void
{
    ?>
        </main>
        <footer class="app-footer">
            <span>GLUCAST — prototipe riset prediksi gula darah · Dataset OhioT1DM</span>
            <span>Bukan pengganti diagnosis atau saran medis.</span>
        </footer>
    </div>
</div>
<script src="/assets/app.js?v=<?= ASSET_VERSION ?>"></script>
</body>
</html>
    <?php
}

function ui_page_header(string $title, string $description = '', string $actionsHtml = ''): void
{
    ?>
    <header class="page-head">
        <div class="page-head-text">
            <h1><?= h($title) ?></h1>
            <?php if ($description !== ''): ?><p><?= $description ?></p><?php endif; ?>
        </div>
        <?php if ($actionsHtml !== ''): ?><div class="page-head-actions"><?= $actionsHtml ?></div><?php endif; ?>
    </header>
    <?php
}

function ui_empty(string $title, string $body = '', string $actionHtml = '', string $iconName = 'info'): void
{
    ?>
    <div class="empty-state">
        <span class="empty-icon"><?= icon($iconName, 22) ?></span>
        <div>
            <strong><?= h($title) ?></strong>
            <?php if ($body !== ''): ?><p><?= h($body) ?></p><?php endif; ?>
            <?php if ($actionHtml !== ''): ?><div class="empty-actions"><?= $actionHtml ?></div><?php endif; ?>
        </div>
    </div>
    <?php
}

/** Pesan koneksi/server yang konsisten. */
function ui_api_alert(array $status): void
{
    if (!empty($status['online']) && !empty($status['model_loaded'])) {
        return;
    }
    $online = !empty($status['online']);
    if ($online) {
        $title = 'Fitur prediksi baru sedang tidak tersedia.';
        $body  = is_admin()
            ? 'Penyebab: ' . ($status['model_error'] ?: 'model AI belum dimuat.') . ' Data pasien dan riwayat prediksi tetap dapat dilihat.'
            : 'Data gula darah dan riwayat perkiraan Anda tetap dapat dilihat.';
    } else {
        $title = 'Server AI tidak terhubung.';
        $body  = is_admin()
            ? 'Jalankan server FastAPI (port 8000), lalu muat ulang halaman ini.'
            : 'Data belum dapat dimuat. Coba muat ulang halaman beberapa saat lagi.';
    }
    ?>
    <div class="notice notice--<?= $online ? 'warning' : 'danger' ?>" role="status" aria-live="polite">
        <?= icon('alert', 18) ?>
        <div>
            <strong><?= h($title) ?></strong>
            <p><?= h($body) ?></p>
        </div>
    </div>
    <?php
}
