<?php
/**
 * admin/pages/cache.php — Sistem → Cache
 * Kelola semua cache situs (website & admin) dari satu tempat.
 * Akses: superadmin (sama seperti Manajemen User / Log Aktivitas / SEO Generator).
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/functions.php';
adminBoot();
$user = requireSuperadmin();

$groupIcons = [
    'supabase'  => '<path d="M4 7v10c0 1.66 3.58 3 8 3s8-1.34 8-3V7"/><ellipse cx="12" cy="7" rx="8" ry="3"/>',
    'runtime'   => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3.5 2"/>',
    'articles'  => '<path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/>',
    'galeri'    => '<path d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><circle cx="12" cy="13" r="3"/>',
    'r2albums'  => '<path d="M22 19a2 2 0 01-2 2H4a2 2 0 01-2-2V5a2 2 0 012-2h5l2 3h9a2 2 0 012 2z"/>',
    'r2img'     => '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/>',
    'analytics' => '<path d="M3 3v18h18"/><path d="M18 17V9M13 17V5M8 17v-4"/>',
    'imgseo'    => '<circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35M11 8v6M8 11h6"/>',
    'sitemap'   => '<circle cx="12" cy="5" r="2"/><circle cx="5" cy="19" r="2"/><circle cx="19" cy="19" r="2"/><path d="M12 7v6m0 0L5 17m7-4l7 4"/>',
    'media'     => '<rect x="3" y="3" width="18" height="14" rx="2"/><circle cx="8.5" cy="9.5" r="1.5"/><polyline points="20 15 14 9 5 17"/>',
    'stories'   => '<rect x="5" y="2" width="14" height="20" rx="3"/><line x1="12" y1="18" x2="12" y2="18.01"/>',
    'chatbot'   => '<path d="M21 11.5a8.38 8.38 0 01-.9 3.8 8.5 8.5 0 01-7.6 4.7 8.38 8.38 0 01-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 01-.9-3.8 8.5 8.5 0 014.7-7.6 8.38 8.38 0 013.8-.9h.5a8.48 8.48 0 018 8v.5z"/>',
    'tmp'       => '<path d="M22 12h-4l-3 9L9 3l-3 9H2"/>',
];

adminHeader('Cache', 'cache', $user);
?>

<div class="page-header">
  <div class="page-header-left">
    <h1>Cache</h1>
    <p>Kelola semua cache situs — pilih folder cache yang ingin dibersihkan</p>
  </div>
  <div class="page-header-right">
    <button class="btn btn-danger btn-sm" id="btnFlushAll" onclick="flushCacheGroup('*', 'Semua Cache')">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="14" height="14">
        <polyline points="1 4 1 10 7 10"/><polyline points="23 20 23 14 17 14"/>
        <path d="M20.49 9A9 9 0 005.64 5.64L1 10m22 4l-4.64 4.36A9 9 0 013.51 15"/>
      </svg>
      Bersihkan Semua Cache
    </button>
  </div>
</div>

<div id="cacheGrid" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:16px;margin-bottom:20px">
  <div class="card" style="padding:30px;text-align:center;color:var(--text-muted)">Memuat status cache…</div>
</div>

<div class="card" style="font-size:12.5px;color:var(--text-secondary);line-height:1.6;padding:18px">
  <div style="font-weight:600;color:var(--text-primary);margin-bottom:6px;display:flex;align-items:center;gap:6px">
    <span>💡</span> Panduan &amp; Tanya Jawab Cache
  </div>
  <ul style="margin:0;padding-left:18px;display:flex;flex-direction:column;gap:6px">
    <li><strong>Apa itu Cache?</strong> Cache adalah penyimpanan ingatan sementara agar website terbuka jauh lebih cepat tanpa perlu memuat ulang data dari database setiap kali diakses.</li>
    <li><strong>Apakah aman menghapus cache?</strong> SANGAT AMAN. Menghapus cache TIDAK AKAN menghapus foto, berita, jadwal, atau data asli Anda. Sistem akan otomatis membuat salinan cache baru saat halaman dibuka.</li>
    <li><strong>Kapan harus dibersihkan?</strong> Bersihkan cache jika Anda baru saja mengubah data di admin (misal jadwal misa atau berita) tetapi tampilan di website publik belum berubah.</li>
  </ul>
</div>

<script>
const GROUP_ICONS = <?= json_encode($groupIcons) ?>;

function fmtDate(ts) {
  if (!ts) return '—';
  const d = new Date(ts * 1000);
  return d.toLocaleDateString('id-ID', { day:'2-digit', month:'2-digit' }) + ' ' +
         d.toLocaleTimeString('id-ID', { hour:'2-digit', minute:'2-digit' });
}

function renderCacheGrid(groups) {
  const grid = document.getElementById('cacheGrid');
  const keys = Object.keys(groups);
  if (!keys.length) {
    grid.innerHTML = '<div class="card" style="padding:30px;text-align:center;color:var(--text-muted)">Tidak ada grup cache terdaftar.</div>';
    return;
  }
  grid.innerHTML = keys.map(key => {
    const g = groups[key];
    const icon = GROUP_ICONS[key] || '<circle cx="12" cy="12" r="9"/>';
    const hasData = g.count > 0;
    return `
    <div class="card" style="padding:18px;display:flex;flex-direction:column;gap:10px" data-group="${key}">
      <div style="display:flex;align-items:flex-start;gap:12px">
        <div style="width:36px;height:36px;border-radius:9px;background:rgba(255,255,255,.05);display:flex;align-items:center;justify-content:center;flex-shrink:0">
          <svg viewBox="0 0 24 24" fill="none" stroke="var(--accent)" stroke-width="1.8" width="18" height="18">${icon}</svg>
        </div>
        <div style="flex:1;min-width:0">
          <div style="font-size:13.5px;font-weight:600;color:var(--text-primary)">${g.label}</div>
          <div style="font-size:11.5px;color:var(--text-muted);margin-top:2px;line-height:1.5">${g.description}</div>
        </div>
      </div>
      <div style="display:flex;gap:14px;font-size:12px;color:var(--text-secondary);padding:8px 0;border-top:1px solid var(--border);border-bottom:1px solid var(--border)">
        <div><span style="color:${hasData ? 'var(--success)' : 'var(--text-muted)'};font-weight:600">${g.count}</span> file</div>
        <div>${g.size_kb} KB</div>
        <div>Terlama: ${fmtDate(g.oldest)}</div>
      </div>
      <button class="btn btn-secondary btn-sm" style="align-self:flex-start" ${hasData ? '' : 'disabled'}
              onclick="flushCacheGroup('${key}', '${g.label.replace(/'/g, "\\'")}')">
        Bersihkan (${g.count})
      </button>
    </div>`;
  }).join('');
}

async function loadCacheStatus() {
  try {
    const res = await fetch('/dashboard/api/cache.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'status' })
    });
    const data = await res.json();
    if (data.success) {
      renderCacheGrid(data.groups);
    } else {
      document.getElementById('cacheGrid').innerHTML =
        `<div class="card" style="padding:20px;color:var(--danger)">Gagal memuat status: ${data.error || ''}</div>`;
    }
  } catch (e) {
    document.getElementById('cacheGrid').innerHTML =
      '<div class="card" style="padding:20px;color:var(--danger)">Gagal menghubungi server.</div>';
  }
}

function flushCacheGroup(group, label) {
  const msg = group === '*'
    ? 'Hapus SEMUA cache situs? Halaman publik & admin akan mengambil data terbaru pada kunjungan berikutnya.'
    : `Hapus cache "${label}"? Data akan diambil ulang pada kunjungan berikutnya.`;

  confirmDialog(group === '*' ? 'Bersihkan Semua Cache' : `Bersihkan ${label}`, msg, async () => {
    try {
      const res = await fetch('/dashboard/api/cache.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'flush', group })
      });
      const data = await res.json();
      if (data.success) {
        toast('Cache Dihapus', data.message, 'success');
        loadCacheStatus();
      } else {
        toast('Error', data.error || 'Gagal menghapus cache', 'error');
      }
    } catch (e) {
      toast('Error', 'Gagal menghubungi server', 'error');
    }
  });
}

document.addEventListener('DOMContentLoaded', loadCacheStatus);
</script>

<?php adminFooter(); ?>
