<?php
require_once '../includes/auth.php';
requireAdmin();
$db = getDB();

// Statistik
$stats = [];
$stats['total_buku']     = $db->query("SELECT COUNT(*) c FROM buku")->fetch_assoc()['c'];
$stats['total_anggota']  = $db->query("SELECT COUNT(*) c FROM users WHERE role='user'")->fetch_assoc()['c'];
$stats['dipinjam']       = $db->query("SELECT COUNT(*) c FROM peminjaman WHERE status='dipinjam'")->fetch_assoc()['c'];
$stats['menunggu']       = $db->query("SELECT COUNT(*) c FROM peminjaman WHERE status='menunggu'")->fetch_assoc()['c'];
$stats['terlambat']      = $db->query("SELECT COUNT(*) c FROM peminjaman WHERE status='terlambat'")->fetch_assoc()['c'];
$stats['dikembalikan']   = $db->query("SELECT COUNT(*) c FROM peminjaman WHERE status='dikembalikan'")->fetch_assoc()['c'];

// Peminjaman terbaru
$recent_loans = $db->query("
    SELECT p.*, u.nama as nama_user, b.judul as judul_buku, b.pengarang
    FROM peminjaman p
    JOIN users u ON p.user_id = u.id
    JOIN buku b ON p.buku_id = b.id
    ORDER BY p.created_at DESC
    LIMIT 8
");

// Permintaan pending
$pending = $db->query("
    SELECT p.*, u.nama as nama_user, b.judul as judul_buku
    FROM peminjaman p
    JOIN users u ON p.user_id = u.id
    JOIN buku b ON p.buku_id = b.id
    WHERE p.status = 'menunggu'
    ORDER BY p.created_at ASC
");

// Buku populer
$popular = $db->query("
    SELECT b.judul, b.pengarang, COUNT(p.id) as total_pinjam, b.stok_tersedia
    FROM buku b
    LEFT JOIN peminjaman p ON b.id = p.buku_id
    GROUP BY b.id
    ORDER BY total_pinjam DESC
    LIMIT 5
");

// Update status terlambat otomatis
$db->query("UPDATE peminjaman SET status='terlambat' 
    WHERE status='dipinjam' AND tanggal_kembali_rencana < CURDATE()");

$page_title = 'Dashboard Admin';
$base = '../';
include '../includes/header.php';
?>

<!-- STATS -->
<div class="stats-grid">
    <div class="stat-card blue">
        <div class="stat-icon">📚</div>
        <div>
            <div class="stat-label">Total Buku</div>
            <div class="stat-value"><?= number_format($stats['total_buku']) ?></div>
        </div>
    </div>
    <div class="stat-card green">
        <div class="stat-icon">👥</div>
        <div>
            <div class="stat-label">Anggota</div>
            <div class="stat-value"><?= number_format($stats['total_anggota']) ?></div>
        </div>
    </div>
    <div class="stat-card gold">
        <div class="stat-icon">📖</div>
        <div>
            <div class="stat-label">Sedang Dipinjam</div>
            <div class="stat-value"><?= number_format($stats['dipinjam']) ?></div>
        </div>
    </div>
    <div class="stat-card orange">
        <div class="stat-icon">⏳</div>
        <div>
            <div class="stat-label">Menunggu Konfirmasi</div>
            <div class="stat-value"><?= number_format($stats['menunggu']) ?></div>
        </div>
    </div>
    <div class="stat-card red">
        <div class="stat-icon">⚠️</div>
        <div>
            <div class="stat-label">Terlambat</div>
            <div class="stat-value"><?= number_format($stats['terlambat']) ?></div>
        </div>
    </div>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:24px">

<!-- Permintaan Peminjaman -->
<div class="card">
    <div class="card-header">
        <h3 class="card-title">⏳ Permintaan Menunggu</h3>
        <a href="peminjaman.php?filter=menunggu" class="btn btn-sm btn-secondary">Lihat Semua</a>
    </div>
    <?php if ($pending->num_rows > 0): ?>
    <div class="table-responsive">
        <table>
            <thead><tr><th>Anggota</th><th>Buku</th><th>Tgl Pinjam</th><th>Aksi</th></tr></thead>
            <tbody>
            <?php while ($row = $pending->fetch_assoc()): ?>
            <tr>
                <td><strong><?= htmlspecialchars($row['nama_user']) ?></strong></td>
                <td style="max-width:140px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="<?= htmlspecialchars($row['judul_buku']) ?>">
                    <?= htmlspecialchars($row['judul_buku']) ?>
                </td>
                <td><?= formatTanggal($row['tanggal_pinjam']) ?></td>
                <td>
                    <a href="peminjaman.php?approve=<?= $row['id'] ?>&token=<?= md5($row['id'].$_SESSION['user_id']) ?>"
                       class="btn btn-sm btn-success" onclick="return confirm('Setujui peminjaman ini?')">✓</a>
                    <a href="peminjaman.php?reject=<?= $row['id'] ?>&token=<?= md5($row['id'].$_SESSION['user_id']) ?>"
                       class="btn btn-sm btn-danger" onclick="return confirm('Tolak peminjaman ini?')">✗</a>
                </td>
            </tr>
            <?php endwhile; ?>
            </tbody>
        </table>
    </div>
    <?php else: ?>
    <div class="empty-state"><div class="empty-icon">✅</div><p>Tidak ada permintaan menunggu</p></div>
    <?php endif; ?>
</div>

<!-- Buku Populer -->
<div class="card">
    <div class="card-header">
        <h3 class="card-title">🔥 Buku Terpopuler</h3>
        <a href="buku.php" class="btn btn-sm btn-secondary">Kelola Buku</a>
    </div>
    <div class="table-responsive">
        <table>
            <thead><tr><th>#</th><th>Buku</th><th>Dipinjam</th><th>Tersedia</th></tr></thead>
            <tbody>
            <?php $i = 1; while ($row = $popular->fetch_assoc()): ?>
            <tr>
                <td><strong><?= $i++ ?></strong></td>
                <td>
                    <div style="font-weight:600;font-size:.82rem"><?= htmlspecialchars($row['judul']) ?></div>
                    <div style="font-size:.72rem;color:var(--brown-pale)"><?= htmlspecialchars($row['pengarang']) ?></div>
                </td>
                <td><span class="badge badge-dipinjam"><?= $row['total_pinjam'] ?>×</span></td>
                <td>
                    <span style="color:<?= $row['stok_tersedia'] > 0 ? 'var(--green)' : 'var(--red)' ?>;font-weight:700">
                        <?= $row['stok_tersedia'] ?>
                    </span>
                </td>
            </tr>
            <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</div>
</div>

<!-- Aktivitas Terbaru -->
<div class="card">
    <div class="card-header">
        <h3 class="card-title">📋 Aktivitas Peminjaman Terbaru</h3>
        <a href="peminjaman.php" class="btn btn-sm btn-secondary">Lihat Semua</a>
    </div>
    <div class="table-responsive">
        <table>
            <thead><tr><th>Kode</th><th>Anggota</th><th>Buku</th><th>Pinjam</th><th>Kembali</th><th>Status</th></tr></thead>
            <tbody>
            <?php while ($row = $recent_loans->fetch_assoc()): ?>
            <tr>
                <td><code style="font-size:.75rem;background:var(--cream);padding:2px 6px;border-radius:4px"><?= $row['kode_pinjam'] ?></code></td>
                <td><?= htmlspecialchars($row['nama_user']) ?></td>
                <td style="max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
                    <?= htmlspecialchars($row['judul_buku']) ?>
                </td>
                <td><?= formatTanggal($row['tanggal_pinjam']) ?></td>
                <td><?= formatTanggal($row['tanggal_kembali_rencana']) ?></td>
                <td><span class="badge badge-<?= $row['status'] ?>"><?= ucfirst($row['status']) ?></span></td>
            </tr>
            <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
