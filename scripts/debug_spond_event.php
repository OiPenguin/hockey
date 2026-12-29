<?php
// Midlertidig debug-skript – kjøres via SSH, ikke via web
if (php_sapi_name() !== 'cli') { http_response_code(403); exit; }

$root = dirname(__DIR__);
require_once $root . '/config.php';
require_once $root . '/includes/funksjoner.php';
require_once $root . '/includes/spond.php';

$event_id  = $argv[1] ?? '480ACA83A0B54836A7AC780CAC58D32E';
$gruppe_id = innstilling('spond_gruppe_id', '');
$klient    = spond_klient_innlogget();

if (!$klient) { echo "Spond-innlogging feilet\n"; exit(1); }

$h = $klient->hentHendelse($event_id);
if (!$h) { echo "Kunne ikke hente hendelse: " . $klient->sisteFeil . "\n"; exit(1); }

// Vis relevante deler
echo "=== acceptedIds ===\n";
print_r($h['responses']['acceptedIds'] ?? []);

echo "\n=== recipients keys ===\n";
print_r(array_keys($h['recipients'] ?? []));

echo "\n=== recipients.group.members (første 2) ===\n";
$gm = $h['recipients']['group']['members'] ?? [];
print_r(array_slice($gm, 0, 2));

echo "\n=== recipients.profiles (alle) ===\n";
print_r($h['recipients']['profiles'] ?? []);

echo "\n=== recipients.groupMembers (første 2) ===\n";
$grm = $h['recipients']['groupMembers'] ?? [];
print_r(array_slice($grm, 0, 2));

echo "\n=== Top-level keys i hendelse ===\n";
print_r(array_keys($h));
