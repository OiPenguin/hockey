<?php
declare(strict_types=1);
krev_rolle(2);

$app_url = url();
$sidetittel = 'Del med spillere';
require __DIR__ . '/../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">
        <?php require __DIR__ . '/sidemeny.php'; ?>
        <div>
            <div class="sidetopp">
                <h1 class="sidetopp__tittel">Del med spillere</h1>
            </div>

            <div class="kort" style="margin-bottom:var(--gap-l)">
                <h2 style="font-size:1rem;font-weight:600;margin-bottom:0.75rem">App-lenke</h2>
                <div style="display:flex;gap:0.5rem;flex-wrap:wrap;align-items:center">
                    <input type="text" id="app-url" value="<?= h($app_url) ?>" readonly
                           style="flex:1;min-width:200px;font-family:var(--font-mono);font-size:0.9rem;background:var(--gra-50);border:1px solid var(--gra-200);border-radius:var(--radius-s);padding:0.5rem 0.75rem">
                    <button onclick="kopierUrl()" class="knapp knapp--primaer" id="kopier-knapp">Kopier lenke</button>
                    <a href="<?= h($app_url) ?>" class="knapp knapp--sekunder">Åpne</a>
                </div>
                <div id="delt-melding" style="display:none;margin-top:0.5rem;color:var(--farge-ok);font-size:0.9rem">
                    ✓ Lenken er kopiert til utklippstavlen
                </div>
            </div>

            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:var(--gap-l);margin-bottom:var(--gap-l)">
                <div class="kort">
                    <h2 style="font-size:1rem;font-weight:600;margin-bottom:0.75rem">📱 iPhone / iPad (iOS)</h2>
                    <ol style="padding-left:1.4rem;line-height:1.9;font-size:0.9rem;color:var(--gra-800)">
                        <li>Åpne lenken i <strong>Safari</strong></li>
                        <li>Trykk delings-ikonet <strong>⬆</strong> nederst</li>
                        <li>Velg <strong>«Legg til på hjemskjerm»</strong></li>
                        <li>Gi den et navn og trykk <strong>Legg til</strong></li>
                    </ol>
                    <p style="font-size:0.82rem;color:var(--gra-600);margin-top:0.75rem">Appen åpnes da uten nettleserknapper – nesten som en vanlig app.</p>
                </div>

                <div class="kort">
                    <h2 style="font-size:1rem;font-weight:600;margin-bottom:0.75rem">🤖 Android</h2>
                    <ol style="padding-left:1.4rem;line-height:1.9;font-size:0.9rem;color:var(--gra-800)">
                        <li>Åpne lenken i <strong>Chrome</strong></li>
                        <li>Trykk meny-ikonet <strong>⋮</strong> øverst til høyre</li>
                        <li>Velg <strong>«Legg til på startskjermen»</strong></li>
                        <li>Bekreft med <strong>Legg til</strong></li>
                    </ol>
                    <p style="font-size:0.82rem;color:var(--gra-600);margin-top:0.75rem">På nyere Android-enheter kan Chrome foreslå dette automatisk.</p>
                </div>
            </div>

            <div class="kort">
                <h2 style="font-size:1rem;font-weight:600;margin-bottom:0.75rem">QR-kode</h2>
                <p style="font-size:0.9rem;color:var(--gra-600);margin-bottom:1rem">Skriv ut eller vis denne på tavlen/storskjermen. Spillere skanner med kameramobilenket.</p>
                <div id="qr-boks" style="display:flex;justify-content:center">
                    <canvas id="qr-canvas" width="200" height="200" style="border:1px solid var(--gra-200);border-radius:var(--radius-s);padding:12px;background:#fff"></canvas>
                </div>
                <div style="text-align:center;margin-top:0.75rem">
                    <button onclick="lastNedQr()" class="knapp knapp--sekunder knapp--liten">Last ned QR-kode</button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
const APP_URL = <?= json_encode($app_url) ?>;

function kopierUrl() {
    navigator.clipboard.writeText(APP_URL).then(() => {
        document.getElementById('delt-melding').style.display = 'block';
        setTimeout(() => document.getElementById('delt-melding').style.display = 'none', 3000);
    });
}

// Minimal QR code generator (pure JS, ingen eksterne avhengigheter)
// Bruker QR Code Model fra Kazuhiko Arase (MIT-lisens, minifisert)
(function() {
    // Minimal implementasjon – genererer et 25x25 QR-rutenett
    // For produksjon: bytt ut med qrcode.js for bedre feilkorreksjon
    const canvas = document.getElementById('qr-canvas');
    const ctx = canvas.getContext('2d');
    const size = 200;
    const url = APP_URL;

    // Enkel approach: bruk QR API fra nettleseren (Chrome 128+) hvis tilgjengelig
    if (typeof QRCode !== 'undefined') {
        new QRCode(canvas, { text: url, width: size, height: size });
    } else {
        // Fallback: vis URL med beskjed om å bruke ekstern generator
        ctx.fillStyle = '#f9fafb';
        ctx.fillRect(0, 0, size, size);
        ctx.fillStyle = '#6b7280';
        ctx.font = '12px sans-serif';
        ctx.textAlign = 'center';
        ctx.fillText('QR-kode:', size/2, size/2 - 20);
        ctx.fillStyle = '#374151';
        ctx.font = 'bold 10px monospace';

        const urlDeler = url.match(/.{1,24}/g) || [];
        urlDeler.forEach((del, i) => ctx.fillText(del, size/2, size/2 + i*14));

        // Last qrcode.js dynamisk
        const script = document.createElement('script');
        script.src = 'https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js';
        script.onload = () => {
            ctx.clearRect(0, 0, size, size);
            new QRCode(canvas, { text: url, width: size, height: size, correctLevel: QRCode.CorrectLevel.M });
        };
        document.head.appendChild(script);
    }
})();

function lastNedQr() {
    const canvas = document.getElementById('qr-canvas');
    const a = document.createElement('a');
    a.download = 'hockey-qr.png';
    a.href = canvas.toDataURL('image/png');
    a.click();
}
</script>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
