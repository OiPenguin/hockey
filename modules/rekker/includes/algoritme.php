<?php
declare(strict_types=1);

/**
 * Rekke-algoritme for hockey
 *
 * Fordeler et sett spillere på to lag med to rekker hver.
 * Tar hensyn til: posisjoner, nivå-balanse, foretrukne medspillere.
 */

class RekkeAlgoritme {

    // Posisjonsgrupper
    const KEEPERE   = ['keeper'];
    const BACKER    = ['venstre_back', 'hoeyre_back'];
    const LOEYPERE  = ['venstre_wing', 'senter', 'hoeyre_wing'];
    const ALLE_POS  = ['venstre_back', 'hoeyre_back', 'venstre_wing', 'senter', 'hoeyre_wing'];

    /**
     * Generer rekker fra en liste med spillere.
     *
     * @param array $spillere  Array med spiller-rader fra DB
     * @param array $opsjoner  ['lag_a_navn' => '', 'lag_b_navn' => '']
     * @return array  Strukturert resultat med lag, rekker og ventesone
     */
    public static function generer(array $spillere, array $opsjoner = []): array {
        $lag_a_navn = $opsjoner['lag_a_navn'] ?? 'Lag A';
        $lag_b_navn = $opsjoner['lag_b_navn'] ?? 'Lag B';
        $seed       = (int)($opsjoner['seed'] ?? 0);

        // ── Steg 1: Skille ut keepere ────────────────────────────────────────
        $keepere  = [];
        $felt     = [];

        foreach ($spillere as $s) {
            if ($s['posisjon1'] === 'keeper') {
                $keepere[] = $s;
            } else {
                $felt[] = $s;
            }
        }

        // Sorter keepere etter nivå (høyest først)
        usort($keepere, fn($a, $b) => $b['nivaa'] <=> $a['nivaa']);

        $keeper_a      = $keepere[0] ?? null;
        $keeper_b      = $keepere[1] ?? null;
        $ekstra_keepere = array_slice($keepere, 2);

        // ── Steg 2: Regn ut rekkestruktur ────────────────────────────────────
        $n = count($felt); // Antall feltspeillere (uten keepere)
        [$slots_a, $slots_b] = self::regn_slots($n);

        // ── Steg 3: Balanser spillere mellom to lag ───────────────────────────
        // Sorter feltspillere etter nivå (høyest først), shuffle spillere med likt nivå for variasjon
        usort($felt, function($a, $b) use ($seed) {
            if ($b['nivaa'] !== $a['nivaa']) return $b['nivaa'] <=> $a['nivaa'];
            // Stabil tilfeldig rekkefølge innen samme nivå basert på seed
            return (($a['id'] * 2654435761 + $seed) % 100) <=> (($b['id'] * 2654435761 + $seed) % 100);
        });
        // Veksle hvilket lag som går først ved seed-basert tilfeldig start
        $opsjoner['start_lag'] = $seed % 2 === 0 ? 'a' : 'b';

        // Fordel etter snaking (1→A, 2→B, 3→B, 4→A, 5→A, 6→B, ...)
        // Men: forsøk å respektere foretrukne medspillere
        [$lag_a_spillere, $lag_b_spillere] = self::fordel_spillere($felt, $slots_a['totalt'], $slots_b['totalt'], $opsjoner['start_lag'] ?? 'a');

        // ── Steg 4: Bygg rekkestruktur for hvert lag ─────────────────────────
        $rekker_a = self::bygg_rekker($lag_a_spillere, $slots_a, $keeper_a);
        $rekker_b = self::bygg_rekker($lag_b_spillere, $slots_b, $keeper_b);

        // ── Steg 5: Ventesone ─────────────────────────────────────────────────
        $ventesone = $ekstra_keepere;
        // Overskytende spillere (hvis fordeling ikke gikk opp)
        $alle_fordelt = array_merge(
            array_column($rekker_a, null),
            array_column($rekker_b, null),
            $keeper_a ? [$keeper_a] : [],
            $keeper_b ? [$keeper_b] : []
        );

        $fordelt_ids = [];
        foreach ($rekker_a as $rekke) {
            foreach (self::ALLE_POS as $p) {
                if (!empty($rekke[$p])) $fordelt_ids[] = $rekke[$p]['id'];
            }
            if (!empty($rekke['keeper'])) $fordelt_ids[] = $rekke['keeper']['id'];
        }
        foreach ($rekker_b as $rekke) {
            foreach (self::ALLE_POS as $p) {
                if (!empty($rekke[$p])) $fordelt_ids[] = $rekke[$p]['id'];
            }
            if (!empty($rekke['keeper'])) $fordelt_ids[] = $rekke['keeper']['id'];
        }

        foreach ($felt as $s) {
            if (!in_array($s['id'], $fordelt_ids, true)) {
                $ventesone[] = $s;
            }
        }

        return [
            'lag' => [
                [
                    'lag_id'  => 1,
                    'navn'    => $lag_a_navn,
                    'rekker'  => $rekker_a,
                    'keeper'  => $keeper_a,
                ],
                [
                    'lag_id'  => 2,
                    'navn'    => $lag_b_navn,
                    'rekker'  => $rekker_b,
                    'keeper'  => $keeper_b,
                ],
            ],
            'ventesone' => $ventesone,
            'antall'    => count($spillere),
            'slots'     => [$slots_a, $slots_b],
        ];
    }

    /**
     * Regn ut hvor mange plasser hvert lag skal ha i hver rekke.
     * Returnerer to slot-definisjonsobjekter.
     */
    private static function regn_slots(int $n): array {
        // Standard: 2 rekker × 5 spillere per lag = 10 per lag, 20 totalt
        // Reduser backer først, deretter senter

        // Per rekke: ['venstre_back', 'hoeyre_back', 'venstre_wing', 'senter', 'hoeyre_wing']
        $full = [
            'venstre_back' => 1, 'hoeyre_back' => 1,
            'venstre_wing' => 1, 'senter' => 1, 'hoeyre_wing' => 1,
        ];

        // Bygg 4 rekker (2 per lag × 2 rekker) som vi kan fjerne posisjoner fra
        $rekker = [
            ['lag' => 'a', 'nr' => 2, 'posisjoner' => $full],
            ['lag' => 'a', 'nr' => 1, 'posisjoner' => $full],
            ['lag' => 'b', 'nr' => 2, 'posisjoner' => $full],
            ['lag' => 'b', 'nr' => 1, 'posisjoner' => $full],
        ];

        $totalt = 20;

        // Fjern spillerplasser til vi når riktig antall
        // Prioritet: fjern back fra rekke 2 lag A, deretter rekke 2 lag B, osv.
        // Så back fra rekke 1 lag A, deretter rekke 1 lag B
        // Til slutt senter
        $fjerning_rekkefoelge = [
            ['lag' => 'a', 'nr' => 2, 'pos' => 'hoeyre_back'],
            ['lag' => 'b', 'nr' => 2, 'pos' => 'hoeyre_back'],
            ['lag' => 'a', 'nr' => 1, 'pos' => 'hoeyre_back'],
            ['lag' => 'b', 'nr' => 1, 'pos' => 'hoeyre_back'],
            ['lag' => 'a', 'nr' => 2, 'pos' => 'venstre_back'],
            ['lag' => 'b', 'nr' => 2, 'pos' => 'venstre_back'],
            ['lag' => 'a', 'nr' => 1, 'pos' => 'venstre_back'],
            ['lag' => 'b', 'nr' => 1, 'pos' => 'venstre_back'],
            ['lag' => 'a', 'nr' => 2, 'pos' => 'senter'],
            ['lag' => 'b', 'nr' => 2, 'pos' => 'senter'],
            ['lag' => 'a', 'nr' => 1, 'pos' => 'senter'],
            ['lag' => 'b', 'nr' => 1, 'pos' => 'senter'],
            ['lag' => 'a', 'nr' => 2, 'pos' => 'hoeyre_wing'],
            ['lag' => 'b', 'nr' => 2, 'pos' => 'hoeyre_wing'],
            ['lag' => 'a', 'nr' => 1, 'pos' => 'hoeyre_wing'],
            ['lag' => 'b', 'nr' => 1, 'pos' => 'hoeyre_wing'],
            ['lag' => 'a', 'nr' => 2, 'pos' => 'venstre_wing'],
            ['lag' => 'b', 'nr' => 2, 'pos' => 'venstre_wing'],
            ['lag' => 'a', 'nr' => 1, 'pos' => 'venstre_wing'],
            ['lag' => 'b', 'nr' => 1, 'pos' => 'venstre_wing'],
        ];

        $i = 0;
        while ($totalt > $n && $i < count($fjerning_rekkefoelge)) {
            $f = $fjerning_rekkefoelge[$i];
            foreach ($rekker as &$r) {
                if ($r['lag'] === $f['lag'] && $r['nr'] === $f['nr']) {
                    if ($r['posisjoner'][$f['pos']] > 0) {
                        $r['posisjoner'][$f['pos']] = 0;
                        $totalt--;
                        break;
                    }
                }
            }
            unset($r);
            $i++;
        }

        // Bygg slots-objekt per lag
        $bygg = function(string $lag) use ($rekker): array {
            $rekkeliste  = [];
            $totalt_lag = 0;
            foreach ($rekker as $r) {
                if ($r['lag'] !== $lag) continue;
                $rekkeliste[$r['nr']] = $r['posisjoner'];
                $totalt_lag += array_sum($r['posisjoner']);
            }
            return ['rekker' => $rekkeliste, 'totalt' => $totalt_lag];
        };

        return [$bygg('a'), $bygg('b')];
    }

    /**
     * Fordel spillere mellom to lag med snake-draft og nivåbalansering.
     * Forsøker å holde foretrukne medspillere på samme lag.
     */
    private static function fordel_spillere(array $spillere, int $slots_a, int $slots_b, string $start_lag = 'a'): array {
        $lag_a = [];
        $lag_b = [];

        // Bygg medspiller-par for å holde dem samlet
        $paret_ids = [];
        $par_a     = [];
        $par_b     = [];

        foreach ($spillere as $s) {
            foreach (['foretrukket_medspiller1', 'foretrukket_medspiller2'] as $f) {
                if (!empty($s[$f])) {
                    $par_id = (int)$s[$f];
                    // Finn medspilleren i listen
                    foreach ($spillere as $ms) {
                        if ($ms['id'] === $par_id) {
                            $key = min($s['id'], $par_id) . '_' . max($s['id'], $par_id);
                            if (!in_array($key, $paret_ids)) {
                                $paret_ids[] = $key;
                                // Legg begge i lag A (prioritet)
                                if (!in_array($s['id'], $par_a) && !in_array($ms['id'], $par_a)) {
                                    $par_a[] = $s['id'];
                                    $par_a[] = $ms['id'];
                                }
                            }
                            break;
                        }
                    }
                    break;
                }
            }
        }

        // Snake-draft: fordel med nivåbalansering
        $snake_lag = $start_lag; // Neste lag som skal ha spiller (veksler ved regenerer)
        $lag_a_sum = 0;
        $lag_b_sum = 0;

        $spillere_kopi = $spillere; // Sortert høyest → lavest nivå

        foreach ($spillere_kopi as $s) {
            if (count($lag_a) >= $slots_a && count($lag_b) >= $slots_b) break;

            // Overstyring: foretrukne medspillere går til lag A
            if (in_array($s['id'], $par_a) && count($lag_a) < $slots_a) {
                $lag_a[] = $s;
                $lag_a_sum += $s['nivaa'];
                continue;
            }

            // Snake-fordeling med nivåbalansering
            if (count($lag_a) >= $slots_a) {
                $lag_b[] = $s; $lag_b_sum += $s['nivaa'];
            } elseif (count($lag_b) >= $slots_b) {
                $lag_a[] = $s; $lag_a_sum += $s['nivaa'];
            } elseif ($snake_lag === 'a') {
                $lag_a[] = $s; $lag_a_sum += $s['nivaa'];
                $snake_lag = $lag_a_sum >= $lag_b_sum ? 'b' : 'a';
            } else {
                $lag_b[] = $s; $lag_b_sum += $s['nivaa'];
                $snake_lag = $lag_b_sum >= $lag_a_sum ? 'a' : 'b';
            }
        }

        return [$lag_a, $lag_b];
    }

    /**
     * Bygg rekke-struktur for et lag.
     * Plasser spillere i riktig rekke basert på posisjonspreferanse.
     */
    private static function bygg_rekker(array $spillere, array $slots, ?array $keeper): array {
        $rekker = [];
        foreach ($slots['rekker'] as $nr => $posisjoner) {
            $rekker[$nr] = array_fill_keys(array_keys($posisjoner), null);
            if ($nr === 1) $rekker[$nr]['keeper'] = $keeper;
        }

        // Sorter spillere: plasser foretrukne posisjoner først
        $ufordelt = $spillere;

        // Pass 1: Plasser spillere på sin posisjon1
        foreach ($ufordelt as $k => $s) {
            if (!$s['posisjon1']) continue;
            foreach ($rekker as $nr => &$rekke) {
                if (!isset($rekke[$s['posisjon1']])) continue;
                if ($rekke[$s['posisjon1']] === null) {
                    $rekke[$s['posisjon1']] = $s;
                    unset($ufordelt[$k]);
                    break;
                }
            }
            unset($rekke);
        }

        // Pass 2: Plasser på posisjon2
        foreach ($ufordelt as $k => $s) {
            if (!$s['posisjon2']) continue;
            foreach ($rekker as $nr => &$rekke) {
                if (!isset($rekke[$s['posisjon2']])) continue;
                if ($rekke[$s['posisjon2']] === null) {
                    $rekke[$s['posisjon2']] = $s;
                    unset($ufordelt[$k]);
                    break;
                }
            }
            unset($rekke);
        }

        // Pass 3: Fyll ledige plasser med gjenværende spillere
        foreach ($ufordelt as $k => $s) {
            $plassert = false;
            foreach ($rekker as $nr => &$rekke) {
                foreach (self::ALLE_POS as $pos) {
                    if (!isset($rekke[$pos])) continue;
                    if ($rekke[$pos] === null) {
                        $rekke[$pos] = $s;
                        unset($ufordelt[$k]);
                        $plassert = true;
                        break 2;
                    }
                }
            }
            unset($rekke);
        }

        // Konverter til liste [1 => [...], 2 => [...]]
        return $rekker;
    }

    /**
     * Generer kopierbar tekstrepresentasjon av rekker.
     */
    public static function til_tekst(array $resultat, array $visningsnavn): string {
        $linjer = [];

        foreach ($resultat['lag'] as $lag) {
            $linjer[] = $lag['navn'];
            $linjer[] = '';

            // Rekke 2 vises øverst (slik ishockey-rekker listes)
            foreach ([2, 1] as $nr) {
                $rekke = $lag['rekker'][$nr] ?? null;
                if (!$rekke) continue;

                $wings = [
                    self::navn($rekke['venstre_wing'] ?? null, $visningsnavn),
                    self::navn($rekke['senter'] ?? null, $visningsnavn),
                    self::navn($rekke['hoeyre_wing'] ?? null, $visningsnavn),
                ];
                $wings   = array_filter($wings);
                $backer  = [
                    self::navn($rekke['venstre_back'] ?? null, $visningsnavn),
                    self::navn($rekke['hoeyre_back']  ?? null, $visningsnavn),
                ];
                $backer  = array_filter($backer);

                if (!empty($wings)) {
                    $linjer[] = "{$nr}. " . implode(' · ', $wings);
                }
                if (!empty($backer)) {
                    $linjer[] = '   ' . implode(' · ', $backer);
                }
            }

            $keeper_navn = self::navn($lag['keeper'] ?? null, $visningsnavn);
            if ($keeper_navn) {
                $linjer[] = '';
                $linjer[] = 'Keeper: ' . $keeper_navn;
            }

            $linjer[] = '';
            $linjer[] = '---';
            $linjer[] = '';
        }

        // Ventesone
        if (!empty($resultat['ventesone'])) {
            $vent = array_map(fn($s) => self::navn($s, $visningsnavn), $resultat['ventesone']);
            $linjer[] = 'Ventesone: ' . implode(', ', array_filter($vent));
        }

        return trim(implode("\n", $linjer));
    }

    private static function navn(?array $spiller, array $visningsnavn): string {
        if (!$spiller) return '';
        return $visningsnavn[$spiller['id']] ?? ($spiller['fornavn'] . ' ' . mb_substr($spiller['etternavn'], 0, 1) . '.');
    }
}
