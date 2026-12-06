<?php
/* Shared by the API and the admin page. Data and keys live in ~/kyn-data (outside public_html). */
declare(strict_types=1);

function kyn_data_dir(): string {
    $home = dirname(__DIR__, 2);                      // public_html/api -> home folder
    $dir = $home . '/kyn-data';
    if (!is_dir($dir)) { @mkdir($dir, 0700, true); @file_put_contents($dir . '/.htaccess', "Require all denied\n"); }
    return $dir;
}

function kyn_config(): array {
    static $cfg = null;
    if ($cfg !== null) return $cfg;
    $f = kyn_data_dir() . '/config.php';
    if (!is_file($f)) {
        $cfg = ['nrn_key' => bin2hex(random_bytes(32)), 'admin_hash' => ''];
        kyn_save_config($cfg);
    } else {
        $cfg = require $f;
    }
    return $cfg;
}

function kyn_save_config(array $cfg): void {
    $f = kyn_data_dir() . '/config.php';
    file_put_contents($f, "<?php\nreturn " . var_export($cfg, true) . ";\n", LOCK_EX);
    @chmod($f, 0600);
}

function kyn_hash(string $digits): string { return hash_hmac('sha256', $digits, kyn_config()['nrn_key']); }

function kyn_db(): PDO {
    static $db = null;
    if ($db) return $db;
    $db = new PDO('sqlite:' . kyn_data_dir() . '/registry.sqlite');
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->exec('PRAGMA journal_mode = WAL');
    $db->exec('PRAGMA busy_timeout = 5000');
    $db->exec("CREATE TABLE IF NOT EXISTS reg (
        id INTEGER PRIMARY KEY, code TEXT UNIQUE NOT NULL, h TEXT NOT NULL, last4 TEXT, status TEXT NOT NULL,
        role TEXT DEFAULT 'main', family_of TEXT, plan TEXT DEFAULT 'TriSecure', tier TEXT DEFAULT 'basic',
        policy TEXT, claimed INTEGER, activated INTEGER, invited INTEGER, expires INTEGER, tries INTEGER DEFAULT 0)");
    $db->exec('CREATE INDEX IF NOT EXISTS reg_h ON reg (h)');
    $db->exec('CREATE TABLE IF NOT EXISTS eligible (h TEXT PRIMARY KEY, plan TEXT, tier TEXT, policy TEXT)');
    $db->exec('CREATE TABLE IF NOT EXISTS tokens (token TEXT PRIMARY KEY, h TEXT NOT NULL, last4 TEXT, created INTEGER NOT NULL, code TEXT)');
    $db->exec('CREATE TABLE IF NOT EXISTS hits (ip TEXT, kind TEXT, t INTEGER)');
    $db->exec('CREATE INDEX IF NOT EXISTS hits_ip ON hits (ip, kind, t)');
    return $db;
}

/* Codes: KYN-XXXX-XXXX-XXXX from 31 characters (no 0, O, 1, I, L); the last one is a check character. */
const KYN_AL = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
function kyn_new_code(): string {
    $s = '';
    for ($i = 0; $i < 11; $i++) $s .= KYN_AL[random_int(0, 30)];
    $t = 0; for ($i = 0; $i < 11; $i++) $t += ($i + 1) * strpos(KYN_AL, $s[$i]);
    $f = $s . KYN_AL[$t % 31];
    return 'KYN-' . substr($f, 0, 4) . '-' . substr($f, 4, 4) . '-' . substr($f, 8, 4);
}
