<?php
require_once '../includes/auth.php';
requireAdmin();
$db = getDB();

// --- LOGIC PHP (Update Status, Approve, Reject, Kembali, Tambah Manual) ---
// Bagian logika tetap dipertahankan agar fungsi sistem berjalan normal.

// Update terlambat otomatis
$db->query("UPDATE peminjaman SET status='terlambat' WHERE status='dipinjam' AND tanggal_kembali_rencana < CURDATE()");

// Approve peminjaman
if (isset($_GET['approve']) && is_numeric($_GET['approve'])) {
    $id = (int)$_GET['approve'];
    $pinjam = $db->query("SELECT * FROM peminjaman WHERE id=$id AND status='menunggu'")->fetch_assoc();
    if ($pinjam) {
        $stok = $db->query("SELECT stok_tersedia FROM buku WHERE id={$pinjam['buku_id']}")->fetch_assoc()['stok_tersedia'];
        if ($stok > 0) {
            $db->query("UPDATE peminjaman SET status='dipinjam', admin_id={$_SESSION['user_id']} WHERE id=$id");
            $db->query("UPDATE buku SET stok_tersedia=stok_tersedia-1 WHERE id={$pinjam['buku_id']}");
            
            $pesan = "🎀 Wah, peminjaman buku Anda telah disetujui! Silakan ambil bukunya di perpustakaan ya.";
            $db->query("INSERT INTO notifikasi (user_id, judul, pesan, tipe) VALUES ({$pinjam['user_id']}, 'Peminjaman Disetujui', '$pesan', 'success')");
            setFlash('success', '🎀 Peminjaman berhasil disetujui!');
        } else {
            setFlash('danger', '🍎 Oops, stok buku ternyata sedang kosong.');
        }
    }
    header('Location: peminjaman.php'); exit;
}

// Reject peminjaman
if (isset($_GET['reject']) && is_numeric($_GET['reject'])) {
    $id = (int)$_GET['reject'];
    $pinjam = $db->query("SELECT * FROM peminjaman WHERE id=$id AND status='menunggu'")->fetch_assoc();
    if ($pinjam) {
        $db->query("UPDATE peminjaman SET status='ditolak', admin_id={$_SESSION['user_id']} WHERE id=$id");
        $pesan = "🍎 Maaf, permintaan peminjaman buku Anda belum bisa kami setujui saat ini.";
        $db->query("INSERT INTO notifikasi (user_id, judul, pesan, tipe) VALUES ({$pinjam['user_id']}, 'Peminjaman Ditolak', '$pesan', 'danger')");
        setFlash('warning', 'Peminjaman telah ditolak.');
    }
    header('Location: peminjaman.php'); exit;
}

// Kembalikan buku
if (isset($_GET['kembali']) && is_numeric($_GET['kembali'])) {
    $id = (int)$_GET['kembali'];
    $pinjam = $db->query("SELECT * FROM peminjaman WHERE id=$id AND status IN ('dipinjam','terlambat')")->fetch_assoc();
    if ($pinjam) {
        $denda = hitungDenda($pinjam['tanggal_kembali_rencana']);
        $today = date('Y-m-d');
        $db->query("UPDATE peminjaman SET status='dikembalikan', tanggal_kembali_aktual='$today', denda=$denda WHERE id=$id");
        $db->query("UPDATE buku SET stok_tersedia=stok_tersedia+1 WHERE id={$pinjam['buku_id']}");
        
        $msg = $denda > 0 ? "Buku sudah kembali. Ada denda: " . formatRupiah($denda) : "Yeay! Buku kembali tepat waktu.";
        $tipe = $denda > 0 ? 'warning' : 'success';
        $db->query("INSERT INTO notifikasi (user_id, judul, pesan, tipe) VALUES ({$pinjam['user_id']}, 'Buku Dikembalikan', '$msg', '$tipe')");
        setFlash('success', '✨ Buku berhasil dikembalikan! ' . ($denda > 0 ? 'Denda: ' . formatRupiah($denda) : ''));
    }
    header('Location: peminjaman.php'); exit;
}

// Tambah manual
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'tambah') {
    $user_id    = (int)$_POST['user_id'];
    $buku_id    = (int)$_POST['buku_id'];
    $tgl_pinjam = clean($_POST['tanggal_pinjam'] ?? date('Y-m-d'));
    $tgl_kembali = clean($_POST['tanggal_kembali_rencana'] ?? '');
    $catatan    = clean($_POST['catatan'] ?? '');

    $stok = $db->query("SELECT stok_tersedia FROM buku WHERE id=$buku_id")->fetch_assoc()['stok_tersedia'] ?? 0;
    if ($stok < 1) {
        setFlash('danger', '🍎 Stok buku tidak tersedia.');
    } elseif (empty($tgl_kembali)) {
        setFlash('danger', '🍎 Tanggal kembali wajib diisi.');
    } else {
        $kode = generateKodePinjam();
        $stmt = $db->prepare("INSERT INTO peminjaman (kode_pinjam,user_id,buku_id,tanggal_pinjam,tanggal_kembali_rencana,status,catatan,admin_id) VALUES (?,?,?,?,?,'dipinjam',?,?)");
        $stmt->bind_param('siisssi', $kode,$user_id,$buku_id,$tgl_pinjam,$tgl_kembali,$catatan,$_SESSION['user_id']);
        $stmt->execute();
        $db->query("UPDATE buku SET stok_tersedia=stok_tersedia-1 WHERE id=$buku_id");
        
        setFlash('success', "🌸 Peminjaman manual berhasil dicatat. Kode: $kode");
    }
    header('Location: peminjaman.php'); exit;
}

// Data Fetching
$filter = clean($_GET['filter'] ?? 'semua');
$search = clean($_GET['q'] ?? '');
$where = "WHERE 1=1";
if ($filter !== 'semua') $where .= " AND p.status='$filter'";
if ($search) $where .= " AND (u.nama LIKE '%$search%' OR b.judul LIKE '%$search%' OR p.kode_pinjam LIKE '%$search%')";

$per_page = 12;
$page = max(1, (int)($_GET['page'] ?? 1));
$offset = ($page - 1) * $per_page;
$total = $db->query("SELECT COUNT(*) c FROM peminjaman p JOIN users u ON p.user_id=u.id JOIN buku b ON p.buku_id=b.id $where")->fetch_assoc()['c'];
$total_pages = ceil($total / $per_page);

$loans = $db->query("SELECT p.*,u.nama as nama_user,b.judul as judul_buku,b.pengarang FROM peminjaman p JOIN users u ON p.user_id=u.id JOIN buku b ON p.buku_id=b.id $where ORDER BY p.created_at DESC LIMIT $per_page OFFSET $offset");

$users  = $db->query("SELECT id,nama FROM users WHERE role='user' AND status='aktif' ORDER BY nama");
$books  = $db->query("SELECT id,judul,stok_tersedia FROM buku ORDER BY judul");

$status_opts = ['semua','menunggu','dipinjam','dikembalikan','terlambat','ditolak'];
$page_title = 'Kelola Peminjaman';
$base = '../';
include '../includes/header.php';
?>

<style>
    .hk-tabs { display:flex; gap:8px; margin-bottom:20px; flex-wrap:wrap; }
    .hk-tabs .btn { border-radius: 20px; font-weight: 700; padding: 8px 16px; border: 2px solid var(--hk-pink-light); }
    .hk-tabs .btn-active { background: var(--hk-pink) !important; color: white !important; border-color: var(--hk-pink) !important; box-shadow: 0 4px 0 #D87093; }
    
    .table th { background: var(--hk-pink-light); color: var(--hk-pink-dark); text-transform: uppercase; font-size: 0.75rem; letter-spacing: 1px; }
    .table td { vertical-align: middle; }
    
    .status-pill { padding: 4px 12px; border-radius: 12px; font-size: 0.75rem; font-weight: 800; display: inline-block; }
    
    .code-badge { font-family: 'Courier New', Courier, monospace; background: #FFF0F5; color: #DB7093; padding: 3px 8px; border-radius: 6px; border: 1px dashed #FFB7D5; font-weight: bold; }
    
    .btn-action { width: 32px; height: 32px; display: inline-flex; align-items: center; justify-content: center; border-radius: 8px; transition: 0.2s; }
    .btn-action:hover { transform: scale(1.1); }
</style>

<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;">
    <div>
        <h2 style="font-family:'Quicksand', sans-serif; color: var(--hk-pink-dark); font-weight: 800; margin: 0;">📋 Daftar Pinjaman</h2>
        <p style="color:var(--hk-pink-dark); font-size:.85rem; font-weight: 600;">🐾 Ditemukan <?= number_format($total) ?> riwayat aktivitas</p>
    </div>
    <button class="btn btn-primary" style="border-radius: 20px; padding: 10px 20px" onclick="document.getElementById('modal-tambah').style.display='block'">
        ✨ + Catat Pinjaman Baru
    </button>
</div>

<div class="hk-tabs">
    <?php foreach ($status_opts as $s): ?>
    <a href="?filter=<?= $s ?>&q=<?= urlencode($search) ?>"
       class="btn <?= $filter===$s ? 'btn-active' : 'btn-secondary' ?>">
        <?= $s === 'semua' ? '🌟 ' : '' ?><?= ucfirst($s) ?>
    </a>
    <?php endforeach; ?>
</div>

<div class="card" style="padding:15px; margin-bottom: 25px; border: 2px solid var(--hk-pink-light)">
    <form method="GET" style="display:flex;gap:10px">
        <input type="hidden" name="filter" value="<?= $filter ?>">
        <div class="search-input-wrap" style="flex:1">
            <span class="search-icon">🔍</span>
            <input type="text" name="q" placeholder="Cari nama anggota, judul buku, atau kode pinjam..." value="<?= htmlspecialchars($search) ?>" style="border-radius: 15px">
        </div>
        <button type="submit" class="btn btn-gold" style="border-radius: 15px">Cari 🐾</button>
        <a href="peminjaman.php" class="btn btn-secondary" style="border-radius: 15px">Reset</a>
    </form>
</div>

<div class="card" style="border-radius: 20px; overflow: hidden; border: 3px solid var(--hk-pink-light)">
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Anggota</th>
                    <th>Info Buku</th>
                    <th>Pinjam</th>
                    <th>Kembali</th>
                    <th>Denda</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($loans->num_rows === 0): ?>
            <tr><td colspan="8"><div class="empty-state"><div class="empty-icon">🍎</div><p>Wah, belum ada data peminjaman nih.</p></div></td></tr>
            <?php else: while ($row = $loans->fetch_assoc()):
                $denda = ($row['status'] === 'dipinjam' || $row['status'] === 'terlambat') ? hitungDenda($row['tanggal_kembali_rencana']) : $row['denda'];
            ?>
            <tr style="border-bottom: 1px solid #FFE4E1">
                <td><span class="code-badge"><?= $row['kode_pinjam'] ?></span></td>
                <td>
                    <div style="font-weight:700; color: #555"><?= htmlspecialchars($row['nama_user']) ?></div>
                </td>
                <td>
                    <div style="font-size:.82rem; font-weight:700; color: var(--hk-pink-dark);"><?= htmlspecialchars($row['judul_buku']) ?></div>
                    <div style="font-size:.7rem; color:#999"><?= htmlspecialchars($row['pengarang']) ?></div>
                </td>
                <td style="font-size:.8rem; font-weight: 600"><?= formatTanggal($row['tanggal_pinjam']) ?></td>
                <td style="font-size:.8rem">
                    <div style="font-weight: 600"><?= formatTanggal($row['tanggal_kembali_rencana']) ?></div>
                    <?php if ($row['tanggal_kembali_aktual']): ?>
                    <div style="font-size:.7rem;color:#27AE60; font-weight: bold">✓ <?= formatTanggal($row['tanggal_kembali_aktual']) ?></div>
                    <?php endif; ?>
                </td>
                <td style="font-weight:800; color:<?= $denda>0?'#FF4D4D':'#27AE60' ?>">
                    <?= $denda > 0 ? formatRupiah($denda) : '<span style="opacity: 0.3">-</span>' ?>
                </td>
                <td><span class="badge badge-<?= $row['status'] ?>"><?= ucfirst($row['status']) ?></span></td>
                <td>
                    <div style="display:flex; gap: 5px">
                        <?php if ($row['status'] === 'menunggu'): ?>
                        <a href="?approve=<?= $row['id'] ?>" class="btn-action" style="background:#E1F9EB; color:#27AE60" title="Setujui" onclick="return confirm('Setujui peminjaman ini?')">✓</a>
                        <a href="?reject=<?= $row['id'] ?>"  class="btn-action" style="background:#FFE6E6; color:#FF4D4D" title="Tolak" onclick="return confirm('Tolak peminjaman ini?')">✗</a>
                        <?php elseif (in_array($row['status'], ['dipinjam','terlambat'])): ?>
                        <a href="?kembali=<?= $row['id'] ?>" class="btn btn-sm btn-gold" style="font-size: 0.7rem; border-radius: 10px" onclick="return confirm('Tandai buku ini sudah dikembalikan?')">📥 Kembalikan</a>
                        <?php else: ?>
                        <span style="color:#DDD">—</span>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
            <?php endwhile; endif; ?>
            </tbody>
        </table>
    </div>
    
    <?php if ($total_pages > 1): ?>
    <div class="pagination" style="padding: 20px">
        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
        <a href="?filter=<?= $filter ?>&q=<?= urlencode($search) ?>&page=<?= $i ?>" class="page-link <?= $i==$page?'active':'' ?>"><?= $i ?></a>
        <?php endfor; ?>
    </div>
    <?php endif; ?>
</div>

<div id="modal-tambah" style="display:none;position:fixed;inset:0;background:rgba(255, 183, 213, 0.4); backdrop-filter: blur(4px); z-index:200;overflow-y:auto;padding:24px">
    <div style="background:#fff;border-radius:25px;max-width:560px;margin:0 auto;padding:30px; border: 4px solid var(--hk-pink); box-shadow: 0 20px 50px rgba(216, 112, 147, 0.2)">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;border-bottom:2px dashed var(--hk-pink-light);padding-bottom:15px">
            <h3 style="font-family:'Quicksand',sans-serif; color:var(--hk-pink-dark); font-weight: 800">🌸 Catat Pinjaman Manual</h3>
            <button onclick="document.getElementById('modal-tambah').style.display='none'" style="background:var(--hk-pink-light);border:none;border-radius:10px;padding:8px 12px;cursor:pointer; color: var(--hk-pink-dark); font-weight: bold">✕</button>
        </div>
        
        <form method="POST">
            <input type="hidden" name="action" value="tambah">
            
            <div class="form-group">
                <label style="color: var(--hk-pink-dark); font-weight: 700">🐱 Nama Anggota *</label>
                <select name="user_id" required style="border-radius: 12px">
                    <option value="">-- Pilih Anggota --</option>
                    <?php $users->data_seek(0); while ($u = $users->fetch_assoc()): ?>
                    <option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['nama']) ?></option>
                    <?php endwhile; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label style="color: var(--hk-pink-dark); font-weight: 700">📖 Pilih Buku *</label>
                <select name="buku_id" required style="border-radius: 12px">
                    <option value="">-- Pilih Buku --</option>
                    <?php $books->data_seek(0); while ($b = $books->fetch_assoc()): ?>
                    <option value="<?= $b['id'] ?>" <?= $b['stok_tersedia']<1?'disabled':'' ?>>
                        <?= htmlspecialchars($b['judul']) ?> (Tersedia: <?= $b['stok_tersedia'] ?>)
                    </option>
                    <?php endwhile; ?>
                </select>
            </div>
            
            <div class="form-grid">
                <div class="form-group">
                    <label style="color: var(--hk-pink-dark); font-weight: 700">📅 Tgl Pinjam</label>
                    <input type="date" name="tanggal_pinjam" value="<?= date('Y-m-d') ?>" required style="border-radius: 12px">
                </div>
                <div class="form-group">
                    <label style="color: var(--hk-pink-dark); font-weight: 700">📅 Rencana Kembali</label>
                    <input type="date" name="tanggal_kembali_rencana" value="<?= date('Y-m-d', strtotime('+7 days')) ?>" required style="border-radius: 12px">
                </div>
            </div>
            
            <div class="form-group">
                <label style="color: var(--hk-pink-dark); font-weight: 700">📝 Catatan Petugas</label>
                <textarea name="catatan" placeholder="Catatan opsional (cth: Kondisi buku agak lecek)..." style="border-radius: 12px"></textarea>
            </div>
            
            <div style="display:flex;gap:10px;justify-content:flex-end; margin-top: 15px">
                <button type="button" onclick="document.getElementById('modal-tambah').style.display='none'" class="btn btn-secondary" style="border-radius: 15px">Batal</button>
                <button type="submit" class="btn btn-primary" style="border-radius: 15px; padding: 10px 25px">💾 Simpan Data</button>
            </div>
        </form>
    </div>
</div>

<?php include '../includes/footer.php'; ?>