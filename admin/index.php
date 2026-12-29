<?php
session_start();

$ROOT = dirname(__DIR__);
$DATA_DIR = __DIR__ . '/data';
if (!is_dir($DATA_DIR)) { @mkdir($DATA_DIR, 0755, true); }

$AUTH_FILE = $DATA_DIR . '/auth.json';
$LEADS_FILE = $DATA_DIR . '/leads.json';
$GALLERY_FILE = $ROOT . '/gallery/index.html';
$HOME_FILE = $ROOT . '/index.html';
$THUMBS_DIR = $ROOT . '/assets/img/yt-thumbs';

// Initialize default admin credentials (admin / Adpulse@123)
if (!file_exists($AUTH_FILE)) {
    file_put_contents($AUTH_FILE, json_encode([
        'username' => 'admin',
        'password_hash' => password_hash('Adpulse@123', PASSWORD_DEFAULT)
    ], JSON_PRETTY_PRINT), LOCK_EX);
}
$auth = json_decode(file_get_contents($AUTH_FILE), true) ?: ['username' => 'admin', 'password_hash' => password_hash('Adpulse@123', PASSWORD_DEFAULT)];

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(24));
}
$csrf = $_SESSION['csrf'];

$flash = '';
$flashType = 'ok';

// Logout
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: /admin/');
    exit;
}

// Login POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
    $u = trim((string)($_POST['username'] ?? ''));
    $p = (string)($_POST['password'] ?? '');
    if (hash_equals($auth['username'], $u) && password_verify($p, $auth['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['adpulse_admin'] = true;
        $_SESSION['adpulse_user'] = $u;
        header('Location: /admin/');
        exit;
    } else {
        $flash = 'Invalid username or password.';
        $flashType = 'err';
    }
}

$loggedIn = !empty($_SESSION['adpulse_admin']);

function loadLeads($file) {
    if (!file_exists($file)) return [];
    $d = json_decode(file_get_contents($file), true);
    return is_array($d) ? $d : [];
}

function saveLeads($file, $leads) {
    file_put_contents($file, json_encode(array_values($leads), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
}

function extractYouTubeId($input) {
    $input = trim($input);
    if (preg_match('/^[a-zA-Z0-9_-]{11}$/', $input)) return $input;
    if (preg_match('/(?:youtube\.com\/(?:watch\?v=|shorts\/|embed\/)|youtu\.be\/)([a-zA-Z0-9_-]{11})/', $input, $m)) {
        return $m[1];
    }
    return '';
}

function downloadYtThumb($vid, $dir) {
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $dest = $dir . '/' . $vid . '.jpg';
    $ctx = stream_context_create(['http' => ['timeout' => 8, 'header' => "User-Agent: Mozilla/5.0\r\n"]]);
    $bin = @file_get_contents("https://i.ytimg.com/vi/{$vid}/maxresdefault.jpg", false, $ctx);
    if (!$bin || strlen($bin) < 3000) {
        $bin = @file_get_contents("https://i.ytimg.com/vi/{$vid}/hqdefault.jpg", false, $ctx);
    }
    if ($bin && strlen($bin) > 1000) {
        file_put_contents($dest, $bin);
        return true;
    }
    return false;
}

// Export CSV
if ($loggedIn && isset($_GET['export']) && $_GET['export'] === 'leads') {
    $leads = loadLeads($LEADS_FILE);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="adpulse-leads-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Date', 'Name', 'Company', 'Email', 'Phone', 'Service', 'Message', 'Status']);
    foreach ($leads as $l) {
        fputcsv($out, [$l['created_at'] ?? '', $l['name'] ?? '', $l['company'] ?? '', $l['email'] ?? '', $l['phone'] ?? '', $l['service'] ?? '', $l['message'] ?? '', $l['status'] ?? 'new']);
    }
    fclose($out);
    exit;
}

// Authenticated POST Actions
if ($loggedIn && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') !== 'login') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
        $flash = 'Security token mismatch. Please refresh and try again.';
        $flashType = 'err';
    } else {
        $act = $_POST['action'] ?? '';

        if ($act === 'lead_status') {
            $id = $_POST['id'] ?? '';
            $st = ($_POST['status'] ?? '') === 'contacted' ? 'contacted' : 'new';
            $leads = loadLeads($LEADS_FILE);
            foreach ($leads as &$l) {
                if (($l['id'] ?? '') === $id) $l['status'] = $st;
            }
            unset($l);
            saveLeads($LEADS_FILE, $leads);
            $flash = 'Lead status updated.';
        } elseif ($act === 'lead_delete') {
            $id = $_POST['id'] ?? '';
            $leads = array_filter(loadLeads($LEADS_FILE), function ($l) use ($id) { return ($l['id'] ?? '') !== $id; });
            saveLeads($LEADS_FILE, $leads);
            $flash = 'Lead deleted.';
        } elseif ($act === 'add_video') {
            $vid = extractYouTubeId((string)($_POST['yt_url'] ?? ''));
            $title = trim((string)($_POST['yt_title'] ?? ''));
            $cat = (string)($_POST['yt_cat'] ?? 'ooh');
            $addHome = !empty($_POST['add_home']);
            $catMap = [
                'ooh' => ['cat' => 'ooh', 'label' => 'OOH', 'chip' => 'chip', 'homeCat' => 'OOH Campaign'],
                'events' => ['cat' => 'events', 'label' => 'Events', 'chip' => 'chip chip--green', 'homeCat' => 'Corporate Events'],
                'tvc' => ['cat' => 'tvc', 'label' => 'TVC', 'chip' => 'chip', 'homeCat' => 'Commercial & TVC'],
                'pr' => ['cat' => 'pr', 'label' => 'Print & PR', 'chip' => 'chip', 'homeCat' => 'PR & Media'],
                'showreel' => ['cat' => 'showreel', 'label' => 'Showreel', 'chip' => 'chip chip--green', 'homeCat' => 'Showreel']
            ];
            $cm = $catMap[$cat] ?? $catMap['ooh'];
            if (!$vid || $title === '') {
                $flash = 'Please enter a valid YouTube URL/ID and video title.';
                $flashType = 'err';
            } else {
                downloadYtThumb($vid, $THUMBS_DIR);
                $escTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
                $escLabel = htmlspecialchars($cm['label'], ENT_QUOTES, 'UTF-8');
                $addedParts = [];

                // 1. Add to Media Gallery
                if (file_exists($GALLERY_FILE)) {
                    $gHtml = file_get_contents($GALLERY_FILE);
                    if (strpos($gHtml, 'data-video="' . $vid . '"') === false) {
                        $newCard = "\n<article class=\"vcard reveal is-in\" data-cat=\"{$cm['cat']}\" data-video=\"{$vid}\" data-title=\"{$escTitle}\" data-label=\"{$escLabel}\" data-cursor=\"PLAY\">\n"
                            . "  <div class=\"thumb\"><img referrerpolicy=\"no-referrer\" src=\"/assets/img/yt-thumbs/{$vid}.jpg\" onerror=\"this.onerror=null;this.src='https://i.ytimg.com/vi/{$vid}/hqdefault.jpg'\" alt=\"{$escTitle}\" loading=\"lazy\" decoding=\"async\"><div class=\"thumb-fallback\" aria-hidden=\"true\"><span>{$escLabel}</span></div><span class=\"proj__play\" aria-hidden=\"true\"><svg viewBox=\"0 0 24 24\" aria-hidden=\"true\"><path d=\"M6 4l14 8-14 8z\" fill=\"currentColor\"/></svg></span></div>\n"
                            . "  <div class=\"vcard__body\"><span class=\"{$cm['chip']}\">{$escLabel}</span><h3>{$escTitle}</h3></div>\n"
                            . "</article>";
                        $anchor = 'data-video="CQL6HKWmMYI"';
                        $pos = strpos($gHtml, $anchor);
                        if ($pos !== false) {
                            $endArt = strpos($gHtml, '</article>', $pos);
                            if ($endArt !== false) {
                                $gHtml = substr($gHtml, 0, $endArt + 10) . $newCard . substr($gHtml, $endArt + 10);
                                file_put_contents($GALLERY_FILE, $gHtml, LOCK_EX);
                                $addedParts[] = 'Media Gallery';
                            }
                        }
                    } else {
                        $addedParts[] = 'Already in Gallery';
                    }
                }

                // 2. Optionally add to Home Latest Campaigns Coverflow
                if ($addHome && file_exists($HOME_FILE)) {
                    $hHtml = file_get_contents($HOME_FILE);
                    $cfAnchor = '<div class="coverflow" aria-roledescription="carousel">';
                    $cfPos = strpos($hHtml, $cfAnchor);
                    if ($cfPos !== false && strpos(substr($hHtml, $cfPos, 25000), 'data-video="' . $vid . '"') === false) {
                        $escHCat = htmlspecialchars($cm['homeCat'], ENT_QUOTES, 'UTF-8');
                        $cfCard = "<figure class=\"cf-card\" data-video=\"{$vid}\" data-title=\"{$escTitle}\" data-cat=\"{$escHCat}\" data-cursor=\"PLAY\">\n"
                            . "      <img referrerpolicy=\"no-referrer\" src=\"/assets/img/yt-thumbs/{$vid}.jpg\" onerror=\"this.onerror=null;this.src='https://i.ytimg.com/vi/{$vid}/hqdefault.jpg'\" alt=\"{$escTitle}\" loading=\"eager\" decoding=\"async\"><div class=\"thumb-fallback\" aria-hidden=\"true\"><span>{$escHCat}</span></div>\n"
                            . "      <div class=\"cf-card__shade\"></div>\n"
                            . "      <figcaption class=\"cf-card__meta\"><div><span class=\"chip\">{$escHCat}</span><h3>{$escTitle}</h3></div><span class=\"play\" aria-hidden=\"true\"><svg viewBox=\"0 0 24 24\" aria-hidden=\"true\"><path d=\"M6 4l14 8-14 8z\" fill=\"currentColor\"/></svg></span></figcaption>\n"
                            . "    </figure>";
                        $hHtml = substr($hHtml, 0, $cfPos + strlen($cfAnchor)) . $cfCard . substr($hHtml, $cfPos + strlen($cfAnchor));
                        file_put_contents($HOME_FILE, $hHtml, LOCK_EX);
                        $addedParts[] = 'Home Latest Campaigns';
                    }
                }
                $flash = "Video ({$vid}) published to: " . implode(' & ', $addedParts) . "!";
            }
        } elseif ($act === 'change_password') {
            $cur = (string)($_POST['cur_pass'] ?? '');
            $nw = (string)($_POST['new_pass'] ?? '');
            $cf = (string)($_POST['confirm_pass'] ?? '');
            if (!password_verify($cur, $auth['password_hash'])) {
                $flash = 'Current password is incorrect.';
                $flashType = 'err';
            } elseif (strlen($nw) < 6) {
                $flash = 'New password must be at least 6 characters.';
                $flashType = 'err';
            } elseif ($nw !== $cf) {
                $flash = 'New password and confirmation do not match.';
                $flashType = 'err';
            } else {
                $auth['password_hash'] = password_hash($nw, PASSWORD_DEFAULT);
                file_put_contents($AUTH_FILE, json_encode($auth, JSON_PRETTY_PRINT), LOCK_EX);
                $flash = 'Admin password updated successfully!';
            }
        }
    }
}

$tab = $_GET['tab'] ?? 'overview';
$leads = $loggedIn ? loadLeads($LEADS_FILE) : [];
$newLeadsCount = count(array_filter($leads, function ($l) { return ($l['status'] ?? 'new') === 'new'; }));

$galleryCount = 0;
$recentVideos = [];
if ($loggedIn && file_exists($GALLERY_FILE)) {
    $gContent = file_get_contents($GALLERY_FILE);
    if (preg_match_all('/<article class="vcard[^"]*" data-cat="([^"]+)" data-video="([^"]+)" data-title="([^"]+)"/', $gContent, $gm, PREG_SET_ORDER)) {
        $galleryCount = count($gm);
        $recentVideos = array_slice($gm, 0, 12);
    }
}
$homeCampaignsCount = 0;
if ($loggedIn && file_exists($HOME_FILE)) {
    $hContent = file_get_contents($HOME_FILE);
    $homeCampaignsCount = preg_match_all('/<figure class="cf-card"/', $hContent);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>AdPulse IMC — Admin Command Center</title>
<link rel="icon" type="image/png" href="/assets/img/emblem-64.png">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500;600&family=Outfit:wght@600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap">
<style>
  :root { --bg:#0A0C0B; --card:#131816; --card2:#1A211E; --red:#E10600; --green:#2FCB7C; --line:rgba(255,255,255,.1); --text:#F3F5F4; --muted:#9AA59F; }
  * { box-sizing:border-box; margin:0; padding:0; }
  body { font-family:'Plus Jakarta Sans',system-ui,sans-serif; background:radial-gradient(60% 50% at 80% 0%, rgba(225,6,0,.12), transparent 60%), radial-gradient(50% 50% at 10% 100%, rgba(47,203,124,.12), transparent 60%), var(--bg); color:var(--text); min-height:100vh; }
  h1,h2,h3 { font-family:'Outfit',sans-serif; letter-spacing:-.02em; }
  a { color:inherit; text-decoration:none; }
  .login-wrap { min-height:100vh; display:grid; place-items:center; padding:24px; }
  .login-box { width:100%; max-width:420px; background:var(--card); border:1px solid var(--line); border-radius:20px; padding:36px 32px; box-shadow:0 30px 80px rgba(0,0,0,.6); }
  .brand-row { display:flex; align-items:center; gap:12px; margin-bottom:24px; }
  .brand-row img { width:44px; height:44px; object-fit:contain; }
  .brand-row b { font-family:'Outfit',sans-serif; font-size:22px; display:block; line-height:1; }
  .brand-row small { font-family:'JetBrains Mono',monospace; font-size:10px; color:var(--green); letter-spacing:.16em; text-transform:uppercase; }
  .field { display:grid; gap:7px; margin-bottom:16px; }
  .field label { font-size:12px; font-weight:600; color:var(--muted); text-transform:uppercase; letter-spacing:.08em; }
  .field input, .field select { width:100%; padding:12px 14px; border-radius:11px; border:1px solid var(--line); background:#0D110F; color:#fff; font:inherit; font-size:14px; outline:none; transition:border-color .2s; }
  .field input:focus, .field select:focus { border-color:var(--green); }
  .btn { display:inline-flex; align-items:center; justify-content:center; gap:8px; padding:12px 20px; border-radius:999px; font-family:'Outfit',sans-serif; font-weight:700; font-size:14px; border:0; cursor:pointer; background:var(--red); color:#fff; transition:transform .2s, background .2s; }
  .btn:hover { background:#ff1e17; transform:translateY(-1px); }
  .btn--green { background:#067A3E; }
  .btn--green:hover { background:#09964d; }
  .btn--ghost { background:transparent; border:1px solid var(--line); color:var(--text); }
  .btn--ghost:hover { border-color:var(--green); background:rgba(47,203,124,.08); }
  .btn--sm { padding:7px 13px; font-size:12px; }
  .flash { padding:12px 16px; border-radius:12px; margin-bottom:18px; font-size:13.5px; font-weight:500; }
  .flash--ok { background:rgba(47,203,124,.14); border:1px solid rgba(47,203,124,.4); color:#8be9b4; }
  .flash--err { background:rgba(225,6,0,.15); border:1px solid rgba(225,6,0,.45); color:#ff908b; }

  .shell { display:grid; grid-template-columns:250px minmax(0,1fr); min-height:100vh; }
  @media (max-width:860px) { .shell { grid-template-columns:1fr; } .side { position:static !important; height:auto !important; } }
  .side { background:#0E1311; border-right:1px solid var(--line); padding:24px 18px; display:flex; flex-direction:column; gap:20px; position:sticky; top:0; height:100vh; }
  .nav { display:grid; gap:6px; }
  .nav a { display:flex; align-items:center; justify-content:space-between; padding:11px 14px; border-radius:11px; font-size:14px; font-weight:600; color:var(--muted); transition:background .2s, color .2s; }
  .nav a:hover, .nav a.active { background:rgba(47,203,124,.12); color:#fff; }
  .nav a.active { border:1px solid rgba(47,203,124,.35); }
  .pill { font-family:'JetBrains Mono',monospace; font-size:11px; padding:2px 8px; border-radius:99px; background:var(--red); color:#fff; }
  .main { padding:clamp(20px,3vw,38px); max-width:1280px; width:100%; }
  .topbar { display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:14px; margin-bottom:26px; }
  .kpis { display:grid; grid-template-columns:repeat(auto-fit, minmax(210px, 1fr)); gap:16px; margin-bottom:26px; }
  .kpi { background:var(--card); border:1px solid var(--line); border-radius:16px; padding:20px; }
  .kpi small { font-family:'JetBrains Mono',monospace; font-size:11px; color:var(--muted); text-transform:uppercase; letter-spacing:.12em; }
  .kpi b { display:block; font-family:'Outfit',sans-serif; font-size:36px; margin-top:8px; color:var(--green); }
  .panel { background:var(--card); border:1px solid var(--line); border-radius:18px; padding:24px; margin-bottom:22px; }
  .panel h2 { font-size:20px; margin-bottom:14px; }
  table { width:100%; border-collapse:collapse; font-size:13.5px; }
  th, td { text-align:left; padding:12px 10px; border-bottom:1px solid var(--line); vertical-align:top; }
  th { font-family:'JetBrains Mono',monospace; font-size:11px; text-transform:uppercase; letter-spacing:.1em; color:var(--muted); }
  .badge { display:inline-block; padding:3px 9px; border-radius:99px; font-family:'JetBrains Mono',monospace; font-size:10.5px; text-transform:uppercase; }
  .badge--new { background:rgba(225,6,0,.22); color:#ff7b75; border:1px solid rgba(225,6,0,.45); }
  .badge--done { background:rgba(47,203,124,.18); color:var(--green); border:1px solid rgba(47,203,124,.4); }
  .vgrid { display:grid; grid-template-columns:repeat(auto-fill, minmax(220px, 1fr)); gap:14px; margin-top:16px; }
  .vcard { background:var(--card2); border:1px solid var(--line); border-radius:12px; overflow:hidden; }
  .vcard img { width:100%; aspect-ratio:16/9; object-fit:cover; display:block; }
  .vcard div { padding:10px 12px; font-size:12.5px; line-height:1.35; }
  .vcard small { display:block; color:var(--green); font-family:'JetBrains Mono',monospace; font-size:10px; text-transform:uppercase; margin-bottom:4px; }
  .form-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(240px, 1fr)); gap:14px; }
</style>
</head>
<body>
<?php if (!$loggedIn): ?>
  <div class="login-wrap">
    <form class="login-box" method="post">
      <div class="brand-row">
        <img src="/assets/img/emblem.webp" alt="AdPulse">
        <div><b>ADPULSE IMC</b><small>Admin Command Center</small></div>
      </div>
      <?php if ($flash): ?><div class="flash flash--<?= $flashType ?>"><?= htmlspecialchars($flash) ?></div><?php endif; ?>
      <input type="hidden" name="action" value="login">
      <div class="field"><label for="u">Username</label><input id="u" name="username" type="text" required autocomplete="username" placeholder="admin"></div>
      <div class="field"><label for="p">Password</label><input id="p" name="password" type="password" required autocomplete="current-password" placeholder="••••••••"></div>
      <button class="btn" style="width:100%" type="submit">Sign In to Dashboard →</button>
      <p style="margin-top:16px;text-align:center;font-size:12px;color:var(--muted)"><a href="/">← Back to adpulse.pk</a></p>
    </form>
  </div>
<?php else: ?>
  <div class="shell">
    <aside class="side">
      <div class="brand-row" style="margin-bottom:4px">
        <img src="/assets/img/emblem.webp" alt="AdPulse">
        <div><b>ADPULSE</b><small>Admin Panel</small></div>
      </div>
      <nav class="nav">
        <a href="?tab=overview" class="<?= $tab==='overview'?'active':'' ?>">Overview</a>
        <a href="?tab=leads" class="<?= $tab==='leads'?'active':'' ?>">Leads Inbox <?php if ($newLeadsCount): ?><span class="pill"><?= $newLeadsCount ?></span><?php endif; ?></a>
        <a href="?tab=videos" class="<?= $tab==='videos'?'active':'' ?>">YouTube Videos</a>
        <a href="?tab=security" class="<?= $tab==='security'?'active':'' ?>">Password &amp; Info</a>
      </nav>
      <div style="margin-top:auto;display:grid;gap:8px">
        <a class="btn btn--ghost btn--sm" href="/" target="_blank">Open Live Website ↗</a>
        <a class="btn btn--sm" href="?logout=1">Logout</a>
      </div>
    </aside>

    <main class="main">
      <div class="topbar">
        <div>
          <h1 style="font-size:28px">AdPulse Command Center</h1>
          <p style="color:var(--muted);font-size:13.5px">Signed in as <b><?= htmlspecialchars($_SESSION['adpulse_user'] ?? 'admin') ?></b> · adpulse.pk</p>
        </div>
        <div style="display:flex;gap:10px;flex-wrap:wrap">
          <a class="btn btn--green btn--sm" href="?tab=videos">+ Add YouTube Video</a>
          <a class="btn btn--ghost btn--sm" href="?export=leads">Export Leads CSV</a>
        </div>
      </div>

      <?php if ($flash): ?><div class="flash flash--<?= $flashType ?>"><?= htmlspecialchars($flash) ?></div><?php endif; ?>

      <?php if ($tab === 'overview'): ?>
        <div class="kpis">
          <div class="kpi"><small>Total Contact Leads</small><b><?= count($leads) ?></b></div>
          <div class="kpi"><small>Unread New Leads</small><b style="color:#ff5b54"><?= $newLeadsCount ?></b></div>
          <div class="kpi"><small>Media Gallery Videos</small><b><?= $galleryCount ?></b></div>
          <div class="kpi"><small>Home Latest Campaigns</small><b><?= $homeCampaignsCount ?></b></div>
        </div>
        <div class="panel">
          <h2>Quick Launch Shortcuts</h2>
          <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:10px">
            <a class="btn btn--ghost btn--sm" href="/" target="_blank">Home Page ↗</a>
            <a class="btn btn--ghost btn--sm" href="/services/" target="_blank">Service Suite ↗</a>
            <a class="btn btn--ghost btn--sm" href="/portfolio/" target="_blank">Portfolio ↗</a>
            <a class="btn btn--ghost btn--sm" href="/gallery/" target="_blank">Media Gallery ↗</a>
            <a class="btn btn--ghost btn--sm" href="/contact/" target="_blank">Contact Page ↗</a>
          </div>
        </div>
        <div class="panel">
          <h2>Recent Inquiries</h2>
          <?php if (!$leads): ?>
            <p style="color:var(--muted);font-size:14px">No leads logged yet. Submissions from <a href="/contact/" style="color:var(--green);text-decoration:underline">/contact/</a> will appear here automatically.</p>
          <?php else: ?>
            <div style="overflow-x:auto">
              <table>
                <thead><tr><th>Date</th><th>Name</th><th>Service</th><th>Contact</th><th>Status</th></tr></thead>
                <tbody>
                  <?php foreach (array_slice($leads, 0, 5) as $l): ?>
                    <tr>
                      <td style="white-space:nowrap;color:var(--muted)"><?= htmlspecialchars($l['created_at'] ?? '') ?></td>
                      <td><b><?= htmlspecialchars($l['name'] ?? '') ?></b><br><small style="color:var(--muted)"><?= htmlspecialchars($l['company'] ?? '') ?></small></td>
                      <td><?= htmlspecialchars($l['service'] ?? '') ?></td>
                      <td><?= htmlspecialchars($l['email'] ?? '') ?><br><small style="color:var(--muted)"><?= htmlspecialchars($l['phone'] ?? '') ?></small></td>
                      <td><span class="badge <?= ($l['status']??'new')==='new'?'badge--new':'badge--done' ?>"><?= htmlspecialchars($l['status'] ?? 'new') ?></span></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>

      <?php elseif ($tab === 'leads'): ?>
        <div class="panel">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;flex-wrap:wrap;gap:10px">
            <h2 style="margin:0">All Client Leads (<?= count($leads) ?>)</h2>
            <a class="btn btn--ghost btn--sm" href="?export=leads">Download CSV ↓</a>
          </div>
          <?php if (!$leads): ?>
            <p style="color:var(--muted)">No leads received yet.</p>
          <?php else: ?>
            <div style="overflow-x:auto">
              <table>
                <thead><tr><th>Date</th><th>Client</th><th>Service &amp; Brief</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                  <?php foreach ($leads as $l): ?>
                    <tr>
                      <td style="white-space:nowrap;color:var(--muted)"><?= htmlspecialchars($l['created_at'] ?? '') ?></td>
                      <td>
                        <b><?= htmlspecialchars($l['name'] ?? '') ?></b><br>
                        <?php if (!empty($l['company'])): ?><small style="color:var(--green)"><?= htmlspecialchars($l['company']) ?></small><br><?php endif; ?>
                        <small><?= htmlspecialchars($l['email'] ?? '') ?></small><br>
                        <small style="color:var(--muted)"><?= htmlspecialchars($l['phone'] ?? '') ?></small>
                      </td>
                      <td style="max-width:360px">
                        <b style="color:var(--green)"><?= htmlspecialchars($l['service'] ?? 'General') ?></b><br>
                        <span style="color:#d6dcd8"><?= nl2br(htmlspecialchars($l['message'] ?? '')) ?></span>
                      </td>
                      <td><span class="badge <?= ($l['status']??'new')==='new'?'badge--new':'badge--done' ?>"><?= htmlspecialchars($l['status'] ?? 'new') ?></span></td>
                      <td style="white-space:nowrap">
                        <form method="post" style="display:inline">
                          <input type="hidden" name="csrf" value="<?= $csrf ?>">
                          <input type="hidden" name="action" value="lead_status">
                          <input type="hidden" name="id" value="<?= htmlspecialchars($l['id'] ?? '') ?>">
                          <input type="hidden" name="status" value="<?= ($l['status']??'new')==='new'?'contacted':'new' ?>">
                          <button class="btn btn--ghost btn--sm" type="submit"><?= ($l['status']??'new')==='new'?'Mark Contacted':'Mark New' ?></button>
                        </form>
                        <form method="post" style="display:inline" onsubmit="return confirm('Delete this lead?')">
                          <input type="hidden" name="csrf" value="<?= $csrf ?>">
                          <input type="hidden" name="action" value="lead_delete">
                          <input type="hidden" name="id" value="<?= htmlspecialchars($l['id'] ?? '') ?>">
                          <button class="btn btn--sm" type="submit">Delete</button>
                        </form>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>

      <?php elseif ($tab === 'videos'): ?>
        <div class="panel">
          <h2>1-Click Publish New YouTube Video</h2>
          <p style="color:var(--muted);font-size:13.5px;margin-bottom:18px">Paste any YouTube URL — the dashboard downloads the HD thumbnail locally and publishes directly to Media Gallery (and optionally Home Latest Campaigns).</p>
          <form method="post">
            <input type="hidden" name="csrf" value="<?= $csrf ?>">
            <input type="hidden" name="action" value="add_video">
            <div class="form-grid">
              <div class="field"><label>YouTube URL or Video ID *</label><input name="yt_url" required placeholder="https://www.youtube.com/watch?v=..."></div>
              <div class="field"><label>Campaign Title *</label><input name="yt_title" required placeholder="e.g. Brand Name OOH Campaign | by AdPulse"></div>
              <div class="field"><label>Category *</label>
                <select name="yt_cat">
                  <option value="ooh">OOH / Outdoor</option>
                  <option value="events">Corporate Events</option>
                  <option value="tvc">TVC / Films</option>
                  <option value="pr">Print &amp; PR</option>
                  <option value="showreel">Showreel</option>
                </select>
              </div>
            </div>
            <label style="display:inline-flex;align-items:center;gap:8px;font-size:13.5px;margin:4px 0 18px;cursor:pointer">
              <input type="checkbox" name="add_home" value="1" checked> Also add to Home Page "Latest Campaigns" slider
            </label><br>
            <button class="btn btn--green" type="submit">Publish Video to Website →</button>
          </form>
        </div>
        <div class="panel">
          <h2>Latest Videos in Media Gallery (<?= $galleryCount ?> Total)</h2>
          <div class="vgrid">
            <?php foreach ($recentVideos as $rv): ?>
              <div class="vcard">
                <img src="/assets/img/yt-thumbs/<?= htmlspecialchars($rv[2]) ?>.jpg" onerror="this.src='https://i.ytimg.com/vi/<?= htmlspecialchars($rv[2]) ?>/hqdefault.jpg'" alt="">
                <div><small><?= htmlspecialchars($rv[1]) ?> · <?= htmlspecialchars($rv[2]) ?></small><?= htmlspecialchars(html_entity_decode($rv[3], ENT_QUOTES, 'UTF-8')) ?></div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>

      <?php elseif ($tab === 'security'): ?>
        <div class="panel" style="max-width:520px">
          <h2>Change Admin Password</h2>
          <form method="post">
            <input type="hidden" name="csrf" value="<?= $csrf ?>">
            <input type="hidden" name="action" value="change_password">
            <div class="field"><label>Current Password</label><input name="cur_pass" type="password" required></div>
            <div class="field"><label>New Password (min 6 chars)</label><input name="new_pass" type="password" required minlength="6"></div>
            <div class="field"><label>Confirm New Password</label><input name="confirm_pass" type="password" required minlength="6"></div>
            <button class="btn" type="submit">Update Password</button>
          </form>
        </div>
        <div class="panel">
          <h2>Agency Info</h2>
          <p style="color:var(--muted);font-size:14px;line-height:1.8">
            <b>Website:</b> https://adpulse.pk<br>
            <b>Office:</b> Office #213, 2nd Floor, Park Tower, Block 5 Clifton, Karachi<br>
            <b>Email:</b> info@adpulse.pk · <b>WhatsApp:</b> +92 300 8463041
          </p>
        </div>
      <?php endif; ?>
    </main>
  </div>
<?php endif; ?>
</body>
</html>
