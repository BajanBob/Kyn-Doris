<?php
/*
 * KYN Passport Registry API, for www.kynpharmacy.com (Namecheap cPanel, PHP 8 + SQLite).
 *
 *   POST /api/check          {nrn}                 -> {ok, token}        NRN checked: eligible and no passport yet
 *   POST /api/enrol/claim    {token} or {nrn,...}  -> {code,plan,tier}   code made when the person taps Save
 *   POST /api/activated      {code, at}            -> {ok}
 *   POST /api/invite/redeem  {code, nrn}           -> {code,plan,tier}   invitation codes open only with their own NRN
 *
 * No health data ever reaches this server. NRNs are kept only as a keyed hash (HMAC-SHA256),
 * the same hash the office tools in server/tools use, plus the last 4 digits for phone support.
 * Data and keys live in ~/kyn-data, outside public_html, so they can't be downloaded.
 */
declare(strict_types=1);
require __DIR__ . '/lib.php';

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-KYN-App');
header('Access-Control-Max-Age: 86400');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }

function out(array $a, int $status = 200): never { http_response_code($status); echo json_encode($a); exit; }
function fail(string $code, string $msg, int $status = 400): never { out(['error' => $msg, 'code' => $code], $status); }

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fail('method', 'Use POST.', 405);
$path = trim((string)($_GET['p'] ?? ''), '/');
if ($path === '') { $u = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: ''; $path = trim(preg_replace('#^.*?/api/?#', '', $u), '/'); }
$body = json_decode(file_get_contents('php://input') ?: '{}', true);
if (!is_array($body)) fail('bad_json', 'Bad request.');

$db = kyn_db();
$cfg = kyn_config();
$ip = $_SERVER['REMOTE_ADDR'] ?? '?';

function rate(PDO $db, string $ip, string $kind, int $max): void {
    $now = time();
    $db->prepare('DELETE FROM hits WHERE t < ?')->execute([$now - 3600]);
    $q = $db->prepare('SELECT COUNT(*) FROM hits WHERE ip = ? AND kind = ? AND t >= ?');
    $q->execute([$ip, $kind, $now - 3600]);
    if ((int)$q->fetchColumn() >= $max) fail('rate', 'Too many tries. Please wait an hour or ask us for help at www.kynpharmacy.com/contact.', 429);
    $db->prepare('INSERT INTO hits (ip, kind, t) VALUES (?, ?, ?)')->execute([$ip, $kind, $now]);
}

function nrn_from(array $b): string {
    $d = preg_replace('/\D/', '', (string)($b['nrn'] ?? ''));
    if (strlen($d) !== 10) fail('bad_nrn', 'A National Registration Number has 10 digits.');
    // Barbados NRNs start with the date of birth, YYMMDD: catch most typing slips at once.
    $mm = (int)substr($d, 2, 2); $dd = (int)substr($d, 4, 2);
    if ($mm < 1 || $mm > 12 || $dd < 1 || $dd > 31) fail('bad_nrn', 'Please check your National Registration Number. The first six digits are your date of birth.');
    return $d;
}

function eligible(PDO $db, string $h): ?array {
    $n = (int)$db->query('SELECT COUNT(*) FROM eligible')->fetchColumn();
    if ($n === 0) return ['plan' => 'TriSecure', 'tier' => 'basic'];          // no list loaded yet: everyone may sign up
    $q = $db->prepare('SELECT plan, tier FROM eligible WHERE h = ?'); $q->execute([$h]);
    $r = $q->fetch(PDO::FETCH_ASSOC);
    return $r ?: null;
}

function registration(PDO $db, string $h): ?array {
    $q = $db->prepare("SELECT * FROM reg WHERE h = ? AND status <> 'void' ORDER BY id DESC LIMIT 1"); $q->execute([$h]);
    $r = $q->fetch(PDO::FETCH_ASSOC);
    return $r ?: null;
}

switch ($path) {

case 'check': {
    rate($db, $ip, 'check', 30);
    $nrn = nrn_from($body); $h = kyn_hash($nrn);
    $reg = registration($db, $h);
    if ($reg && $reg['status'] === 'claimed') {                 // code made but passport never saved: let them finish, same code
        $token = bin2hex(random_bytes(16));
        $db->prepare('INSERT INTO tokens (token, h, last4, created, code) VALUES (?, ?, ?, ?, ?)')->execute([$token, $h, substr($nrn, -4), time(), $reg['code']]);
        out(['ok' => true, 'token' => $token, 'plan' => $reg['plan'] ?? 'TriSecure', 'resume' => true]);
    }
    if ($reg && $reg['status'] !== 'invited') fail('exists', 'This National Registration Number already has a KYN Passport.', 409);
    $el = eligible($db, $h);
    if (!$reg && !$el) fail('not_eligible', 'We can\'t find this number on an eligible plan.', 404);
    $token = bin2hex(random_bytes(16));
    $db->prepare('INSERT INTO tokens (token, h, last4, created) VALUES (?, ?, ?, ?)')->execute([$token, $h, substr($nrn, -4), time()]);
    out(['ok' => true, 'token' => $token, 'plan' => $el['plan'] ?? 'TriSecure']);
}

case 'restart': {                                               // lost phone, or forgot PIN and recovery code: prove it with the passport code
    rate($db, $ip, 'restart', 8);
    $nrn = nrn_from($body); $h = kyn_hash($nrn);
    $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)($body['code'] ?? '')));
    if (strlen($code) === 15 && str_starts_with($code, 'KYN')) $code = 'KYN-' . substr($code, 3, 4) . '-' . substr($code, 7, 4) . '-' . substr($code, 11, 4);
    $reg = registration($db, $h);
    if (!$reg || !hash_equals((string)$reg['code'], $code)) fail('bad_code', 'That passport code doesn\'t match this number.', 403);
    $db->prepare("UPDATE reg SET status = 'void' WHERE id = ?")->execute([$reg['id']]);
    $token = bin2hex(random_bytes(16));
    $db->prepare('INSERT INTO tokens (token, h, last4, created) VALUES (?, ?, ?, ?)')->execute([$token, $h, substr($nrn, -4), time()]);
    out(['ok' => true, 'token' => $token, 'plan' => $reg['plan'] ?? 'TriSecure']);
}

case 'enrol/claim': {
    rate($db, $ip, 'claim', 30);
    $role = substr(preg_replace('/[^A-Za-z ]/', '', (string)($body['role'] ?? 'main')), 0, 20) ?: 'main';
    $family = preg_match('/^KYN-[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}$/', (string)($body['familyOf'] ?? '')) ? $body['familyOf'] : null;
    if (!empty($body['token'])) {
        $q = $db->prepare('SELECT * FROM tokens WHERE token = ?'); $q->execute([(string)$body['token']]);
        $t = $q->fetch(PDO::FETCH_ASSOC);
        if (!$t || $t['created'] < time() - 7 * 86400) fail('expired', 'This sign-up has expired. Please start again at www.kynpharmacy.com/join.', 410);
        if ($t['code']) { $r = $db->prepare('SELECT * FROM reg WHERE code = ?'); $r->execute([$t['code']]); $x = $r->fetch(PDO::FETCH_ASSOC);
            out(['code' => $t['code'], 'plan' => $x['plan'] ?? 'TriSecure', 'tier' => $x['tier'] ?? 'basic']); }   // Save tapped twice: same code
        $h = $t['h']; $last4 = $t['last4'];
    } else {
        $nrn = nrn_from($body); $h = kyn_hash($nrn); $last4 = substr($nrn, -4);
    }
    $reg = registration($db, $h);
    $el = eligible($db, $h);
    if ($reg && $reg['status'] === 'invited') {                 // invited by Names Miner, signing up on the website instead
        $db->prepare("UPDATE reg SET status = 'claimed', claimed = ?, last4 = ? WHERE id = ?")->execute([time(), $last4, $reg['id']]);
        if (!empty($body['token'])) $db->prepare('UPDATE tokens SET code = ? WHERE token = ?')->execute([$reg['code'], $body['token']]);
        out(['code' => $reg['code'], 'plan' => $reg['plan'], 'tier' => $reg['tier']]);
    }
    if ($reg) fail('exists', 'This National Registration Number already has a KYN Passport.', 409);
    if (!$el) fail('not_eligible', 'We can\'t find this number on an eligible plan.', 404);
    do { $code = kyn_new_code(); $q = $db->prepare('SELECT 1 FROM reg WHERE code = ?'); $q->execute([$code]); } while ($q->fetchColumn());
    $db->prepare("INSERT INTO reg (code, h, last4, status, role, family_of, plan, tier, claimed) VALUES (?, ?, ?, 'claimed', ?, ?, ?, ?, ?)")
       ->execute([$code, $h, $last4, $role, $family, $el['plan'], $el['tier'], time()]);
    if (!empty($body['token'])) $db->prepare('UPDATE tokens SET code = ? WHERE token = ?')->execute([$code, $body['token']]);
    out(['code' => $code, 'plan' => $el['plan'], 'tier' => $el['tier']]);
}

case 'activated': {
    rate($db, $ip, 'act', 60);
    $code = strtoupper((string)($body['code'] ?? ''));
    if (!preg_match('/^KYN-[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}$/', $code)) fail('bad_code', 'Bad code.');
    $db->prepare("UPDATE reg SET status = 'activated', activated = COALESCE(activated, ?) WHERE code = ? AND status IN ('claimed','activated')")->execute([time(), $code]);
    out(['ok' => true]);
}

case 'invite/redeem': {
    rate($db, $ip, 'redeem', 30);
    $code = strtoupper((string)($body['code'] ?? ''));
    $nrn = nrn_from($body); $h = kyn_hash($nrn);
    $q = $db->prepare('SELECT * FROM reg WHERE code = ?'); $q->execute([$code]);
    $r = $q->fetch(PDO::FETCH_ASSOC);
    if (!$r || $r['status'] === 'void') fail('bad_code', 'We don\'t recognise this code.', 404);
    if ($r['status'] === 'activated') fail('activated', 'This code has already been used.', 409);
    if ($r['expires'] && $r['expires'] < time()) fail('expired', 'This code has expired.', 410);
    if (!hash_equals($r['h'], $h)) {
        $tries = (int)$r['tries'] + 1;
        $db->prepare('UPDATE reg SET tries = ?, status = CASE WHEN ? >= 5 THEN \'void\' ELSE status END WHERE id = ?')->execute([$tries, $tries, $r['id']]);
        fail($tries >= 5 ? 'locked' : 'mismatch', 'This National Registration Number doesn\'t match the code.', 403);
    }
    $db->prepare("UPDATE reg SET status = 'claimed', claimed = COALESCE(claimed, ?), last4 = ? WHERE id = ?")->execute([time(), substr($nrn, -4), $r['id']]);
    out(['code' => $code, 'plan' => $r['plan'], 'tier' => $r['tier']]);
}

default:
    fail('not_found', 'Unknown request.', 404);
}
