<?php
declare(strict_types=1);

/**
 * Klient mot Spondʼs uoffisielle API.
 * Basert på reverse-engineering; kan endre seg uten varsel.
 */
class SpondKlient
{
    private const BASE = 'https://api.spond.com/core/v1/';
    private string $token = '';

    public function loggInn(string $epost, string $passord): bool
    {
        $svar = $this->kall('POST', 'login', [
            'email'    => $epost,
            'password' => $passord,
        ], false);
        if (!isset($svar['loginToken'])) return false;
        $this->token = $svar['loginToken'];
        return true;
    }

    /** Returnerer alle grupper brukeren er med i. */
    public function hentGrupper(): array
    {
        return $this->kall('GET', 'groups') ?? [];
    }

    /**
     * Returnerer medlelmene i én gruppe.
     * Gruppen inneholder allerede members-lista, men vi kan også hente
     * én gruppe direkte for å få oppdatert state.
     */
    public function hentMedlemmer(string $gruppeId): array
    {
        $grupper = $this->hentGrupper();
        foreach ($grupper as $g) {
            if (($g['id'] ?? '') === $gruppeId) {
                return $g['members'] ?? [];
            }
        }
        return [];
    }

    /**
     * Henter de siste $maks hendelsene for en gruppe.
     * Returnerer array med hendelsesrader.
     */
    public function hentHendelser(string $gruppeId, int $maks = 20): array
    {
        return $this->kall('GET', 'sponds', [
            'max'     => $maks,
            'groupId' => $gruppeId,
            'order'   => 'desc',
        ]) ?? [];
    }

    /**
     * Henter påmelding/avmelding for én hendelse.
     * Returnerer ['accepted'=>[...], 'declined'=>[...], 'unanswered'=>[...]]
     */
    public function hentDeltakere(string $hendelsesId): array
    {
        $svar = $this->kall('GET', "sponds/{$hendelsesId}/responses") ?? [];
        $ut   = ['accepted' => [], 'declined' => [], 'unanswered' => []];
        foreach ($svar as $r) {
            $status = match($r['status'] ?? '') {
                'accepted'   => 'accepted',
                'declined'   => 'declined',
                default      => 'unanswered',
            };
            $ut[$status][] = $r;
        }
        return $ut;
    }

    private function kall(
        string $metode,
        string $sti,
        array $data = [],
        bool $medToken = true
    ): mixed {
        $url     = self::BASE . ltrim($sti, '/');
        $headers = ['Content-Type: application/json'];
        if ($medToken && $this->token) {
            $headers[] = 'auth: ' . $this->token;
        }

        $opts = [
            'http' => [
                'method'        => $metode,
                'header'        => implode("\r\n", $headers),
                'timeout'       => 20,
                'ignore_errors' => true,
            ],
        ];

        if ($metode === 'GET' && !empty($data)) {
            $url .= '?' . http_build_query($data);
        } elseif ($metode === 'POST') {
            $opts['http']['content'] = json_encode($data);
        }

        $svar = @file_get_contents($url, false, stream_context_create($opts));
        if ($svar === false) return null;
        return json_decode($svar, true);
    }

    public function harToken(): bool { return $this->token !== ''; }
    public function hentToken(): string { return $this->token; }
    public function settToken(string $t): void { $this->token = $t; }
}
