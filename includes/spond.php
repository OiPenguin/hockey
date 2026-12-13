<?php
declare(strict_types=1);

/**
 * Klient mot Spondʼs uoffisielle API.
 * Basert på reverse-engineering; kan endre seg uten varsel.
 */
class SpondKlient
{
    private const BASE = 'https://api.spond.com/core/v1/';
    private string $token   = '';
    public  string $sisteRaaSvar   = '';
    public  int    $sisteHttpKode  = 0;
    public  string $sisteFeil      = '';

    public function loggInn(string $epost, string $passord): bool
    {
        $svar = $this->kall('POST', 'login', [
            'email'    => $epost,
            'password' => $passord,
        ], false);
        if (!is_array($svar) || !isset($svar['loginToken'])) return false;
        $this->token = $svar['loginToken'];
        return true;
    }

    public function hentGrupper(): array
    {
        return $this->kall('GET', 'groups') ?? [];
    }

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

    public function hentHendelser(string $gruppeId, int $maks = 20): array
    {
        return $this->kall('GET', 'sponds', [
            'max'     => $maks,
            'groupId' => $gruppeId,
            'order'   => 'desc',
        ]) ?? [];
    }

    public function hentDeltakere(string $hendelsesId): array
    {
        $svar = $this->kall('GET', "sponds/{$hendelsesId}/responses") ?? [];
        $ut   = ['accepted' => [], 'declined' => [], 'unanswered' => []];
        foreach ($svar as $r) {
            $status = match($r['status'] ?? '') {
                'accepted'  => 'accepted',
                'declined'  => 'declined',
                default     => 'unanswered',
            };
            $ut[$status][] = $r;
        }
        return $ut;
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
            'Accept-Language: nb-NO, nb;q=0.9',
            'X-Spond-APP-VERSION: 10.11.0',
        ];
        if ($medToken && $this->token) {
            $headers[] = 'auth: ' . $this->token;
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

        $raa              = curl_exec($ch);
        $this->sisteHttpKode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $this->sisteFeil     = curl_error($ch);
        curl_close($ch);

        $this->sisteRaaSvar = is_string($raa) ? $raa : '';
        if ($raa === false || $raa === '') return null;
        return json_decode($raa, true);
    }

    public function harToken(): bool   { return $this->token !== ''; }
    public function hentToken(): string { return $this->token; }
    public function settToken(string $t): void { $this->token = $t; }
}
