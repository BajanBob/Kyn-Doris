<?php
/*
 * QR Contact registry for www.kynpharmacy.com (PHP 8 + SQLite, same data folder as the passport registry).
 *
 *   GET  /api/qr.php?p=label      -> {code, issuer}   the website's QR Contact label (made and re-signed here when contacts change)
 *   POST /api/qr.php?p=passport   {name, phone, sig, enc}           -> {id, issued, fp, rsig}
 *   POST /api/qr.php?p=unlock     {label, pp, ts, nonce, sig}       -> {wrapped}
 *
 * Label:    QC2.<id>.<b64u(iv | AES-256-GCM ciphertext | tag)>.<RSA-2048 signature>, AAD "QC2".
 *           The AES key never leaves this server except wrapped (RSA-OAEP) to one registered reader.
 * Passport: two RSA-2048 key pairs made on the reader's phone; only the public halves come here.
 * Gates:    genuine label, genuine passport, reader signs each request (timestamp + nonce, no replays),
 *           passport and label active, hidden activation delay, scan and IP rate limits.
 * The contact details below are inside PHP, so visitors and bots never receive them in plain text.
 */
declare(strict_types=1);
require __DIR__ . '/lib.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
header('Access-Control-Allow-Origin: *');            // the KYN app calls from its own origin
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Max-Age: 86400');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }

const QC_WAIT   = 1800;   // hidden activation delay, seconds (30 minutes)
const QC_SCANS  = 5;      // scans per passport ...
const QC_WINDOW = 600;    // ... per 10 minutes
const QC_ORG    = 'KYN Pharmacy · KYN Health Passport';
const QC_CONTACTS = [
    ['p', 'Passport help · Client Representative', '+1 246 235 8080'],
    ['w', 'TriSecure plan · call or WhatsApp', '+1 246 230 6120'],
    ['e', 'Email', 'passports@kynpharmacy.com'],
];
const QC_SOFT = "This reader can't open labels yet. Please try again later.";

function qc_out(array $a, int $s = 200): never { http_response_code($s); echo json_encode($a, JSON_UNESCAPED_SLASHES); exit; }
function qc_fail(string $code, string $msg, int $s = 400): never { qc_out(['error' => $msg, 'code' => $code], $s); }
function b64u(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function unb64u(string $s): string|false { $s = strtr($s, '-_', '+/'); return base64_decode($s . str_repeat('=', (4 - strlen($s) % 4) % 4), true); }

function qc_db(): PDO {
    $db = kyn_db();
    $db->exec('CREATE TABLE IF NOT EXISTS qc_labels (id TEXT PRIMARY KEY, k TEXT NOT NULL, code TEXT NOT NULL, hash TEXT, site INTEGER DEFAULT 0, active INTEGER DEFAULT 1, created INTEGER)');
    $db->exec('CREATE TABLE IF NOT EXISTS qc_pp (id TEXT PRIMARY KEY, name TEXT, phone TEXT, sig TEXT NOT NULL, enc TEXT NOT NULL, fp TEXT, issued INTEGER, ip TEXT, active INTEGER DEFAULT 1)');
    $db->exec('CREATE TABLE IF NOT EXISTS qc_scans (pp TEXT, t INTEGER)');
    $db->exec('CREATE TABLE IF NOT EXISTS qc_nonce (n TEXT PRIMARY KEY, t INTEGER)');
    $db->exec('CREATE TABLE IF NOT EXISTS qc_log (t INTEGER, label TEXT, pp TEXT, ip TEXT, ok INTEGER, why TEXT)');
    return $db;
}

function qc_key(): OpenSSLAsymmetricKey {
    static $k = null; if ($k) return $k;
    $f = kyn_data_dir() . '/qr-issuer.pem';
    if (!is_file($f)) {
        $new = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($new, $pem);
        file_put_contents($f, $pem, LOCK_EX); @chmod($f, 0600);
    }
    return $k = openssl_pkey_get_private(file_get_contents($f));
}
function qc_sign(string $m): string { openssl_sign($m, $sig, qc_key(), OPENSSL_ALGO_SHA256); return b64u($sig); }
function qc_issuer(): string {
    $pem = openssl_pkey_get_details(qc_key())['key'];
    return b64u(base64_decode(preg_replace('/-----[^-]+-----|\s/', '', $pem)));
}
function qc_pem(string $spkiB64u): ?string {
    $der = unb64u($spkiB64u); if (!$der || strlen($der) > 1200) return null;
    $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
    $k = openssl_pkey_get_public($pem); if (!$k) return null;
    $d = openssl_pkey_get_details($k);
    return ($d['type'] === OPENSSL_KEYTYPE_RSA && $d['bits'] >= 2048) ? $pem : null;
}
function qc_rate(PDO $db, string $ip, string $kind, int $max): void {
    $now = time();
    $db->prepare('DELETE FROM hits WHERE t < ?')->execute([$now - 3600]);
    $q = $db->prepare('SELECT COUNT(*) FROM hits WHERE ip = ? AND kind = ? AND t >= ?'); $q->execute([$ip, $kind, $now - 3600]);
    if ((int)$q->fetchColumn() >= $max) qc_fail('rate', 'Too many tries. Please wait an hour.', 429);
    $db->prepare('INSERT INTO hits (ip, kind, t) VALUES (?, ?, ?)')->execute([$ip, $kind, $now]);
}

/* The website's label: made on first use, and again whenever the contact list above changes. */
function qc_site_label(PDO $db): array {
    $h = hash('sha256', json_encode([QC_ORG, QC_CONTACTS]));
    $r = $db->query('SELECT * FROM qc_labels WHERE site = 1 AND active = 1 ORDER BY created DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    if ($r && $r['hash'] === $h) return $r;
    $plain = chr(1) . gzdeflate(json_encode(['v' => 2, 'n' => QC_ORG, 'c' => QC_CONTACTS], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 9);
    $key = random_bytes(32); $iv = random_bytes(12); $tag = '';
    $ct = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, 'QC2', 16);
    $id = b64u(random_bytes(9));
    $msg = "QC2.$id." . b64u($iv . $ct . $tag);
    $code = $msg . '.' . qc_sign($msg);
    $db->exec('UPDATE qc_labels SET active = 0 WHERE site = 1');
    $db->prepare('INSERT INTO qc_labels (id, k, code, hash, site, active, created) VALUES (?, ?, ?, ?, 1, 1, ?)')->execute([$id, b64u($key), $code, $h, time()]);
    return ['id' => $id, 'code' => $code];
}

$db = qc_db();
$ip = $_SERVER['REMOTE_ADDR'] ?? '?';
$p = (string)($_GET['p'] ?? '');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($p === 'label' && $method === 'GET') { qc_out(['code' => qc_site_label($db)['code'], 'issuer' => qc_issuer()]); }
if ($method !== 'POST') qc_fail('method', 'Not found.', 404);
$b = json_decode(file_get_contents('php://input') ?: '{}', true);
if (!is_array($b)) qc_fail('bad_json', 'Bad request.');

if ($p === 'passport') {
    qc_rate($db, $ip, 'qc_pp', 3);
    $name = trim(preg_replace('/\s+/', ' ', (string)($b['name'] ?? '')));
    $phone = preg_replace('/[^\d+]/', '', (string)($b['phone'] ?? ''));
    if (mb_strlen($name) < 2 || mb_strlen($name) > 60 || !preg_match('/\p{L}/u', $name)) qc_fail('name', 'Please type your full name.');
    $digits = strlen(preg_replace('/\D/', '', $phone));
    if ($digits < 7 || $digits > 15) qc_fail('phone', 'Please type your phone number, with the country code if you are outside Barbados.');
    $sig = (string)($b['sig'] ?? ''); $enc = (string)($b['enc'] ?? '');
    if (!qc_pem($sig) || !qc_pem($enc)) qc_fail('keys', 'This reader could not make its security keys. Please use an up-to-date browser.');
    $id = 'P-' . b64u(random_bytes(6)); $issued = (int)(microtime(true) * 1000);
    $fp = substr(b64u(hash('sha256', unb64u($sig) . unb64u($enc), true)), 0, 22);
    $db->prepare('INSERT INTO qc_pp (id, name, phone, sig, enc, fp, issued, ip, active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)')->execute([$id, $name, $phone, $sig, $enc, $fp, $issued, $ip]);
    qc_out(['id' => $id, 'issued' => $issued, 'fp' => $fp, 'rsig' => qc_sign("$id.$issued.$fp")]);
}

if ($p === 'unlock') {
    qc_rate($db, $ip, 'qc_unlock', 30);
    $label = (string)($b['label'] ?? ''); $pp = (string)($b['pp'] ?? ''); $ts = (int)($b['ts'] ?? 0);
    $nonce = (string)($b['nonce'] ?? ''); $sig = unb64u((string)($b['sig'] ?? ''));
    $log = function (bool $ok, string $why) use ($db, $label, $pp, $ip) {
        $db->prepare('INSERT INTO qc_log (t, label, pp, ip, ok, why) VALUES (?, ?, ?, ?, ?, ?)')->execute([time(), substr($label, 0, 20), substr($pp, 0, 20), $ip, $ok ? 1 : 0, $why]);
    };
    $deny = function (string $why, string $msg = QC_SOFT) use ($log): never { $log(false, $why); qc_fail('denied', $msg, 403); };
    $q = $db->prepare('SELECT * FROM qc_pp WHERE id = ?'); $q->execute([$pp]); $P = $q->fetch(PDO::FETCH_ASSOC);
    if (!$P) $deny('Unknown passport', 'This reader is not registered. Get a passport first.');
    if (!(int)$P['active']) $deny('Passport revoked', 'This reader has been blocked.');
    if (!$sig || openssl_verify("$label.$pp.$ts.$nonce", $sig, qc_pem($P['sig']), OPENSSL_ALGO_SHA256) !== 1) $deny('Reader signature invalid', 'This reader failed its security check.');
    $now = (int)(microtime(true) * 1000);
    if (abs($now - $ts) > 120000 || strlen($nonce) < 12) $deny('Stale request', 'Please check the date and time on this phone, then scan again.');
    $db->prepare('DELETE FROM qc_nonce WHERE t < ?')->execute([time() - 600]);
    try { $db->prepare('INSERT INTO qc_nonce (n, t) VALUES (?, ?)')->execute([$nonce, time()]); } catch (PDOException $e) { $deny('Replayed request'); }
    $q = $db->prepare('SELECT * FROM qc_labels WHERE id = ?'); $q->execute([$label]); $L = $q->fetch(PDO::FETCH_ASSOC);
    if (!$L) $deny('Label not issued here', 'This label is not recognised.');
    if (!(int)$L['active']) $deny('Label withdrawn', 'This label has been replaced. Please scan the latest one on www.kynpharmacy.com.');
    if ($now - (int)$P['issued'] < QC_WAIT * 1000) $deny('Activation delay not met');   // hidden: same soft message
    $db->prepare('DELETE FROM qc_scans WHERE t < ?')->execute([time() - QC_WINDOW]);
    $q = $db->prepare('SELECT COUNT(*) FROM qc_scans WHERE pp = ?'); $q->execute([$pp]);
    if ((int)$q->fetchColumn() >= QC_SCANS) $deny('Scan limit', 'Too many scans. Please try again in 10 minutes.');
    $db->prepare('INSERT INTO qc_scans (pp, t) VALUES (?, ?)')->execute([$pp, time()]);
    if (!openssl_public_encrypt(unb64u($L['k']), $wrapped, qc_pem($P['enc']), OPENSSL_PKCS1_OAEP_PADDING)) $deny('Wrap failed', 'Something went wrong. Please try again.');
    $log(true, 'Released');
    qc_out(['wrapped' => b64u($wrapped)]);
}

qc_fail('not_found', 'Not found.', 404);
