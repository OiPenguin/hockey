<?php
declare(strict_types=1);
$aktiv_rute = trim($_GET['rute'] ?? '', '/');

function sidemeny_lenke(string $rute, string $tittel): void {
    global $aktiv_rute;
    $er_aktiv = $aktiv_rute === $rute ? ' aktiv' : '';
    echo '<a href="' . url($rute) . '" class="' . $er_aktiv . '">' . h($tittel) . '</a>';
}
?>
<nav class="admin-sidemeny" aria-label="Adminnavigasjon">
    <div class="admin-sidemeny__seksjon">Oversikt</div>
    <?php sidemeny_lenke('admin', 'Dashboard'); ?>

    <div class="admin-sidemeny__seksjon">Spillere</div>
    <?php sidemeny_lenke('admin/spillere', 'Spillerliste'); ?>
    <?php sidemeny_lenke('admin/import',   'Importer spillere'); ?>

    <?php if (modul_aktiv('rekker')): ?>
    <div class="admin-sidemeny__seksjon">Rekker</div>
    <?php sidemeny_lenke('rekker',              'Oversikt'); ?>
    <?php sidemeny_lenke('rekker/ny',           'Ny trening'); ?>
    <?php sidemeny_lenke('rekker/arkiv',        'Arkiv'); ?>
    <?php sidemeny_lenke('rekker/statistikk',   'Statistikk'); ?>
    <?php endif; ?>

    <?php if (har_rolle(3)): ?>
    <div class="admin-sidemeny__seksjon">System</div>
    <?php sidemeny_lenke('admin/brukere',      'Adminbrukere'); ?>
    <?php sidemeny_lenke('admin/innstillinger', 'Innstillinger'); ?>
    <?php sidemeny_lenke('admin/moduler',       'Moduler'); ?>
    <?php sidemeny_lenke('hjelp',               'Hjelp / om'); ?>
    <?php sidemeny_lenke('setup/migrering',     'Migrering'); ?>
    <?php endif; ?>
</nav>
