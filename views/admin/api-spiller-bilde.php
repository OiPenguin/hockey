<?php
declare(strict_types=1);
krev_rolle(2);
csrf_verifiser();

header('Content-Type: application/json; charset=utf-8');

$pdo        = db();
$lag_id     = aktiv_lag_id();
$spiller_id = (int)($_POST['spiller_id'] ?? 0);
$handling   = $_POST['handling'] ?? '';

if (!$spiller_id) {
    echo json_encode(['ok' => false, 'feil' => 'Mangler spiller_id']);
    exit;
}

$sp = $pdo->prepare(
    'SELECT s.id, s.bilde FROM spillere s
     JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ?
     WHERE s.id = ? LIMIT 1'
);
$sp->execute([$lag_id, $spiller_id]);
$spiller = $sp->fetch();

if (!$spiller) {
    echo json_encode(['ok' => false, 'feil' => 'Spiller ikke funnet']);
    exit;
}

$upload_mappe = __DIR__ . '/../../public/uploads/bilder/';
if (!is_dir($upload_mappe)) {
    mkdir($upload_mappe, 0755, true);
}

if ($handling === 'slett') {
    if ($spiller['bilde'] && file_exists($upload_mappe . $spiller['bilde'])) {
        unlink($upload_mappe . $spiller['bilde']);
    }
    $pdo->prepare('UPDATE spillere SET bilde = NULL WHERE id = ?')->execute([$spiller_id]);
    echo json_encode(['ok' => true]);
    exit;
}

if ($handling === 'last_opp') {
    $fil = $_FILES['bilde'] ?? null;
    if (!$fil || $fil['error'] !== UPLOAD_ERR_OK) {
        $koder = [1 => 'For stor fil (servermaks)', 2 => 'Filen er for stor', 3 => 'Delvis opplastet',
                  4 => 'Ingen fil valgt', 6 => 'Mangler temp-mappe', 7 => 'Skrivefeil', 8 => 'Stoppet av utvidelse'];
        echo json_encode(['ok' => false, 'feil' => $koder[$fil['error'] ?? 4] ?? 'Opplastingsfeil']);
        exit;
    }

    if ($fil['size'] > 15 * 1024 * 1024) {
        echo json_encode(['ok' => false, 'feil' => 'Filen er for stor (maks 15 MB)']);
        exit;
    }

    $mime = mime_content_type($fil['tmp_name']);
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
        echo json_encode(['ok' => false, 'feil' => 'Kun JPEG, PNG, GIF og WebP er tillatt']);
        exit;
    }

    $src = match ($mime) {
        'image/jpeg' => @imagecreatefromjpeg($fil['tmp_name']),
        'image/png'  => @imagecreatefrompng($fil['tmp_name']),
        'image/gif'  => @imagecreatefromgif($fil['tmp_name']),
        'image/webp' => @imagecreatefromwebp($fil['tmp_name']),
        default      => false,
    };
    if (!$src) {
        echo json_encode(['ok' => false, 'feil' => 'Klarte ikke lese bildet']);
        exit;
    }

    // Juster EXIF-orientering for JPEG
    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
        $exif = @exif_read_data($fil['tmp_name']);
        $src  = match ((int)($exif['Orientation'] ?? 1)) {
            3 => imagerotate($src, 180, 0),
            6 => imagerotate($src, -90, 0),
            8 => imagerotate($src, 90, 0),
            default => $src,
        };
    }

    // Sentrer-beskjær til kvadrat, deretter nedskalér til 300×300
    $w   = imagesx($src);
    $h   = imagesy($src);
    $min = min($w, $h);
    $ox  = (int)(($w - $min) / 2);
    $oy  = (int)(($h - $min) / 2);

    $dst = imagecreatetruecolor(300, 300);
    imagecopyresampled($dst, $src, 0, 0, $ox, $oy, 300, 300, $min, $min);
    imagedestroy($src);

    $filnavn = $spiller_id . '.jpg';
    $sti     = $upload_mappe . $filnavn;

    if (!imagejpeg($dst, $sti, 85)) {
        imagedestroy($dst);
        echo json_encode(['ok' => false, 'feil' => 'Klarte ikke lagre bildet']);
        exit;
    }
    imagedestroy($dst);

    $pdo->prepare('UPDATE spillere SET bilde = ? WHERE id = ?')->execute([$filnavn, $spiller_id]);

    $url = rtrim(APP_URL, '/') . '/public/uploads/bilder/' . rawurlencode($filnavn) . '?v=' . time();
    echo json_encode(['ok' => true, 'url' => $url]);
    exit;
}

echo json_encode(['ok' => false, 'feil' => 'Ukjent handling']);
