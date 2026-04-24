<?php
require_once '../includes/auth.php';
requireUser();
$db = getDB();
$uid = (int)$_SESSION['user_id'];
$user = getCurrentUser();

// Update profil
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_profil') {
    $nama   = clean($_POST['nama'] ?? '');
    $no_hp  = clean($_POST['no_hp'] ?? '');
    $alamat = clean($_POST['alamat'] ?? '');

    if (empty($nama)) {
        setFlash('danger', 'Nama tidak boleh kosong.');
    } else {
        $stmt = $db->prepare("UPDATE users SET nama=?, no_hp=?, alamat=? WHERE id=?");
        $stmt->bind_param('sssi', $nama, $no_hp, $alamat, $uid);
        $stmt->execute();
        $_SESSION['nama'] = $nama;
        setFlash('success', 'Profil berhasil diperbarui.');
    }
    header('Location: profil.php'); exit;
}

// Ganti password
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'ganti_password') {
    $lama      = $_POST['password_lama'] ?? '';
    $baru      = $_POST['password_baru'] ?? '';
    $konfirmasi = $_POST['konfirmasi'] ?? '';

    if (!password_verify($lama, $user['password'])) {
        setFlash('danger', 'Password lama tidak sesuai.');
    } elseif (strlen($baru) < 6) {
        setFlash('danger', 'Password baru minimal 6 karakter.');
    } elseif ($baru !== $konfirmasi) {
        setFlash('danger', 'Konfirmasi password tidak cocok.');
    } else {
        $hash = password_hash($baru, PASSWORD_DEFAULT);
        $db->query("UPDATE users SET password='$hash' WHERE id=$uid");
        setFlash('success', 'Password berhasil diganti.');
    }
    header('Location: profil.php'); exit;
}

// Statistik user
$total_pinjam    = $db->query("SELECT COUNT(*) c FROM peminjaman WHERE user_id=$uid")->fetch_assoc()['c'];
$total_selesai   = $db->query("SELECT COUNT(*) c FROM peminjaman WHERE user_id=$uid AND status='dikembalikan'")->fetch_assoc()['c'];
$total_aktif     = $db->query("SELECT COUNT(*) c FROM peminjaman WHERE user_id=$uid AND status IN ('dipinjam','terlambat')")->fetch_assoc()['c'];
$total_denda     = $db->query("SELECT COALESCE(SUM(denda),0) c FROM peminjaman WHERE user_id=$uid AND status='dikembalikan'")->fetch_assoc()['c'];
$total_ulasan    = $db->query("SELECT COUNT(*) c FROM ulasan WHERE user_id=$uid")->fetch_assoc()['c'];

// Buku favorit (paling sering dipinjam kategorinya)
$fav_kategori = $db->query("SELECT k.nama_kategori, COUNT(p.id) as total
    FROM peminjaman p 
    JOIN buku b ON p.buku_id = b.id
    JOIN kategori k ON b.kategori_id = k.id
    WHERE p.user_id = $uid
    GROUP BY k.id ORDER BY total DESC LIMIT 3");

// Riwayat terbaru
$riwayat = $db->query("SELECT p.*, b.judul, b.pengarang FROM peminjaman p JOIN buku b ON p.buku_id=b.id WHERE p.user_id=$uid ORDER BY p.created_at DESC LIMIT 5");

$page_title = 'Profil Saya';
$base = '../';
include '../includes/header.php';
?>

<div style="display:grid;grid-template-columns:1fr 2fr;gap:24px">

<!-- Kartu Profil -->
<div>
    <div class="card" style="text-align:center;padding:32px 24px">
        <div style="width:90px;height:90px;background:linear-gradient(135deg,var(--brown),var(--brown-light));border-radius:24px;display:flex;align-items:center;justify-content:center;font-size:2.5rem;font-weight:900;color:var(--gold);margin:0 auto 16px;font-family:'Playfair Display',serif">
            <?= strtoupper(substr($user['nama'], 0, 1)) ?>
        </div>
        <h2 style="font-family:'Playfair Display',serif;font-size:1.3rem;color:var(--brown);font-weight:900"><?= htmlspecialchars($user['nama']) ?></h2>
        <p style="font-size:.82rem;color:var(--brown-pale);margin-top:4px"><?= htmlspecialchars($user['email']) ?></p>
        <span class="badge badge-aktif" style="margin-top:10px;display:inline-block">● Anggota Aktif</span>

        <div style="border-top:2px solid var(--cream);margin-top:20px;padding-top:20px">
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
                <div style="background:var(--cream);border-radius:12px;padding:14px">
                    <div style="font-size:1.6rem;font-weight:700;color:var(--brown)"><?= $total_pinjam ?></div>
                    <div style="font-size:.7rem;text-transform:uppercase;letter-spacing:.6px;color:var(--brown-pale)">Total Pinjam</div>
                </div>
                <div style="background:var(--cream);border-radius:12px;padding:14px">
                    <div style="font-size:1.6rem;font-weight:700;color:var(--green)"><?= $total_selesai ?></div>
                    <div style="font-size:.7rem;text-transform:uppercase;letter-spacing:.6px;color:var(--brown-pale)">Dikembalikan</div>
                </div>
                <div style="background:var(--cream);border-radius:12px;padding:14px">
                    <div style="font-size:1.6rem;font-weight:700;color:var(--blue)"><?= $total_aktif ?></div>
                    <div style="font-size:.7rem;text-transform:uppercase;letter-spacing:.6px;color:var(--brown-pale)">Aktif</div>
                </div>
                <div style="background:var(--cream);border-radius:12px;padding:14px">
                    <div style="font-size:1.6rem;font-weight:700;color:var(--gold)"><?= $total_ulasan ?></div>
                    <div style="font-size:.7rem;text-transform:uppercase;letter-spacing:.6px;color:var(--brown-pale)">Ulasan</div>
                </div>
            </div>
            <?php if ($total_denda > 0): ?>
            <div style="background:#FEE2E2;border-radius:12px;padding:12px;margin-top:10px">
                <div style="font-size:.7rem;text-transform:uppercase;letter-spacing:.6px;color:#991B1B">Total Denda Dibayar</div>
                <div style="font-size:1.1rem;font-weight:700;color:#991B1B"><?= formatRupiah($total_denda) ?></div>
            </div>
            <?php endif; ?>
        </div>

        <?php if ($fav_kategori->num_rows > 0): ?>
        <div style="border-top:2px solid var(--cream);margin-top:20px;padding-top:16px;text-align:left">
            <div style="font-size:.75rem;text-transform:uppercase;letter-spacing:.8px;color:var(--brown-pale);margin-bottom:10px">📚 Genre Favorit</div>
            <?php while ($k = $fav_kategori->fetch_assoc()): ?>
            <div style="display:flex;justify-content:space-between;align-items:center;padding:6px 0">
                <span style="font-size:.82rem"><?= htmlspecialchars($k['nama_kategori']) ?></span>
                <span class="badge badge-dipinjam"><?= $k['total'] ?>×</span>
            </div>
            <?php endwhile; ?>
        </div>
        <?php endif; ?>

        <div style="margin-top:16px;font-size:.75rem;color:var(--brown-pale)">
            Bergabung: <?= formatTanggal(substr($user['created_at'], 0, 10)) ?>
        </div>
    </div>
</div>

<!-- Form Edit & Riwayat -->
<div>
    <!-- Edit Profil -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">✏️ Edit Profil</h3>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="update_profil">
            <div class="form-grid">
                <div class="form-group">
                    <label>Nama Lengkap *</label>
                    <input type="text" name="nama" value="<?= htmlspecialchars($user['nama']) ?>" required>
                </div>
                <div class="form-group">
                    <label>No. HP</label>
                    <input type="text" name="no_hp" value="<?= htmlspecialchars($user['no_hp'] ?? '') ?>" placeholder="08xxxxxxxxxx">
                </div>
                <div class="form-group full">
                    <label>Alamat</label>
                    <textarea name="alamat" rows="2"><?= htmlspecialchars($user['alamat'] ?? '') ?></textarea>
                </div>
                <div class="form-group" style="margin:0">
                    <label>Email</label>
                    <input type="email" value="<?= htmlspecialchars($user['email']) ?>" disabled style="background:#f0f0f0;cursor:not-allowed;opacity:.7">
                    <small style="color:var(--brown-pale);font-size:.72rem">Email tidak dapat diubah</small>
                </div>
            </div>
            <button type="submit" class="btn btn-primary">💾 Simpan Perubahan</button>
        </form>
    </div>

    <!-- Ganti Password -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">🔒 Ganti Password</h3>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="ganti_password">
            <div class="form-grid">
                <div class="form-group full">
                    <label>Password Lama *</label>
                    <input type="password" name="password_lama" placeholder="••••••••" required>
                </div>
                <div class="form-group">
                    <label>Password Baru *</label>
                    <input type="password" name="password_baru" placeholder="Min. 6 karakter" required id="pw-baru">
                </div>
                <div class="form-group">
                    <label>Konfirmasi Password *</label>
                    <input type="password" name="konfirmasi" placeholder="Ulangi password baru" required id="pw-konfirmasi">
                </div>
            </div>
            <div id="pw-match-msg" style="font-size:.8rem;margin-bottom:12px;display:none"></div>
            <button type="submit" class="btn btn-outline">🔑 Ganti Password</button>
        </form>
    </div>

    <!-- Riwayat Terbaru -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">📋 Riwayat Peminjaman Terbaru</h3>
            <a href="peminjaman.php" class="btn btn-sm btn-secondary">Lihat Semua</a>
        </div>
        <?php if ($riwayat->num_rows > 0): ?>
        <div class="table-responsive">
            <table>
                <thead><tr><th>Buku</th><th>Tanggal Pinjam</th><th>Status</th><th>Denda</th></tr></thead>
                <tbody>
                <?php while ($row = $riwayat->fetch_assoc()): ?>
                <tr>
                    <td>
                        <div style="font-weight:600;font-size:.83rem"><?= htmlspecialchars($row['judul']) ?></div>
                        <div style="font-size:.72rem;color:var(--brown-pale)"><?= htmlspecialchars($row['pengarang']) ?></div>
                    </td>
                    <td style="font-size:.8rem"><?= formatTanggal($row['tanggal_pinjam']) ?></td>
                    <td><span class="badge badge-<?= $row['status'] ?>"><?= ucfirst($row['status']) ?></span></td>
                    <td style="font-size:.82rem;color:<?= $row['denda']>0?'var(--red)':'var(--green)' ?>;font-weight:700">
                        <?= $row['denda'] > 0 ? formatRupiah($row['denda']) : '-' ?>
                    </td>
                </tr>
                <?php endwhile; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
        <div class="empty-state"><div class="empty-icon">📋</div><p>Belum ada riwayat peminjaman</p></div>
        <?php endif; ?>
    </div>
</div>

</div><!-- end grid -->

<script>
const pwBaru = document.getElementById('pw-baru');
const pwKonfirmasi = document.getElementById('pw-konfirmasi');
const msg = document.getElementById('pw-match-msg');

function checkMatch() {
    if (!pwKonfirmasi.value) { msg.style.display = 'none'; return; }
    if (pwBaru.value === pwKonfirmasi.value) {
        msg.style.display = 'block';
        msg.style.color = 'var(--green)';
        msg.textContent = '✅ Password cocok';
    } else {
        msg.style.display = 'block';
        msg.style.color = 'var(--red)';
        msg.textContent = '❌ Password tidak cocok';
    }
}
pwBaru.addEventListener('input', checkMatch);
pwKonfirmasi.addEventListener('input', checkMatch);
</script>

<?php include '../includes/footer.php'; ?>
