<?php
declare(strict_types=1);
// OPcache-invalidering — engangsskript.
// Besøk /hockey/data/changelog én gang for å tømme OPcache.
// Gjenopprett filen etterpå med: git checkout origin/main -- data/changelog.php
// (etter at riktig changelog-innhold er lagt til i neste commit)

header('Content-Type: text/plain; charset=utf-8');

$webroot = '/var/www/vhosts/100791.webspace.stwcp.net/lak.kvisle.no';
$count   = 0;

opcache_invalidate($webroot . '/index.php', true);

$iter = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($webroot . '/hockey', FilesystemIterator::SKIP_DOTS)
);
foreach ($iter as $fil) {
    if ($fil->getExtension() === 'php') {
        opcache_invalidate($fil->getPathname(), true);
        $count++;
    }
}

echo date('d.m.Y H:i:s') . " – OPcache invalidert: {$count} filer i hockey/ + portal/index.php\n";
echo "Besøk /hockey/setup/ for å installere appen.\n";
