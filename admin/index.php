<?php
/**
 * admin/index.php — Supabase Edition
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/SupabaseClient.php';
require_once __DIR__ . '/includes/UserManager.php';
require_once __DIR__ . '/includes/ActivityLogger.php';
require_once __DIR__ . '/includes/functions.php';

startAdminSession();

// ── Redirect balik ke halaman terakhir (Home/Artikel/dll) setelah login ──
// Diisi dari tombol "Login" di header publik, atau diteruskan dari
// register.php setelah pendaftaran berhasil.
$redirectTo = safeRedirectBack($_POST['redirect'] ?? $_GET['redirect'] ?? null);

if (!empty($_SESSION['admin_user'])) {
    header('Location: ' . ($redirectTo ?: '/dashboard/dashboard.php'));
    exit;
}

$error   = '';
$expired = isset($_GET['expired']);

// ── Jalur login ───────────────────────────────────────────────────────
// admin : role admin/superadmin, wajib verifikasi Turnstile.
// umat  : role umat, tanpa Turnstile, dilengkapi tombol daftar akun.
// Kosong: tampilkan halaman pilihan jalur.
$jalur = $_POST['jalur'] ?? $_GET['jalur'] ?? '';
if (!in_array($jalur, ['admin', 'umat'], true)) $jalur = '';
$errorJalurTujuan = ''; // jalur tujuan tombol pengalih pada pesan salah jalur

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // POST tanpa jalur (form lama) diperlakukan sebagai jalur admin,
    // jalur terketat karena wajib Turnstile.
    $jalurPost = $jalur !== '' ? $jalur : 'admin';
    $jalur = $jalurPost;

    // ── Rate limiting: maks 5 percobaan gagal per IP per 10 menit ─────
    $ipKey     = 'lf_' . md5($_SERVER['REMOTE_ADDR'] ?? 'x');
    $cacheFile = sys_get_temp_dir() . '/' . $ipKey . '.json';
    $now       = time();
    $attempts  = [];
    if (file_exists($cacheFile)) {
        $attempts = json_decode(file_get_contents($cacheFile), true) ?: [];
    }
    $attempts = array_values(array_filter($attempts, fn($t) => $now - $t < 600));
    if (count($attempts) >= 5) {
        $waitSec = 600 - ($now - min($attempts));
        $error   = 'Terlalu banyak percobaan login gagal. Coba lagi dalam ' . ceil($waitSec / 60) . ' menit.';
    } else {

    // ── Verifikasi Cloudflare Turnstile, hanya jalur admin ───────────
    $turnstileOk = true;
    if ($jalurPost === 'admin') {
        $turnstileToken  = $_POST['cf-turnstile-response'] ?? '';
        $turnstileSecret = TURNSTILE_SECRET_KEY;
        $turnstileIp     = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '';

        $tsVerify = @file_get_contents('https://challenges.cloudflare.com/turnstile/v0/siteverify', false,
            stream_context_create(['http' => [
                'method'  => 'POST',
                'header'  => 'Content-Type: application/x-www-form-urlencoded',
                'content' => http_build_query([
                    'secret'   => $turnstileSecret,
                    'response' => $turnstileToken,
                    'remoteip' => $turnstileIp,
                ]),
            ]])
        );
        $tsResult = $tsVerify ? json_decode($tsVerify, true) : ['success' => false];
        $turnstileOk = !empty($tsResult['success']);
        if (!$turnstileOk) {
            $error = 'Verifikasi keamanan gagal. Silakan coba lagi.';
        }
    }

    if ($turnstileOk) {
        $identifier = trim($_POST['username'] ?? '');
        $password   = $_POST['password'] ?? '';

        if ($identifier && $password) {
            try {
                $db      = new SupabaseClient();
                $um      = new UserManager($db);
                $account = $um->findByIdentifier($identifier);
                $akunAdmin = $account
                    && in_array($account['role'] ?? '', [ROLE_SUPERADMIN, ROLE_ADMIN], true);

                if ($account && $jalurPost === 'admin' && !$akunAdmin) {
                    // Akun umat di jalur admin: arahkan ke jalur umat,
                    // password tidak diperiksa.
                    $error = 'Akun ini terdaftar sebagai Umat. Silakan masuk melalui Login Umat.';
                    $errorJalurTujuan = 'umat';
                } elseif ($account && $jalurPost === 'umat' && $akunAdmin) {
                    // Akun admin di jalur umat: arahkan ke jalur admin,
                    // password tidak diperiksa agar Turnstile tidak
                    // bisa dilewati.
                    $error = 'Akun ini terdaftar sebagai Admin. Silakan masuk melalui Login Admin.';
                    $errorJalurTujuan = 'admin';
                } elseif ($account && $um->checkPassword($account, $password)) {
                    $user = $account;
                    session_regenerate_id(true); // Cegah session fixation
                    @unlink($cacheFile);         // Reset counter gagal
                    $_SESSION['admin_user'] = [
                        'id'          => $user['id'],
                        'username'    => $user['username'],
                        'email'       => $user['email']       ?? '',
                        'role'        => $user['role'],
                        'permissions' => $user['permissions'] ?? [],
                        'nama'        => $user['nama']        ?? '',
                    ];
                    $_SESSION['admin_expire'] = time() + SESSION_LIFETIME;

                    $logger = new ActivityLogger($db);
                    $logger->log($_SESSION['admin_user'], 'LOGIN', 'auth',
                        'Login berhasil (jalur ' . $jalurPost . ')');

                    header('Location: ' . ($redirectTo ?: '/dashboard/dashboard.php'));
                    exit;
                } else {
                    $attempts[] = $now;
                    file_put_contents($cacheFile, json_encode($attempts));
                    $error = 'Username/email atau password salah, atau akun tidak aktif.';
                }
            } catch (Throwable $e) {
                // Pesan untuk pengguna dibuat ramah & non-teknis (ini halaman
                // login, bukan halaman teknisi); detail penyebab aslinya tetap
                // tercatat di error_log server lewat baris di bawah ini.
                $error = 'Maaf, sedang ada gangguan teknis. Silakan coba lagi nanti atau hubungi @komsosparokitulungagung.';
                error_log('[index.php] ' . $e->getMessage());
            }
        } else {
            $error = 'Mohon isi username atau email dan password.';
        }
    }

    } // end rate-limit
}

$subtitle = $jalur === 'admin' ? 'Panel Admin Paroki'
    : ($jalur === 'umat' ? 'Umat Paroki' : 'Silakan pilih jalur masuk');
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Login - <?= ADMIN_TITLE ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@500;600;700&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
  <link rel="icon" href="/favicon.ico">
  <link rel="stylesheet" href="/dashboard/css/admin.css">
  <script src="https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit" async defer></script>
  <style>
    /* Pilihan jalur login: tombol kartu lembut */
    .jalur-list{display:flex;flex-direction:column;gap:12px}
    .jalur-btn{display:flex;align-items:center;gap:14px;width:100%;text-align:left;
      background:rgba(255,255,255,.02);border:1px solid var(--border);border-radius:12px;
      padding:16px 18px;cursor:pointer;font-family:inherit;
      transition:border-color .18s ease,background .18s ease,transform .18s ease,box-shadow .18s ease}
    .jalur-btn:hover{border-color:rgba(201,168,76,.45);background:rgba(201,168,76,.05);
      transform:translateY(-1px);box-shadow:0 8px 24px rgba(0,0,0,.18)}
    .jalur-btn:focus-visible{outline:2px solid rgba(201,168,76,.6);outline-offset:2px}
    .jalur-icon{flex-shrink:0;width:42px;height:42px;border-radius:50%;
      display:flex;align-items:center;justify-content:center;
      background:var(--accent-dim);color:var(--accent)}
    .jalur-text{flex:1;min-width:0}
    .jalur-label{display:block;font-size:15px;font-weight:600;color:var(--text-primary);margin-bottom:2px}
    .jalur-desc{display:block;font-size:12px;color:var(--text-muted);line-height:1.45}
    .jalur-chevron{flex-shrink:0;color:var(--text-muted);opacity:.6;
      transition:transform .18s ease,opacity .18s ease,color .18s ease}
    .jalur-btn:hover .jalur-chevron{transform:translateX(2px);opacity:1;color:var(--accent)}
    .login-view{animation:loginViewIn .25s ease}
    @keyframes loginViewIn{from{opacity:0;transform:translateY(4px)}to{opacity:1;transform:none}}
    .ganti-jalur{display:block;width:100%;text-align:center;margin-top:16px;padding:4px;
      font-size:12.5px;color:var(--text-muted);background:none;border:none;cursor:pointer;
      font-family:inherit;transition:color .18s ease}
    .ganti-jalur:hover{color:var(--accent)}
    /* Tombol pengalih pada pesan salah jalur */
    .jalur-switch-btn{display:flex;align-items:center;justify-content:center;gap:8px;
      width:100%;margin-top:12px;padding:10px 14px;border-radius:9px;
      border:1px solid rgba(201,168,76,.4);background:rgba(201,168,76,.1);
      color:var(--accent);font-size:13px;font-weight:600;cursor:pointer;font-family:inherit;
      transition:background .18s ease,border-color .18s ease}
    .jalur-switch-btn:hover{background:rgba(201,168,76,.18);border-color:rgba(201,168,76,.65)}
  </style>
</head>
<body>
<div class="login-page">
  <div class="login-bg-art"></div>
  <div class="login-box">
    <div class="login-logo">
      <img src="https://img.parokitulungagung.org/assets/parokitulungagung.webp" alt="Logo Paroki SMDTBA" class="login-logo-img" width="56" height="56">
      <h1>SMDTBA</h1>
      <p id="loginSubtitle"><?= e($subtitle) ?></p>
    </div>

    <?php if ($expired): ?>
    <div class="login-error">Sesi Anda telah berakhir. Silakan login kembali.</div>
    <?php endif; ?>
    <?php if ($error): ?>
    <div class="login-error">
      <?= e($error) ?>
      <?php if ($errorJalurTujuan): ?>
      <button type="button" class="jalur-switch-btn" onclick="showView('<?= $errorJalurTujuan ?>')">
        <?= $errorJalurTujuan === 'umat' ? 'Masuk lewat Login Umat' : 'Masuk lewat Login Admin' ?>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="15" height="15"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
      </button>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- Pilihan jalur masuk -->
    <div id="viewChooser" class="login-view"<?= $jalur !== '' ? ' style="display:none"' : '' ?>>
      <div class="jalur-list">
        <button type="button" class="jalur-btn" onclick="showView('admin')">
          <span class="jalur-icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" width="20" height="20"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><polyline points="9 11.5 11 13.5 15 9.5"/></svg>
          </span>
          <span class="jalur-text">
            <span class="jalur-label">Login Admin</span>
            <span class="jalur-desc">Khusus pengurus paroki, dengan verifikasi keamanan</span>
          </span>
          <svg class="jalur-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16"><polyline points="9 18 15 12 9 6"/></svg>
        </button>
        <button type="button" class="jalur-btn" onclick="showView('umat')">
          <span class="jalur-icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" width="20" height="20"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>
          </span>
          <span class="jalur-text">
            <span class="jalur-label">Login Umat</span>
            <span class="jalur-desc">Untuk penulis artikel dan promosi UMKM umat</span>
          </span>
          <svg class="jalur-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16"><polyline points="9 18 15 12 9 6"/></svg>
        </button>
      </div>
    </div>

    <!-- Form Login Admin -->
    <div id="viewAdmin" class="login-view"<?= $jalur !== 'admin' ? ' style="display:none"' : '' ?>>
      <form class="login-form" method="POST" autocomplete="on">
        <input type="hidden" name="jalur" value="admin">
        <?php if ($redirectTo): ?>
        <input type="hidden" name="redirect" value="<?= e($redirectTo) ?>">
        <?php endif; ?>
        <div class="form-group">
          <label for="adminUsername">Username atau Email</label>
          <input type="text" name="username" id="adminUsername" class="form-control"
                 value="<?= e($_POST['username'] ?? '') ?>"
                 placeholder="Masukkan username atau email"
                 autocomplete="username" required>
        </div>
        <div class="form-group">
          <label for="adminPw">Password</label>
          <div style="position:relative">
            <input type="password" name="password" id="adminPw" class="form-control"
                   placeholder="Masukkan password"
                   autocomplete="current-password" required style="padding-right:40px">
            <button type="button" class="pw-toggle-btn" data-target="adminPw"
                    style="position:absolute;right:10px;top:50%;transform:translateY(-50%);background:none;border:none;color:var(--text-muted);cursor:pointer;padding:4px"
                    tabindex="-1" aria-label="Tampilkan password">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
            </button>
          </div>
        </div>
        <!-- Cloudflare Turnstile, dirender saat form admin pertama tampil -->
        <div id="turnstileBox" style="margin-bottom:12px"></div>
        <button type="submit" class="btn btn-primary login-btn" id="loginSubmitBtn" disabled>
          <span id="loginSubmitLabel">Menunggu verifikasi…</span>
        </button>
        <div style="text-align:right;margin-top:8px">
          <a href="/dashboard/forgot-password.php" style="font-size:12px;color:var(--text-muted);text-decoration:none">
            Lupa password?
          </a>
        </div>
      </form>
      <button type="button" class="ganti-jalur" onclick="showView('chooser')">← Ganti jalur masuk</button>
    </div>

    <!-- Form Login Umat -->
    <div id="viewUmat" class="login-view"<?= $jalur !== 'umat' ? ' style="display:none"' : '' ?>>
      <form class="login-form" method="POST" autocomplete="on">
        <input type="hidden" name="jalur" value="umat">
        <?php if ($redirectTo): ?>
        <input type="hidden" name="redirect" value="<?= e($redirectTo) ?>">
        <?php endif; ?>
        <div class="form-group">
          <label for="umatUsername">Username atau Email</label>
          <input type="text" name="username" id="umatUsername" class="form-control"
                 value="<?= e($_POST['username'] ?? '') ?>"
                 placeholder="Masukkan username atau email"
                 autocomplete="username" required>
        </div>
        <div class="form-group">
          <label for="umatPw">Password</label>
          <div style="position:relative">
            <input type="password" name="password" id="umatPw" class="form-control"
                   placeholder="Masukkan password"
                   autocomplete="current-password" required style="padding-right:40px">
            <button type="button" class="pw-toggle-btn" data-target="umatPw"
                    style="position:absolute;right:10px;top:50%;transform:translateY(-50%);background:none;border:none;color:var(--text-muted);cursor:pointer;padding:4px"
                    tabindex="-1" aria-label="Tampilkan password">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
            </button>
          </div>
        </div>
        <button type="submit" class="btn btn-primary login-btn">Masuk</button>
        <div style="text-align:right;margin-top:8px">
          <a href="/dashboard/forgot-password.php" style="font-size:12px;color:var(--text-muted);text-decoration:none">
            Lupa password?
          </a>
        </div>
      </form>

      <div style="display:flex;align-items:center;gap:10px;margin:20px 0 16px">
        <div style="flex:1;height:1px;background:var(--border)"></div>
        <span style="font-size:11.5px;color:var(--text-muted);white-space:nowrap">Belum punya akun?</span>
        <div style="flex:1;height:1px;background:var(--border)"></div>
      </div>

      <a href="/dashboard/register.php<?= $redirectTo ? '?redirect=' . urlencode($redirectTo) : '' ?>" class="btn btn-secondary"
         style="width:100%;justify-content:center;padding:10px;font-size:14px;text-decoration:none">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="15" height="15">
          <path d="M16 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/>
          <circle cx="8.5" cy="7" r="4"/>
          <line x1="20" y1="8" x2="20" y2="14"/>
          <line x1="23" y1="11" x2="17" y2="11"/>
        </svg>
        Daftar Akun
      </a>

      <button type="button" class="ganti-jalur" onclick="showView('chooser')">← Ganti jalur masuk</button>
    </div>

    <div style="text-align:center;margin-top:14px">
      <a href="<?= $redirectTo ? e($redirectTo) : '/' ?>" style="font-size:12px;color:var(--text-muted);">← Kembali ke Website</a>
    </div>
  </div>
</div>
<script>
var serverJalur = <?= json_encode($jalur) ?>;
var subtitles = {
  chooser: 'Silakan pilih jalur masuk',
  admin: 'Panel Admin Paroki',
  umat: 'Umat Paroki'
};

function showView(name, focusIt) {
  ['chooser', 'admin', 'umat'].forEach(function (v) {
    var id = 'view' + v.charAt(0).toUpperCase() + v.slice(1);
    document.getElementById(id).style.display = v === name ? '' : 'none';
  });
  document.getElementById('loginSubtitle').textContent = subtitles[name];
  if (name === 'admin') renderTurnstile();
  if (focusIt !== false && (name === 'admin' || name === 'umat')) {
    var u = document.getElementById(name + 'Username');
    var p = document.getElementById(name + 'Pw');
    (u.value ? p : u).focus();
  }
}

document.querySelectorAll('.pw-toggle-btn').forEach(function (btn) {
  btn.addEventListener('click', function () {
    var i = document.getElementById(btn.getAttribute('data-target'));
    var show = i.type === 'password';
    i.type = show ? 'text' : 'password';
    btn.style.color = show ? 'var(--accent)' : 'var(--text-muted)';
  });
});

/* Username selalu huruf kecil, walau diketik dengan huruf besar. */
['adminUsername', 'umatUsername'].forEach(function (id) {
  var input = document.getElementById(id);
  if (!input) return;
  input.addEventListener('input', function () {
    var lower = this.value.toLowerCase();
    if (lower === this.value) return;
    var pos = this.selectionStart;
    this.value = lower;
    try { this.setSelectionRange(pos, pos); } catch (e) {}
  });
});

/* ============================================================
   CLOUDFLARE TURNSTILE, hanya jalur admin
   - Dirender eksplisit saat form admin pertama kali tampil
   - Loading / belum diverifikasi: tombol disabled
   - Berhasil (centang hijau): tombol enabled, submit normal
   - Gagal / expired / timeout: tombol enabled tapi klik = reload
   ============================================================ */
var turnstileState = 'loading'; // 'loading' | 'success' | 'error'
var turnstileRendered = false;
var loginBtn   = document.getElementById('loginSubmitBtn');
var loginLabel = document.getElementById('loginSubmitLabel');

function setTurnstileState(state) {
  turnstileState = state;
  if (state === 'success') {
    loginBtn.disabled = false;
    loginLabel.textContent = 'Masuk';
  } else if (state === 'error') {
    loginBtn.disabled = false;
    loginLabel.textContent = 'Coba Lagi';
  } else {
    loginBtn.disabled = true;
    loginLabel.textContent = 'Menunggu verifikasi…';
  }
}

function onTurnstileSuccess() { setTurnstileState('success'); }
function onTurnstileError()   { setTurnstileState('error'); }
function onTurnstileExpired() { setTurnstileState('loading'); }

function renderTurnstile() {
  if (turnstileRendered) return;
  if (!window.turnstile) { setTimeout(renderTurnstile, 150); return; }
  turnstileRendered = true;
  window.turnstile.render('#turnstileBox', {
    sitekey: '0x4AAAAAAECePtEX2GmxUA8F',
    theme: 'dark',
    callback: onTurnstileSuccess,
    'error-callback': onTurnstileError,
    'expired-callback': onTurnstileExpired,
    'timeout-callback': onTurnstileError
  });
}

loginBtn.addEventListener('click', function (e) {
  if (turnstileState === 'error') {
    e.preventDefault();
    window.location.reload();
  }
  // state 'loading': tombol disabled, tidak akan ter-klik
  // state 'success': biarkan submit form berjalan normal
});

/* Tampilan awal selalu halaman pilihan jalur, kecuali tautan
   membawa parameter jalur (mis. setelah pendaftaran akun umat)
   atau halaman hasil kiriman form yang gagal. */
(function initView() {
  if (serverJalur === 'admin') renderTurnstile();
})();
</script>
</body>
</html>
