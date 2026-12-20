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
        $historikk  = $opsjoner['historikk'] ?? []; // spiller_id => ['t1' => n, 't2' => n]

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

        // Veksle best keeper mellom lagene basert på seed for å unngå systematisk bias
        if ($seed % 2 === 1 && count($keepere) >= 2) {
            $keeper_a = $keepere[1];
            $keeper_b = $keepere[0];
        } else {
            $keeper_a = $keepere[0] ?? null;
            $keeper_b = $keepere[1] ?? null;
        }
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

        // Lærende system: bytt spillere mellom lag for å rotere sammensetningen
        if (!empty($historikk)) {
            [$lag_a_spillere, $lag_b_spillere] = self::roter_lag($lag_a_spillere, $lag_b_spillere, $historikk);
        }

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
     * Støtter >20 spillere ved å legge til rekke 3, 4 osv.
     * Returnerer to slot-definisjonsobjekter.
     */
    private static function regn_slots(int $n): array {
        $full = [
            'venstre_back' => 1, 'hoeyre_back' => 1,
            'venstre_wing' => 1, 'senter' => 1, 'hoeyre_wing' => 1,
        ];

        // Regn ut antall hele rekker som trengs (5 spillere per rekke per lag)
        // Minimumsrekker = 2, deretter legg til etter behov
        $min_rekker = 2;
        $spillere_per_rekke = 5;
        $spillere_per_rekke_sett = $spillere_per_rekke * 2; // begge lag
        $antall_rekker = max($min_rekker, (int)ceil($n / $spillere_per_rekke_sett));

        // Bygg rekke-strukturen dynamisk (høyest rekkenummer øverst)
        $rekker = [];
        $totalt = 0;
        for ($nr = 1; $nr <= $antall_rekker; $nr++) {
            $rekker[] = ['lag' => 'a', 'nr' => $nr, 'posisjoner' => $full];
            $rekker[] = ['lag' => 'b', 'nr' => $nr, 'posisjoner' => $full];
            $totalt += 10;
        }

        // Fjern spillerplasser bakfra (høyeste rekkenummer, backer først, senter før vinger).
        // Iterer posisjon i ytre løkke så fjerning alltid er symmetrisk mellom lagene.
        $fjerning = [];
        for ($nr = $antall_rekker; $nr >= 1; $nr--) {
            foreach (['hoeyre_back', 'venstre_back', 'senter', 'hoeyre_wing', 'venstre_wing'] as $pos) {
                foreach (['a', 'b'] as $lag) {
                    $fjerning[] = ['lag' => $lag, 'nr' => $nr, 'pos' => $pos];
                }
            }
        }

        $i = 0;
        while ($totalt > $n && $i < count($fjerning)) {
            $f = $fjerning[$i];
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
            $rekkeliste = [];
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
     * Forsøker å holde foretrukne medspillere på samme lag (nøytralt — ikke Lag A-bias).
     */
    private static function fordel_spillere(array $spillere, int $slots_a, int $slots_b, string $start_lag = 'a'): array {
        $lag_a = [];
        $lag_b = [];

        // Bygg medspiller-kart: spiller_id → [partner_id, ...]
        $par_map = [];
        foreach ($spillere as $s) {
            foreach (['foretrukket_medspiller1', 'foretrukket_medspiller2'] as $f) {
                if (!empty($s[$f])) {
                    $par_id = (int)$s[$f];
                    $par_map[$s['id']][] = $par_id;
                    $par_map[$par_id][]  = $s['id'];
                }
            }
        }

        // Snake-draft: fordel med nivåbalansering
        $snake_lag = $start_lag;
        $lag_a_sum = 0;
        $lag_b_sum = 0;
        $lag_a_ids = [];
        $lag_b_ids = [];

        foreach ($spillere as $s) {
            if (count($lag_a) >= $slots_a && count($lag_b) >= $slots_b) break;

            // Plasser på samme lag som allerede-plassert partner
            $partner_lag = null;
            foreach ($par_map[$s['id']] ?? [] as $par_id) {
                if (in_array($par_id, $lag_a_ids, true)) { $partner_lag = 'a'; break; }
                if (in_array($par_id, $lag_b_ids, true)) { $partner_lag = 'b'; break; }
            }

            if ($partner_lag === 'a' && count($lag_a) < $slots_a) {
                $lag_a[] = $s; $lag_a_sum += $s['nivaa']; $lag_a_ids[] = $s['id'];
                continue;
            }
            if ($partner_lag === 'b' && count($lag_b) < $slots_b) {
                $lag_b[] = $s; $lag_b_sum += $s['nivaa']; $lag_b_ids[] = $s['id'];
                continue;
            }

            // Snake-fordeling med nivåbalansering
            if (count($lag_a) >= $slots_a) {
                $lag_b[] = $s; $lag_b_sum += $s['nivaa']; $lag_b_ids[] = $s['id'];
            } elseif (count($lag_b) >= $slots_b) {
                $lag_a[] = $s; $lag_a_sum += $s['nivaa']; $lag_a_ids[] = $s['id'];
            } elseif ($snake_lag === 'a') {
                $lag_a[] = $s; $lag_a_sum += $s['nivaa']; $lag_a_ids[] = $s['id'];
                $snake_lag = $lag_a_sum >= $lag_b_sum ? 'b' : 'a';
            } else {
                $lag_b[] = $s; $lag_b_sum += $s['nivaa']; $lag_b_ids[] = $s['id'];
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
            $rekker[$nr] = [];
            foreach ($posisjoner as $pos => $count) {
                if ($count > 0) $rekker[$nr][$pos] = null;
            }
            if ($nr === 1) $rekker[$nr]['keeper'] = $keeper;
        }

        // Sorter etter nivå – høyest nivå får rekke 1-slots først
        $ufordelt = $spillere;
        usort($ufordelt, fn($a, $b) => $b['nivaa'] <=> $a['nivaa']);

        // Pass 1: Plasser spillere på sin posisjon1
        foreach ($ufordelt as $k => $s) {
            if (!$s['posisjon1']) continue;
            foreach ($rekker as $nr => &$rekke) {
                if (!array_key_exists($s['posisjon1'], $rekke)) continue;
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
                if (!array_key_exists($s['posisjon2'], $rekke)) continue;
                if ($rekke[$s['posisjon2']] === null) {
                    $rekke[$s['posisjon2']] = $s;
                    unset($ufordelt[$k]);
                    break;
                }
            }
            unset($rekke);
        }

        // Pass 2.5: Plasser på posisjon3
        foreach ($ufordelt as $k => $s) {
            if (!($s['posisjon3'] ?? '')) continue;
            foreach ($rekker as $nr => &$rekke) {
                if (!array_key_exists($s['posisjon3'], $rekke)) continue;
                if ($rekke[$s['posisjon3']] === null) {
                    $rekke[$s['posisjon3']] = $s;
                    unset($ufordelt[$k]);
                    break;
                }
            }
            unset($rekke);
        }

        // Bygg medspiller-kart for rekke-preferanse
        $par_map = [];
        foreach ($spillere as $s) {
            foreach (['foretrukket_medspiller1', 'foretrukket_medspiller2'] as $f) {
                if (!empty($s[$f])) {
                    $par_id = (int)$s[$f];
                    $par_map[$s['id']][] = $par_id;
                }
            }
        }

        // Pass 3: Fyll ledige plasser — foretrekk partner sin rekke
        foreach ($ufordelt as $k => $s) {
            // Finn rekkenummer der partner allerede er plassert
            $foretrukket_nr = null;
            foreach ($par_map[$s['id']] ?? [] as $par_id) {
                foreach ($rekker as $nr => $rekke) {
                    foreach (self::ALLE_POS as $pos) {
                        if (!empty($rekke[$pos]) && $rekke[$pos]['id'] === $par_id) {
                            $foretrukket_nr = $nr;
                            break 3;
                        }
                    }
                }
            }

            // Prøv foretrukket rekke først, deretter alle rekker
            $rekke_rekkefølge = $foretrukket_nr !== null
                ? array_merge([$foretrukket_nr], array_diff(array_keys($rekker), [$foretrukket_nr]))
                : array_keys($rekker);

            foreach ($rekke_rekkefølge as $nr) {
                foreach (self::ALLE_POS as $pos) {
                    if (!array_key_exists($pos, $rekker[$nr])) continue;
                    if ($rekker[$nr][$pos] === null) {
                        $rekker[$nr][$pos] = $s;
                        unset($ufordelt[$k]);
                        break 2;
                    }
                }
            }
        }

        // Konverter til liste [1 => [...], 2 => [...]]
        return $rekker;
    }

    /**
     * Lærende system: bytt spillere mellom lagene for å motvirke at samme spillere
     * alltid ender på samme lag. Bytter kun spillere med likt nivå (±1).
     * Terskel: minst 3 treninger i historikk og imbalanse > 40 % av totalt.
     */
    private static function roter_lag(array $lag_a, array $lag_b, array $historikk): array {
        $terskel = 0.4;

        for ($i = 0; $i < count($lag_a); $i++) {
            $sa = $lag_a[$i];
            $hist_a = $historikk[$sa['id']] ?? ['t1' => 0, 't2' => 0];
            $tot_a  = $hist_a['t1'] + $hist_a['t2'];
            if ($tot_a < 3) continue;
            $imb_a = ($hist_a['t1'] - $hist_a['t2']) / $tot_a;
            if ($imb_a < $terskel) continue; // ikke skjevt nok mot t1

            for ($j = 0; $j < count($lag_b); $j++) {
                $sb = $lag_b[$j];
                if (abs(($sa['nivaa'] ?? 5) - ($sb['nivaa'] ?? 5)) > 1) continue;

                $hist_b = $historikk[$sb['id']] ?? ['t1' => 0, 't2' => 0];
                $tot_b  = $hist_b['t1'] + $hist_b['t2'];
                if ($tot_b < 3) continue;
                $imb_b = ($hist_b['t1'] - $hist_b['t2']) / $tot_b;
                if ($imb_b > -$terskel) continue; // ikke skjevt nok mot t2

                // Bytt
                $lag_a[$i] = $sb;
                $lag_b[$j] = $sa;
                break;
            }
        }

        return [$lag_a, $lag_b];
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
