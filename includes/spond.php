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
     * Returnerer kommende hendelser for gruppen.
     * Hvert element har id, heading, startTimestamp, responses.acceptedIds m.m.
     */
    public function hentHendelser(string $gruppeId, int $maks = 20): array
    {
        return $this->kall('GET', 'sponds', [
            'max'       => $maks,
            'groupId'   => $gruppeId,
            'scheduled' => 'true',
            'order'     => 'asc',
        ]) ?? [];
    }

    /**
     * Returnerer nylig avholdte hendelser (siste $dager dager).
     */
    public function hentTidligereHendelser(string $gruppeId, int $dager = 14, int $maks = 20): array
    {
        $fra = (new DateTimeImmutable("-{$dager} days", new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');
        $til = (new DateTimeImmutable('now',            new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');
        $alle = $this->kall('GET', 'sponds', [
            'max'              => $maks,
            'groupId'          => $gruppeId,
            'minEndTimestamp'  => $fra,
            'maxEndTimestamp'  => $til,
            'order'            => 'desc',
        ]) ?? [];
        return $alle;
    }

    /** Henter full hendelse inkl. responses.acceptedIds. */
    public function hentHendelse(string $hendelsesId): ?array
    {
        return $this->kall('GET', "sponds/{$hendelsesId}");
    }

    /**
     * Bygger kart: Spond-profil-ID → ['fornavn', 'etternavn', 'epost', 'profil_id', 'undergrupper']
     */
    public function byggProfilKart(string $gruppeId): array
    {
        $gruppe = $this->hentGruppeDetaljer($gruppeId);
        if (!$gruppe) return [];
        $kart = [];
        foreach ($gruppe['members'] ?? [] as $m) {
            $profil_id = $m['profile']['id'] ?? $m['id'] ?? null;
            if (!$profil_id) continue;
            $kart[$profil_id] = [
                'fornavn'      => $m['profile']['firstName'] ?? $m['firstName'] ?? '',
                'etternavn'    => $m['profile']['lastName']  ?? $m['lastName']  ?? '',
                'epost'        => $m['profile']['email']     ?? $m['email']     ?? '',
                'profil_id'    => $profil_id,
                'undergrupper' => $m['subGroupIds'] ?? [],
            ];
        }
        return $kart;
    }

    private function kall(
        string $metode,
        string $sti,
        array  $data     = [],
        bool   $medToken = true
    ): mixed {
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
        }

        $raa                 = curl_exec($ch);
        $this->sisteHttpKode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $this->sisteFeil     = curl_error($ch);
        curl_close($ch);

        $this->sisteRaaSvar = is_string($raa) ? $raa : '';
        if ($raa === false || $raa === '') return null;
        return json_decode($raa, true);
    }

    public function harToken(): bool    { return $this->token !== ''; }
    public function hentToken(): string { return $this->token; }
    public function settToken(string $t): void { $this->token = $t; }
}

function spond_krypter(string $klartekst): string
{
    $nokkel = substr(hash('sha256', APP_SECRET . 'spond'), 0, 32);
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
    $nokkel = substr(hash('sha256', APP_SECRET . 'spond'), 0, 32);
    $klar   = openssl_decrypt($krypt, 'aes-256-cbc', $nokkel, OPENSSL_RAW_DATA, $iv);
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
