<?php
declare(strict_types=1);

// Logg sidevisning for innloggede brukere
if (er_innlogget()) {
    $bruker_obj = innlogget_bruker();
    try {
        $sv = db()->prepare(
            "INSERT INTO sidevisninger (lag_id, bruker_id, rute) VALUES (?, ?, ?)"
        );
        $sv->execute([aktiv_lag_id() ?: null, $bruker_obj['id'] ?? null, aktiv_rute()]);
    } catch (Exception $e) { /* tabell finnes ikke ennå – ignorer */ }
}

$_sitenavn = innstilling('sitenavn', 'Hockey-app');
$_slogan   = innstilling('slogan', '');
$_sidetittel = isset($sidetittel) ? h($sidetittel) . ' – ' . h($_sitenavn) : h($_sitenavn);

$_primaerfarge  = innstilling('farge_primaer',  '#1a5276');
$_aksentfarge   = innstilling('farge_aksent',   '#e74c3c');
$_bakgrunn      = innstilling('farge_bakgrunn', '#f4f6f8');
$_logo_url      = logo_url();
?>
<!DOCTYPE html>
<html lang="nb">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <meta name="theme-color" content="<?= h($_primaerfarge) ?>">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="<?= h($_sitenavn) ?>">
    <link rel="manifest" href="<?= url('manifest.json') ?>">
    <title><?= $_sidetittel ?></title>
    <?php if ($_logo_url): ?>
        <link rel="icon" href="<?= h($_logo_url) ?>">
    <?php endif; ?>
    <link rel="stylesheet" href="<?= asset_url('public/css/flatpickr.min.css') ?>?v=<?= APP_VERSION ?>">
    <link rel="stylesheet" href="<?= asset_url('public/css/main.css') ?>?v=<?= APP_VERSION ?>">
    <link rel="stylesheet" href="<?= asset_url('public/css/pc.css') ?>?v=<?= APP_VERSION ?>" media="not all and (max-width: 768px)">
    <link rel="stylesheet" href="<?= asset_url('public/css/mobil.css') ?>?v=<?= APP_VERSION ?>" media="(max-width: 768px)">
    <style>
        :root {
            --farge-primaer:  <?= h($_primaerfarge) ?>;
            --farge-aksent:   <?= h($_aksentfarge) ?>;
            --farge-bakgrunn: <?= h($_bakgrunn) ?>;
        }
    </style>
</head>
<body>

<header class="toppmeny">
    <div class="toppmeny__indre">
        <button class="toppmeny__hamburger" id="mobilmeny-knapp"
                aria-label="Meny" aria-expanded="false" aria-controls="mobilmeny">
            <span class="toppmeny__hamburger-strek"></span>
            <span class="toppmeny__hamburger-strek"></span>
            <span class="toppmeny__hamburger-strek"></span>
        </button>
        <a href="<?= url() ?>" class="toppmeny__logo">
            <?php if ($_logo_url): ?>
                <img src="<?= h($_logo_url) ?>" alt="" class="toppmeny__logo-bilde">
            <?php endif; ?>
            <div class="toppmeny__logo-tekst">
                <span class="toppmeny__sitenavn"><?= h($_sitenavn) ?></span>
                <?php if ($_slogan): ?><span class="toppmeny__slogan"><?= h($_slogan) ?></span><?php endif; ?>
            </div>
        </a>

        <nav class="toppmeny__nav" aria-label="Hovednavigasjon">
            <?php foreach (last_moduler() as $id => $modul): ?>
                <?php if (!modul_aktiv($id)) continue; ?>
                <?php if (!isset($modul['nav']) || ($modul['nav']['toppmeny'] ?? true) === false) continue; ?>
                <?php if (isset($modul['krev_rolle']) && !har_rolle($modul['krev_rolle'])) continue; ?>
                <a href="<?= url(h($modul['nav']['url'])) ?>"
                   class="toppmeny__lenke<?= str_starts_with(($_GET['rute'] ?? ''), $modul['nav']['url']) ? ' toppmeny__lenke--aktiv' : '' ?>">
                    <?= h($modul['nav']['tittel']) ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="toppmeny__bruker">
            <?php if (er_innlogget()): ?>
                <?php if (har_rolle(2)): ?>
                    <a href="<?= url('admin') ?>"
                       class="toppmeny__lenke<?= str_starts_with(($_GET['rute'] ?? ''), 'admin') ? ' toppmeny__lenke--aktiv' : '' ?>">
                        Admin
                    </a>
                <?php endif; ?>
                <a href="<?= url('min-profil') ?>" class="toppmeny__brukernavn"><?= h(innlogget_bruker()['navn'] ?? '') ?></a>
                <a href="<?= url('logg-ut') ?>" class="toppmeny__loggut">Logg ut</a>
            <?php else: ?>
                <a href="<?= url('logg-inn') ?>" class="toppmeny__lenke">Logg inn</a>
            <?php endif; ?>
        </div>

    </div>

</header>

<div class="skuff-bakgrunn" id="mobilmeny-bakgrunn" hidden></div>
<nav class="skuff" id="mobilmeny" aria-label="Meny" aria-hidden="true">
    <div class="skuff__topp">
        <span class="skuff__tittel"><?= h($_sitenavn) ?></span>
        <button class="skuff__lukk" id="mobilmeny-lukk" aria-label="Lukk meny">✕</button>
    </div>
    <?php if (er_innlogget()): ?>
        <div class="skuff__bruker"><?= h(innlogget_bruker()['navn'] ?? '') ?></div>
    <?php endif; ?>
    <a href="<?= url() ?>" class="skuff__lenke<?= aktiv_rute() === '' ? ' aktiv' : '' ?>">Hjem</a>
    <?php foreach (last_moduler() as $id => $modul): ?>
        <?php if (!modul_aktiv($id)) continue; ?>
        <?php if (!isset($modul['nav']) || ($modul['nav']['toppmeny'] ?? true) === false) continue; ?>
        <?php if (isset($modul['krev_rolle']) && !har_rolle($modul['krev_rolle'])) continue; ?>
        <a href="<?= url(h($modul['nav']['url'])) ?>" class="skuff__lenke"><?= h($modul['nav']['tittel']) ?></a>
    <?php endforeach; ?>
    <?php if (er_innlogget()): ?>
        <?php if (har_rolle(2)): ?>
            <div class="admin-sidemeny skuff__admin"><?php admin_meny_lenker(); ?></div>
        <?php else: ?>
            <?php if (modul_aktiv('rekker')): ?>
                <a href="<?= url('rekker') ?>" class="skuff__lenke<?= aktiv_rute() === 'rekker' ? ' aktiv' : '' ?>">Treninger</a>
                <a href="<?= url('rekker/statistikk') ?>" class="skuff__lenke<?= aktiv_rute() === 'rekker/statistikk' ? ' aktiv' : '' ?>">Statistikk</a>
            <?php endif; ?>
            <a href="<?= url('min-profil') ?>" class="skuff__lenke<?= aktiv_rute() === 'min-profil' ? ' aktiv' : '' ?>">Min profil</a>
        <?php endif; ?>
        <a href="<?= url('logg-ut') ?>" class="skuff__lenke skuff__lenke--loggut">Logg ut</a>
    <?php else: ?>
        <a href="<?= url('logg-inn') ?>" class="skuff__lenke">Logg inn</a>
    <?php endif; ?>
</nav>

<main class="hoved-innhold">
<?php if (file_exists(__DIR__ . '/../data/.maintenance') && har_rolle(2)): ?>
<div style="background:#b91c1c;color:#fff;text-align:center;padding:0.5rem 1rem;font-size:0.875rem;font-weight:600;letter-spacing:0.01em;">
    Tjenesten er satt på pause — kun administratorer har tilgang
    <a href="<?= url('admin/innstillinger') ?>" style="color:#fecaca;margin-left:1rem;text-decoration:underline;font-weight:400;">Innstillinger</a>
</div>
<?php endif; ?>
<?= flash_vis() ?>
