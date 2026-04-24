<?php
require_once '../includes/auth.php';
requireAdmin();
$db = getDB();

// --- LOGIC PHP TETAP SAMA (Hapus, POST, Fetch Data) ---
if (isset($_GET['hapus']) && is_numeric($_GET['hapus'])) {
    $id = (int)$_GET['hapus'];
    $check = $db->query("SELECT COUNT(*) c FROM peminjaman WHERE buku_id=$id AND status IN ('menunggu','dipinjam')")->fetch_assoc()['c'];
    if ($check > 0) {
        setFlash('danger', '🍎 Oops! Buku tidak bisa dihapus karena masih ada peminjaman aktif.');
    } else {
        $db->query("DELETE FROM buku WHERE id=$id");
        setFlash('success', '🎀 Yeay! Buku berhasil dihapus.');
    }
    header('Location: buku.php'); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id     = (int)($_POST['id'] ?? 0);
    $isbn   = clean($_POST['isbn'] ?? '');
    $judul  = clean($_POST['judul'] ?? '');
    $pengarang = clean($_POST['pengarang'] ?? '');
    $penerbit  = clean($_POST['penerbit'] ?? '');
    $tahun     = (int)($_POST['tahun_terbit'] ?? 0);
    $kategori  = (int)($_POST['kategori_id'] ?? 0);
    $stok      = (int)($_POST['stok'] ?? 0);
    $deskripsi = clean($_POST['deskripsi'] ?? '');
    $lokasi    = clean($_POST['lokasi_rak'] ?? '');

    if (empty($judul) || empty($pengarang)) {
        setFlash('danger', '🍎 Judul dan pengarang wajib diisi ya!');
    } else {
        if ($id > 0) {
            $old = $db->query("SELECT stok, stok_tersedia FROM buku WHERE id=$id")->fetch_assoc();
            $diff = $stok - $old['stok'];
            $new_tersedia = max(0, $old['stok_tersedia'] + $diff);
            $stmt = $db->prepare("UPDATE buku SET isbn=?,judul=?,pengarang=?,penerbit=?,tahun_terbit=?,kategori_id=?,stok=?,stok_tersedia=?,deskripsi=?,lokasi_rak=? WHERE id=?");
            $stmt->bind_param('ssssiiiissi', $isbn,$judul,$pengarang,$penerbit,$tahun,$kategori,$stok,$new_tersedia,$deskripsi,$lokasi,$id);
            $stmt->execute();
            setFlash('success', '🎀 Data buku berhasil diperbarui!');
        } else {
            $stmt = $db->prepare("INSERT INTO buku (isbn,judul,pengarang,penerbit,tahun_terbit,kategori_id,stok,stok_tersedia,deskripsi,lokasi_rak) VALUES (?,?,?,?,?,?,?,?,?,?)");
            $stmt->bind_param('ssssiiiiss', $isbn,$judul,$pengarang,$penerbit,$tahun,$kategori,$stok,$stok,$deskripsi,$lokasi);
            $stmt->execute();
            setFlash('success', '🌸 Buku baru berhasil ditambahkan ke koleksi!');
        }
    }
    header('Location: buku.php'); exit;
}

$edit_data = null;
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $edit_data = $db->query("SELECT * FROM buku WHERE id=".(int)$_GET['edit'])->fetch_assoc();
}

$search = clean($_GET['q'] ?? '');
$kat_filter = (int)($_GET['kategori'] ?? 0);
$where = "WHERE 1=1";
if ($search) $where .= " AND (b.judul LIKE '%$search%' OR b.pengarang LIKE '%$search%' OR b.isbn LIKE '%$search%')";
if ($kat_filter) $where .= " AND b.kategori_id=$kat_filter";

$per_page = 10;
$page = max(1, (int)($_GET['page'] ?? 1));
$offset = ($page - 1) * $per_page;
$total = $db->query("SELECT COUNT(*) c FROM buku b $where")->fetch_assoc()['c'];
$total_pages = ceil($total / $per_page);

$books = $db->query("SELECT b.*, k.nama_kategori FROM buku b LEFT JOIN kategori k ON b.kategori_id=k.id $where ORDER BY b.created_at DESC LIMIT $per_page OFFSET $offset");
$kategoris = $db->query("SELECT * FROM kategori ORDER BY nama_kategori");

$page_title = 'Kelola Buku';
$base = '../';
include '../includes/header.php';
?>

<style>
    /* Custom Styling khusus halaman ini agar selaras dengan Hello Kitty */
    .btn-primary { background: var(--hk-pink-dark) !important; box-shadow: 0 4px 0 #D87093; border-radius: 15px !important; }
    .btn-primary:hover { background: var(--hk-pink) !important; transform: translateY(-2px); }
    
    .card { border: 3px solid var(--hk-pink-light) !important; border-radius: 25px !important; }
    
    table th { background: var(--hk-pink-light) !important; color: var(--hk-pink-dark) !important; font-weight: 800 !important; }
    
    input:focus, select:focus, textarea:focus { border-color: var(--hk-pink-dark) !important; box-shadow: 0 0 0 3px rgba(255, 133, 179, 0.2) !important; }
    
    .pagination .page-link.active { background: var(--hk-pink-dark) !important; border-color: var(--hk-pink-dark) !important; }
    
    .form-group label { color: var(--hk-pink-dark); font-weight: 700; }
</style>

<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;">
    <div>
        <p style="color:var(--hk-pink-dark); font-weight: 700; font-size:.9rem">🐾 Ada <?= number_format($total) ?> koleksi buku di perpustakaan</p>
    </div>
    <button class="btn btn-primary" onclick="openModal()">✨ + Tambah Buku Baru</button>
</div>

<div class="card" style="padding:16px 20px; margin-bottom: 25px">
    <form method="GET" style="display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end">
        <div class="search-input-wrap" style="flex:1;min-width:200px">
            <span class="search-icon">🔍</span>
            <input type="text" name="q" placeholder="Cari judul atau pengarang..." value="<?= htmlspecialchars($search) ?>" style="border-radius: 15px">
        </div>
        <select name="kategori" style="width:180px; border-radius: 15px">
            <option value="">🎀 Semua Kategori</option>
            <?php $kategoris->data_seek(0); while ($k = $kategoris->fetch_assoc()): ?>
            <option value="<?= $k['id'] ?>" <?= $kat_filter==$k['id']?'selected':'' ?>><?= htmlspecialchars($k['nama_kategori']) ?></option>
            <?php endwhile; ?>
        </select>
        <button type="submit" class="btn btn-gold" style="border-radius: 15px">Cari 🐾</button>
        <a href="buku.php" class="btn btn-secondary" style="border-radius: 15px">Reset</a>
    </form>
</div>

<div class="card">
    <div class="table-responsive">
        <table style="border-collapse: separate; border-spacing: 0 5px;">
            <thead>
                <tr>
                    <th style="padding: 15px">#</th>
                    <th>ISBN</th>
                    <th>Judul & Pengarang</th>
                    <th>Kategori</th>
                    <th>Stok</th>
                    <th>Tersedia</th>
                    <th>Rak</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($books->num_rows === 0): ?>
            <tr><td colspan="8"><div class="empty-state"><div class="empty-icon">🐾</div><p>Belum ada buku di sini...</p></div></td></tr>
            <?php else: $no = $offset + 1; while ($row = $books->fetch_assoc()): ?>
            <tr style="background: #fff;">
                <td style="padding: 15px"><?= $no++ ?></td>
                <td style="font-size:.78rem;color:var(--brown-pale)"><?= htmlspecialchars($row['isbn'] ?: '-') ?></td>
                <td>
                    <div style="font-weight:700; color: var(--hk-pink-dark)"><?= htmlspecialchars($row['judul']) ?></div>
                    <div style="font-size:.75rem;color:#888">By: <?= htmlspecialchars($row['pengarang']) ?></div>
                </td>
                <td><span class="badge badge-admin" style="background: var(--hk-pink-light); color: var(--hk-pink-dark)"><?= htmlspecialchars($row['nama_kategori'] ?? 'Umum') ?></span></td>
                <td><b style="color: var(--brown)"><?= $row['stok'] ?></b></td>
                <td>
                    <span style="font-weight:800; color:<?= $row['stok_tersedia']>0?'#27AE60':'#FF4D4D' ?>">
                        <?= $row['stok_tersedia'] ?>
                    </span>
                </td>
                <td><span style="background: #F0F8FF; padding: 4px 8px; border-radius: 8px; font-weight: bold"><?= htmlspecialchars($row['lokasi_rak'] ?: '-') ?></span></td>
                <td>
                    <a href="?edit=<?= $row['id'] ?>" class="btn btn-sm" style="background: #EBF5FF; color: #2563EB; border-radius: 10px">✏️</a>
                    <a href="?hapus=<?= $row['id'] ?>" class="btn btn-sm" style="background: #FFE6E6; color: #FF4D4D; border-radius: 10px" onclick="return confirm('Hapus buku ini dari dunia pink?')">🗑️</a>
                </td>
            </tr>
            <?php endwhile; endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($total_pages > 1): ?>
    <div class="pagination" style="margin-top: 25px">
        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
        <a href="?page=<?= $i ?>&q=<?= urlencode($search) ?>&kategori=<?= $kat_filter ?>" class="page-link <?= $i==$page?'active':'' ?>"><?= $i ?></a>
        <?php endfor; ?>
    </div>
    <?php endif; ?>
</div>

<div id="modal-overlay" style="display:none;position:fixed;inset:0;background:rgba(255, 183, 213, 0.4); backdrop-filter: blur(5px); z-index:200;overflow-y:auto;padding:20px">
    <div style="background:#fff;border-radius:30px;max-width:680px;margin:0 auto;padding:32px;box-shadow:0 24px 80px rgba(255, 133, 179, 0.3); border: 4px solid var(--hk-pink)">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:24px;padding-bottom:16px;border-bottom:3px dashed var(--hk-pink-light)">
            <h3 style="font-family:'Quicksand', sans-serif; font-size:1.5rem; color:var(--hk-pink-dark); font-weight: 800">
                <?= $edit_data ? '✏️ Edit Koleksi Buku' : '🌸 Tambah Koleksi Baru' ?>
            </h3>
            <button onclick="closeModal()" style="background:var(--hk-pink-light); border:none; border-radius:15px; padding:8px 15px; cursor:pointer; font-weight: bold; color: var(--hk-pink-dark)">✕ Tutup</button>
        </div>

        <form method="POST">
            <?php if ($edit_data): ?><input type="hidden" name="id" value="<?= $edit_data['id'] ?>"><?php endif; ?>
            <div class="form-grid">
                <div class="form-group">
                    <label>🎀 Judul Buku *</label>
                    <input type="text" name="judul" required value="<?= htmlspecialchars($edit_data['judul'] ?? '') ?>" style="border-radius: 12px">
                </div>
                <div class="form-group">
                    <label>🐱 Pengarang *</label>
                    <input type="text" name="pengarang" required value="<?= htmlspecialchars($edit_data['pengarang'] ?? '') ?>" style="border-radius: 12px">
                </div>
                <div class="form-group">
                    <label>ISBN</label>
                    <input type="text" name="isbn" value="<?= htmlspecialchars($edit_data['isbn'] ?? '') ?>" style="border-radius: 12px">
                </div>
                <div class="form-group">
                    <label>Penerbit</label>
                    <input type="text" name="penerbit" value="<?= htmlspecialchars($edit_data['penerbit'] ?? '') ?>" style="border-radius: 12px">
                </div>
                <div class="form-group">
                    <label>📅 Tahun Terbit</label>
                    <input type="number" name="tahun_terbit" min="1800" max="<?= date('Y') ?>" value="<?= $edit_data['tahun_terbit'] ?? '' ?>" style="border-radius: 12px">
                </div>
                <div class="form-group">
                    <label>🍭 Kategori</label>
                    <select name="kategori_id" style="border-radius: 12px">
                        <option value="">-- Pilih Kategori --</option>
                        <?php $kategoris->data_seek(0); while ($k = $kategoris->fetch_assoc()): ?>
                        <option value="<?= $k['id'] ?>" <?= ($edit_data['kategori_id']??0)==$k['id']?'selected':'' ?>>
                            <?= htmlspecialchars($k['nama_kategori']) ?>
                        </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>🍎 Jumlah Stok</label>
                    <input type="number" name="stok" min="0" value="<?= $edit_data['stok'] ?? 1 ?>" style="border-radius: 12px">
                </div>
                <div class="form-group">
                    <label>📍 Lokasi Rak</label>
                    <input type="text" name="lokasi_rak" placeholder="cth: Rak A1" value="<?= htmlspecialchars($edit_data['lokasi_rak'] ?? '') ?>" style="border-radius: 12px">
                </div>
                <div class="form-group full">
                    <label>📝 Deskripsi Singkat</label>
                    <textarea name="deskripsi" style="border-radius: 12px"><?= htmlspecialchars($edit_data['deskripsi'] ?? '') ?></textarea>
                </div>
            </div>
            <div style="display:flex;gap:10px;justify-content:flex-end; margin-top: 20px">
                <button type="button" onclick="closeModal()" class="btn btn-secondary" style="border-radius: 15px">Batal</button>
                <button type="submit" class="btn btn-primary" style="padding: 10px 25px"><?= $edit_data ? '💾 Simpan Perubahan' : '✨ Tambah Buku' ?></button>
            </div>
        </form>
    </div>
</div>

<script>
function openModal() {
    document.getElementById('modal-overlay').style.display = 'block';
    document.body.style.overflow = 'hidden'; // Stop scroll saat modal buka
}
function closeModal() {
    // Jika sedang edit, reset URL agar tidak buka modal terus saat refresh
    if(window.location.search.includes('edit=')) {
        window.location.href = 'buku.php';
    } else {
        document.getElementById('modal-overlay').style.display = 'none';
        document.body.style.overflow = 'auto';
    }
}
<?php if ($edit_data): ?>
document.addEventListener('DOMContentLoaded', openModal);
<?php endif; ?>
</script>

<?php include '../includes/footer.php'; ?>