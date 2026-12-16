<?php
declare(strict_types=1);
$aktiv_rute_raw = trim($_GET['rute'] ?? '', '/');
$lag_slug = aktiv_lag()['slug'] ?? '';
if ($lag_slug && str_starts_with($aktiv_rute_raw, $lag_slug . '/')) {
    $aktiv_rute = substr($aktiv_rute_raw, strlen($lag_slug) + 1);
} elseif ($aktiv_rute_raw === $lag_slug) {
    $aktiv_rute = '';
} else {
    $aktiv_rute = $aktiv_rute_raw;
}

if (!function_exists('sidemeny_lenke')) {
    function sidemeny_lenke(string $rute, string $tittel): void {
        global $aktiv_rute;
        $er_aktiv = $aktiv_rute === $rute ? ' aktiv' : '';
        echo '<a href="' . url($rute) . '" class="' . $er_aktiv . '">' . h($tittel) . '</a>';
    }
}
?>
<nav class="admin-sidemeny" aria-label="Adminnavigasjon">
    <?php sidemeny_lenke('admin/spond-aktiviteter', 'Aktiviteter'); ?>
    <div class="admin-sidemeny__seksjon">Treninger</div>
    <?php sidemeny_lenke('rekker',            'Treningsoversikt'); ?>
    <?php sidemeny_lenke('rekker/statistikk', 'Statistikk'); ?>

    <div class="admin-sidemeny__seksjon">Kamper</div>
    <?php sidemeny_lenke('rekker/kamper',         'Kampoversikt'); ?>
    <?php sidemeny_lenke('rekker/kampstatistikk', 'Kampstatistikk'); ?>

    <div class="admin-sidemeny__seksjon">Spillere</div>
    <?php sidemeny_lenke('admin/spillere',    'Spillerliste'); ?>
    <?php sidemeny_lenke('admin/import',      'Importer'); ?>

    <div class="admin-sidemeny__seksjon">Spond</div>
    <?php sidemeny_lenke('admin/spond-sync',         'Synkroniser'); ?>
    <?php sidemeny_lenke('admin/spond',              'Innstillinger'); ?>

    <div class="admin-sidemeny__seksjon">Oppsett</div>
    <?php sidemeny_lenke('rekker/regler',     'Rekke-regler'); ?>
    <?php sidemeny_lenke('admin/steder',      'Treningssteder'); ?>
    <?php sidemeny_lenke('admin/del',         'Del med spillere'); ?>
    <?php sidemeny_lenke('admin/onboarding',  'Kom i gang'); ?>

    <div class="admin-sidemeny__seksjon">Konto</div>
    <?php sidemeny_lenke('min-profil', 'Min profil'); ?>

    <?php if (har_rolle(3)): ?>
    <div class="admin-sidemeny__seksjon">System</div>
    <?php sidemeny_lenke('admin/brukere',       'Adminbrukere'); ?>
    <?php sidemeny_lenke('admin/lag',           'Lag'); ?>
    <?php sidemeny_lenke('admin/innstillinger', 'Innstillinger'); ?>
    <?php sidemeny_lenke('admin/logo',          'Logo'); ?>
    <?php sidemeny_lenke('admin/moduler',       'Moduler'); ?>
    <?php sidemeny_lenke('admin/migrering',     'Migrering'); ?>
    <?php sidemeny_lenke('admin/hjelp',         'Hjelp / om'); ?>
    <?php endif; ?>
</nav>
