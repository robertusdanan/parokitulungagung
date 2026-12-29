<?php
/**
 * admin/dashboard.php — ringkasan cepat + link ke Sistem → Cache
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/functions.php';
adminBoot();
$user         = requireLogin();
$isSuperadmin = $user['role'] === ROLE_SUPERADMIN;
$isUmat       = !$isSuperadmin && $user['role'] !== ROLE_ADMIN;

// ── Hitung info cache (ringkasan semua grup, lihat CacheRegistry.php) ───
$cacheCount  = 0;
$cacheSizeKB = 0;
if (!$isUmat) {
    $cache       = getCacheOverallSummary();
    $cacheCount  = $cache['count'];
    $cacheSizeKB = $cache['size_kb'];
}

// ── Data dashboard umat: artikel milik sendiri dan aksi cepat ────────
$myArticles  = [];
$myPublished = $myDraft = $myRevisi = 0;
$tulisUrl    = null;
$artikelUrl  = null;
$umkmUrl     = null;
if ($isUmat) {
    $permsMapUmat = getPermissionsMap($user);
    foreach (ARTIKEL_PAGES as $ap) {
        if (array_key_exists($ap, $permsMapUmat)) {
            $tulisUrl   = '/dashboard/pages/artikel-editor.php?menu=' . $ap;
            $artikelUrl = '/dashboard/pages/artikel.php?menu=' . $ap;
            break;
        }
    }
    if (array_key_exists('umkm', $permsMapUmat)) {
        $umkmUrl = '/dashboard/pages/umkm.php';
    }
    try {
        $am = new SupabaseArticleManager(getDB());
        foreach (SupabaseArticleManager::MENUS as $mn) {
            foreach ($am->getAll($mn) as $art) {
                $penulis = $art['penulis'] ?? '';
                if ($penulis !== $user['username']
                    && (empty($user['nama']) || $penulis !== $user['nama'])) {
                    continue;
                }
                $art['_menu'] = $mn;
                $myArticles[] = $art;
                $st = $art['status'] ?? '';
                if ($st === 'published') $myPublished++;
                elseif ($st === 'revisi') $myRevisi++;
                else $myDraft++;
            }
        }
        usort($myArticles, fn($a, $b) => strcmp(
            $b['updated_at'] ?? $b['created_at'] ?? '',
            $a['updated_at'] ?? $a['created_at'] ?? ''
        ));
    } catch (Throwable $e) {
        error_log('[Dashboard] Gagal memuat artikel umat: ' . $e->getMessage());
    }
}
$myRecent   = array_slice($myArticles, 0, 5);
$menuLabels = ['berita' => 'Berita', 'kronik' => 'Kronik', 'historia' => 'Historia'];

adminHeader('Dashboard', 'dashboard', $user);
?>

<div class="page-header">
  <div class="page-header-left">
    <h1>Selamat datang, <?= e(!empty($user['nama']) ? $user['nama'] : $user['username']) ?> 👋</h1>
    <p><?= ($isSuperadmin || $user['role'] === ROLE_ADMIN) ? 'Panel admin' : 'Panel Umat' ?> Paroki Santa Maria Dengan Tidak Bernoda Asal Tulungagung</p>
  </div>
</div>

<?php if ($isUmat): ?>
<style>
  .umat-actions{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px;margin-bottom:20px}
  .umat-action{display:flex;align-items:center;gap:14px;padding:20px;border-radius:14px;background:var(--bg-card);border:1px solid var(--border);text-decoration:none;transition:border-color .18s ease,transform .18s ease,box-shadow .18s ease}
  .umat-action:hover{border-color:rgba(201,168,76,.45);transform:translateY(-1px);box-shadow:0 8px 24px rgba(0,0,0,.18)}
  .umat-action.primary{background:rgba(201,168,76,.07);border-color:rgba(201,168,76,.35)}
  .umat-action-icon{flex-shrink:0;width:44px;height:44px;border-radius:50%;background:var(--accent-dim);color:var(--accent);display:flex;align-items:center;justify-content:center}
  .umat-action-title{display:block;font-size:15.5px;font-weight:600;color:var(--text-primary);margin-bottom:2px}
  .umat-action-desc{display:block;font-size:12.5px;color:var(--text-muted);line-height:1.45}
  .umat-recent-row{display:flex;align-items:center;gap:12px;padding:13px 4px;border-bottom:1px solid var(--border);text-decoration:none;transition:background .15s ease}
  .umat-recent-row:last-child{border-bottom:none}
  .umat-recent-row:hover{background:rgba(255,255,255,.02)}
</style>

<!-- Aksi cepat umat -->
<div class="umat-actions">
  <?php if ($tulisUrl): ?>
  <a class="umat-action primary" href="<?= e($tulisUrl) ?>">
    <span class="umat-action-icon">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" width="20" height="20"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 013 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
    </span>
    <span>
      <span class="umat-action-title">Tulis Artikel</span>
      <span class="umat-action-desc">Ceritakan kegiatan lingkungan atau paroki</span>
    </span>
  </a>
  <?php endif; ?>
  <?php if ($artikelUrl): ?>
  <a class="umat-action" href="<?= e($artikelUrl) ?>">
    <span class="umat-action-icon">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" width="20" height="20"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
    </span>
    <span>
      <span class="umat-action-title">Artikel Saya</span>
      <span class="umat-action-desc">Lihat dan kelola artikel yang pernah kamu tulis</span>
    </span>
  </a>
  <?php endif; ?>
  <?php if ($umkmUrl): ?>
  <a class="umat-action" href="<?= e($umkmUrl) ?>">
    <span class="umat-action-icon">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" width="20" height="20"><path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 01-8 0"/></svg>
    </span>
    <span>
      <span class="umat-action-title">Promosi UMKM</span>
      <span class="umat-action-desc">Kelola promosi usaha umat paroki</span>
    </span>
  </a>
  <?php endif; ?>
</div>

<!-- Statistik pribadi umat -->
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:14px;margin-bottom:20px">
  <?php
    $myStatCards = [
      ['label' => 'Artikel Saya Terbit', 'value' => $myPublished, 'color' => 'var(--success)',
       'path' => 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z'],
      ['label' => 'Draft Saya', 'value' => $myDraft, 'color' => 'var(--accent)',
       'path' => 'M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z'],
      ['label' => 'Perlu Revisi', 'value' => $myRevisi, 'color' => $myRevisi > 0 ? 'var(--danger)' : 'var(--text-muted)',
       'path' => 'M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z'],
    ];
    foreach ($myStatCards as $sc): ?>
  <div class="card" style="padding:18px 20px;display:flex;align-items:center;gap:14px">
    <div style="width:40px;height:40px;border-radius:10px;background:rgba(255,255,255,.05);display:flex;align-items:center;justify-content:center;flex-shrink:0">
      <svg viewBox="0 0 24 24" fill="none" stroke="<?= $sc['color'] ?>" stroke-width="1.8" width="20" height="20"><path d="<?= $sc['path'] ?>"/></svg>
    </div>
    <div>
      <div style="font-size:22px;font-weight:700;color:var(--text-primary);line-height:1"><?= $sc['value'] ?></div>
      <div style="font-size:12px;color:var(--text-muted);margin-top:3px"><?= $sc['label'] ?></div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<!-- Artikel terakhir saya -->
<div class="card" style="margin-bottom:20px">
  <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:6px">
    <div style="font-size:13px;font-weight:600;color:var(--text-primary)">Artikel Terakhir Saya</div>
    <?php if ($artikelUrl): ?>
    <a href="<?= e($artikelUrl) ?>" style="font-size:12px;color:var(--accent);text-decoration:none">Lihat Semua</a>
    <?php endif; ?>
  </div>
  <?php if (empty($myRecent)): ?>
  <div style="text-align:center;padding:28px 16px">
    <div style="font-size:13.5px;color:var(--text-secondary);margin-bottom:4px">Belum ada artikel.</div>
    <div style="font-size:12.5px;color:var(--text-muted);margin-bottom:16px">Ceritakan kegiatan lingkungan atau paroki pertamamu.</div>
    <?php if ($tulisUrl): ?>
    <a href="<?= e($tulisUrl) ?>" class="btn btn-primary btn-sm">Tulis Artikel Pertama</a>
    <?php endif; ?>
  </div>
  <?php else: ?>
    <?php foreach ($myRecent as $art):
      $st = $art['status'] ?? '';
      $badge = $st === 'published' ? ['badge-green', 'Terbit']
        : ($st === 'revisi' ? ['badge-red', 'Perlu Revisi'] : ['badge-gray', 'Draft']);
    ?>
    <a class="umat-recent-row" href="/dashboard/pages/artikel-editor.php?menu=<?= e($art['_menu']) ?>&id=<?= e($art['id']) ?>">
      <span style="flex:1;min-width:0">
        <span style="display:block;font-size:13.5px;font-weight:500;color:var(--text-primary);white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= e($art['judul'] ?? '(Tanpa judul)') ?></span>
        <span style="display:block;font-size:11.5px;color:var(--text-muted);margin-top:2px"><?= e($menuLabels[$art['_menu']] ?? $art['_menu']) ?> · <?= e(SupabaseArticleManager::formatTanggal($art['created_at'] ?? '')) ?></span>
      </span>
      <span class="badge <?= $badge[0] ?>"><?= $badge[1] ?></span>
    </a>
    <?php endforeach; ?>
  <?php endif; ?>
</div>

<?php else: ?>


<!-- ── Stats Overview ─────────────────────────────────────────────────── -->
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:14px;margin-bottom:20px">
  <?php
    $totalPublished = 0; $totalDraft = 0;
    try {
        $am = new SupabaseArticleManager(getDB());
        foreach (SupabaseArticleManager::MENUS as $mn) {
            $s = $am->stats($mn);
            $totalPublished += $s['published'];
            $totalDraft     += $s['draft'];
        }
    } catch (Throwable $e) {
        error_log('[Dashboard] Gagal menghitung statistik artikel: ' . $e->getMessage());
    }
    $statCards = [
      ['label'=>'Artikel Published','value'=>$totalPublished,'color'=>'var(--success)','path'=>'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z'],
      ['label'=>'Draft Belum Publish','value'=>$totalDraft,'color'=>'var(--accent)','path'=>'M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z'],
      ['label'=>'Cache File','value'=>$cacheCount,'color'=>'var(--text-muted)','path'=>'M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2'],
    ];
    foreach ($statCards as $sc): ?>
  <div class="card" style="padding:18px 20px;display:flex;align-items:center;gap:14px">
    <div style="width:40px;height:40px;border-radius:10px;background:rgba(255,255,255,.05);display:flex;align-items:center;justify-content:center;flex-shrink:0">
      <svg viewBox="0 0 24 24" fill="none" stroke="<?= $sc['color'] ?>" stroke-width="1.8" width="20" height="20"><path d="<?= $sc['path'] ?>"/></svg>
    </div>
    <div>
      <div style="font-size:22px;font-weight:700;color:var(--text-primary);line-height:1"><?= $sc['value'] ?></div>
      <div style="font-size:12px;color:var(--text-muted);margin-top:3px"><?= $sc['label'] ?></div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<!-- ── Cache Status Card ─────────────────────────────────────────── -->
<div class="card" style="margin-bottom:20px">
  <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px">
    <div>
      <div style="font-size:13px;font-weight:600;color:var(--text-primary);margin-bottom:4px">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="14" height="14" style="vertical-align:middle;margin-right:4px"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/></svg>
        Status Cache
      </div>
      <?php if ($cacheCount > 0): ?>
      <div style="font-size:12.5px;color:var(--text-secondary)">
        <span style="color:var(--success);font-weight:600"><?= $cacheCount ?> file aktif</span>
        &nbsp;·&nbsp; <?= $cacheSizeKB ?> KB &nbsp;·&nbsp; tersebar di beberapa folder cache
      </div>
      <div style="font-size:11.5px;color:var(--text-muted);margin-top:3px">
        Cache aktif — halaman publik memuat dari cache lokal, lebih cepat
      </div>
      <?php else: ?>
      <div style="font-size:12.5px;color:var(--text-muted)">
        Belum ada cache — akan dibuat otomatis saat halaman publik pertama kali diakses
      </div>
      <?php endif; ?>
    </div>
    <?php if ($isSuperadmin): ?>
    <a href="/dashboard/pages/cache.php" class="btn btn-secondary btn-sm" style="white-space:nowrap">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="14" height="14"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
      Kelola Cache
    </a>
    <?php endif; ?>
  </div>
</div>

<!-- ── Info Cards ─────────────────────────────────────────────────── -->
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px;margin-bottom:20px">
  <div class="card" style="padding:20px">
    <div style="font-size:11px;text-transform:uppercase;letter-spacing:0.8px;color:var(--text-muted);margin-bottom:8px">Database</div>
    <div style="font-size:18px;font-weight:700;color:var(--text-primary)">Supabase</div>
    <div style="font-size:12px;color:var(--success);margin-top:4px">● Terhubung</div>
  </div>
  <div class="card" style="padding:20px">
    <div style="font-size:11px;text-transform:uppercase;letter-spacing:0.8px;color:var(--text-muted);margin-bottom:8px">Cache Lokal</div>
    <div style="font-size:18px;font-weight:700;color:var(--text-primary)"><?= $cacheCount ?> entri</div>
    <div style="font-size:12px;color:var(--text-secondary);margin-top:4px"><?= $cacheSizeKB ?> KB tersimpan</div>
  </div>
  <div class="card" style="padding:20px">
    <div style="font-size:11px;text-transform:uppercase;letter-spacing:0.8px;color:var(--text-muted);margin-bottom:8px">Role Anda</div>
    <div style="font-size:18px;font-weight:700;color:var(--text-primary)"><?= $isSuperadmin ? 'Super Admin' : ($user['role'] === ROLE_ADMIN ? 'Admin' : 'Umat') ?></div>
    <div style="font-size:12px;color:var(--text-secondary);margin-top:4px"><?= e($user['username']) ?></div>
  </div>
</div>

<?php endif; ?>

<?php adminFooter(); ?>