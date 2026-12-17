<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=3600');

$sitenavn  = innstilling('sitenavn', 'Hockey-app');
$primaer   = innstilling('farge_primaer', '#1a5276');
$logo      = logo_url();

$kortnavn = (function_exists('mb_strlen') ? mb_strlen($sitenavn) : strlen($sitenavn)) > 14
    ? (function_exists('mb_substr') ? mb_substr($sitenavn, 0, 12) : substr($sitenavn, 0, 12)) . '…'
    : $sitenavn;

$manifest = [
    'name'             => $sitenavn,
    'short_name'       => $kortnavn,
    'description'      => 'Treningsstyring og rekker for amatørhockeylag',
    'start_url'        => url(),
    'scope'            => url(),
    'display'          => 'standalone',
    'background_color' => $primaer,
    'theme_color'      => $primaer,
    'lang'             => 'nb',
    'orientation'      => 'portrait-primary',
];

if ($logo) {
    $manifest['icons'] = [
        ['src' => $logo, 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any maskable'],
    ];
}

echo json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
