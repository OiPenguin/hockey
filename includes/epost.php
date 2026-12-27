<?php
declare(strict_types=1);

function send_epost(string $til, string $emne, string $tekst, string $html = ''): bool {
    $fra_navn = innstilling('sitenavn', 'Hockey-app');
    $fra_adr  = defined('MAIL_FROM') ? MAIL_FROM : 'no-reply@lak.kvisle.no';

    if (!$html) {
        $html = '<pre style="font-family:system-ui,sans-serif">' . htmlspecialchars($tekst) . '</pre>';
    }

    $html_full = '<!DOCTYPE html><html><body style="font-family:system-ui,sans-serif;color:#1a1a2e;max-width:540px;margin:2rem auto">'
        . "\n" . $html . "\n"
        . '<hr style="margin-top:2rem;border:0;border-top:1px solid #eee">'
        . '<p style="font-size:0.8em;color:#888">Sendt fra ' . htmlspecialchars($fra_navn) . '</p>'
        . '</body></html>';

    $grense = '----=_Part_' . md5(uniqid('', true));

    $kropp  = "--{$grense}\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n{$tekst}\r\n";
    $kropp .= "--{$grense}\r\nContent-Type: text/html; charset=UTF-8\r\n\r\n{$html_full}\r\n";
    $kropp .= "--{$grense}--";

    if (defined('SMTP_HOST') && SMTP_HOST) {
        $headers = implode("\r\n", [
            "From: =?UTF-8?B?" . base64_encode($fra_navn) . "?= <{$fra_adr}>",
            "To: {$til}",
            "Subject: =?UTF-8?B?" . base64_encode($emne) . "?=",
            "Date: " . date('r'),
            "MIME-Version: 1.0",
            "Content-Type: multipart/alternative; boundary=\"{$grense}\"",
            "X-Mailer: Hockey-app",
        ]);
        return _hockey_smtp_send($fra_adr, $til, $headers . "\r\n\r\n" . $kropp);
    }

    $mail_headers  = "From: =?UTF-8?B?" . base64_encode($fra_navn) . "?= <{$fra_adr}>\r\n";
    $mail_headers .= "Reply-To: {$fra_adr}\r\n";
    $mail_headers .= "MIME-Version: 1.0\r\n";
    $mail_headers .= "Content-Type: multipart/alternative; boundary=\"{$grense}\"\r\n";
    $mail_headers .= "X-Mailer: Hockey-app\r\n";

    return @mail(
        $til,
        '=?UTF-8?B?' . base64_encode($emne) . '?=',
        $kropp,
        $mail_headers
    );
}

function _hockey_smtp_send(string $fra, string $til, string $melding): bool {
    $host = SMTP_HOST;
    $port = defined('SMTP_PORT') ? (int)SMTP_PORT : 587;
    $user = defined('SMTP_USER') ? SMTP_USER : '';
    $pass = defined('SMTP_PASS') ? SMTP_PASS : '';

    $ctx     = stream_context_create(['ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
    $kobling = @stream_socket_client("tcp://{$host}:{$port}", $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$kobling) return false;

    $les   = fn() => fgets($kobling, 512);
    $skriv = fn(string $l) => fwrite($kobling, $l . "\r\n");

    $les();
    $skriv("EHLO " . ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    while (true) { $r = $les(); if (!$r || $r[3] === ' ') break; }

    $skriv("STARTTLS"); $les();
    stream_socket_enable_crypto($kobling, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
    $skriv("EHLO " . ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    while (true) { $r = $les(); if (!$r || $r[3] === ' ') break; }

    $skriv("AUTH LOGIN"); $les();
    $skriv(base64_encode($user)); $les();
    $skriv(base64_encode($pass));
    $auth = $les();
    if (!$auth || substr($auth, 0, 3) !== '235') { fclose($kobling); return false; }

    $skriv("MAIL FROM:<{$fra}>"); $les();
    $skriv("RCPT TO:<{$til}>"); $les();
    $skriv("DATA"); $les();
    $skriv($melding . "\r\n.");
    $svar = $les();
    $skriv("QUIT");
    fclose($kobling);

    return $svar && substr($svar, 0, 3) === '250';
}
