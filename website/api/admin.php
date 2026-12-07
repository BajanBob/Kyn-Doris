<?php
/* KYN Passport Registry: office page at www.kynpharmacy.com/api/admin.php
 * First visit: choose the admin password. Then: figures, load the TriSecure eligibility list,
 * load Names Miner invitations, download registrations, and free a number for a new sign-up. */
declare(strict_types=1);
require __DIR__ . '/lib.php';
session_set_cookie_params(['httponly' => true, 'secure' => !empty($_SERVER['HTTPS']), 'samesite' => 'Strict']);
session_start();
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
$cfg = kyn_config(); $db = kyn_db(); $msg = ''; $bad = false;
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
if ($post && !hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) { http_response_code(403); exit('Please reload the page and try again.'); }
$a = $_POST['a'] ?? '';
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);

// ----- first visit: set the password -----
if ($cfg['admin_hash'] === '') {
    if ($post && $a === 'setup') {
        $p = (string)($_POST['p'] ?? '');
        if (strlen($p) < 10 || $p !== ($_POST['p2'] ?? '')) { $msg = 'Use at least 10 characters, typed the same twice.'; $bad = true; }
        else { $cfg['admin_hash'] = password_hash($p, PASSWORD_DEFAULT); kyn_save_config($cfg); $_SESSION['ok'] = true; header('Location: admin.php'); exit; }
    }
    page('Set up the KYN registry', '<p>Choose the password for this office page. Keep it private: it opens the registry.</p>
      <form method="post"><input type="hidden" name="csrf" value="' . $h($_SESSION['csrf']) . '"><input type="hidden" name="a" value="setup">
      <label>Password (10 characters or more)<input type="password" name="p" required></label>
      <label>Same password again<input type="password" name="p2" required></label><button>Save password</button></form>', $msg, $bad);
}

// ----- log in / out -----
if ($a === 'logout') { $_SESSION = []; session_destroy(); header('Location: admin.php'); exit; }
if (empty($_SESSION['ok'])) {
    if ($post && $a === 'login') {
        usleep(400000);
        if (password_verify((string)($_POST['p'] ?? ''), $cfg['admin_hash'])) { session_regenerate_id(true); $_SESSION['ok'] = true; header('Location: admin.php'); exit; }
        $msg = 'Wrong password.'; $bad = true;
    }
    page('KYN registry: office', '<form method="post"><input type="hidden" name="csrf" value="' . $h($_SESSION['csrf']) . '"><input type="hidden" name="a" value="login">
      <label>Password<input type="password" name="p" required autofocus></label><button>Open</button></form>', $msg, $bad);
}

function csv_rows(string $t): array { $t = preg_replace('/^\xEF\xBB\xBF/', '', $t); $out = [];
    $f = fopen('php://temp', 'r+'); fwrite($f, $t); rewind($f);
    while (($r = fgetcsv($f, 0, ',', '"', '')) !== false) if (array_filter($r, fn($x) => trim((string)$x) !== '')) $out[] = $r;
    return $out; }
function upload(): string { return (isset($_FILES['f']) && is_uploaded_file($_FILES['f']['tmp_name'])) ? (string)file_get_contents($_FILES['f']['tmp_name']) : ''; }

// ----- actions -----
if ($post && $a === 'eligible') {
    $rows = csv_rows(upload()); $head = array_map(fn($x) => strtolower(trim($x)), $rows[0] ?? []);
    $iN = array_search('nrn', $head, true); $iH = array_search('nrnhash', $head, true);
    $iT = array_search('tier', $head, true); $iP = array_search('plan', $head, true); $iPol = array_search('policy', $head, true);
    if ($iN === false && $iH === false) { $msg = 'The file needs a column called nrn (or nrnHash).'; $bad = true; }
    else {
        if (!empty($_POST['replace'])) $db->exec('DELETE FROM eligible');
        $ins = $db->prepare('INSERT OR REPLACE INTO eligible (h, plan, tier, policy) VALUES (?, ?, ?, ?)'); $n = 0; $skip = 0;
        $db->beginTransaction();
        foreach (array_slice($rows, 1) as $r) {
            if ($iH !== false) { $hh = strtolower(trim($r[$iH] ?? '')); if (!preg_match('/^[0-9a-f]{64}$/', $hh)) { $skip++; continue; } }
            else { $d = preg_replace('/\D/', '', $r[$iN] ?? ''); if (strlen($d) !== 10) { $skip++; continue; } $hh = kyn_hash($d); }
            $tier = preg_match('/plus/i', (string)($iT !== false ? $r[$iT] : '')) ? 'plus' : 'basic';
            $ins->execute([$hh, trim((string)($iP !== false ? $r[$iP] : '')) ?: 'TriSecure', $tier, trim((string)($iPol !== false ? $r[$iPol] : ''))]); $n++;
        }
        $db->commit();
        $msg = "$n members loaded as eligible" . ($skip ? ", $skip lines skipped (not 10 digits)." : '.') . ' Delete the file from this computer now.';
    }
}
if ($post && $a === 'invites') {
    $rows = csv_rows(upload()); $head = array_map(fn($x) => strtolower(trim($x)), $rows[0] ?? []);
    $c = array_flip($head);
    if (!isset($c['code'], $c['nrnhash'])) { $msg = 'Load KynCodes-invites.csv from make-invitations.js (it has code and nrnHash columns).'; $bad = true; }
    else {
        $ins = $db->prepare("INSERT OR IGNORE INTO reg (code, h, status, role, plan, tier, policy, invited, expires) VALUES (?, ?, 'invited', ?, ?, ?, ?, ?, ?)"); $n = 0;
        $db->beginTransaction();
        foreach (array_slice($rows, 1) as $r) {
            $g = fn($k) => isset($c[$k]) ? trim((string)($r[$c[$k]] ?? '')) : '';
            if (!preg_match('/^KYN-[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}$/', strtoupper($g('code')))) continue;
            $ins->execute([strtoupper($g('code')), strtolower($g('nrnhash')), $g('role') ?: 'main', $g('plan') ?: 'TriSecure', $g('tier') === 'plus' ? 'plus' : 'basic',
                $g('policy'), strtotime($g('invitedat')) ?: time(), strtotime($g('expiresat')) ?: null]);
            $n += $ins->rowCount();
        }
        $db->commit(); $msg = "$n invitation codes loaded.";
    }
}
if ($post && $a === 'free') {
    $in = strtoupper(trim((string)($_POST['code'] ?? ''))); $digits = preg_replace('/\D/', '', $in);
    if (strlen($digits) === 10 && !str_starts_with($in, 'KYN')) {          // a National Registration Number
        $q = $db->prepare("UPDATE reg SET status = 'void' WHERE h = ? AND status <> 'void'"); $q->execute([kyn_hash($digits)]);
        $what = 'National Registration Number ending ' . substr($digits, -4);
    } else {
        $q = $db->prepare("UPDATE reg SET status = 'void' WHERE code = ? AND status <> 'void'"); $q->execute([$in]);
        $what = $in;
    }
    $msg = $q->rowCount() ? "The passport for $what is now void. That person can sign up again for a new code." : "No live passport for $what."; $bad = !$q->rowCount();
}
if ($a === 'export' && $post) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="kyn-registry-' . date('Y-m-d') . '.csv"');
    $o = fopen('php://output', 'w'); fputcsv($o, ['code', 'nrn_last4', 'status', 'role', 'family_of', 'plan', 'tier', 'policy', 'signed_up', 'activated'], ',', '"', '');
    foreach ($db->query('SELECT * FROM reg ORDER BY id') as $r)
        fputcsv($o, [$r['code'], $r['last4'] ? '••••••' . $r['last4'] : '', $r['status'], $r['role'], $r['family_of'], $r['plan'], $r['tier'], $r['policy'],
            $r['claimed'] ? date('c', (int)$r['claimed']) : '', $r['activated'] ? date('c', (int)$r['activated']) : ''], ',', '"', '');
    exit;
}

// ----- page -----
$cnt = fn($sql) => (int)$db->query($sql)->fetchColumn();
$stats = [
    'Signed up' => $cnt("SELECT COUNT(*) FROM reg WHERE status IN ('claimed','activated')"),
    'Activated' => $cnt("SELECT COUNT(*) FROM reg WHERE status = 'activated'"),
    'Signed up today' => $cnt("SELECT COUNT(*) FROM reg WHERE claimed >= " . strtotime('today')),
    'Invited, not yet signed up' => $cnt("SELECT COUNT(*) FROM reg WHERE status = 'invited'"),
    'Eligible members on list' => $cnt('SELECT COUNT(*) FROM eligible'),
];
$tiles = ''; foreach ($stats as $k => $v) $tiles .= '<div class="tile"><b>' . $v . '</b><span>' . $h($k) . '</span></div>';
$recent = ''; foreach ($db->query('SELECT * FROM reg WHERE claimed IS NOT NULL ORDER BY claimed DESC LIMIT 15') as $r)
    $recent .= '<tr><td class="mono">' . $h($r['code']) . '</td><td>••••••' . $h($r['last4']) . '</td><td>' . $h($r['status']) . '</td><td>' . date('j M H:i', (int)$r['claimed']) . '</td></tr>';
$f = '<input type="hidden" name="csrf" value="' . $h($_SESSION['csrf']) . '">';
$open = $stats['Eligible members on list'] === 0 ? '<p class="warn">No eligibility list is loaded, so anyone with a valid NRN can sign up. Load TriSecure\'s member list below to allow members only.</p>' : '';
page('KYN Passport Registry', $open . '<div class="tiles">' . $tiles . '</div>
<form method="post" class="inline">' . $f . '<input type="hidden" name="a" value="export"><button>Download registrations (CSV)</button></form>
<h2>Recent sign-ups</h2><table><tr><th>Code</th><th>NRN</th><th>Status</th><th>When</th></tr>' . ($recent ?: '<tr><td colspan="4">None yet.</td></tr>') . '</table>
<h2>TriSecure eligibility list</h2><p>A CSV with a column <b>nrn</b> (and optionally <b>tier</b>: basic or plus, <b>policy</b>). NRNs are scrambled (hashed) as they load and are never stored. Or load the hashed file made by tools/hash-eligibility.js.</p>
<form method="post" enctype="multipart/form-data">' . $f . '<input type="hidden" name="a" value="eligible"><input type="file" name="f" accept=".csv,text/csv" required>
<label class="row"><input type="checkbox" name="replace" value="1"> Replace the current list</label><button>Load list</button></form>
<h2>Names Miner invitations</h2><p>Load <b>KynCodes-invites.csv</b> from server/tools/make-invitations.js. Run that tool with the NRN key shown at the bottom of this page.</p>
<form method="post" enctype="multipart/form-data">' . $f . '<input type="hidden" name="a" value="invites"><input type="file" name="f" accept=".csv,text/csv" required><button>Load invitations</button></form>
<h2>Free a number</h2><p>When someone lost their phone, or forgot both their PIN and recovery code, and does not have their passport code either: check who they are, then void their old passport here so they can sign up again. Enter their passport code <b>or</b> their 10-digit National Registration Number.</p>
<form method="post" class="inline">' . $f . '<input type="hidden" name="a" value="free"><input name="code" placeholder="KYN-XXXX-XXXX-XXXX or 660101-0001" required><button>Void old passport</button></form>
<details><summary>NRN key for the office tools (keep secret)</summary><p class="mono">' . $h($cfg['nrn_key']) . '</p></details>
<form method="post" class="inline">' . $f . '<input type="hidden" name="a" value="logout"><button class="ghost">Log out</button></form>', $msg, $bad);

function page(string $title, string $body, string $msg = '', bool $bad = false): never {
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>' . htmlspecialchars($title) . '</title><style>
body{margin:0;background:#FBF6EE;color:#2A1A0E;font:16px/1.5 system-ui,Segoe UI,sans-serif}main{max-width:860px;margin:0 auto;padding:24px}
h1{font-size:28px;margin:0 0 12px}h2{font-size:20px;margin:28px 0 6px}label{display:flex;flex-direction:column;gap:4px;margin:10px 0;font-weight:600}
label.row{flex-direction:row;align-items:center;font-weight:400}input{font:inherit;padding:9px 10px;border:1px solid #d9c9b3;border-radius:8px}
button{font:inherit;font-weight:700;background:#E8761C;color:#2A1A0E;border:0;border-radius:10px;padding:10px 16px;margin:6px 6px 6px 0;cursor:pointer}
button.ghost{background:#eee}form.inline{display:flex;gap:8px;align-items:center;flex-wrap:wrap}table{border-collapse:collapse;width:100%}
td,th{text-align:left;padding:6px 8px;border-bottom:1px solid #eadfcd}.mono{font-family:ui-monospace,Consolas,monospace;word-break:break-all}
.tiles{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:10px;margin:12px 0}.tile{background:#fff;border-radius:12px;padding:12px;border-top:6px solid #E8761C}
.tile b{display:block;font-size:26px}.tile span{font-size:13px;color:#5A4636}.msg{padding:10px 14px;border-radius:10px;background:#e7f4ea}.msg.bad,.warn{background:#fbe3e0;color:#8A1C15;padding:10px 14px;border-radius:10px}
</style></head><body><main><h1>' . htmlspecialchars($title) . '</h1>' . ($msg ? '<p class="msg' . ($bad ? ' bad' : '') . '">' . htmlspecialchars($msg) . '</p>' : '') . $body . '</main></body></html>';
    exit;
}
