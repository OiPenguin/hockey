<?php
declare(strict_types=1);

$modulmappe = __DIR__;

return [
    'id'          => 'rekker',
    'navn'        => 'Rekker',
    'versjon'     => '0.3.0',
    'beskrivelse' => 'Automatisk generering og redigering av lag og rekker til treningsøkter.',
    'krev_rolle'  => 1,
    'nav'         => [
        'tittel' => 'Rekker',
        'url'    => 'rekker',
        'toppmeny' => false, // Startpunktet er Aktiviteter; vises bare på forsiden for brukere
    ],
    'ruter'       => [
        'rekker'                 => $modulmappe . '/views/dashboard.php',
        'rekker/vis'             => $modulmappe . '/views/vis-rekker.php',
        'rekker/sjekkinn'        => $modulmappe . '/views/sjekkinn.php',
        'rekker/ny'              => $modulmappe . '/views/ny-trening.php',
        'rekker/rediger'         => $modulmappe . '/views/rekker.php',
        'rekker/lagre'           => $modulmappe . '/views/lagre-rekker.php',
        'rekker/arkiv'           => $modulmappe . '/views/arkiv.php',
        'rekker/statistikk'      => $modulmappe . '/views/statistikk.php',
        'rekker/regler'          => $modulmappe . '/views/regler.php',
        'rekker/kamper'          => $modulmappe . '/views/kamper.php',
        'rekker/kamp-rediger'    => $modulmappe . '/views/kamp-rekker.php',
        'rekker/lagre-kamp'      => $modulmappe . '/views/lagre-kamp-rekker.php',
        'rekker/forslag-kamp'    => $modulmappe . '/views/forslag-kamp.php',
        'rekker/kamp-maal'       => $modulmappe . '/views/kamp-maal.php',
        'rekker/kampstatistikk'  => $modulmappe . '/views/kampstatistikk.php',
        'rekker/spond-del'       => $modulmappe . '/views/spond-del.php',
        'api/rekker-cron'        => $modulmappe . '/views/rekker-cron.php',
    ],
];
