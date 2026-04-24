<?php
require_once '../includes/auth.php';
requireUser();
$db = getDB();
$uid = (int)$_SESSION['user_id'];

// Handle request pinjam
if (isset($_GET['pinjam']) && is_numeric($_GET['pinjam'])) {
    $buku_id = (int)$_GET['pinjam'];
    $buku = $db->query("SELECT * FROM buku WHERE id=$buku_id")->fetch_assoc();

    if (!$buku) {
        setFlash('danger', 'Buku tidak ditemukan.');
    } elseif ($buku['stok_tersedia'] < 1) {
        setFlash('danger', 'Stok buku habis, tidak tersedia untuk dipinjam.');
    } else {
        // Cek sudah pinjam buku ini?
        $sudah = $db->query("SELECT id FROM peminjaman WHERE user_id=$uid AND buku_id=$buku_id AND status IN ('menunggu','dipinjam','terlambat')")->num_rows;
        if ($sudah > 0) {
            setFlash('warning', 'Anda sudah meminjam atau meminta buku ini.');
        } else {
            $_SESSION['buku_pinjam'] = $buku;
            // Show modal — handled via GET param
        }
    }
}

// Submit permintaan pinjam
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'request_pinjam') {
    $buku_id = (int)$_POST['buku_id'];
    $tgl_pinjam   = clean($_POST['tanggal_pinjam'] ?? date('Y-m-d'));
    $tgl_kembali  = clean($_POST['tanggal_kembali_rencana'] ?? '');

    $buku = $db->query("SELECT * FROM buku WHERE id=$buku_id")->fetch_assoc();
    if (!$buku || $buku['stok_tersedia'] < 1) {
        setFlash('danger', 'Stok buku tidak tersedia.');
    } elseif (empty($tgl_kembali)) {
        setFlash('danger', 'Tanggal kembali wajib diisi.');
    } elseif (strtotime($tgl_kembali) <= strtotime($tgl_pinjam)) {
        setFlash('danger', 'Tanggal kembali harus setelah tanggal pinjam.');
    } else {
        $sudah = $db->query("SELECT id FROM peminjaman WHERE user_id=$uid AND buku_id=$buku_id AND status IN ('menunggu','dipinjam','terlambat')")->num_rows;
        if ($sudah > 0) {
            setFlash('warning', 'Anda sudah meminjam atau meminta buku ini.');
        } else {
            $kode = generateKodePinjam();
            $stmt = $db->prepare("INSERT INTO peminjaman (kode_pinjam,user_id,buku_id,tanggal_pinjam,tanggal_kembali_rencana,status) VALUES (?,?,?,?,?,'menunggu')");
            $stmt->bind_param('siiss', $kode,$uid,$buku_id,$tgl_pinjam,$tgl_kembali);
            $stmt->execute();
            // Notif admin
            $admins = $db->query("SELECT id FROM users WHERE role='admin'");
            while ($adm = $admins->fetch_assoc()) {
                $pesan = "Permintaan peminjaman baru dari {$_SESSION['nama']} untuk buku: {$buku['judul']}. Kode: $kode";
                $db->query("INSERT INTO notifikasi (user_id,judul,pesan,tipe) VALUES ({$adm['id']},'Permintaan Pinjam Baru','$pesan','info')");
            }
            unset($_SESSION['buku_pinjam']);
            setFlash('success', "Permintaan peminjaman berhasil dikirim! Kode: <strong>$kode</strong>. Tunggu konfirmasi petugas.");
        }
    }
    header('Location: katalog.php'); exit;
}

// Tambah ulasan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'ulasan') {
    $buku_id = (int)$_POST['buku_id'];
    $rating  = min(5, max(1, (int)$_POST['rating']));
    $komentar = clean($_POST['komentar'] ?? '');
    // Cek sudah pinjam
    $pernah = $db->query("SELECT id FROM peminjaman WHERE user_id=$uid AND buku_id=$buku_id AND status='dikembalikan'")->num_rows;
    if (!$pernah) { setFlash('danger', 'Anda hanya bisa memberi ulasan untuk buku yang sudah pernah dipinjam.'); }
    else {
        $cek = $db->query("SELECT id FROM ulasan WHERE user_id=$uid AND buku_id=$buku_id")->num_rows;
        if ($cek > 0) {
            $stmt = $db->prepare("UPDATE ulasan SET rating=?,komentar=? WHERE user_id=? AND buku_id=?");
            $stmt->bind_param('isii', $rating,$komentar,$uid,$buku_id);
        } else {
            $stmt = $db->prepare("INSERT INTO ulasan (user_id,buku_id,rating,komentar) VALUES (?,?,?,?)");
            $stmt->bind_param('iiis', $uid,$buku_id,$rating,$komentar);
        }
        $stmt->execute();
        setFlash('success', 'Ulasan berhasil disimpan. Terima kasih!');
    }
    header('Location: katalog.php?detail='.$buku_id); exit;
}

// Detail buku
$detail = null;
if (isset($_GET['detail']) && is_numeric($_GET['detail'])) {
    $bid = (int)$_GET['detail'];
    $detail = $db->query("SELECT b.*, k.nama_kategori, AVG(u.rating) as avg_rating, COUNT(u.id) as jml_ulasan FROM buku b LEFT JOIN kategori k ON b.kategori_id=k.id LEFT JOIN ulasan u ON b.id=u.buku_id WHERE b.id=$bid GROUP BY b.id")->fetch_assoc();
    $ulasan_list = $db->query("SELECT u.*, us.nama FROM ulasan u JOIN users us ON u.user_id=us.id WHERE u.buku_id=$bid ORDER BY u.created_at DESC");
    $my_ulasan = $db->query("SELECT * FROM ulasan WHERE user_id=$uid AND buku_id=$bid")->fetch_assoc();
    $pernah_pinjam = $db->query("SELECT id FROM peminjaman WHERE user_id=$uid AND buku_id=$bid AND status='dikembalikan'")->num_rows > 0;
}

// Filter & paginasi
$search     = clean($_GET['q'] ?? '');
$kat_filter = (int)($_GET['kategori'] ?? 0);
$tersedia   = $_GET['tersedia'] ?? '';
$where = "WHERE 1=1";
if ($search) $where .= " AND (b.judul LIKE '%$search%' OR b.pengarang LIKE '%$search%' OR b.penerbit LIKE '%$search%')";
if ($kat_filter) $where .= " AND b.kategori_id=$kat_filter";
if ($tersedia === '1') $where .= " AND b.stok_tersedia > 0";

$per_page = 12;
$page = max(1, (int)($_GET['page'] ?? 1));
$offset = ($page - 1) * $per_page;
$total = $db->query("SELECT COUNT(*) c FROM buku b $where")->fetch_assoc()['c'];
$total_pages = ceil($total / $per_page);

$books = $db->query("SELECT b.*, k.nama_kategori, AVG(u.rating) as avg_rating FROM buku b LEFT JOIN kategori k ON b.kategori_id=k.id LEFT JOIN ulasan u ON b.id=u.buku_id $where GROUP BY b.id ORDER BY b.created_at DESC LIMIT $per_page OFFSET $offset");
$kategoris = $db->query("SELECT * FROM kategori ORDER BY nama_kategori");

$buku_pinjam_modal = isset($_GET['pinjam']) && is_numeric($_GET['pinjam']) ? 
    $db->query("SELECT * FROM buku WHERE id=".(int)$_GET['pinjam'])->fetch_assoc() : null;

$page_title = 'Katalog Buku';
$base = '../';
include '../includes/header.php';
?>

<?php if ($detail): ?>
<!-- DETAIL BUKU -->
<div style="margin-bottom:20px"><a href="katalog.php" class="btn btn-secondary">← Kembali ke Katalog</a></div>
<div class="card">
    <div style="display:grid;grid-template-columns:auto 1fr;gap:32px">
        <div style="width:140px;height:180px;background:var(--cream);border-radius:16px;display:flex;align-items:center;justify-content:center;font-size:4rem;flex-shrink:0">📗</div>
        <div>
            <div style="font-size:.8rem;color:var(--brown-pale);text-transform:uppercase;letter-spacing:.8px"><?= htmlspecialchars($detail['nama_kategori'] ?? 'Umum') ?></div>
            <h1 style="font-family:'Playfair Display',serif;font-size:1.8rem;font-weight:900;color:var(--brown);margin:8px 0"><?= htmlspecialchars($detail['judul']) ?></h1>
            <div style="font-size:1rem;color:var(--brown-pale);margin-bottom:16px">oleh <strong><?= htmlspecialchars($detail['pengarang']) ?></strong></div>
            
            <div style="display:flex;gap:16px;flex-wrap:wrap;margin-bottom:16px">
                <?php if ($detail['penerbit']): ?><span style="font-size:.82rem">🏢 <?= htmlspecialchars($detail['penerbit']) ?></span><?php endif; ?>
                <?php if ($detail['tahun_terbit']): ?><span style="font-size:.82rem">📅 <?= $detail['tahun_terbit'] ?></span><?php endif; ?>
                <?php if ($detail['isbn']): ?><span style="font-size:.82rem">🔖 <?= htmlspecialchars($detail['isbn']) ?></span><?php endif; ?>
                <?php if ($detail['lokasi_rak']): ?><span style="font-size:.82rem">📍 Rak <?= htmlspecialchars($detail['lokasi_rak']) ?></span><?php endif; ?>
            </div>

            <?php if ($detail['avg_rating']): ?>
            <div style="margin-bottom:12px">
                <?php for ($i=1;$i<=5;$i++) echo $i<=round($detail['avg_rating'])?'⭐':'☆'; ?>
                <span style="font-size:.82rem;color:var(--brown-pale)">(<?= round($detail['avg_rating'],1) ?>/5, <?= $detail['jml_ulasan'] ?> ulasan)</span>
            </div>
            <?php endif; ?>

            <div style="display:flex;align-items:center;gap:16px;margin-bottom:20px">
                <div>
                    <span style="font-size:.78rem;color:var(--brown-pale)">Tersedia:</span>
                    <span style="font-size:1.2rem;font-weight:700;color:<?= $detail['stok_tersedia']>0?'var(--green)':'var(--red)' ?>">
                        <?= $detail['stok_tersedia'] ?>/<?= $detail['stok'] ?>
                    </span>
                </div>
                <?php if ($detail['stok_tersedia'] > 0): ?>
                <a href="?pinjam=<?= $detail['id'] ?>" class="btn btn-primary">📚 Pinjam Buku Ini</a>
                <?php else: ?>
                <span class="badge badge-terlambat">Stok Habis</span>
                <?php endif; ?>
            </div>

            <?php if ($detail['deskripsi']): ?>
            <p style="font-size:.88rem;color:var(--brown-pale);line-height:1.7"><?= nl2br(htmlspecialchars($detail['deskripsi'])) ?></p>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Ulasan -->
<div class="card">
    <div class="card-header"><h3 class="card-title">⭐ Ulasan Pembaca</h3></div>
    
    <?php if ($pernah_pinjam): ?>
    <div style="background:var(--cream);border-radius:14px;padding:20px;margin-bottom:20px">
        <h4 style="font-size:.9rem;font-weight:700;margin-bottom:12px"><?= $my_ulasan ? '✏️ Edit Ulasan Anda' : '+ Tulis Ulasan' ?></h4>
        <form method="POST">
            <input type="hidden" name="action" value="ulasan">
            <input type="hidden" name="buku_id" value="<?= $detail['id'] ?>">
            <div style="display:flex;gap:8px;margin-bottom:12px">
                <?php for ($i=1;$i<=5;$i++): ?>
                <label style="cursor:pointer;font-size:1.5rem">
                    <input type="radio" name="rating" value="<?= $i ?>" style="display:none" <?= ($my_ulasan['rating']??0)==$i?'checked':'' ?>>
                    <span class="star-lbl" data-val="<?= $i ?>"><?= ($my_ulasan['rating']??0)>=$i?'⭐':'☆' ?></span>
                </label>
                <?php endfor; ?>
            </div>
            <textarea name="komentar" placeholder="Tulis ulasan Anda..." rows="3"><?= htmlspecialchars($my_ulasan['komentar'] ?? '') ?></textarea>
            <button type="submit" class="btn btn-gold" style="margin-top:10px">💾 Simpan Ulasan</button>
        </form>
    </div>
    <?php endif; ?>

    <?php if ($ulasan_list->num_rows > 0): ?>
    <?php while ($u = $ulasan_list->fetch_assoc()): ?>
    <div style="padding:14px 0;border-bottom:1px solid var(--cream)">
        <div style="display:flex;justify-content:space-between;align-items:flex-start">
            <div style="font-weight:600;font-size:.85rem"><?= htmlspecialchars($u['nama']) ?></div>
            <div style="font-size:.85rem"><?php for($i=1;$i<=5;$i++) echo $i<=$u['rating']?'⭐':'☆'; ?></div>
        </div>
        <?php if ($u['komentar']): ?><p style="font-size:.82rem;color:var(--brown-pale);margin-top:6px"><?= htmlspecialchars($u['komentar']) ?></p><?php endif; ?>
        <div style="font-size:.7rem;color:#bbb;margin-top:4px"><?= date('d M Y', strtotime($u['created_at'])) ?></div>
    </div>
    <?php endwhile; ?>
    <?php else: ?>
    <div class="empty-state"><div class="empty-icon">⭐</div><p>Belum ada ulasan. Jadilah yang pertama!</p></div>
    <?php endif; ?>
</div>

<?php else: ?>
<!-- KATALOG LIST -->
<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px">
    <p style="color:var(--brown-pale);font-size:.85rem"><?= number_format($total) ?> buku ditemukan</p>
</div>

<div class="card" style="padding:16px 20px;">
    <form method="GET" style="display:flex;gap:10px;flex-wrap:wrap">
        <div class="search-input-wrap" style="flex:1;min-width:200px">
            <span class="search-icon">🔍</span>
            <input type="text" name="q" placeholder="Cari judul, pengarang, penerbit..." value="<?= htmlspecialchars($search) ?>">
        </div>
        <select name="kategori" style="width:170px">
            <option value="">Semua Kategori</option>
            <?php while ($k = $kategoris->fetch_assoc()): ?>
            <option value="<?= $k['id'] ?>" <?= $kat_filter==$k['id']?'selected':'' ?>><?= htmlspecialchars($k['nama_kategori']) ?></option>
            <?php endwhile; ?>
        </select>
        <label style="display:flex;align-items:center;gap:6px;font-size:.85rem;cursor:pointer;text-transform:none;letter-spacing:0;font-weight:500">
            <input type="checkbox" name="tersedia" value="1" <?= $tersedia?'checked':'' ?> style="width:auto;padding:0"> Tersedia saja
        </label>
        <button type="submit" class="btn btn-gold">Cari</button>
        <a href="katalog.php" class="btn btn-secondary">Reset</a>
    </form>
</div>

<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:18px">
<?php if ($books->num_rows === 0): ?>
<div style="grid-column:1/-1"><div class="empty-state"><div class="empty-icon">📚</div><p>Tidak ada buku ditemukan</p></div></div>
<?php else: while ($row = $books->fetch_assoc()): ?>
<div style="background:#fff;border-radius:16px;box-shadow:var(--shadow-sm);overflow:hidden;transition:transform .2s,box-shadow .2s" onmouseenter="this.style.transform='translateY(-4px)';this.style.boxShadow='var(--shadow-md)'" onmouseleave="this.style.transform='';this.style.boxShadow='var(--shadow-sm)'">
    <div style="height:130px;background:linear-gradient(135deg,var(--brown),var(--brown-light));display:flex;align-items:center;justify-content:center;font-size:3rem">📗</div>
    <div style="padding:14px">
        <div style="font-size:.68rem;text-transform:uppercase;letter-spacing:.8px;color:var(--gold);font-weight:700;margin-bottom:4px"><?= htmlspecialchars($row['nama_kategori'] ?? 'Umum') ?></div>
        <div style="font-weight:700;font-size:.88rem;line-height:1.3;margin-bottom:3px;overflow:hidden;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical"><?= htmlspecialchars($row['judul']) ?></div>
        <div style="font-size:.75rem;color:var(--brown-pale);margin-bottom:10px"><?= htmlspecialchars($row['pengarang']) ?></div>
        <?php if ($row['avg_rating']): ?>
        <div style="font-size:.75rem;margin-bottom:8px"><?php for($i=1;$i<=5;$i++) echo $i<=round($row['avg_rating'])?'⭐':'☆'; ?></div>
        <?php endif; ?>
        <div style="display:flex;justify-content:space-between;align-items:center">
            <span style="font-size:.75rem;color:<?= $row['stok_tersedia']>0?'var(--green)':'var(--red)' ?>;font-weight:700">
                <?= $row['stok_tersedia'] > 0 ? "✅ Tersedia ({$row['stok_tersedia']})" : '❌ Habis' ?>
            </span>
            <div style="display:flex;gap:6px">
                <a href="?detail=<?= $row['id'] ?>" class="btn btn-sm btn-secondary">Detail</a>
                <?php if ($row['stok_tersedia'] > 0): ?>
                <a href="?pinjam=<?= $row['id'] ?>" class="btn btn-sm btn-gold">Pinjam</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php endwhile; endif; ?>
</div>

<?php if ($total_pages > 1): ?>
<div class="pagination" style="margin-top:24px">
    <?php for ($i=1;$i<=$total_pages;$i++): ?>
    <a href="?page=<?= $i ?>&q=<?= urlencode($search) ?>&kategori=<?= $kat_filter ?>&tersedia=<?= $tersedia ?>" class="page-link <?= $i==$page?'active':'' ?>"><?= $i ?></a>
    <?php endfor; ?>
</div>
<?php endif; ?>
<?php endif; ?>

<!-- MODAL PINJAM -->
<?php if ($buku_pinjam_modal): ?>
<div id="modal-pinjam" style="position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:200;display:flex;align-items:center;justify-content:center;padding:24px">
    <div style="background:#fff;border-radius:24px;max-width:480px;width:100%;padding:32px;box-shadow:0 24px 80px rgba(0,0,0,.25)">
        <div style="text-align:center;margin-bottom:24px">
            <div style="font-size:3rem;margin-bottom:8px">📚</div>
            <h3 style="font-family:'Playfair Display',serif;font-size:1.3rem;color:var(--brown)">Konfirmasi Peminjaman</h3>
            <p style="color:var(--brown-pale);font-size:.85rem;margin-top:4px"><?= htmlspecialchars($buku_pinjam_modal['judul']) ?></p>
            <p style="font-size:.8rem;color:var(--brown-pale)">oleh <?= htmlspecialchars($buku_pinjam_modal['pengarang']) ?></p>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="request_pinjam">
            <input type="hidden" name="buku_id" value="<?= $buku_pinjam_modal['id'] ?>">
            <div class="form-grid">
                <div class="form-group">
                    <label>Tanggal Pinjam</label>
                    <input type="date" name="tanggal_pinjam" value="<?= date('Y-m-d') ?>" min="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="form-group">
                    <label>Rencana Kembali</label>
                    <input type="date" name="tanggal_kembali_rencana" value="<?= date('Y-m-d', strtotime('+7 days')) ?>" min="<?= date('Y-m-d', strtotime('+1 day')) ?>" required>
                </div>
            </div>
            <div style="background:var(--cream);border-radius:12px;padding:14px;font-size:.8rem;color:var(--brown-pale);margin-bottom:20px">
                ℹ️ Permintaan akan dikirim ke petugas untuk dikonfirmasi. Denda keterlambatan: <strong><?= formatRupiah(DENDA_PER_HARI) ?>/hari</strong>
            </div>
            <div style="display:flex;gap:10px">
                <a href="katalog.php" class="btn btn-secondary" style="flex:1;justify-content:center">Batal</a>
                <button type="submit" class="btn btn-primary" style="flex:2">📤 Kirim Permintaan</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php include '../includes/footer.php'; ?>
