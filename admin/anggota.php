<?php
require_once '../includes/auth.php';
requireAdmin();
$db = getDB();

// Toggle status
if (isset($_GET['toggle']) && is_numeric($_GET['toggle'])) {
    $id = (int)$_GET['toggle'];
    $db->query("UPDATE users SET status = IF(status='aktif','nonaktif','aktif') WHERE id=$id AND role='user'");
    setFlash('success', '🎀 Status anggota berhasil diperbarui!');
    header('Location: anggota.php'); exit;
}

// Reset password
if (isset($_GET['reset_pw']) && is_numeric($_GET['reset_pw'])) {
    $id = (int)$_GET['reset_pw'];
    $hash = password_hash('password123', PASSWORD_DEFAULT);
    $db->query("UPDATE users SET password='$hash' WHERE id=$id");
    setFlash('info', '🔑 Password direset menjadi: password123');
    header('Location: anggota.php'); exit;
}

// Tambah anggota
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama  = clean($_POST['nama'] ?? '');
    $email = clean($_POST['email'] ?? '');
    $no_hp = clean($_POST['no_hp'] ?? '');
    $alamat = clean($_POST['alamat'] ?? '');

    $check = $db->prepare("SELECT id FROM users WHERE email=?");
    $check->bind_param('s', $email);
    $check->execute();
    if ($check->get_result()->num_rows > 0) {
        setFlash('danger', '🍎 Email sudah terdaftar.');
    } elseif (empty($nama) || empty($email)) {
        setFlash('danger', '🍎 Nama dan email wajib diisi.');
    } else {
        $hash = password_hash('password123', PASSWORD_DEFAULT);
        $stmt = $db->prepare("INSERT INTO users (nama,email,password,no_hp,alamat,role) VALUES (?,?,?,?,?,'user')");
        $stmt->bind_param('sssss', $nama,$email,$hash,$no_hp,$alamat);
        $stmt->execute();
        setFlash('success', "🌸 Anggota $nama berhasil ditambahkan!");
    }
    header('Location: anggota.php'); exit;
}

$search = clean($_GET['q'] ?? '');
$status_filter = clean($_GET['status'] ?? '');
$where = "WHERE role='user'";
if ($search) $where .= " AND (nama LIKE '%$search%' OR email LIKE '%$search%' OR no_hp LIKE '%$search%')";
if ($status_filter) $where .= " AND status='$status_filter'";

$per_page = 12;
$page = max(1, (int)($_GET['page'] ?? 1));
$offset = ($page - 1) * $per_page;
$total = $db->query("SELECT COUNT(*) c FROM users $where")->fetch_assoc()['c'];
$total_pages = ceil($total / $per_page);

$members = $db->query("SELECT u.*, 
    (SELECT COUNT(*) FROM peminjaman WHERE user_id=u.id) as total_pinjam,
    (SELECT COUNT(*) FROM peminjaman WHERE user_id=u.id AND status IN ('dipinjam','terlambat')) as aktif_pinjam
    FROM users u $where ORDER BY u.created_at DESC LIMIT $per_page OFFSET $offset");

$page_title = 'Kelola Anggota';
$base = '../';
include '../includes/header.php';
?>

<style>
    .avatar-circle {
        width: 38px;
        height: 38px;
        background: var(--hk-pink-light);
        border: 2px solid var(--hk-pink);
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 800;
        color: var(--hk-pink-dark);
        font-size: 1rem;
        flex-shrink: 0;
    }
    .status-active { background: #E1F9EB; color: #27AE60; }
    .status-inactive { background: #FFE6E6; color: #FF4D4D; }
</style>

<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;">
    <div>
        <h2 style="font-family:'Quicksand', sans-serif; color: var(--hk-pink-dark); font-weight: 800; margin: 0;">👥 Manajemen Anggota</h2>
        <p style="color:var(--hk-pink-dark); font-weight: 600; font-size:.85rem">🐾 Ada <?= number_format($total) ?> sahabat terdaftar</p>
    </div>
    <button class="btn btn-primary" style="border-radius: 20px;" onclick="document.getElementById('modal-anggota').style.display='block'">
        ✨ + Tambah Sahabat Baru
    </button>
</div>

<div class="card" style="padding:16px 20px; margin-bottom: 25px; border: 2px solid var(--hk-pink-light)">
    <form method="GET" style="display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end">
        <div class="search-input-wrap" style="flex:1;min-width:200px">
            <span class="search-icon">🔍</span>
            <input type="text" name="q" placeholder="Cari nama, email, atau no. HP..." value="<?= htmlspecialchars($search) ?>" style="border-radius: 15px">
        </div>
        <select name="status" style="width:160px; border-radius: 15px">
            <option value="">🎀 Semua Status</option>
            <option value="aktif" <?= $status_filter==='aktif'?'selected':'' ?>>Aktif</option>
            <option value="nonaktif" <?= $status_filter==='nonaktif'?'selected':'' ?>>Nonaktif</option>
        </select>
        <button type="submit" class="btn btn-gold" style="border-radius: 15px">Filter 🐾</button>
        <a href="anggota.php" class="btn btn-secondary" style="border-radius: 15px">Reset</a>
    </form>
</div>

<div class="card" style="border-radius: 25px; border: 3px solid var(--hk-pink-light)">
    <div class="table-responsive">
        <table>
            <thead>
                <tr>
                    <th style="padding: 15px">#</th>
                    <th>Identitas Anggota</th>
                    <th>Kontak</th>
                    <th>Riwayat</th>
                    <th>Aktif</th>
                    <th>Bergabung</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($members->num_rows === 0): ?>
            <tr><td colspan="8"><div class="empty-state"><div class="empty-icon">👥</div><p>Belum ada sahabat yang ditemukan...</p></div></td></tr>
            <?php else: $no = $offset + 1; while ($row = $members->fetch_assoc()): ?>
            <tr style="border-bottom: 1px solid #FFE4E1">
                <td style="padding: 15px"><?= $no++ ?></td>
                <td>
                    <div style="display:flex;align-items:center;gap:12px">
                        <div class="avatar-circle">
                            <?= strtoupper(substr($row['nama'],0,1)) ?>
                        </div>
                        <div>
                            <div style="font-weight:700; color: var(--hk-pink-dark); font-size: 0.9rem"><?= htmlspecialchars($row['nama']) ?></div>
                            <div style="font-size:.75rem;color:#888"><?= htmlspecialchars($row['email']) ?></div>
                        </div>
                    </div>
                </td>
                <td style="font-size: .85rem; font-weight: 600; color: #555"><?= htmlspecialchars($row['no_hp'] ?: '-') ?></td>
                <td><span class="badge" style="background: #F0F8FF; color: #2563EB; font-weight: 800"><?= $row['total_pinjam'] ?></span></td>
                <td>
                    <?php if ($row['aktif_pinjam'] > 0): ?>
                    <span class="badge" style="background: #FFF5E6; color: #D97706; font-weight: 800"><?= $row['aktif_pinjam'] ?> buku</span>
                    <?php else: ?><span style="color:#DDD">—</span><?php endif; ?>
                </td>
                <td style="font-size:.78rem; font-weight: 600"><?= formatTanggal(substr($row['created_at'],0,10)) ?></td>
                <td>
                    <span class="status-pill <?= $row['status']==='aktif' ? 'status-active' : 'status-inactive' ?>" style="padding: 4px 10px; border-radius: 10px; font-size: 0.75rem; font-weight: 800;">
                        <?= strtoupper($row['status']) ?>
                    </span>
                </td>
                <td>
                    <div style="display:flex; gap: 8px">
                        <a href="?toggle=<?= $row['id'] ?>" class="btn btn-sm" style="background: <?= $row['status']==='aktif' ? '#FFE6E6' : '#E1F9EB' ?>; color: <?= $row['status']==='aktif' ? '#FF4D4D' : '#27AE60' ?>; border-radius: 10px; font-weight: bold"
                           onclick="return confirm('Ubah status akses sahabat ini?')">
                            <?= $row['status']==='aktif' ? '🔒 Banned' : '🔓 Unban' ?>
                        </a>
                        <a href="?reset_pw=<?= $row['id'] ?>" class="btn btn-sm" style="background: #F3F4F6; color: #374151; border-radius: 10px" title="Reset Password"
                           onclick="return confirm('Kembalikan password ke default?')">🔑</a>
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
        <a href="?page=<?= $i ?>&q=<?= urlencode($search) ?>&status=<?= $status_filter ?>" class="page-link <?= $i==$page?'active':'' ?>"><?= $i ?></a>
        <?php endfor; ?>
    </div>
    <?php endif; ?>
</div>

<div id="modal-anggota" style="display:none;position:fixed;inset:0;background:rgba(255, 183, 213, 0.4); backdrop-filter: blur(4px); z-index:200; padding:24px">
    <div style="background:#fff;border-radius:30px;max-width:500px;margin:0 auto;padding:32px; border: 4px solid var(--hk-pink); box-shadow: 0 20px 60px rgba(0,0,0,0.1)">
        <div style="display:flex;justify-content:space-between;margin-bottom:24px;border-bottom:3px dashed var(--hk-pink-light);padding-bottom:16px">
            <h3 style="font-family:'Quicksand',serif;font-size:1.4rem;color:var(--hk-pink-dark); font-weight: 800">🌸 Daftarkan Sahabat Baru</h3>
            <button onclick="document.getElementById('modal-anggota').style.display='none'" style="background:var(--hk-pink-light);border:none;border-radius:12px;padding:8px 15px;cursor:pointer; font-weight: bold; color: var(--hk-pink-dark)">✕</button>
        </div>
        
        <form method="POST">
            <div class="form-group">
                <label style="color: var(--hk-pink-dark); font-weight: 700">🎀 Nama Lengkap *</label>
                <input type="text" name="nama" required style="border-radius: 12px">
            </div>
            <div class="form-group">
                <label style="color: var(--hk-pink-dark); font-weight: 700">✉️ Alamat Email *</label>
                <input type="email" name="email" required style="border-radius: 12px">
            </div>
            <div class="form-group">
                <label style="color: var(--hk-pink-dark); font-weight: 700">📱 No. WhatsApp</label>
                <input type="text" name="no_hp" style="border-radius: 12px">
            </div>
            <div class="form-group">
                <label style="color: var(--hk-pink-dark); font-weight: 700">🏠 Alamat Tinggal</label>
                <textarea name="alamat" rows="2" style="border-radius: 12px"></textarea>
            </div>
            
            <div style="background: #FFF5F8; padding: 12px; border-radius: 15px; border: 1px solid var(--hk-pink-light); margin-bottom: 20px">
                <p style="font-size:.75rem; color:var(--hk-pink-dark); margin: 0; font-weight: 600">
                    💡 Tips: Password awal mereka adalah <strong>password123</strong>. Ingatkan mereka untuk segera menggantinya ya!
                </p>
            </div>
            
            <div style="display:flex;gap:12px;justify-content:flex-end">
                <button type="button" onclick="document.getElementById('modal-anggota').style.display='none'" class="btn btn-secondary" style="border-radius: 15px">Batal</button>
                <button type="submit" class="btn btn-primary" style="border-radius: 15px; padding: 10px 25px">+ Daftarkan Sahabat</button>
            </div>
        </form>
    </div>
</div>

<?php include '../includes/footer.php'; ?>