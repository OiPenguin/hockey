<?php
// TOTP (RFC 6238) — ren PHP, ingen avhengigheter

function totp_base32_decode(string $input): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $input    = strtoupper(str_replace(' ', '', rtrim($input, '=')));
    $buf = 0; $bits = 0; $out = '';
    for ($i = 0; $i < strlen($input); $i++) {
        $v = strpos($alphabet, $input[$i]);
        if ($v === false) continue;
        $buf   = ($buf << 5) | $v;
        $bits += 5;
        if ($bits >= 8) { $bits -= 8; $out .= chr(($buf >> $bits) & 0xff); }
    }
    return $out;
}

function totp_base32_encode(string $input): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $buf = 0; $bits = 0; $out = '';
    for ($i = 0; $i < strlen($input); $i++) {
        $buf   = ($buf << 8) | ord($input[$i]);
        $bits += 8;
        while ($bits >= 5) { $bits -= 5; $out .= $alphabet[($buf >> $bits) & 0x1f]; }
    }
    if ($bits > 0) $out .= $alphabet[($buf << (5 - $bits)) & 0x1f];
    return $out;
}

function totp_generer_secret(): string
{
    return totp_base32_encode(random_bytes(20)); // 160-bit nøkkel
}

function totp_beregn(string $secret, ?int $tid = null): string
{
    $tid    ??= time();
    $teller   = (int) floor($tid / 30);
    $nokkel   = totp_base32_decode($secret);
    $melding  = pack('N*', 0, $teller); // 8-byte big-endian teller
    $hmac     = hash_hmac('sha1', $melding, $nokkel, true);
    $offset   = ord($hmac[19]) & 0x0f;
    $kode     = (
        ((ord($hmac[$offset])   & 0x7f) << 24) |
        ((ord($hmac[$offset+1]) & 0xff) << 16) |
        ((ord($hmac[$offset+2]) & 0xff) <<  8) |
        ((ord($hmac[$offset+3]) & 0xff))
    ) % 1_000_000;
    return str_pad((string) $kode, 6, '0', STR_PAD_LEFT);
}

function totp_verifiser(string $secret, string $kode): bool
{
    if (!preg_match('/^\d{6}$/', $kode)) return false;
    $tid = time();
    for ($vindu = -1; $vindu <= 1; $vindu++) {
        if (hash_equals(totp_beregn($secret, $tid + $vindu * 30), $kode)) return true;
    }
    return false;
}

function totp_generer_backup_koder(): array
{
    $tegn = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $koder = [];
    for ($i = 0; $i < 8; $i++) {
        $k = '';
        for ($j = 0; $j < 4; $j++) $k .= $tegn[random_int(0, strlen($tegn) - 1)];
        $k .= '-';
        for ($j = 0; $j < 4; $j++) $k .= $tegn[random_int(0, strlen($tegn) - 1)];
        $koder[] = $k;
    }
    return $koder;
}

function totp_hash_backup(string $kode): string
{
    return password_hash(strtoupper(str_replace('-', '', $kode)), PASSWORD_BCRYPT);
}

function totp_verifiser_backup(string $kode, array $lagrede_hashes): ?array
{
    $kode_norm = strtoupper(str_replace('-', '', $kode));
    foreach ($lagrede_hashes as $i => $lagret) {
        // Støtter både ny bcrypt-stil og gammel plain SHA-256 (overgangskompatibilitet)
        $ok = str_starts_with($lagret, '$')
            ? password_verify($kode_norm, $lagret)
            : hash_equals($lagret, hash('sha256', $kode_norm));
        if ($ok) {
            array_splice($lagrede_hashes, $i, 1);
            return $lagrede_hashes;
        }
    }
    return null;
}

function totp_otpauth_uri(string $secret, string $epost, string $utsteder): string
{
    return 'otpauth://totp/' . rawurlencode($utsteder . ':' . $epost)
         . '?secret=' . $secret
         . '&issuer=' . rawurlencode($utsteder)
         . '&algorithm=SHA1&digits=6&period=30';
}
