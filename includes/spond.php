<?php
declare(strict_types=1);

/**
 * Klient mot Spondʼs uoffisielle API.
 * Basert på reverse-engineering; kan endre seg uten varsel.
 */
class SpondKlient
{
    private const BASE = 'https://api.spond.com/core/v1/';
    private string $token        = '';
    public  string $sisteRaaSvar = '';
    public  int    $sisteHttpKode = 0;
    public  string $sisteFeil    = '';

    public function loggInn(string $epost, string $passord): bool
    {
        $svar = $this->kall('POST', 'auth2/login', [
            'email'    => $epost,
            'password' => $passord,
        ], false);
        $token = $svar['accessToken']['token'] ?? null;
        if (!$token) return false;
        $this->token = $token;
        return true;
    }

    public function hentGrupper(): array
    {
        return $this->kall('GET', 'groups') ?? [];
    }

    /** Henter én gruppe (med subGroups og members) fra listen. */
    public function hentGruppeDetaljer(string $gruppeId): ?array
    {
        foreach ($this->hentGrupper() as $g) {
            if (($g['id'] ?? '') === $gruppeId) return $g;
        }
        return null;
    }

    public function hentMedlemmer(string $gruppeId): array
    {
        return $this->hentGruppeDetaljer($gruppeId)['members'] ?? [];
    }

    /**
     * Dagens og kommende hendelser, $dager dager fram (norsk tid), eldste først.
     * Hvert element har id, heading, startTimestamp, responses.acceptedIds m.m.
     */
    public function hentHendelser(string $gruppeId, int $dager = 14, int $maks = 50): array
    {
        $i_dag = new DateTimeImmutable('today', new DateTimeZone('Europe/Oslo'));
        return $this->hentHendelserMellom($gruppeId, $i_dag, $i_dag->modify('+' . ($dager + 1) . ' days'), $maks);
    }

    /** Nylig startede hendelser (siste $dager dager), nyeste først. */
    public function hentTidligereHendelser(string $gruppeId, int $dager = 14, int $maks = 50): array
    {
        $naa = new DateTimeImmutable('now', new DateTimeZone('Europe/Oslo'));
        return array_reverse($this->hentHendelserMellom($gruppeId, $naa->modify("-{$dager} days"), $naa, $maks));
    }

    /**
     * Hendelser med start i [$fra, $til), sortert stigende. Avlyste utelates.
     * scheduled=true tar også med hendelser der invitasjonen ikke er sendt ennå
     * – det betyr IKKE «kommende», så tidsrommet må alltid angis.
     */
    public function hentHendelserMellom(
        string $gruppeId,
        DateTimeImmutable $fra,
        DateTimeImmutable $til,
        int $maks = 50
    ): array {
        $utc  = new DateTimeZone('UTC');
        $svar = $this->kall('GET', 'sponds', [
            'max'               => $maks,
            'groupId'           => $gruppeId,
            'scheduled'         => 'true',
            'order'             => 'asc',
            'minStartTimestamp' => $fra->setTimezone($utc)->format('Y-m-d\TH:i:s.v\Z'),
            'maxStartTimestamp' => $til->setTimezone($utc)->format('Y-m-d\TH:i:s.v\Z'),
        ]) ?? [];

        // Uoffisielt API: kontroller tidsrommet selv i tilfelle filteret ignoreres
        $treff = [];
        foreach ($svar as $h) {
            if (!is_array($h) || empty($h['id'])) continue;
            $start = spond_tid($h['startTimestamp'] ?? null);
            if (!$start || $start < $fra || $start >= $til) continue;
            if (!empty($h['cancelled'])) $h['_avlyst'] = true;
            $treff[] = [$start, $h];
        }
        usort($treff, fn($a, $b) => $a[0] <=> $b[0]);
        return array_column($treff, 1);
    }

    /** Henter full hendelse inkl. responses.acceptedIds. */
    public function hentHendelse(string $hendelsesId): ?array
    {
        return $this->kall('GET', "sponds/{$hendelsesId}");
    }

    private function kall(
        string $metode,
        string $sti,
        array  $data     = [],
        bool   $medToken = true
    ): ?array {
        $url = self::BASE . ltrim($sti, '/');

        if ($metode === 'GET' && !empty($data)) {
            $url .= '?' . http_build_query($data);
        }

        $headers = [
            'Content-Type: application/json',
            'Accept: application/json',
        ];
        if ($medToken && $this->token) {
            $headers[] = 'Authorization: Bearer ' . $this->token;
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        if ($metode === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        } elseif ($metode === 'DELETE') {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
        }

        $raa                 = curl_exec($ch);
        $this->sisteHttpKode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $this->sisteFeil     = curl_error($ch);
        curl_close($ch);

        $this->sisteRaaSvar = is_string($raa) ? $raa : '';
        if ($raa === false) return null;
        if ($this->sisteHttpKode < 200 || $this->sisteHttpKode >= 300) {
            $this->sisteFeil = 'Spond svarte med HTTP ' . $this->sisteHttpKode;
            return null;
        }
        $svar = json_decode($raa, true);
        if (!is_array($svar)) {
            $this->sisteFeil = 'Ugyldig svar fra Spond';
            return null;
        }
        return $svar;
    }

    /** Poster en kommentar på en Spond-hendelse. Returnerer kommentar-ID ved suksess. */
    public function postMelding(string $hendelsesId, string $tekst): ?string
    {
        $svar = $this->kall('POST', "sponds/{$hendelsesId}/comments", ['text' => $tekst]);
        return $svar['id'] ?? null;
    }

    /** Sletter en kommentar på en Spond-hendelse. */
    public function slettMelding(string $hendelsesId, string $meldingsId): bool
    {
        $this->kall('DELETE', "sponds/{$hendelsesId}/comments/{$meldingsId}");
        return $this->sisteHttpKode >= 200 && $this->sisteHttpKode < 300;
    }

    public function harToken(): bool    { return $this->token !== ''; }
    public function hentToken(): string { return $this->token; }
    public function settToken(string $t): void { $this->token = $t; }
}

/** Tidspunkt fra Spond (normalt UTC) omregnet til norsk tid, eller null. */
function spond_tid(?string $tidspunkt): ?DateTimeImmutable
{
    if (!$tidspunkt) return null;
    try {
        $oslo = new DateTimeZone('Europe/Oslo');
        return (new DateTimeImmutable($tidspunkt, new DateTimeZone('UTC')))->setTimezone($oslo);
    } catch (Exception $e) {
        return null;
    }
}

/**
 * Kobler påmeldte i en hendelse til lagets spillere.
 *
 * responses.acceptedIds inneholder MEDLEMS-ID (group.members[].id), mens
 * spillere.spond_id normalt er PROFIL-ID (members[].profile.id). Medlemslisten
 * brukes derfor til å oversette. Spillere uten spond_id matches på e-post og
 * deretter fullt navn (kun entydige treff), og kobles permanent.
 *
 * Returnerer null hvis gruppen ikke kunne hentes, ellers
 * ['spillere' => [id => navn], 'ukjente' => [navn, ...]].
 */
function spond_finn_pameldte(SpondKlient $klient, array $hendelse, string $gruppe_id, int $lag_id): ?array
{
    $gruppe = $klient->hentGruppeDetaljer($gruppe_id);
    if (!$gruppe) return null;

    $kart = [];
    $kart_kilder = [
        $hendelse['recipients']['group']['members'] ?? [],
        $hendelse['recipients']['groupMembers']     ?? [],
        $hendelse['recipients']['profiles']         ?? [],
        $gruppe['members']                          ?? [],
    ];
    foreach ($kart_kilder as $medlemmer) {
        foreach ($medlemmer as $m) {
            // Registrer alle kjente ID-varianter som nøkler
            foreach ([$m['id'] ?? null, $m['profile']['id'] ?? null, $m['profileId'] ?? null] as $kid) {
                if ($kid) $kart[$kid] = $m;
            }
        }
    }

    $pdo  = db();
    $base = 'SELECT s.id, s.fornavn, s.etternavn FROM spillere s
             JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ? AND ls.aktiv = 1
             WHERE s.aktiv = 1 AND ';
    $paa_id    = $pdo->prepare($base . 's.spond_id IN (?, ?) LIMIT 1');
    $paa_epost = $pdo->prepare($base . 's.spond_id IS NULL AND s.epost = ? COLLATE NOCASE LIMIT 2');
    $paa_navn  = $pdo->prepare($base . 's.spond_id IS NULL AND s.fornavn = ? COLLATE NOCASE
                                        AND s.etternavn = ? COLLATE NOCASE LIMIT 2');
    $koble     = $pdo->prepare('UPDATE spillere SET spond_id = ? WHERE id = ? AND spond_id IS NULL');

    $spillere = $ukjente = [];
    foreach ($hendelse['responses']['acceptedIds'] ?? [] as $id) {
        $m         = $kart[$id] ?? [];
        // profileId er stabilt Spond-profil-ID; for gruppe-medlemmer er profile.id brukt
        $profil_id = $m['profile']['id'] ?? $m['profileId'] ?? $m['id'] ?? $id;
        $medlem_id = $m['id'] ?? $id;
        $fornavn   = trim($m['profile']['firstName'] ?? $m['firstName'] ?? '');
        $etternavn = trim($m['profile']['lastName']  ?? $m['lastName']  ?? '');
        $epost     = trim($m['profile']['email']     ?? $m['email']     ?? '');
        $telefon   = trim($m['profile']['phoneNumber'] ?? $m['phoneNumber'] ?? '');

        $paa_id->execute([$lag_id, $profil_id, $medlem_id]);
        $treff = $paa_id->fetchAll();
        if (!$treff) {
            if ($epost !== '') {
                $paa_epost->execute([$lag_id, $epost]);
                $treff = $paa_epost->fetchAll();
            }
            if (count($treff) !== 1 && $fornavn !== '' && $etternavn !== '') {
                $paa_navn->execute([$lag_id, $fornavn, $etternavn]);
                $treff = $paa_navn->fetchAll();
            }
            if (count($treff) === 1) $koble->execute([$profil_id, $treff[0]['id']]);
        }

        if (count($treff) === 1) {
            $spillere[(int)$treff[0]['id']] = trim($treff[0]['fornavn'] . ' ' . $treff[0]['etternavn']);
        } else {
            $ukjente[] = [
                'navn'      => trim("$fornavn $etternavn") ?: 'Ukjent Spond-deltaker',
                'fornavn'   => $fornavn,
                'etternavn' => $etternavn,
                'epost'     => $epost,
                'telefon'   => $telefon,
                'spond_id'  => $profil_id,
                'ekstern'   => empty($m['profile']), // true for eksterne (ikke gruppe-medlemmer)
            ];
        }
    }
    return ['spillere' => $spillere, 'ukjente' => $ukjente];
}

/** Tekst om påmeldte som ikke finnes i spillerlisten (tom hvis ingen). */
function spond_ukjente_tekst(array $ukjente): string
{
    if (!$ukjente) return '';
    $navn = array_map(fn($u) => is_array($u) ? $u['navn'] : $u, $ukjente);
    return ' Ikke funnet i spillerlisten: ' . implode(', ', $navn) . '.';
}

function spond_krypter(string $klartekst): string
{
    $nokkel = hash_hkdf('sha256', APP_SECRET, 32, 'spond-v2');
    $iv     = random_bytes(16);
    $krypt  = openssl_encrypt($klartekst, 'aes-256-cbc', $nokkel, OPENSSL_RAW_DATA, $iv);
    return base64_encode($iv) . ':' . base64_encode($krypt);
}

function spond_dekrypter(string $lagret): string
{
    if (!str_contains($lagret, ':')) return $lagret;
    [$iv_b64, $krypt_b64] = explode(':', $lagret, 2);
    $iv    = base64_decode($iv_b64);
    $krypt = base64_decode($krypt_b64);
    if (!$iv || !$krypt) return '';
    // Prøv ny nøkkel (HKDF, full 256-bit)
    $klar = openssl_decrypt($krypt, 'aes-256-cbc', hash_hkdf('sha256', APP_SECRET, 32, 'spond-v2'), OPENSSL_RAW_DATA, $iv);
    if ($klar !== false) return $klar;
    // Fallback: gammel nøkkel (hex-SHA256) for overgangskompatibilitet
    $klar = openssl_decrypt($krypt, 'aes-256-cbc', substr(hash('sha256', APP_SECRET . 'spond'), 0, 32), OPENSSL_RAW_DATA, $iv);
    return $klar !== false ? $klar : '';
}

function spond_klient_innlogget(): ?SpondKlient
{
    $epost   = innstilling('spond_epost', '');
    $passord = spond_dekrypter(innstilling('spond_passord_krypt',
                   innstilling('spond_passord', '')));
    if (!$epost || !$passord) return null;
    $k = new SpondKlient();
    return $k->loggInn($epost, $passord) ? $k : null;
}
