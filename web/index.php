<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

/* Landing page publik. Semua angka diambil dari artefak project (bukan karangan). */
$user = current_user();
$appUrl = $user ? (is_admin() ? '/admin/dashboard.php' : '/patient/dashboard.php') : '/login.php';

/* ── Cuplikan data asli (pasien 559, 6 jam terakhir data testing) ─────── */
$sample = json_decode((string) @file_get_contents(__DIR__ . '/assets/landing-sample.json'), true) ?: [];
$vals   = array_map('floatval', $sample['values'] ?? []);
$times  = $sample['timestamps'] ?? [];
$pred   = isset($sample['prediction']['value']) ? (float) $sample['prediction']['value'] : null;

/* ── Hasil perbandingan metode (results/evaluasi_pembanding.json) ──────── */
$cmp = json_decode((string) @file_get_contents(dirname(__DIR__) . '/results/evaluasi_pembanding.json'), true) ?: [];
$overall = $cmp['overall'] ?? [];
$methods = $cmp['methods'] ?? [];
$nTest   = (int) ($overall['persistence']['n'] ?? 0);
$maxRmse = 0.0;
foreach ($overall as $m) { $maxRmse = max($maxRmse, (float) ($m['RMSE'] ?? 0)); }
$fmt = static fn (float $v, int $d = 1): string => number_format($v, $d, ',', '.');

/** Grafik SVG statis: garis terukur, pita target 70–180, garis putus menuju titik perkiraan. */
function landing_chart(array $vals, array $times, ?float $pred): string
{
    if (count($vals) < 2) {
        return '';
    }
    $W = 640; $H = 300; $l = 44; $r = 72; $t = 18; $b = 30;
    $steps = count($vals) - 1 + ($pred !== null ? 6 : 0);
    $yMin = 40.0;
    $yMax = max(260.0, ceil((max($vals) + 20) / 20) * 20);
    $x = static fn (float $i): float => $l + $i / $steps * ($W - $l - $r);
    $y = static fn (float $v): float => $t + (1 - ($v - $yMin) / ($yMax - $yMin)) * ($H - $t - $b);

    $svg = '<svg viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="Grafik gula darah 6 jam terakhir pasien 559 dan satu titik perkiraan 30 menit ke depan">';
    // pita target
    $svg .= sprintf('<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" fill="#E6F3EC"/>', $l, $y(180), $W - $l - $r, $y(70) - $y(180));
    // garis bantu
    foreach ([70, 180, 250] as $g) {
        $svg .= sprintf('<line x1="%.1f" x2="%.1f" y1="%.1f" y2="%.1f" stroke="%s" stroke-width="1" %s/>', $l, $W - $r, $y($g), $y($g), $g === 250 ? '#E3E1DA' : '#B9DCC8', $g === 250 ? 'stroke-dasharray="2 4"' : '');
        $svg .= sprintf('<text x="%.1f" y="%.1f" font-family="JetBrains Mono, monospace" font-size="10.5" fill="#6B7077" text-anchor="end">%d</text>', $l - 8, $y($g) + 3.5, $g);
    }
    // label waktu (tiap 2 jam)
    foreach ($vals as $i => $_) {
        if ($i % 24 === 0 || $i === count($vals) - 1) {
            $svg .= sprintf('<text x="%.1f" y="%d" font-family="JetBrains Mono, monospace" font-size="10.5" fill="#6B7077" text-anchor="middle">%s</text>', $x($i), $H - 9, htmlspecialchars((string) ($times[$i] ?? '')));
        }
    }
    // garis terukur
    $pts = [];
    foreach ($vals as $i => $v) { $pts[] = sprintf('%.1f,%.1f', $x($i), $y($v)); }
    $svg .= '<polyline points="' . implode(' ', $pts) . '" fill="none" stroke="#111418" stroke-width="2.25" stroke-linejoin="round" stroke-linecap="round"/>';
    $lastI = count($vals) - 1; $lastV = end($vals);
    $svg .= sprintf('<circle cx="%.1f" cy="%.1f" r="4" fill="#111418"/>', $x($lastI), $y($lastV));
    // garis "sekarang"
    $svg .= sprintf('<line x1="%1$.1f" x2="%1$.1f" y1="%2$d" y2="%3$d" stroke="#111418" stroke-width="1" stroke-dasharray="1 3"/>', $x($lastI), $t, $H - $b);
    $svg .= sprintf('<text x="%.1f" y="%d" font-family="JetBrains Mono, monospace" font-size="10.5" fill="#111418" text-anchor="end">sekarang</text>', $x($lastI) - 6, $t + 10);
    if ($pred !== null) {
        $px = $x($lastI + 6); $py = $y($pred);
        $svg .= sprintf('<line x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f" stroke="#2F3FE0" stroke-width="2.25" stroke-dasharray="5 4"/>', $x($lastI), $y($lastV), $px, $py);
        $svg .= sprintf('<circle cx="%.1f" cy="%.1f" r="6.5" fill="#fff" stroke="#2F3FE0" stroke-width="2.5"/>', $px, $py);
        $svg .= sprintf('<text x="%.1f" y="%.1f" font-family="JetBrains Mono, monospace" font-size="11" fill="#2F3FE0">+30 mnt</text>', $px + 10, $py - 8);
        $svg .= sprintf('<text x="%.1f" y="%.1f" font-family="JetBrains Mono, monospace" font-size="11" fill="#2F3FE0" font-weight="700">%s</text>', $px + 10, $py + 8, number_format($pred, 1, ',', '.'));
    }
    return $svg . '</svg>';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <meta name="theme-color" content="#F7F6F2">
    <meta name="description" content="GLUCAST memperkirakan gula darah 30 menit ke depan dari data CGM 4 jam terakhir, lengkap dengan alasannya.">
    <title>GLUCAST — Gula darah 30 menit lebih awal</title>
    <link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
    <link rel="preload" href="/assets/fonts/bricolage-grotesque.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="/assets/fonts/plus-jakarta-sans.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="/assets/glucast.css?v=<?= ASSET_VERSION ?>">
</head>
<body class="lp">
<a class="skip-link" href="#konten">Lewati ke konten utama</a>

<header class="lp-nav">
    <div class="lp-wrap">
        <a class="brand" href="/" aria-label="GLUCAST, beranda">
            <span class="brand-mark" aria-hidden="true"><img src="/assets/glucast-mark.svg" width="34" height="34" alt=""></span>
            <span class="brand-text"><span class="brand-word" translate="no">GLUCAST</span></span>
        </a>
        <nav class="lp-nav-links" aria-label="Bagian halaman">
            <a href="#masalah">Masalah</a>
            <a href="#cara-kerja">Cara kerja</a>
            <a href="#bukti">Bukti</a>
            <a href="#untuk-siapa">Untuk siapa</a>
        </nav>
        <a class="btn btn-primary btn-sm" href="<?= h($appUrl) ?>"><?= $user ? 'Buka dashboard' : 'Masuk' ?> <?= icon('arrow', 14) ?></a>
    </div>
</header>

<main id="konten">
    <!-- HERO -->
    <section class="lp-hero">
        <div class="lp-wrap lp-hero-grid">
            <div>
                <p class="lp-kicker">Prototipe riset · <b>Satria Data 2026</b></p>
                <h1 class="lp-h1">Gula darah Anda, <span>30&nbsp;menit lebih&nbsp;awal.</span></h1>
                <p class="lp-lede">GLUCAST membaca catatan CGM 4 jam terakhir (gula darah, makanan, insulin, detak jantung, dan langkah) lalu memperkirakan angkanya setengah jam ke depan, lengkap dengan alasannya.</p>
                <div class="lp-cta">
                    <a class="btn btn-primary btn-lg" href="<?= h($appUrl) ?>"><?= $user ? 'Buka dashboard' : 'Coba demo' ?> <?= icon('arrow', 16) ?></a>
                    <a class="btn btn-secondary btn-lg" href="#cara-kerja">Lihat cara kerja</a>
                </div>
                <p class="lp-note">Akun demo tersedia di halaman masuk. Tidak perlu mendaftar.</p>
            </div>

            <?php if ($vals): ?>
            <figure class="lp-figure">
                <figcaption class="lp-figure-head">
                    <span><b>Pasien 559</b> · data uji OhioT1DM</span>
                    <span><?= h(($times[0] ?? '') . '–' . (end($times) ?: '')) ?></span>
                </figcaption>
                <?= landing_chart($vals, $times, $pred) ?>
                <div class="lp-figure-foot">
                    <div><span>Terukur</span><strong><?= h($fmt((float) end($vals), 0)) ?> <small>mg/dL</small></strong></div>
                    <div class="is-pred"><span>Perkiraan +30 mnt</span><strong><?= $pred !== null ? h($fmt($pred)) : '—' ?> <small>mg/dL</small></strong></div>
                    <div><span>Status</span><strong style="color:var(--normal-ink)">Normal</strong></div>
                </div>
            </figure>
            <?php endif; ?>
        </div>
    </section>

    <!-- 01 MASALAH -->
    <section class="lp-section" id="masalah">
        <div class="lp-wrap">
            <div class="lp-sec-head">
                <span class="lp-sec-num">01 / Masalah</span>
                <div>
                    <h2 class="lp-h2">Penderitanya banyak. Datanya jarang dibaca ke depan.</h2>
                    <p class="lp-sec-lede">Kebanyakan pasien hanya tahu gula darahnya saat mengukur. Penurunan berbahaya sering baru terasa setelah gejala muncul.</p>
                </div>
            </div>
            <div class="lp-facts">
                <div class="lp-fact">
                    <strong>19,5 jt</strong>
                    <p>orang dewasa Indonesia hidup dengan diabetes, terbanyak ke-5 di dunia.</p>
                    <cite>IDF Diabetes Atlas, edisi ke-10 (2021)</cite>
                </div>
                <div class="lp-fact">
                    <strong>3–4×</strong>
                    <p>cek glukometer per hari pada pemantauan mandiri. Di antara pengukuran, tidak ada data sama sekali.</p>
                    <cite>Pemantauan glukosa mandiri (SMBG)</cite>
                </div>
                <div class="lp-fact">
                    <strong>288×</strong>
                    <p>pembacaan per hari dari CGM, tiap 5 menit. Cukup rapat untuk memperkirakan arah berikutnya.</p>
                    <cite>Interval CGM pada dataset OhioT1DM</cite>
                </div>
            </div>
        </div>
    </section>

    <!-- 02 CARA KERJA -->
    <section class="lp-section" id="cara-kerja">
        <div class="lp-wrap">
            <div class="lp-sec-head">
                <span class="lp-sec-num">02 / Cara kerja</span>
                <div>
                    <h2 class="lp-h2">Tiga langkah, satu angka yang bisa dijelaskan.</h2>
                </div>
            </div>
            <div class="lp-steps">
                <div class="lp-step">
                    <span class="lp-step-num">01</span>
                    <h3>Baca 4 jam terakhir</h3>
                    <p>48 titik data, tiap 5 menit, dari enam jenis catatan.</p>
                    <div class="lp-step-vis"><div class="lp-chips"><span>gula darah</span><span>karbohidrat</span><span>insulin bolus</span><span>insulin basal</span><span>detak jantung</span><span>langkah</span></div></div>
                </div>
                <div class="lp-step">
                    <span class="lp-step-num">02</span>
                    <h3>Hitung dengan LSTM</h3>
                    <p>Jaringan saraf LSTM yang dilatih pada data 6 pasien menghasilkan satu nilai untuk 30 menit ke depan.</p>
                    <div class="lp-step-vis">
                        <svg viewBox="0 0 260 96" aria-hidden="true">
                            <?php for ($i = 0; $i < 12; $i++): ?><rect x="<?= 4 + $i * 9 ?>" y="<?= 30 + (int) (18 * sin($i / 2)) ?>" width="6" height="<?= 40 - (int) (18 * sin($i / 2)) ?>" fill="#111418"/><?php endfor; ?>
                            <text x="132" y="56" font-family="JetBrains Mono, monospace" font-size="13" fill="#6B7077">→</text>
                            <rect x="156" y="26" width="58" height="44" fill="none" stroke="#111418"/>
                            <text x="185" y="53" font-family="JetBrains Mono, monospace" font-size="11" fill="#111418" text-anchor="middle">LSTM</text>
                            <text x="224" y="56" font-family="JetBrains Mono, monospace" font-size="13" fill="#6B7077">→</text>
                            <circle cx="249" cy="48" r="7" fill="#fff" stroke="#2F3FE0" stroke-width="2.5"/>
                        </svg>
                    </div>
                </div>
                <div class="lp-step">
                    <span class="lp-step-num">03</span>
                    <h3>Jelaskan alasannya</h3>
                    <p>SHAP menunjukkan data mana yang paling mendorong angka naik atau turun, dalam bahasa sehari-hari.</p>
                    <div class="lp-step-vis">
                        <svg viewBox="0 0 260 96" aria-hidden="true">
                            <line x1="130" x2="130" y1="4" y2="92" stroke="#111418"/>
                            <rect x="130" y="12" width="92" height="14" fill="#D99A2B"/><text x="4" y="23" font-family="JetBrains Mono, monospace" font-size="10.5" fill="#4A4F55">karbohidrat</text>
                            <rect x="74" y="40" width="56" height="14" fill="#2F3FE0"/><text x="4" y="51" font-family="JetBrains Mono, monospace" font-size="10.5" fill="#4A4F55">basal</text>
                            <rect x="130" y="68" width="40" height="14" fill="#D99A2B"/><text x="4" y="79" font-family="JetBrains Mono, monospace" font-size="10.5" fill="#4A4F55">bolus</text>
                        </svg>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- 03 KONVENSIONAL VS GLUCAST -->
    <section class="lp-section lp-section--ink" aria-labelledby="banding-title">
        <div class="lp-wrap">
            <div class="lp-sec-head">
                <span class="lp-sec-num">03 / Dibanding cara biasa</span>
                <div>
                    <h2 class="lp-h2" id="banding-title">Dari “tahu saat diukur” ke “tahu sebelum terjadi”.</h2>
                </div>
            </div>
            <div class="table-wrap">
                <table class="lp-compare">
                    <thead><tr><th scope="col">Aspek</th><th scope="col">Glukometer konvensional</th><th scope="col">GLUCAST</th></tr></thead>
                    <tbody>
                        <tr><td>Frekuensi data</td><td>3–4 kali tusuk jari per hari</td><td>Tiap 5 menit dari CGM</td></tr>
                        <tr><td>Yang diketahui</td><td>Nilai saat diukur</td><td>Nilai sekarang + perkiraan 30 menit</td></tr>
                        <tr><td>Hipoglikemia</td><td>Diketahui setelah gejala atau saat diukur</td><td>Peringatan bila perkiraan &lt; 70 mg/dL</td></tr>
                        <tr><td>Data yang dibaca</td><td>Glukosa saja, dibaca sendiri</td><td>Glukosa, makanan, insulin, jantung, langkah</td></tr>
                        <tr><td>Penjelasan</td><td>Ditafsirkan sendiri</td><td>Faktor utama ditampilkan per perkiraan</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <!-- 04 BUKTI -->
    <section class="lp-section" id="bukti">
        <div class="lp-wrap">
            <div class="lp-sec-head">
                <span class="lp-sec-num">04 / Bukti</span>
                <div>
                    <h2 class="lp-h2">Diuji pada <?= $nTest ? h(number_format($nTest, 0, ',', '.')) : 'ribuan' ?> jendela data yang belum pernah dilihat model.</h2>
                    <p class="lp-sec-lede">Rata-rata galat (RMSE, mg/dL) perkiraan 30 menit. Semakin pendek batang, semakin akurat. Semua metode diuji pada data yang sama.</p>
                </div>
            </div>
            <?php if ($overall): ?>
            <div class="lp-bars">
                <?php foreach ($overall as $key => $m):
                    $isUs = ($methods[$key]['jenis'] ?? '') === 'glucast';
                    $w = $maxRmse > 0 ? (float) $m['RMSE'] / $maxRmse * 100 : 0;
                ?>
                <div class="lp-bar<?= $isUs ? ' is-us' : '' ?>">
                    <span class="lp-bar-name"><b><?= h((string) ($methods[$key]['nama'] ?? $key)) ?></b><small><?= $isUs ? 'GLUCAST' : 'metode konvensional' ?></small></span>
                    <span class="lp-bar-track" aria-hidden="true"><span class="lp-bar-fill" style="display:block;width:<?= h(number_format($w, 1, '.', '')) ?>%"></span></span>
                    <span class="lp-bar-val"><?= h($fmt((float) $m['RMSE'], 2)) ?></span>
                </div>
                <?php endforeach; ?>
            </div>
            <p class="lp-honest"><strong>Catatan jujur:</strong> GLUCAST <?= h($fmt((float) ($overall['lstm']['peningkatan_vs_persistence_pct'] ?? 0))) ?>% lebih akurat daripada menganggap gula darah tetap,
                tetapi hanya sedikit di atas regresi linear. Nilai tambahnya ada pada enam jenis data yang dibaca sekaligus dan penjelasan untuk setiap perkiraan.</p>
            <?php endif; ?>
        </div>
    </section>

    <!-- 05 UNTUK SIAPA -->
    <section class="lp-section" id="untuk-siapa">
        <div class="lp-wrap">
            <div class="lp-sec-head">
                <span class="lp-sec-num">05 / Untuk siapa</span>
                <div><h2 class="lp-h2">Dua ruang, satu data.</h2></div>
            </div>
            <div class="lp-who">
                <div class="lp-who-card">
                    <h3>Pasien</h3>
                    <ul>
                        <li>Angka sekarang dan perkiraan 30 menit, dalam satu layar</li>
                        <li>Grafik 6 jam terakhir, tanpa istilah teknis</li>
                        <li>Alasan perkiraan dalam bahasa sehari-hari</li>
                    </ul>
                    <a class="btn btn-secondary" href="/login.php">Masuk sebagai pasien <?= icon('arrow', 14) ?></a>
                </div>
                <div class="lp-who-card">
                    <h3>Tenaga kesehatan</h3>
                    <ul>
                        <li>Daftar pasien yang perlu ditinjau lebih dulu</li>
                        <li>Impor data CSV pasien baru dari puskesmas atau klinik</li>
                        <li>Detail model, SHAP, dan perbandingan metode</li>
                    </ul>
                    <a class="btn btn-secondary" href="/login.php?mode=admin">Masuk sebagai admin <?= icon('arrow', 14) ?></a>
                </div>
            </div>
        </div>
    </section>

    <section class="lp-final">
        <div class="lp-wrap">
            <h2 class="lp-h2">Lihat sendiri dengan data pasien demo.</h2>
            <div class="lp-cta"><a class="btn btn-primary btn-lg" href="<?= h($appUrl) ?>"><?= $user ? 'Buka dashboard' : 'Coba demo' ?> <?= icon('arrow', 16) ?></a></div>
            <p class="lp-note">Prototipe riset. Bukan alat diagnosis dan tidak menggantikan penilaian tenaga medis.</p>
        </div>
    </section>
</main>

<footer class="lp-footer">
    <div class="lp-wrap">
        <span><span translate="no">GLUCAST</span> · Satria Data 2026</span>
        <span>Data: OhioT1DM (Marling &amp; Bunescu, 2020)</span>
    </div>
</footer>
</body>
</html>
