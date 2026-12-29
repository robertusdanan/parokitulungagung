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
// ── Data dashboard admin: antrean konfirmasi dan artikel terbaru ─────
$allArticles    = [];
$totalPublished = $totalDraft = $totalRevisi = 0;
$permsMapAdmin  = [];
if (!$isUmat) {
    $permsMapAdmin = $isSuperadmin ? [] : getPermissionsMap($user);
    try {
        $am = new SupabaseArticleManager(getDB());
        foreach (SupabaseArticleManager::MENUS as $mn) {
            foreach ($am->getAll($mn) as $art) {
                $art['_menu']  = $mn;
                $allArticles[] = $art;
                $st = $art['status'] ?? '';
                if ($st === 'published') $totalPublished++;
                elseif ($st === 'revisi') $totalRevisi++;
                else $totalDraft++;
            }
        }
        usort($allArticles, fn($a, $b) => strcmp(
            $b['updated_at'] ?? $b['created_at'] ?? '',
            $a['updated_at'] ?? $a['created_at'] ?? ''
        ));
    } catch (Throwable $e) {
        error_log('[Dashboard] Gagal memuat artikel admin: ' . $e->getMessage());
    }
}
$draftQueue = array_slice(array_values(array_filter(
    $allArticles,
    fn($a) => ($a['status'] ?? '') !== 'published' && ($a['status'] ?? '') !== 'revisi'
)), 0, 5);
$latestPublished = array_slice(array_values(array_filter(
    $allArticles,
    fn($a) => ($a['status'] ?? '') === 'published'
)), 0, 5);
$canPage    = fn(string $key): bool => $isSuperadmin || array_key_exists($key, $permsMapAdmin);
$canArtikel = $isSuperadmin || (bool) array_intersect(ARTIKEL_PAGES, array_keys($permsMapAdmin));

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
            $tulisUrl   = '/dashboard/artikel-editor?menu=' . $ap;
            $artikelUrl = '/dashboard/artikel?menu=' . $ap;
            break;
        }
    }
    if (array_key_exists('umkm', $permsMapUmat)) {
        $umkmUrl = '/dashboard/umkm';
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
  .umat-actions{display:flex;gap:16px;margin-bottom:20px}
  .umat-action{flex:1 1 0;min-width:0}
  @media (max-width:768px){.umat-actions{flex-wrap:wrap}.umat-action{flex:1 1 calc(50% - 8px);padding:16px}}
  @media (max-width:480px){.umat-action{gap:10px;padding:14px}.umat-action-icon{width:36px;height:36px}.umat-action-title{font-size:14px}.umat-action-desc{font-size:11.5px}}
  .umat-action{display:flex;align-items:center;gap:14px;padding:20px;border-radius:14px;background:var(--bg-card);border:1px solid var(--border);text-decoration:none;transition:border-color .18s ease,transform .18s ease,box-shadow .18s ease}
  .umat-action:hover{border-color:rgba(201,168,76,.45);transform:translateY(-1px);box-shadow:0 8px 24px rgba(0,0,0,.18)}
  .umat-action.primary{background:rgba(201,168,76,.07);border-color:rgba(201,168,76,.35)}
  .umat-action-icon{flex-shrink:0;width:44px;height:44px;border-radius:50%;background:var(--accent-dim);color:var(--accent);display:flex;align-items:center;justify-content:center}
  .umat-action-title{display:block;font-size:15.5px;font-weight:600;color:var(--text-primary);margin-bottom:2px}
  .umat-action-desc{display:block;font-size:12.5px;color:var(--text-muted);line-height:1.45}
  .umat-recent-row{display:flex;align-items:center;gap:12px;padding:13px 4px;border-bottom:1px solid var(--border);text-decoration:none;transition:background .15s ease}
  .umat-recent-row:last-child{border-bottom:none}
  .umat-recent-row:hover{background:rgba(255,255,255,.02)}
  .dash-stats{display:grid;grid-template-columns:repeat(3,1fr);gap:14px;margin-bottom:20px}
  .dash-stat{padding:18px 20px;display:flex;align-items:center;gap:14px;min-width:0}
  .dash-stat-icon{width:40px;height:40px;border-radius:10px;background:rgba(255,255,255,.05);display:flex;align-items:center;justify-content:center;flex-shrink:0}
  .dash-stat-value{font-size:22px;font-weight:700;color:var(--text-primary);line-height:1}
  .dash-stat-label{font-size:12px;color:var(--text-muted);margin-top:3px;line-height:1.35}
  @media (max-width:640px){.dash-stats{gap:10px}.dash-stat{padding:12px;gap:8px}.dash-stat-icon{width:30px;height:30px;border-radius:8px}.dash-stat-icon svg{width:16px;height:16px}.dash-stat-value{font-size:17px}.dash-stat-label{font-size:10.5px}}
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
<div class="dash-stats">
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
  <div class="card dash-stat">
    <div class="dash-stat-icon">
      <svg viewBox="0 0 24 24" fill="none" stroke="<?= $sc['color'] ?>" stroke-width="1.8" width="20" height="20"><path d="<?= $sc['path'] ?>"/></svg>
    </div>
    <div style="min-width:0">
      <div class="dash-stat-value"><?= $sc['value'] ?></div>
      <div class="dash-stat-label"><?= $sc['label'] ?></div>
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
    <a class="umat-recent-row" href="/dashboard/artikel-editor?menu=<?= e($art['_menu']) ?>&id=<?= e($art['id']) ?>">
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
<style>
  .dash-actions{display:flex;gap:16px;margin-bottom:20px}
  .dash-action{flex:1 1 0;min-width:0}
  @media (max-width:1100px){.dash-actions{flex-wrap:wrap}.dash-action{flex:1 1 calc(50% - 8px)}}
  @media (max-width:640px){.dash-action{gap:10px;padding:14px}.dash-action-icon{width:36px;height:36px}.dash-action-title{font-size:14px}.dash-action-desc{font-size:11.5px}}
  .dash-action{display:flex;align-items:center;gap:14px;padding:20px;border-radius:14px;background:var(--bg-card);border:1px solid var(--border);text-decoration:none;transition:border-color .18s ease,transform .18s ease,box-shadow .18s ease}
  .dash-action:hover{border-color:rgba(201,168,76,.45);transform:translateY(-1px);box-shadow:0 8px 24px rgba(0,0,0,.18)}
  .dash-action.primary{background:rgba(201,168,76,.07);border-color:rgba(201,168,76,.35)}
  .dash-action-icon{flex-shrink:0;width:44px;height:44px;border-radius:50%;background:var(--accent-dim);color:var(--accent);display:flex;align-items:center;justify-content:center}
  .dash-action-title{display:block;font-size:15.5px;font-weight:600;color:var(--text-primary);margin-bottom:2px}
  .dash-action-desc{display:block;font-size:12.5px;color:var(--text-muted);line-height:1.45}
  .dash-row{display:flex;align-items:center;gap:12px;padding:13px 4px;border-bottom:1px solid var(--border);text-decoration:none;transition:background .15s ease}
  .dash-row:last-child{border-bottom:none}
  .dash-row:hover{background:rgba(255,255,255,.02)}
  .dash-links{display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:12px}
  .dash-link{display:flex;align-items:center;gap:10px;padding:14px 16px;border-radius:12px;background:var(--bg-card);border:1px solid var(--border);text-decoration:none;font-size:13.5px;font-weight:500;color:var(--text-primary);transition:border-color .18s ease,transform .18s ease}
  .dash-link:hover{border-color:rgba(201,168,76,.45);transform:translateY(-1px)}
  .dash-link svg{color:var(--accent);flex-shrink:0}
  .dash-stats{display:grid;grid-template-columns:repeat(3,1fr);gap:14px;margin-bottom:20px}
  .dash-stat{padding:18px 20px;display:flex;align-items:center;gap:14px;min-width:0}
  .dash-stat-icon{width:40px;height:40px;border-radius:10px;background:rgba(255,255,255,.05);display:flex;align-items:center;justify-content:center;flex-shrink:0}
  .dash-stat-value{font-size:22px;font-weight:700;color:var(--text-primary);line-height:1}
  .dash-stat-label{font-size:12px;color:var(--text-muted);margin-top:3px;line-height:1.35}
  @media (max-width:640px){.dash-stats{gap:10px}.dash-stat{padding:12px;gap:8px}.dash-stat-icon{width:30px;height:30px;border-radius:8px}.dash-stat-icon svg{width:16px;height:16px}.dash-stat-value{font-size:17px}.dash-stat-label{font-size:10.5px}}
</style>

<!-- Perlu perhatian: antrean konfirmasi artikel -->
<div class="card" style="margin-bottom:20px">
  <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:6px">
    <div style="display:flex;align-items:center;gap:8px">
      <span style="font-size:13px;font-weight:600;color:var(--text-primary)">Perlu Perhatian</span>
      <?php if ($totalDraft > 0): ?>
      <span class="badge badge-gold"><?= $totalDraft ?> menunggu</span>
      <?php endif; ?>
    </div>
    <?php if ($canArtikel): ?>
    <a href="/dashboard/artikel" style="font-size:12px;color:var(--accent);text-decoration:none">Kelola Artikel</a>
    <?php endif; ?>
  </div>
  <?php if (empty($draftQueue)): ?>
  <div style="display:flex;align-items:center;gap:10px;padding:16px 4px">
    <svg viewBox="0 0 24 24" fill="none" stroke="var(--success)" stroke-width="1.8" width="20" height="20"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
    <span style="font-size:13px;color:var(--text-secondary)">Semua artikel sudah terkonfirmasi. Tidak ada antrean.</span>
  </div>
  <?php else: ?>
    <?php foreach ($draftQueue as $art): ?>
    <a class="dash-row" href="/dashboard/artikel-editor?menu=<?= e($art['_menu']) ?>&id=<?= e($art['id']) ?>">
      <span style="flex:1;min-width:0">
        <span style="display:block;font-size:13.5px;font-weight:500;color:var(--text-primary);white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= e($art['judul'] ?? '(Tanpa judul)') ?></span>
        <span style="display:block;font-size:11.5px;color:var(--text-muted);margin-top:2px"><?= e($art['penulis'] ?? '-') ?> · <?= e($menuLabels[$art['_menu']] ?? $art['_menu']) ?> · <?= e(SupabaseArticleManager::formatTanggal($art['created_at'] ?? '')) ?></span>
      </span>
      <span class="badge badge-gold">Menunggu</span>
    </a>
    <?php endforeach; ?>
  <?php endif; ?>
</div>

<!-- Aksi cepat admin -->
<div class="dash-actions">
  <?php if ($canArtikel): ?>
  <a class="dash-action primary" href="/dashboard/artikel">
    <span class="dash-action-icon">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" width="20" height="20"><path d="M4 19.5A2.5 2.5 0 016.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 014 19.5v-15A2.5 2.5 0 016.5 2z"/></svg>
    </span>
    <span>
      <span class="dash-action-title">Kelola Artikel</span>
      <span class="dash-action-desc">Konfirmasi, sunting, dan terbitkan artikel umat</span>
    </span>
  </a>
  <?php endif; ?>
  <?php if ($canPage('galeri')): ?>
  <a class="dash-action" href="/dashboard/galeri">
    <span class="dash-action-icon">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" width="20" height="20"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
    </span>
    <span>
      <span class="dash-action-title">Galeri Foto</span>
      <span class="dash-action-desc">Album dan foto kegiatan paroki</span>
    </span>
  </a>
  <?php endif; ?>
  <?php if ($canPage('media')): ?>
  <a class="dash-action" href="/dashboard/media">
    <span class="dash-action-icon">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" width="20" height="20"><polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/></svg>
    </span>
    <span>
      <span class="dash-action-title">Media Manager</span>
      <span class="dash-action-desc">Berkas gambar dan media website</span>
    </span>
  </a>
  <?php endif; ?>
  <?php if ($canPage('umkm')): ?>
  <a class="dash-action" href="/dashboard/umkm">
    <span class="dash-action-icon">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" width="20" height="20"><path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 01-8 0"/></svg>
    </span>
    <span>
      <span class="dash-action-title">UMKM Umat</span>
      <span class="dash-action-desc">Promosi usaha umat paroki</span>
    </span>
  </a>
  <?php endif; ?>
</div>

<!-- Statistik artikel -->
<div class="dash-stats">
  <?php
    $adminStatCards = [
      ['label' => 'Artikel Terbit', 'value' => $totalPublished, 'color' => 'var(--success)',
       'path' => 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z'],
      ['label' => 'Menunggu Konfirmasi', 'value' => $totalDraft, 'color' => $totalDraft > 0 ? 'var(--accent)' : 'var(--text-muted)',
       'path' => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z'],
      ['label' => 'Perlu Revisi', 'value' => $totalRevisi, 'color' => $totalRevisi > 0 ? 'var(--danger)' : 'var(--text-muted)',
       'path' => 'M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z'],
    ];
    foreach ($adminStatCards as $sc): ?>
  <div class="card dash-stat">
    <div class="dash-stat-icon">
      <svg viewBox="0 0 24 24" fill="none" stroke="<?= $sc['color'] ?>" stroke-width="1.8" width="20" height="20"><path d="<?= $sc['path'] ?>"/></svg>
    </div>
    <div style="min-width:0">
      <div class="dash-stat-value"><?= $sc['value'] ?></div>
      <div class="dash-stat-label"><?= $sc['label'] ?></div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<!-- Artikel terbaru terbit -->
<div class="card" style="margin-bottom:20px">
  <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:6px">
    <div style="font-size:13px;font-weight:600;color:var(--text-primary)">Artikel Terbaru Terbit</div>
    <?php if ($canArtikel): ?>
    <a href="/dashboard/artikel" style="font-size:12px;color:var(--accent);text-decoration:none">Lihat Semua</a>
    <?php endif; ?>
  </div>
  <?php if (empty($latestPublished)): ?>
  <div style="font-size:13px;color:var(--text-muted);padding:16px 4px">Belum ada artikel terbit.</div>
  <?php else: ?>
    <?php foreach ($latestPublished as $art): ?>
    <a class="dash-row" href="/dashboard/artikel-editor?menu=<?= e($art['_menu']) ?>&id=<?= e($art['id']) ?>">
      <span style="flex:1;min-width:0">
        <span style="display:block;font-size:13.5px;font-weight:500;color:var(--text-primary);white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= e($art['judul'] ?? '(Tanpa judul)') ?></span>
        <span style="display:block;font-size:11.5px;color:var(--text-muted);margin-top:2px"><?= e($art['penulis'] ?? '-') ?> · <?= e($menuLabels[$art['_menu']] ?? $art['_menu']) ?> · <?= e(SupabaseArticleManager::formatTanggal($art['created_at'] ?? '')) ?></span>
      </span>
      <span class="badge badge-green">Terbit</span>
    </a>
    <?php endforeach; ?>
  <?php endif; ?>
</div>

<!-- Kelola lainnya -->
<?php
  $dashLinks = [
    ['agenda',       '/dashboard/agenda',       'Info / Agenda',    '<rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>'],
    ['stories',      '/dashboard/stories',      'Stories',          '<circle cx="12" cy="12" r="10"/><polygon points="10 8 16 12 10 16 10 8"/>'],
    ['wilayah',      '/dashboard/wilayah',      'Profil Wilayah',   '<path d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>'],
    ['kategorial',   '/dashboard/kategorial',   'Profil Kategorial','<path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/>'],
    ['romo_paroki',  '/dashboard/romo-paroki',  'Romo Paroki',      '<path d="M12 2v6M9 5h6"/><circle cx="12" cy="13" r="7"/><path d="M12 10v6M9 13h6"/>'],
    ['asisten_imam', '/dashboard/asisten-imam', 'Asisten Imam',     '<path d="M12 14l9-5-9-5-9 5 9 5z"/><path d="M12 14l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z"/>'],
    ['dpp_bgkp',     '/dashboard/dpp-bgkp',     'DPP & BGKP',       '<path d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>'],
    ['petugas',      '/dashboard/petugas',      'Petugas',          '<path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/>'],
    ['master',       '/dashboard/master',       'Master Data',      '<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/>'],
  ];
  if ($isSuperadmin) {
    $dashLinks[] = ['seo',       '/dashboard/seo',       'SEO Generator',   '<circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35M11 8v6M8 11h6"/>'];
    $dashLinks[] = ['cache',     '/dashboard/cache',     'Cache',           '<polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0114.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0020.49 15"/>'];
    $dashLinks[] = ['pengguna',  '/dashboard/pengguna',  'Manajemen User',  '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>'];
    $dashLinks[] = ['aktivitas', '/dashboard/aktivitas', 'Log Aktivitas',   '<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>'];
  }
  $dashLinks = array_filter($dashLinks, fn($l) => $canPage($l[0]) || $isSuperadmin);
?>
<?php if (!empty($dashLinks)): ?>
<div style="font-size:13px;font-weight:600;color:var(--text-primary);margin-bottom:12px">Kelola Lainnya</div>
<div class="dash-links" style="margin-bottom:20px">
  <?php foreach ($dashLinks as $l): ?>
  <a class="dash-link" href="<?= e($l[1]) ?>">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" width="17" height="17"><?= $l[3] ?></svg>
    <?= e($l[2]) ?>
  </a>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php endif; ?>

<?php adminFooter(); ?>