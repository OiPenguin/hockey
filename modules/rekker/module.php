<?php
declare(strict_types=1);

$modulmappe = __DIR__;

return [
    'id'          => 'rekker',
    'navn'        => 'Rekker',
    'versjon'     => '0.1.0',
    'beskrivelse' => 'Automatisk generering og redigering av lag og rekker til treningsøkter.',
    'krev_rolle'  => 2,
    'nav'         => [
        'tittel' => 'Rekker',
        'url'    => 'rekker',
    ],
    'ruter'       => [
        'rekker'         => $modulmappe . '/views/dashboard.php',
        'rekker/ny'      => $modulmappe . '/views/ny-trening.php',
        'rekker/rediger' => $modulmappe . '/views/rekker.php',
        'rekker/lagre'   => $modulmappe . '/views/lagre-rekker.php',
        'rekker/arkiv'   => $modulmappe . '/views/arkiv.php',
    ],
];
