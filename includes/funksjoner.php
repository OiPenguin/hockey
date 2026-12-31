<?php
declare(strict_types=1);

// ─── mbstring-polyfill (mangler på plesk6 inntil ServeTheWorld installerer det) ───────
if (!function_exists('mb_strtolower')) {
    function mb_strtolower(string $s, ?string $enc = null): string {
        return strtr(strtolower($s), ['Æ'=>'æ','Ø'=>'ø','Å'=>'å']);
    }
    function mb_strtoupper(string $s, ?string $enc = null): string {
        return strtr(strtoupper($s), ['æ'=>'Æ','ø'=>'Ø','å'=>'Å']);
    }
    function mb_substr(string $s, int $start, ?int $len = null, ?string $enc = null): string {
        preg_match_all('/./su', $s, $m);
        return implode('', array_slice($m[0], $start, $len));
    }
    function mb_strlen(string $s, ?string $enc = null): int {
        preg_match_all('/./su', $s, $m);
        return count($m[0]);
    }
}

// ─── SQLite3-kompatibilitetssjikt (pdo_sqlite ikke tilgjengelig på denne serveren) ───

final class HockeyDb {
    private SQLite3 $conn;

    public function __construct(string $path) {
        $this->conn = new SQLite3($path);
        $this->conn->enableExceptions(true);
        $this->conn->busyTimeout(3000);
    }

    public function exec(string $sql): void {
        $this->conn->exec($sql);
    }

    public function backup(string $destPath): void {
        $dest = new SQLite3($destPath);
        $dest->enableExceptions(true);
        $this->conn->backup($dest);
        $dest->close();
    }

    public function prepare(string $sql): HockeyDbStmt {
        return new HockeyDbStmt($this->conn->prepare($sql), $this->conn);
    }

    public function query(string $sql): HockeyDbStmt {
        $s = new HockeyDbStmt($this->conn->prepare($sql), $this->conn);
        $s->execute();
        return $s;
    }

    public function lastInsertId(): string {
        return (string)$this->conn->lastInsertRowID();
    }
}

final class HockeyDbStmt {
    private SQLite3Stmt $stmt;
    private SQLite3 $conn;
    private mixed $result = null;

    public function __construct(SQLite3Stmt $stmt, SQLite3 $conn) {
        $this->stmt = $stmt;
        $this->conn = $conn;
    }

    public function execute(?array $params = null): bool {
        $this->stmt->reset();
        if ($params) {
            $i = 1;
            foreach ($params as $k => $v) {
                if (is_int($k)) {
                    $this->stmt->bindValue($i++, $v, $this->sqliteType($v));
                } else {
                    $key = str_starts_with($k, ':') ? $k : ':' . $k;
                    $this->stmt->bindValue($key, $v, $this->sqliteType($v));
                }
            }
        }
        $this->result = $this->stmt->execute();
        return $this->result !== false;
    }

    public function fetch(int $mode = 0): array|false {
        return ($this->result instanceof SQLite3Result)
            ? ($this->result->fetchArray(SQLITE3_ASSOC) ?: false)
            : false;
    }

    public function fetchAll(int $mode = 0): array {
        $rows = [];
        if ($this->result instanceof SQLite3Result) {
            while ($row = $this->result->fetchArray(SQLITE3_ASSOC)) {
                $rows[] = $row;
            }
        }
        return $rows;
    }

    public function fetchColumn(int $col = 0): mixed {
        if (!($this->result instanceof SQLite3Result)) return false;
        $row = $this->result->fetchArray(SQLITE3_NUM);
        return ($row !== false) ? ($row[$col] ?? false) : false;
    }

    public function rowCount(): int {
        return $this->conn->changes();
    }

    private function sqliteType(mixed $v): int {
        return match(true) {
            is_int($v)   => SQLITE3_INTEGER,
            is_float($v) => SQLITE3_FLOAT,
            is_null($v)  => SQLITE3_NULL,
            default      => SQLITE3_TEXT,
        };
    }
}

// ─── Databasetilkobling ───────────────────────────────────────────────────────

function db(): HockeyDb {
    static $db = null;
    if ($db !== null) return $db;
    try {
        $db = new HockeyDb(DB_PATH);
        $db->exec('PRAGMA foreign_keys = ON');
        $db->exec('PRAGMA journal_mode = WAL');
        $db->exec('PRAGMA synchronous = NORMAL');
    } catch (Exception $e) {
        error_log('Databasefeil: ' . $e->getMessage());
        die('Tjenesten er midlertidig utilgjengelig. Prøv igjen senere.');
    }
    return $db;
}

// ─── Sesjonshåndtering ────────────────────────────────────────────────────────

function sesjon_start_sikker(): void {
    if (session_status() !== PHP_SESSION_NONE) return;
    session_name(SESJON_NAVN);
    ini_set('session.gc_maxlifetime', '86400');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => isset($_SERVER['HTTPS']) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// ─── Auth ────────────────────────────────────────────────────────────────────

function er_innlogget(): bool {
    return !empty($_SESSION['bruker_id']) && isset($_SESSION['bruker_rolle']);
}

function innlogget_bruker(): ?array {
    return $_SESSION['bruker'] ?? null;
}

function har_rolle(int $krev): bool {
    return (int)($_SESSION['bruker_rolle'] ?? 0) >= $krev;
}

function krev_rolle(int $krev): void {
    if (!er_innlogget()) {
        header('Location: ' . url('') . '?redir=' . urlencode($_SERVER['REQUEST_URI']));
        exit;
    }
    if (!har_rolle($krev)) {
        http_response_code(403);
        require __DIR__ . '/../views/403.php';
        exit;
    }
    // Superadmin kan se alle lag
    if (har_rolle(3)) return;
    // Admin/bruker: sjekk at de tilhører aktivt lag
    $lag = aktiv_lag();
    if ($lag) {
        $bruker_lag_id  = (int)($_SESSION['bruker_lag_id'] ?? 0);
        $bruker_lag_ids = array_map('intval', $_SESSION['bruker_lag_ids'] ?? ($bruker_lag_id ? [$bruker_lag_id] : []));
        if ($bruker_lag_id !== (int)$lag['id'] && !in_array((int)$lag['id'], $bruker_lag_ids)) {
            http_response_code(403);
            require __DIR__ . '/../views/403.php';
            exit;
        }
    }
}

function logg_inn_bruker(array $bruker): void {
    session_regenerate_id(true);
    $lag_id = (int)($bruker['lag_id'] ?? 0);

    // Flerlag: finn alle lag bruker har tilgang til via lag_spillere
    $lag_ids = $lag_id ? [$lag_id] : [];
    if (!$lag_id) {
        try {
            $ls = db()->prepare('SELECT DISTINCT lag_id FROM lag_spillere WHERE bruker_id = ? AND aktiv = 1');
            $ls->execute([(int)$bruker['id']]);
            $lag_ids = array_column($ls->fetchAll(), 'lag_id');
            if (count($lag_ids) === 1) $lag_id = (int)$lag_ids[0];
        } catch (Exception $e) {}
    }

    $_SESSION['bruker_id']      = (int)$bruker['id'];
    $_SESSION['bruker_rolle']   = (int)$bruker['rolle'];
    $_SESSION['bruker_lag_id']  = $lag_id;
    $_SESSION['bruker_lag_ids'] = array_map('intval', $lag_ids);

    // Bruk lagets standardspråk hvis brukeren ikke har valgt selv
    $spraak = $bruker['spraak'] ?? 'nb';
    if (!($bruker['spraak_tilpasset'] ?? 0) && $lag_id) {
        $spraak = innstilling('lag_spraak', 'nb');
    }

    $_SESSION['bruker']        = [
        'id'              => (int)$bruker['id'],
        'navn'            => $bruker['navn'],
        'epost'           => $bruker['epost'],
        'rolle'           => (int)$bruker['rolle'],
        'lag_id'          => $lag_id,
        'spraak'          => $spraak,
        'velkommen_vist'  => (int)($bruker['velkommen_vist'] ?? 1),
    ];
    $_SESSION['innlogget_tid']   = time();
    $_SESSION['siste_aktivitet'] = time();
}

function logg_ut(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

// Rollenavn for visning
function rollenavn(int $rolle): string {
    return match($rolle) {
        3       => 'Superadmin',
        2       => 'Admin',
        1       => 'Bruker',
        default => 'Ukjent',
    };
}

// ─── CSRF ────────────────────────────────────────────────────────────────────

function csrf_generer(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_valider(): bool {
    $token = $_POST['csrf_token'] ?? '';
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function csrf_verifiser(): void {
    if (!csrf_valider()) {
        http_response_code(403);
        die('Ugyldig forespørsel. Last siden på nytt og prøv igjen.');
    }
}

function csrf_felt(): string {
    return '<input type="hidden" name="csrf_token" value="' . h(csrf_generer()) . '">';
}

// ─── Flash-meldinger ─────────────────────────────────────────────────────────

function flash_sett(string $type, string $melding): void {
    $_SESSION['flash'][$type][] = $melding;
}

function flash_hent(): array {
    $flash = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $flash;
}

function flash_vis(): string {
    $flash = flash_hent();
    if (empty($flash)) return '';
    $html = '';
    foreach ($flash as $type => $meldinger) {
        $klasse = match($type) {
            'ok'    => 'melding--ok',
            'feil'  => 'melding--feil',
            'adv'   => 'melding--advarsel',
            default => 'melding--info',
        };
        foreach ($meldinger as $m) {
            $html .= '<div class="melding ' . $klasse . '">' . h($m) . '</div>';
        }
    }
    return $html;
}

// ─── Hjelpe-funksjoner ────────────────────────────────────────────────────────

function h(string $str): string {
    return htmlspecialchars($str, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// ─── Aktiv lag-kontekst ───────────────────────────────────────────────────────

function aktiv_lag(): ?array {
    return $GLOBALS['_aktiv_lag'] ?? null;
}

function sett_aktiv_lag(?array $lag): void {
    $GLOBALS['_aktiv_lag'] = $lag;
}

function aktiv_lag_id(): int {
    return (int)(aktiv_lag()['id'] ?? 0);
}

function url(string $sti = ''): string {
    $base = rtrim(APP_URL, '/');
    $lag  = aktiv_lag();
    if ($lag) {
        $base .= '/' . $lag['slug'];
    }
    return $sti ? $base . '/' . ltrim($sti, '/') : $base;
}

function asset_url(string $sti = ''): string {
    $base = rtrim(APP_URL, '/');
    return $sti ? $base . '/' . ltrim($sti, '/') : $base;
}

function redirect(string $sti): void {
    header('Location: ' . url($sti));
    exit;
}

function t(string $nokkel, array $data = []): string {
    static $cache = [];
    $lang = aktiv_spraak();
    if (!isset($cache[$lang])) {
        $fil = __DIR__ . '/../lang/' . $lang . '.php';
        $cache[$lang] = file_exists($fil) ? (require $fil) : [];
    }
    $tekst = $cache[$lang][$nokkel] ?? $nokkel;
    foreach ($data as $k => $v) {
        $tekst = str_replace('{' . $k . '}', (string)$v, $tekst);
    }
    return $tekst;
}

function aktiv_spraak(): string {
    return $_SESSION['bruker']['spraak'] ?? (defined('APP_LANG') ? APP_LANG : 'nb');
}

function dato_no(string $dato): string {
    if (!$dato) return '';
    $ts = strtotime($dato);
    return $ts ? date('d.m.Y', $ts) : $dato;
}

/**
 * Har aktiviteten startet? Bruker dato + starttid (norsk tid).
 * Uten starttid regnes aktiviteten som startet fra midnatt samme dag.
 */
function aktivitet_startet(string $dato, ?string $starttid = null): bool {
    if (!$dato) return false;
    $tz = new DateTimeZone('Europe/Oslo');
    $tid = $starttid ? substr($starttid, 0, 5) : '00:00';
    $start = DateTimeImmutable::createFromFormat('Y-m-d H:i', $dato . ' ' . $tid, $tz);
    if (!$start) return $dato <= (new DateTimeImmutable('now', $tz))->format('Y-m-d');
    return $start <= new DateTimeImmutable('now', $tz);
}

/** Gjeldende rute uten lag-slug, f.eks. "admin/spillere". */
function aktiv_rute(): string {
    $rute = trim($_GET['rute'] ?? '', '/');
    $slug = aktiv_lag()['slug'] ?? '';
    if ($slug && str_starts_with($rute, $slug . '/')) return substr($rute, strlen($slug) + 1);
    if ($slug && $rute === $slug) return '';
    return $rute;
}

/** Lenkene i adminmenyen. Brukes både i sidemenyen (PC) og skuffemenyen (mobil). */
function admin_meny_lenker(): void {
    $aktiv = aktiv_rute();
    $lenke = function (string $rute, string $nokkel) use ($aktiv): void {
        $kl = $aktiv === $rute ? ' class="aktiv" aria-current="page"' : '';
        echo '<a href="' . h(url($rute)) . '"' . $kl . '>' . h(t($nokkel)) . '</a>';
    };
    $seksjon = function (string $nokkel): void {
        echo '<div class="admin-sidemeny__seksjon">' . h(t($nokkel)) . '</div>';
    };

    $seksjon('meny_seksjon_program');
    $lenke('rekker',            'meny_aktiviteter');
    $lenke('rekker/statistikk', 'meny_statistikk');
    if (modul_aktiv('kampsekretariat')) {
        $lenke('kampsekretariat', 'meny_kampsekretariat');
    }
    $seksjon('meny_seksjon_spillere');
    $lenke('admin/spillere', 'meny_spillerliste');
    $seksjon('meny_seksjon_oppsett');
    $lenke('admin/steder',        'meny_steder');
    $lenke('admin/sesonger',      'meny_sesonger');
    $lenke('admin/innstillinger', 'innstillinger');
    $seksjon('meny_seksjon_konto');
    $lenke('min-profil', 'min_profil');
    $lenke('admin/hjelp', 'meny_hjelp');

    $seksjon('meny_mer');
    $lenke('admin/del',    'meny_del');
    $lenke('admin/import', 'meny_importer');
    if (modul_aktiv('spond')) {
        $lenke('admin/spond-aktiviteter', 'meny_spond_aktiviteter');
        $lenke('admin/spond', 'meny_spond');
    }
    $lenke('admin/brukere', 'meny_adminbrukere');

    if (har_rolle(3)) {
        $seksjon('meny_seksjon_superadmin');
        $lenke('rekker/regler',         'meny_rekke_regler');
        $lenke('admin/bruksstatistikk', 'meny_bruksstatistikk');
        $lenke('admin/backup',          'meny_backup');
        $lenke('admin/lag',             'meny_lag');
        $lenke('admin/moduler',         'meny_moduler');
        $lenke('admin/migrering',       'meny_migrering');
    }
}

/** Returnerer aktiv sesong for gjeldende lag, eller null. */
function aktiv_sesong(): ?array {
    $lag_id = aktiv_lag_id();
    if (!$lag_id) return null;
    static $cache = [];
    if (array_key_exists($lag_id, $cache)) return $cache[$lag_id];
    try {
        $stmt = db()->prepare('SELECT * FROM sesonger WHERE lag_id = ? AND aktiv = 1 LIMIT 1');
        $stmt->execute([$lag_id]);
        $cache[$lag_id] = $stmt->fetch() ?: null;
    } catch (Exception $e) {
        $cache[$lag_id] = null;
    }
    return $cache[$lag_id];
}

/** Returnerer dato-filter for SQL-spørringer basert på valgt sesong.
 *  Returnerer ['AND t.dato BETWEEN ? AND ?', [$fra, $til]] eller ['', []] */
function sesong_dato_filter(?array $sesong, string $alias = 't'): array {
    if (!$sesong) return ['', []];
    return ["AND {$alias}.dato BETWEEN ? AND ?", [$sesong['start_dato'], $sesong['slutt_dato']]];
}

function dato_tid_no(string $dato): string {
    if (!$dato) return '';
    $ts = strtotime($dato);
    return $ts ? date('d.m.Y H:i', $ts) : $dato;
}

// Hent én innstilling fra databasen (per aktivt lag)
function innstilling(string $nokkel, string $standard = ''): string {
    $lag_id = aktiv_lag_id() ?: 1;
    if (!isset($GLOBALS['_innst_cache'][$lag_id])) {
        try {
            $stmt = db()->prepare('SELECT nokkel, verdi FROM innstillinger WHERE lag_id = ?');
            $stmt->execute([$lag_id]);
            $GLOBALS['_innst_cache'][$lag_id] = array_column($stmt->fetchAll(), 'verdi', 'nokkel');
        } catch (Exception $e) {
            // Fallback: gammelt skjema uten lag_id (ved migrering)
            try {
                $rows = db()->query('SELECT nokkel, verdi FROM innstillinger')->fetchAll();
                $GLOBALS['_innst_cache'][$lag_id] = array_column($rows, 'verdi', 'nokkel');
            } catch (Exception $e2) {
                $GLOBALS['_innst_cache'][$lag_id] = [];
            }
        }
    }
    return $GLOBALS['_innst_cache'][$lag_id][$nokkel] ?? $standard;
}

function innstilling_sett(string $nokkel, string $verdi): void {
    $lag_id = aktiv_lag_id() ?: 1;
    db()->prepare(
        'INSERT INTO innstillinger (lag_id, nokkel, verdi) VALUES (?, ?, ?)
         ON CONFLICT(lag_id, nokkel) DO UPDATE SET verdi = excluded.verdi'
    )->execute([$lag_id, $nokkel, $verdi]);
    unset($GLOBALS['_innst_cache'][$lag_id]);
}

// lag_id=0 = globale innstillinger (gjelder alle lag, ikke bundet til én lag-kontekst)
function innstilling_global(string $nokkel, string $standard = ''): string {
    if (!isset($GLOBALS['_innst_cache'][0])) {
        try {
            $stmt = db()->prepare('SELECT nokkel, verdi FROM innstillinger WHERE lag_id = 0');
            $stmt->execute();
            $GLOBALS['_innst_cache'][0] = array_column($stmt->fetchAll(), 'verdi', 'nokkel');
        } catch (Exception $e) {
            $GLOBALS['_innst_cache'][0] = [];
        }
    }
    return $GLOBALS['_innst_cache'][0][$nokkel] ?? $standard;
}

function innstilling_global_sett(string $nokkel, string $verdi): void {
    db()->prepare(
        'INSERT INTO innstillinger (lag_id, nokkel, verdi) VALUES (0, ?, ?)
         ON CONFLICT(lag_id, nokkel) DO UPDATE SET verdi = excluded.verdi'
    )->execute([$nokkel, $verdi]);
    unset($GLOBALS['_innst_cache'][0][$nokkel]);
}

// ─── Backup ──────────────────────────────────────────────────────────────────

define('BACKUP_MAPPE', __DIR__ . '/../data/backups');
function backup_mappe(): string {
    if (!is_dir(BACKUP_MAPPE)) {
        mkdir(BACKUP_MAPPE, 0755, true);
    }
    return BACKUP_MAPPE;
}

function backup_lag(): string {
    $mappe   = backup_mappe();
    $filnavn = 'hockey_' . date('Y-m-d_H-i') . '.sqlite';
    $sti     = $mappe . '/' . $filnavn;
    if (!file_exists($sti)) {
        // SQLite Online Backup API — atferdsriktig kopi som virker under aktiv bruk
        db()->backup($sti);
    }
    backup_rydd();
    return $filnavn;
}

function backup_rydd(): void {
    $filer = glob(BACKUP_MAPPE . '/hockey_*.sqlite') ?: [];
    if (empty($filer)) return;
    usort($filer, fn($a, $b) => strcmp($b, $a)); // Nyeste først

    $behold     = [];
    $daglige    = array_slice($filer, 0, 7);
    foreach ($daglige as $f) $behold[$f] = true;

    // Blant de resterende: behold én per uke, inntil 7 uker
    $uker_bevart = 0;
    $forrige_uke = '';
    foreach (array_slice($filer, 7) as $fil) {
        if ($uker_bevart >= 7) break;
        preg_match('/hockey_(\d{4}-\d{2}-\d{2})_/', basename($fil), $m);
        if (!isset($m[1])) continue;
        $uke = (new DateTimeImmutable($m[1]))->format('oW');
        if ($uke !== $forrige_uke) {
            $behold[$fil] = true;
            $forrige_uke  = $uke;
            $uker_bevart++;
        }
    }

    foreach ($filer as $fil) {
        if (!isset($behold[$fil])) @unlink($fil);
    }
}

function backup_liste(): array {
    $filer = glob(BACKUP_MAPPE . '/hockey_*.sqlite') ?: [];
    usort($filer, fn($a, $b) => strcmp($b, $a)); // Nyeste først
    return array_map(function (string $sti): array {
        $filnavn = basename($sti);
        // Konverter hockey_2026-12-24_11-35.sqlite → dato/tid-visning
        preg_match('/hockey_(\d{4}-\d{2}-\d{2})_(\d{2}-\d{2})\.sqlite$/', $filnavn, $m);
        $dato_vis = isset($m[1]) ? dato_no($m[1]) . ' kl. ' . str_replace('-', ':', $m[2]) : $filnavn;
        return [
            'filnavn'  => $filnavn,
            'sti'      => $sti,
            'storrelse' => filesize($sti),
            'dato_vis' => $dato_vis,
        ];
    }, $filer);
}

// ─── Modul-system ────────────────────────────────────────────────────────────

function last_moduler(): array {
    static $cache = null;
    if ($cache !== null) return $cache;

    $cache = [];
    $_mbase = __DIR__ . '/../modules';
    if (!is_dir($_mbase)) return $cache;

    foreach (scandir($_mbase) as $_mdir) {
        if ($_mdir[0] === '.') continue;
        $_mmanifest = $_mbase . '/' . $_mdir . '/module.php';
        if (!file_exists($_mmanifest)) continue;
        $modul = require $_mmanifest;
        if (!isset($modul['id'])) continue;
        $cache[$modul['id']] = $modul;
    }
    return $cache;
}

function modul_aktiv(string $id): bool {
    return innstilling('modul_' . $id, '1') === '1';
}

function last_modulruter(): array {
    $ruter = [];
    foreach (last_moduler() as $id => $modul) {
        if (!modul_aktiv($id)) continue;
        foreach ($modul['ruter'] ?? [] as $rute => $fil) {
            $ruter[$rute] = $fil;
        }
    }
    return $ruter;
}

// ─── Husket innlogging (90 dager) ────────────────────────────────────────────

define('REM_COOKIE', 'HOCKEY_REM');
define('REM_DAGER',  90);

function husket_innlogging_sjekk(): void {
    if (er_innlogget()) return;
    $token = $_COOKIE[REM_COOKIE] ?? '';
    if (!$token || strlen($token) !== 128) return;

    $rad = db()->prepare(
        "SELECT b.* FROM innlogging_tokens t
         JOIN brukere b ON b.id = t.bruker_id
         WHERE t.token = ? AND t.utloper > datetime('now') AND b.aktiv = 1
         LIMIT 1"
    );
    $rad->execute([$token]);
    $bruker = $rad->fetch();
    if (!$bruker) {
        setcookie(REM_COOKIE, '', time() - 3600, '/', '', true, true);
        return;
    }
    // Husk-meg blokkeres for superadmin med TOTP aktivert
    if (!empty($bruker['totp_aktiv']) && (int)$bruker['rolle'] === 3) {
        setcookie(REM_COOKIE, '', time() - 3600, '/', '', true, true);
        return;
    }
    // Rull token (sliding window)
    $nytt = bin2hex(random_bytes(64));
    db()->prepare("UPDATE innlogging_tokens SET token = ?, utloper = datetime('now', '+" . REM_DAGER . " days') WHERE token = ?")
       ->execute([$nytt, $token]);
    setcookie(REM_COOKIE, $nytt, time() + (REM_DAGER * 86400), '/', '', true, true);
    logg_inn_bruker($bruker);
}

function husket_innlogging_sett(int $bruker_id): void {
    $token = bin2hex(random_bytes(64));
    db()->prepare(
        "INSERT INTO innlogging_tokens (bruker_id, token, utloper) VALUES (?, ?, datetime('now', '+" . REM_DAGER . " days'))"
    )->execute([$bruker_id, $token]);
    setcookie(REM_COOKIE, $token, time() + (REM_DAGER * 86400), '/', '', true, true);
}

function husket_innlogging_slett(): void {
    $token = $_COOKIE[REM_COOKIE] ?? '';
    if ($token) {
        db()->prepare('DELETE FROM innlogging_tokens WHERE token = ?')->execute([$token]);
        setcookie(REM_COOKIE, '', time() - 3600, '/', '', true, true);
    }
}

// ─── Passord-tokens (reset + engangskode) ────────────────────────────────────

function passord_token_opprett(int $bruker_id, string $type): string {
    // Slett gamle tokens av samme type for denne brukeren
    db()->prepare('DELETE FROM passord_tokens WHERE bruker_id = ? AND type = ?')
       ->execute([$bruker_id, $type]);

    if ($type === 'otp') {
        $token   = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $levetid = '+10 minutes';
    } else {
        $token   = bin2hex(random_bytes(32));
        $levetid = '+30 minutes';
    }

    db()->prepare(
        "INSERT INTO passord_tokens (bruker_id, token, type, utloper) VALUES (?, ?, ?, datetime('now', '{$levetid}'))"
    )->execute([$bruker_id, $token, $type]);

    return $token;
}

function passord_token_hent(string $token, string $type): ?array {
    $rad = db()->prepare(
        "SELECT pt.*, b.navn, b.epost FROM passord_tokens pt
         JOIN brukere b ON b.id = pt.bruker_id
         WHERE pt.token = ? AND pt.type = ? AND pt.utloper > datetime('now') AND pt.brukt = 0 AND b.aktiv = 1
         LIMIT 1"
    );
    $rad->execute([$token, $type]);
    return $rad->fetch() ?: null;
}

function passord_token_bruk(int $token_id): void {
    db()->prepare('UPDATE passord_tokens SET brukt = 1 WHERE id = ?')->execute([$token_id]);
}

// ─── Passord-toggle-knapp (SVG) ──────────────────────────────────────────────

function passord_toggle_knapp(string $felt_id): string {
    $svg_vis   = '<svg class="ikon-vis" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
    $svg_skjul = '<svg class="ikon-skjul" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>';
    return '<button type="button" class="vis-passord-knapp" data-felt="' . h($felt_id) . '" aria-label="Vis passord">' . $svg_vis . $svg_skjul . '</button>';
}

// ─── Offentlig treningslenke (tokenbasert, ingen innlogging) ─────────────────

function offentlig_treningstoken(int $trening_id): string {
    return substr(hash_hmac('sha256', 'rekker-publik:' . $trening_id, APP_SECRET), 0, 32);
}

// ─── Kamptoken (Kampsekretariat) ─────────────────────────────────────────────

function generer_kamptoken(): string {
    $a   = 'ACDEFGHJKLMNPQRTUVWXY3479';
    $pdo = db();
    do {
        $token = '';
        for ($i = 0; $i < 6; $i++) $token .= $a[random_int(0, 24)];
        $sjekk = $pdo->prepare('SELECT 1 FROM kampsekretariat_kamper WHERE deling_token = ? LIMIT 1');
        $sjekk->execute([$token]);
    } while ($sjekk->fetch());
    return $token;
}

// ─── Logo-URL ─────────────────────────────────────────────────────────────────

function logo_url(): string {
    $fil = innstilling('logo_fil', '');
    if (!$fil) return '';
    $sti = __DIR__ . '/../public/img/' . $fil;
    return file_exists($sti) ? asset_url('public/img/' . $fil) . '?v=' . APP_VERSION : '';
}

// ─── Visningsnavn for spillere ───────────────────────────────────────────────

function visningsnavn_generer(string $fornavn, string $etternavn): string {
    return trim($fornavn) . ' ' . mb_strtoupper(mb_substr(trim($etternavn), 0, 1)) . '.';
}

// Bygg liste over visningsnavn for et sett spillere (håndterer duplikater)
function bygg_visningsnavn(array $spillere): array {
    // Finn fornavnsduplikater
    $fornavn_teller = [];
    foreach ($spillere as $s) {
        $fn = mb_strtolower(trim($s['fornavn']));
        $fornavn_teller[$fn] = ($fornavn_teller[$fn] ?? 0) + 1;
    }
    $navn = [];
    foreach ($spillere as $s) {
        $fn = mb_strtolower(trim($s['fornavn']));
        if (!empty($s['visningsnavn'])) {
            $navn[$s['id']] = $s['visningsnavn'];
        } elseif ($fornavn_teller[$fn] > 1) {
            $navn[$s['id']] = trim($s['fornavn']) . ' ' . ucfirst(mb_strtolower(trim($s['etternavn'])));
        } else {
            $navn[$s['id']] = visningsnavn_generer($s['fornavn'], $s['etternavn']);
        }
    }
    return $navn;
}

function spiller_avatar_html(?string $bilde, string $navn, int $size = 32): string {
    if ($bilde) {
        $url = rtrim(APP_URL, '/') . '/public/uploads/bilder/' . rawurlencode($bilde);
        return '<img src="' . h($url) . '" alt="" class="spiller-avatar" loading="lazy"'
             . ' style="width:' . $size . 'px;height:' . $size . 'px"'
             . ' data-lightbox="' . h($url) . '">';
    }
    $deler = array_values(array_filter(explode(' ', trim($navn))));
    if (count($deler) >= 2) {
        $init = mb_strtoupper(mb_substr($deler[0], 0, 1)) . mb_strtoupper(mb_substr(end($deler), 0, 1));
    } elseif ($deler) {
        $init = mb_strtoupper(mb_substr($deler[0], 0, 2));
    } else {
        $init = '?';
    }
    $fs = max(10, (int)round($size * 0.38));
    return '<span class="spiller-avatar spiller-avatar--init"'
         . ' style="width:' . $size . 'px;height:' . $size . 'px;font-size:' . $fs . 'px">'
         . h($init) . '</span>';
}
