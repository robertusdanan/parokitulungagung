<?php
/**
 * admin/register.php — Supabase Edition
 * Registrasi mandiri akun umat (penulis artikel + UMKM), role umat
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/SupabaseClient.php';
require_once __DIR__ . '/includes/UserManager.php';
require_once __DIR__ . '/includes/ActivityLogger.php';
require_once __DIR__ . '/includes/functions.php';

startAdminSession();

// ── Diteruskan dari tombol "Berkontribusi sebagai Penulis" di artikel,
// supaya setelah daftar → login, user kembali ke halaman artikel semula.
$redirectTo = safeRedirectBack($_POST['redirect'] ?? $_GET['redirect'] ?? null);

if (!empty($_SESSION['admin_user'])) {
    header('Location: ' . ($redirectTo ?: '/admin/dashboard.php'));
    exit;
}

$error     = '';
$success   = '';
$emailMode = 'gmail'; // 'gmail' (nama depan saja) atau 'bebas' (email lengkap)

$DEFAULT_PERMISSIONS = [
    'berita'   => ['create', 'edit', 'delete'],
    'kronik'   => ['create', 'edit', 'delete'],
    'historia' => ['create', 'edit', 'delete'],
    'umkm'     => ['create', 'edit', 'delete'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $emailMode = ($_POST['email_mode'] ?? 'gmail') === 'bebas' ? 'bebas' : 'gmail';
    // ── Rate limiting: maks 5 percobaan registrasi per IP per 10 menit ─
    $ipKey     = 'rf_' . md5($_SERVER['REMOTE_ADDR'] ?? 'x');
    $cacheFile = sys_get_temp_dir() . '/' . $ipKey . '.json';
    $now       = time();
    $attempts  = [];
    if (file_exists($cacheFile)) {
        $attempts = json_decode(file_get_contents($cacheFile), true) ?: [];
    }
    $attempts = array_values(array_filter($attempts, fn($t) => $now - $t < 600));

    // ── Verifikasi Cloudflare Turnstile ──────────────────────────────
    $turnstileOk = false;
    if (count($attempts) < 5) {
        $turnstileToken = $_POST['cf-turnstile-response'] ?? '';
        $turnstileIp    = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '';
        $tsVerify = @file_get_contents('https://challenges.cloudflare.com/turnstile/v0/siteverify', false,
            stream_context_create(['http' => [
                'method'  => 'POST',
                'header'  => 'Content-Type: application/x-www-form-urlencoded',
                'content' => http_build_query([
                    'secret'   => TURNSTILE_SECRET_KEY,
                    'response' => $turnstileToken,
                    'remoteip' => $turnstileIp,
                ]),
            ]])
        );
        $tsResult = $tsVerify ? json_decode($tsVerify, true) : ['success' => false];
        $turnstileOk = !empty($tsResult['success']);
    }

    if (count($attempts) >= 5) {
        $waitSec = 600 - ($now - min($attempts));
        $error   = 'Terlalu banyak percobaan registrasi. Coba lagi dalam ' . ceil($waitSec / 60) . ' menit.';
    } elseif (!$turnstileOk) {
        $error = 'Verifikasi keamanan gagal. Silakan coba lagi.';
    } else {
        $attempts[] = $now;
        @file_put_contents($cacheFile, json_encode($attempts));

        $nama     = trim($_POST['nama'] ?? '');
        // Username dan email selalu huruf kecil, tanpa spasi.
        $username = strtolower(trim($_POST['username'] ?? ''));
        // Mode gmail: form hanya menerima nama depan email, domain
        // selalu gmail.com; nilai yang masih mengandung @ dipotong
        // di @ pertama. Mode bebas: email lengkap apa adanya, untuk
        // umat yang tidak punya Gmail.
        if ($emailMode === 'bebas') {
            $email      = strtolower(trim($_POST['email'] ?? ''));
            $emailLocal = explode('@', $email)[0];
        } else {
            $emailLocal = strtolower(trim(explode('@', trim($_POST['email'] ?? ''))[0]));
            $email      = $emailLocal . '@gmail.com';
        }
        $password   = $_POST['password'] ?? '';
        $confirm    = $_POST['confirm'] ?? '';

    if (!$nama || !$username || !$emailLocal || !$password) {
        $error = 'Semua field wajib diisi.';
    } elseif (mb_strlen($nama) > 60) {
        $error = 'Nama tampilan maksimal 60 karakter.';
    } elseif (strlen($username) < 3 || strlen($username) > 64) {
        $error = 'Username minimal 3 dan maksimal 64 karakter.';
    } elseif (preg_match('/\s/', $username)) {
        $error = 'Username tidak boleh mengandung spasi.';
    } elseif ($emailMode === 'gmail' && (!preg_match('/^[a-z0-9]+(\.[a-z0-9]+)*$/', $emailLocal) || strlen($emailLocal) > 64)) {
        $error = 'Nama depan email hanya boleh berisi huruf, angka, dan titik.';
    } elseif ($emailMode === 'bebas' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Format email tidak valid.';
    } elseif (preg_match('/\s/', $password)) {
        $error = 'Password tidak boleh mengandung spasi.';
    } elseif (strlen($password) < 8) {
        $error = 'Password minimal 8 karakter.';
    } elseif ($password !== $confirm) {
        $error = 'Konfirmasi password tidak cocok.';
    } else {
        try {
            $db = new SupabaseClient();
            $um = new UserManager($db);

            if ($um->findByUsername($username)) {
                $error = "Username \"{$username}\" sudah digunakan. Pilih username lain.";
            } elseif ($um->findByEmail($email)) {
                $error = "Email \"{$email}\" sudah terdaftar. Gunakan email lain atau login.";
            } else {
                $newUser = $um->create([
                    'username'    => $username,
                    'email'       => $email,
                    'password'    => $password,
                    'role'        => ROLE_UMAT,
                    'permissions' => $DEFAULT_PERMISSIONS,
                    'nama'        => $nama,
                ], 'self-register');

                $logger = new ActivityLogger($db);
                $logger->log(
                    ['id' => $newUser['id'], 'username' => $username],
                    'CREATE', 'register',
                    'Registrasi mandiri: ' . $nama . ' (' . $username . ')'
                );

                $success = $username;
            }
        } catch (Throwable $e) {
            error_log('[register.php] ' . $e->getMessage());
            $error = 'Gagal mendaftar: ' . $e->getMessage();
        }
    }
    } // end rate-limit else
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Daftar Akun — <?= ADMIN_TITLE ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@500;600;700&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/admin/css/admin.css">
  <script src="https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit" async defer></script>
  <style>
    .register-page{min-height:100vh;background:var(--bg-main);display:flex;align-items:center;justify-content:center;padding:24px 20px;position:relative;overflow:hidden}
    .register-bg{position:absolute;inset:0;background:radial-gradient(ellipse 60% 40% at 20% 50%,rgba(201,168,76,.06) 0%,transparent 70%),radial-gradient(ellipse 40% 60% at 80% 30%,rgba(82,148,224,.04) 0%,transparent 70%);pointer-events:none}
    .register-box{background:var(--bg-card);border:1px solid var(--border);border-radius:14px;padding:40px;width:100%;max-width:460px;position:relative;z-index:1;box-shadow:var(--shadow)}
    .register-logo{text-align:center;margin-bottom:28px}
    .register-logo-img{width:56px;height:56px;object-fit:contain;display:block;margin:0 auto 10px}
    .register-logo .cross{font-size:32px;color:var(--accent);display:block;margin-bottom:6px}
    .register-logo h1{font-family:'Playfair Display',serif;font-size:20px;font-weight:700;color:var(--text-primary);margin-bottom:4px}
    .register-logo p{font-size:13px;color:var(--text-secondary)}
    .pw-strength{height:3px;border-radius:2px;margin-top:5px;background:var(--border);transition:all .3s}
    .pw-strength-text{font-size:11.5px;margin-top:3px}
    .login-error{background:rgba(224,82,82,.12);border:1px solid rgba(224,82,82,.3);color:var(--danger);border-radius:var(--radius-sm);padding:10px 14px;font-size:13px;margin-bottom:16px}
    .login-success{background:rgba(60,179,113,.12);border:1px solid rgba(60,179,113,.3);color:var(--success);border-radius:var(--radius-sm);padding:16px;font-size:13.5px;margin-bottom:16px;text-align:center;line-height:1.7}
    .pw-toggle{position:absolute;right:10px;top:50%;transform:translateY(-50%);background:none;border:none;color:var(--text-muted);cursor:pointer;padding:4px}
    .form-group{margin-bottom:14px}
    .form-group label{display:block;font-size:12.5px;font-weight:500;color:var(--text-secondary);margin-bottom:6px}
    .register-btn{width:100%;margin-top:6px;justify-content:center;padding:11px;font-size:14.5px}
    .login-link{text-align:center;margin-top:16px;font-size:13px;color:var(--text-muted)}
    .login-link a{color:var(--accent);text-decoration:none}
    .login-link a:hover{text-decoration:underline}
    .email-group{display:flex}
    .email-group .form-control{flex:1;min-width:0;border-radius:var(--radius-sm) 0 0 var(--radius-sm);border-right:none}
    .email-group .form-control:focus{box-shadow:none}
    .email-group:focus-within{box-shadow:0 0 0 3px rgba(201,168,76,.08);border-radius:var(--radius-sm)}
    .email-suffix{display:flex;align-items:center;padding:0 13px;background:rgba(255,255,255,.03);border:1px solid var(--border);border-left:none;border-radius:0 var(--radius-sm) var(--radius-sm) 0;color:var(--text-muted);font-size:13.5px;white-space:nowrap;transition:border-color var(--transition)}
    .email-group:focus-within .email-suffix{border-color:var(--border-focus)}
    .field-hint-error{display:none;font-size:11.5px;color:var(--danger);margin:-2px 0 6px}
    .field-hint-error.show{display:block;animation:hintIn .2s ease}
    @keyframes hintIn{from{opacity:0;transform:translateY(-2px)}to{opacity:1;transform:none}}
    .email-group.bebas .form-control{border-radius:var(--radius-sm);border-right:1px solid var(--border)}
    .email-mode-row{margin-top:6px}
    .email-mode-link{color:var(--accent);background:none;border:none;padding:0;cursor:pointer;font-family:inherit;font-size:11.5px}
    .email-mode-link:hover{text-decoration:underline}
    .email-bebas-warning{display:none;font-size:11.5px;color:var(--danger);line-height:1.5;margin-top:6px}
    .email-bebas-warning.show{display:block;animation:hintIn .2s ease}
    .register-btn:disabled{opacity:.55;cursor:not-allowed;filter:grayscale(.3)}
    .char-count{font-size:11px;color:var(--text-muted);margin-top:3px;text-align:right}
  </style>
</head>
<body>
<div class="register-page">
  <div class="register-bg"></div>
  <div class="register-box">
    <div class="register-logo">
      <img src="https://img.parokitulungagung.org/assets/parokitulungagung.webp" alt="Logo Paroki SMDTBA" class="register-logo-img" width="56" height="56">
      <h1>Daftar Akun</h1>
      <p>Umat Paroki SMDTBA Tulungagung</p>
    </div>

    <?php if ($success): ?>
    <div class="login-success">
      <div style="font-size:28px;margin-bottom:8px">🎉</div>
      <strong>Pendaftaran Berhasil!</strong><br>
      Akun <strong><?= htmlspecialchars($success) ?></strong> berhasil dibuat.<br>
      <small style="color:var(--text-muted)">Silakan login untuk mulai menulis artikel.</small>
    </div>
    <a href="/admin/index.php?jalur=umat<?= $redirectTo ? '&redirect=' . urlencode($redirectTo) : '' ?>" class="btn btn-primary register-btn">Masuk Sekarang →</a>

    <?php else: ?>

    <?php if ($error): ?>
    <div class="login-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST" autocomplete="off">
      <?php if ($redirectTo): ?>
      <input type="hidden" name="redirect" value="<?= e($redirectTo) ?>">
      <?php endif; ?>
      <div class="form-group">
        <label>Nama Tampilan <span style="color:var(--accent)">*</span></label>
        <input type="text" name="nama" class="form-control"
               value="<?= htmlspecialchars($_POST['nama'] ?? '') ?>"
               placeholder="Nama lengkap Anda" maxlength="60" required autofocus
               oninput="document.getElementById('namaCount').textContent=this.value.length">
        <div class="char-count"><span id="namaCount"><?= strlen($_POST['nama'] ?? '') ?></span>/60 · Tampil sebagai penulis artikel &amp; pemilik promosi UMKM</div>
      </div>
      <div class="form-group">
        <label>Username <span style="color:var(--accent)">*</span></label>
        <div class="field-hint-error" id="usernameHint"></div>
        <input type="text" name="username" id="usernameInput" class="form-control"
               value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
               placeholder="Untuk login (tidak tampil di artikel)"
               maxlength="64" required autocomplete="username" autocapitalize="none">
        <div style="font-size:11px;color:var(--text-muted);margin-top:3px">Tanpa spasi, otomatis huruf kecil</div>
      </div>
      <div class="form-group">
        <label>Email Gmail <span style="color:var(--accent)">*</span></label>
        <div class="field-hint-error" id="emailHint"></div>
        <div class="email-group<?= $emailMode === 'bebas' ? ' bebas' : '' ?>" id="emailGroup">
          <input type="text" name="email" id="emailLocal" class="form-control"
                 value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                 placeholder="<?= $emailMode === 'bebas' ? 'nama@email.com' : 'namaemailanda' ?>" required autocapitalize="none">
          <span class="email-suffix" id="emailSuffix"<?= $emailMode === 'bebas' ? ' style="display:none"' : '' ?>>@gmail.com</span>
        </div>
        <input type="hidden" name="email_mode" id="emailMode" value="<?= e($emailMode) ?>">
        <div class="email-bebas-warning<?= $emailMode === 'bebas' ? ' show' : '' ?>" id="emailBebasWarning">
          Tanpa Gmail, jika lupa password tautan reset tidak bisa terkirim otomatis. Kamu harus menghubungi admin gereja.
        </div>
        <div style="font-size:11px;color:var(--text-muted);margin-top:3px<?= $emailMode === 'bebas' ? ';display:none' : '' ?>" id="emailStaticHint">Cukup nama depannya saja. Digunakan untuk reset password jika lupa</div>
        <div class="email-mode-row">
          <button type="button" class="email-mode-link" id="emailModeToggle"><?= $emailMode === 'bebas' ? 'Punya Gmail? Pakai Gmail saja' : 'Tidak punya Gmail?' ?></button>
        </div>
      </div>
      <div class="form-group">
        <label>Password <span style="color:var(--accent)">*</span></label>
        <div class="field-hint-error" id="passwordHint"></div>
        <div style="position:relative">
          <input type="password" name="password" id="pw1" class="form-control"
                 placeholder="Minimal 8 karakter" required
                 oninput="checkPwStrength(this.value)" style="padding-right:40px">
          <button type="button" class="pw-toggle" onclick="togglePw('pw1',this)">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
          </button>
        </div>
        <div class="pw-strength" id="pwBar"></div>
        <div class="pw-strength-text" id="pwText"></div>
      </div>
      <div class="form-group">
        <label>Konfirmasi Password <span style="color:var(--accent)">*</span></label>
        <div style="position:relative">
          <input type="password" name="confirm" id="pw2" class="form-control"
                 placeholder="Ulangi password" oninput="checkConfirm()"
                 style="padding-right:40px" required>
          <button type="button" class="pw-toggle" onclick="togglePw('pw2',this)">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
          </button>
        </div>
        <div id="confirmText" style="font-size:11.5px;margin-top:3px"></div>
      </div>
      <div id="turnstileBox" style="margin:4px 0 12px"></div>
      <button type="submit" class="btn btn-primary register-btn" id="registerSubmitBtn" disabled>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16"><path d="M16 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="8.5" cy="7" r="4"/><line x1="20" y1="8" x2="20" y2="14"/><line x1="23" y1="11" x2="17" y2="11"/></svg>
        <span id="registerSubmitLabel">Menunggu verifikasi…</span>
      </button>
    </form>

    <?php endif; ?>

    <div class="login-link">
      Sudah punya akun? <a href="/admin?jalur=umat<?= $redirectTo ? '&redirect=' . urlencode($redirectTo) : '' ?>">Masuk di sini</a>
    </div>
  </div>
</div>
<script>
function checkPwStrength(val) {
  const bar=document.getElementById('pwBar'),text=document.getElementById('pwText');
  if(!val){bar.style.width='0';text.textContent='';return;}
  let s=0;
  if(val.length>=8)s++;if(val.length>=12)s++;
  if(/[A-Z]/.test(val))s++;if(/[0-9]/.test(val))s++;if(/[^A-Za-z0-9]/.test(val))s++;
  const l=[{w:'20%',c:'#e05252',t:'Sangat lemah'},{w:'40%',c:'#e05252',t:'Lemah'},{w:'60%',c:'#e09a52',t:'Cukup'},{w:'80%',c:'#5294e0',t:'Kuat'},{w:'100%',c:'#3cb371',t:'Sangat kuat'}];
  const x=l[Math.min(s,4)];
  bar.style.cssText=`height:3px;border-radius:2px;background:${x.c};width:${x.w};transition:all .3s`;
  text.style.color=x.c;text.textContent=x.t;
}
function checkConfirm(){
  const v1=document.getElementById('pw1').value,v2=document.getElementById('pw2').value;
  const t=document.getElementById('confirmText');
  if(!v2){t.textContent='';return;}
  if(v1===v2){t.style.color='#3cb371';t.textContent='✓ Password cocok';}
  else{t.style.color='#e05252';t.textContent='✗ Tidak cocok';}
}
function togglePw(id,btn){
  const el=document.getElementById(id);
  el.type=el.type==='password'?'text':'password';
  btn.style.color=el.type==='text'?'#c9a84c':'';
}

/* Aturan isian: username dan email otomatis huruf kecil tanpa spasi,
   email hanya nama depan (@gmail.com tetap), password tanpa spasi.
   Pelanggaran ditolak halus dengan petunjuk merah kecil di atas kolom. */
function showFieldHint(id,msg){
  var el=document.getElementById(id);
  el.textContent=msg;
  el.classList.add('show');
  clearTimeout(el._hintTimer);
  el._hintTimer=setTimeout(function(){el.classList.remove('show');},3500);
}
function setCleanedValue(input,cleaned){
  if(input.value===cleaned)return;
  var pos=input.selectionStart;
  input.value=cleaned;
  var newPos=Math.min(pos==null?cleaned.length:pos,cleaned.length);
  try{input.setSelectionRange(newPos,newPos);}catch(e){}
}
var usernameInput=document.getElementById('usernameInput');
if(usernameInput)usernameInput.addEventListener('input',function(){
  if(/\s/.test(this.value))showFieldHint('usernameHint','Username tidak boleh mengandung spasi.');
  setCleanedValue(this,this.value.toLowerCase().replace(/\s+/g,''));
});
var emailLocal=document.getElementById('emailLocal');
var emailModeInput=document.getElementById('emailMode');
function currentEmailMode(){return emailModeInput&&emailModeInput.value==='bebas'?'bebas':'gmail';}
if(emailLocal)emailLocal.addEventListener('input',function(){
  var v=this.value;
  if(currentEmailMode()==='gmail'&&v.indexOf('@')!==-1){
    showFieldHint('emailHint','Tidak perlu menuliskan @gmail.com, cukup nama depannya saja.');
    v=v.split('@')[0];
  }
  setCleanedValue(this,v.toLowerCase().replace(/\s+/g,''));
});
var emailModeToggle=document.getElementById('emailModeToggle');
if(emailModeToggle)emailModeToggle.addEventListener('click',function(){
  var bebas=currentEmailMode()!=='bebas';
  emailModeInput.value=bebas?'bebas':'gmail';
  document.getElementById('emailGroup').classList.toggle('bebas',bebas);
  document.getElementById('emailSuffix').style.display=bebas?'none':'';
  document.getElementById('emailBebasWarning').classList.toggle('show',bebas);
  document.getElementById('emailStaticHint').style.display=bebas?'none':'';
  emailModeToggle.textContent=bebas?'Punya Gmail? Pakai Gmail saja':'Tidak punya Gmail?';
  if(emailLocal){
    emailLocal.placeholder=bebas?'nama@email.com':'namaemailanda';
    if(!bebas&&emailLocal.value.indexOf('@')!==-1)emailLocal.value=emailLocal.value.split('@')[0];
    emailLocal.focus();
  }
});

/* Cloudflare Turnstile pendaftaran, sama seperti jalur Login Admin. */
var registerBtn=document.getElementById('registerSubmitBtn');
var registerLabel=document.getElementById('registerSubmitLabel');
var registerTurnstileState='loading';
function setRegisterTurnstileState(state){
  registerTurnstileState=state;
  if(!registerBtn)return;
  if(state==='success'){registerBtn.disabled=false;registerLabel.textContent='Daftar';}
  else if(state==='error'){registerBtn.disabled=false;registerLabel.textContent='Coba Lagi';}
  else{registerBtn.disabled=true;registerLabel.textContent='Menunggu verifikasi…';}
}
function renderRegisterTurnstile(){
  if(!document.getElementById('turnstileBox'))return;
  if(!window.turnstile){setTimeout(renderRegisterTurnstile,150);return;}
  window.turnstile.render('#turnstileBox',{
    sitekey:'0x4AAAAAAECePtEX2GmxUA8F',
    theme:'dark',
    callback:function(){setRegisterTurnstileState('success');},
    'error-callback':function(){setRegisterTurnstileState('error');},
    'expired-callback':function(){setRegisterTurnstileState('loading');},
    'timeout-callback':function(){setRegisterTurnstileState('error');}
  });
}
if(registerBtn){
  registerBtn.addEventListener('click',function(e){
    if(registerTurnstileState==='error'){e.preventDefault();window.location.reload();}
  });
  renderRegisterTurnstile();
}
['pw1','pw2'].forEach(function(id){
  var input=document.getElementById(id);
  if(!input)return;
  input.addEventListener('input',function(){
    if(/\s/.test(this.value)){
      showFieldHint('passwordHint','Password tidak boleh mengandung spasi.');
      setCleanedValue(this,this.value.replace(/\s+/g,''));
    }
    if(id==='pw1')checkPwStrength(this.value);
    checkConfirm();
  });
});
</script>
</body>
</html>