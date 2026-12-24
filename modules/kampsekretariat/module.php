<?php
declare(strict_types=1);

$modulmappe = __DIR__;

return [
    'id'          => 'kampsekretariat',
    'navn'        => 'Kampsekretariat',
    'versjon'     => '0.1.0',
    'beskrivelse' => 'Live kampregistrering med tid, mål og assistpoeng. Til bruk under kamp.',
    'krev_rolle'  => 2,
    'nav'         => [
        'tittel'   => 'Kampsekretariat',
        'url'      => 'kampsekretariat',
        'toppmeny' => false,
    ],
    'ruter' => [
        'kampsekretariat'             => $modulmappe . '/views/index.php',
        'kampsekretariat/ny'          => $modulmappe . '/views/ny-kamp.php',
        'kampsekretariat/live'        => $modulmappe . '/views/live.php',
        'kampsekretariat/statistikk'  => $modulmappe . '/views/statistikk.php',
        'kampsekretariat/live-pub'    => $modulmappe . '/views/live-pub.php',
        'kampsekretariat/scoreboard'  => $modulmappe . '/views/scoreboard.php',
        'api/ks-live'                 => $modulmappe . '/views/api-live.php',
        'api/ks-pub'                  => $modulmappe . '/views/api-pub.php',
    ],
];
