<?php
declare(strict_types=1);

function send_epost(string $til, string $emne, string $tekst, string $html = ''): bool {
    $fra_navn = innstilling('sitenavn', 'Hockey-app');
    $fra_adr  = 'no-reply@lak.kvisle.no';

    if (!$html) {
        $html = '<pre style="font-family:system-ui,sans-serif">' . htmlspecialchars($tekst) . '</pre>';
    }

    $grense   = '----=_Part_' . md5(uniqid('', true));
    $headers  = "From: {$fra_navn} <{$fra_adr}>\r\n";
    $headers .= "Reply-To: {$fra_adr}\r\n";
    $headers .= "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: multipart/alternative; boundary=\"{$grense}\"\r\n";
    $headers .= "X-Mailer: Hockey-app\r\n";

    $kropp  = "--{$grense}\r\n";
    $kropp .= "Content-Type: text/plain; charset=UTF-8\r\n\r\n";
    $kropp .= $tekst . "\r\n";
    $kropp .= "--{$grense}\r\n";
    $kropp .= "Content-Type: text/html; charset=UTF-8\r\n\r\n";
    $kropp .= '<!DOCTYPE html><html><body style="font-family:system-ui,sans-serif;color:#1a1a2e;max-width:540px;margin:2rem auto">' . "\n";
    $kropp .= $html;
    $kropp .= "\n<hr style=\"margin-top:2rem;border:0;border-top:1px solid #eee\"><p style=\"font-size:0.8em;color:#888\">Sendt fra {$fra_navn}</p></body></html>\r\n";
    $kropp .= "--{$grense}--";

    return @mail(
        $til,
        '=?UTF-8?B?' . base64_encode($emne) . '?=',
        $kropp,
        $headers
    );
}
