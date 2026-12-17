<?php
declare(strict_types=1);
// Laster ned GitHub-arkiv og deployerer alle filer (erstatter git pull).
// Prøver ZipArchive først; faller tilbake på exec('unzip') hvis ZipArchive mangler.

if (!file_exists(dirname(__DIR__) . '/config.php')) { die('Ikke installert.'); }
require_once dirname(__DIR__) . '/config.php';

$forventet = substr(hash('sha256', APP_SECRET . 'pull_deploy'), 0, 20);
if (!hash_equals($forventet, $_GET['t'] ?? '')) {
    http_response_code(403); die('Ugyldig token.');
}

header('Content-Type: text/plain; charset=utf-8');

$rot      = dirname(__DIR__);
$behold   = ['config.php', 'data/', '.user.ini', 'auto_patch.php'];
$zip_url  = 'https://github.com/OiPenguin/hockey/archive/refs/heads/main.zip?_=' . time();
$tmp_zip  = $rot . '/data/deploy_tmp.zip';
$tmp_dir  = $rot . '/data/deploy_tmp/';
$prefix   = 'hockey-main/';

echo date('d.m.Y H:i:s') . " – GitHub-deploy\n";
echo "Henter $zip_url ...\n";
flush();

$ctx  = stream_context_create(['ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
$data = @file_get_contents($zip_url, false, $ctx);
if ($data === false) {
    die('FEIL: Klarte ikke laste ned ZIP. ' . (error_get_last()['message'] ?? ''));
}
echo "Lastet ned: " . number_format(strlen($data)) . " bytes\n";
file_put_contents($tmp_zip, $data);

if (class_exists('ZipArchive')) {
    $zip = new ZipArchive();
    if ($zip->open($tmp_zip) !== true) { @unlink($tmp_zip); die('FEIL: Klarte ikke åpne ZIP.'); }
    $zip->extractTo($tmp_dir);
    $zip->close();
    echo "ZIP ekstrahert (ZipArchive).\n\n";
} elseif (function_exists('exec')) {
    @mkdir($tmp_dir, 0755, true);
    exec('unzip -o ' . escapeshellarg($tmp_zip) . ' -d ' . escapeshellarg($tmp_dir), $unzipOut, $unzipExit);
    if ($unzipExit !== 0) {
        @unlink($tmp_zip);
        die('FEIL: unzip mislyktes (kode ' . $unzipExit . ").\n" . implode("\n", $unzipOut));
    }
    echo "ZIP ekstrahert (exec unzip).\n\n";
} else {
    @unlink($tmp_zip);
    die('FEIL: Verken ZipArchive eller exec/unzip er tilgjengelig på denne serveren.');
}

$kopiert = 0;
$hoppet  = [];
$feil    = [];

$iter = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($tmp_dir . $prefix, FilesystemIterator::SKIP_DOTS)
);

foreach ($iter as $fil) {
    $relativ = substr($fil->getPathname(), strlen($tmp_dir . $prefix));

    $skip = false;
    foreach ($behold as $b) {
        if ($relativ === $b || str_starts_with($relativ, $b)) {
            $skip = true;
            break;
        }
    }
    if ($skip) { $hoppet[] = $relativ; continue; }

    $dest = $rot . '/' . $relativ;
    $dir  = dirname($dest);
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        $feil[] = "mkdir $dir";
        continue;
    }
    if (!copy($fil->getPathname(), $dest)) {
        $feil[] = "copy $relativ";
    } else {
        echo "OK $relativ\n";
        $kopiert++;
        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($dest, true);
        }
    }
}

// Rydd opp
@unlink($tmp_zip);
$rydd = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($tmp_dir, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::CHILD_FIRST
);
foreach ($rydd as $r) {
    $r->isDir() ? rmdir($r->getPathname()) : unlink($r->getPathname());
}
@rmdir($tmp_dir);

echo "\n--- Ferdig ---\n";
echo "Kopiert:    $kopiert filer\n";
echo "Hoppet:     " . count($hoppet) . " (config/data/auto_patch)\n";
if ($feil) echo "Feil:       " . implode(', ', $feil) . "\n";
echo "\nNy versjon: " . (defined('APP_VERSION') ? APP_VERSION . ' (gammel)' : '?') . " → sjekk https://lak.kvisle.no/hockey/\n";
