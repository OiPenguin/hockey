<?php
declare(strict_types=1);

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
        header('Location: ' . url('logg-inn') . '?redir=' . urlencode($_SERVER['REQUEST_URI']));
        exit;
    }
    if (!har_rolle($krev)) {
        http_response_code(403);
        require __DIR__ . '/../views/403.php';
        exit;
    }
}

function logg_inn_bruker(array $bruker): void {
    session_regenerate_id(true);
    $_SESSION['bruker_id']    = (int)$bruker['id'];
    $_SESSION['bruker_rolle'] = (int)$bruker['rolle'];
    $_SESSION['bruker']       = [
        'id'    => (int)$bruker['id'],
        'navn'  => $bruker['navn'],
        'epost' => $bruker['epost'],
        'rolle' => (int)$bruker['rolle'],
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

function url(string $sti = ''): string {
    $base = rtrim(APP_URL, '/');
    return $sti ? $base . '/' . ltrim($sti, '/') : $base;
}

function redirect(string $sti): void {
    header('Location: ' . url($sti));
    exit;
}

function dato_no(string $dato): string {
    if (!$dato) return '';
    $ts = strtotime($dato);
    return $ts ? date('d.m.Y', $ts) : $dato;
}

function dato_tid_no(string $dato): string {
    if (!$dato) return '';
    $ts = strtotime($dato);
    return $ts ? date('d.m.Y H:i', $ts) : $dato;
}

// Hent én innstilling fra databasen
function innstilling(string $nokkel, string $standard = ''): string {
    static $cache = null;
    if ($cache === null) {
        try {
            $rows  = db()->query('SELECT nokkel, verdi FROM innstillinger')->fetchAll();
            $cache = array_column($rows, 'verdi', 'nokkel');
        } catch (Exception $e) {
            $cache = [];
        }
    }
    return $cache[$nokkel] ?? $standard;
}

function innstilling_sett(string $nokkel, string $verdi): void {
    db()->prepare(
        'INSERT INTO innstillinger (nokkel, verdi) VALUES (?, ?)
         ON CONFLICT(nokkel) DO UPDATE SET verdi = excluded.verdi'
    )->execute([$nokkel, $verdi]);
}

// ─── Modul-system ────────────────────────────────────────────────────────────

function last_moduler(): array {
    static $cache = null;
    if ($cache !== null) return $cache;

    $cache = [];
    $modulmappe = __DIR__ . '/../modules';
    if (!is_dir($modulmappe)) return $cache;

    foreach (scandir($modulmappe) as $navn) {
        if ($navn[0] === '.') continue;
        $manifest = $modulmappe . '/' . $navn . '/module.php';
        if (!file_exists($manifest)) continue;
        $modul = require $manifest;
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
