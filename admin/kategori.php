<?php
require_once '../includes/auth.php';
requireAdmin();
$db = getDB();

// --- Logika Hapus ---
if (isset($_GET['hapus']) && is_numeric($_GET['hapus'])) {
    $id = (int)$_GET['hapus'];
    $used = $db->query("SELECT COUNT(*) c FROM buku WHERE kategori_id=$id")->fetch_assoc()['c'];
    if ($used > 0) { 
        setFlash('danger', "🍎 Oops! Kategori tidak bisa dihapus karena masih digunakan oleh $used buku."); 
    } else { 
        $db->query("DELETE FROM kategori WHERE id=$id"); 
        setFlash('success', '🎀 Kategori berhasil dihapus!'); 
    }
    header('Location: kategori.php'); exit;
}

// --- Logika Tambah/Edit ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id   = (int)($_POST['id'] ?? 0);
    $nama = clean($_POST['nama_kategori'] ?? '');
    $desk = clean($_POST['deskripsi'] ?? '');
    
    if (empty($nama)) { 
        setFlash('danger', '🍎 Nama kategori wajib diisi ya!'); 
    } elseif ($id > 0) {
        $stmt = $db->prepare("UPDATE kategori SET nama_kategori=?,deskripsi=? WHERE id=?");
        $stmt->bind_param('ssi', $nama,$desk,$id);
        $stmt->execute();
        setFlash('success', '✨ Kategori berhasil diperbarui!');
    } else {
        $stmt = $db->prepare("INSERT INTO kategori (nama_kategori,deskripsi) VALUES (?,?)");
        $stmt->bind_param('ss', $nama,$desk);
        $stmt->execute();
        setFlash('success', '🌸 Kategori baru berhasil ditambahkan!');
    }
    header('Location: kategori.php'); exit;
}

// Data untuk Edit
$edit_data = null;
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $edit_data = $db->query("SELECT * FROM kategori WHERE id=".(int)$_GET['edit'])->fetch_assoc();
}

// Ambil semua kategori
$kategoris = $db->query("SELECT k.*, COUNT(b.id) as jumlah_buku FROM kategori k LEFT JOIN buku b ON k.id=b.kategori_id GROUP BY k.id ORDER BY k.nama_kategori");

$page_title = 'Kelola Kategori';
$base = '../';
include '../includes/header.php';
?>

<div style="display:grid; grid-template-columns: 2fr 1.2fr; gap:25px; align-items: start;">
    
    <div class="card" style="border-radius: 25px; border: 3px solid var(--hk-pink-light); overflow: hidden;">
        <div class="card-header" style="background: var(--hk-pink-light); padding: 15px 20px;">
            <h3 style="font-family:'Quicksand', sans-serif; color: var(--hk-pink-dark); font-weight: 800; margin:0;">🏷️ Daftar Kategori</h3>
        </div>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th style="width: 50px">#</th>
                        <th>Nama Kategori</th>
                        <th>Deskripsi</th>
                        <th>Koleksi</th>
                        <th style="width: 100px">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                <?php $no=1; while ($row = $kategoris->fetch_assoc()): ?>
                <tr style="border-bottom: 1px solid #FFE4E1">
                    <td style="padding: 15px; font-weight: bold; color: #999;"><?= $no++ ?></td>
                    <td>
                        <div style="font-weight:700; color: var(--hk-pink-dark); font-size: 0.95rem">
                            <?= htmlspecialchars($row['nama_kategori']) ?>
                        </div>
                    </td>
                    <td>
                        <div style="font-size:.8rem; color:#888; max-width: 200px; line-height: 1.4;">
                            <?= htmlspecialchars($row['deskripsi'] ?: '-') ?>
                        </div>
                    </td>
                    <td>
                        <span class="badge" style="background: #FDF2F8; color: var(--hk-pink); border: 1px solid var(--hk-pink-light); font-weight: 800;">
                            <?= $row['jumlah_buku'] ?> buku
                        </span>
                    </td>
                    <td>
                        <div style="display:flex; gap: 8px">
                            <a href="?edit=<?= $row['id'] ?>" class="btn-action" style="background:#FFF5E6; color:#D97706; text-decoration:none; padding: 5px 8px; border-radius: 8px" title="Edit">✏️</a>
                            <a href="?hapus=<?= $row['id'] ?>" class="btn-action" style="background:#FFE6E6; color:#FF4D4D; text-decoration:none; padding: 5px 8px; border-radius: 8px" onclick="return confirm('Hapus kategori ini?')" title="Hapus">🗑️</a>
                        </div>
                    </td>
                </tr>
                <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card" style="border-radius: 25px; border: 3px solid var(--hk-pink-light); padding: 25px;">
        <div style="text-align: center; margin-bottom: 20px;">
            <div style="font-size: 2.5rem; margin-bottom: 10px;"><?= $edit_data ? '✨' : '🌸' ?></div>
            <h3 style="font-family:'Quicksand', sans-serif; color: var(--hk-pink-dark); font-weight: 800; margin: 0;">
                <?= $edit_data ? 'Edit Kategori' : 'Kategori Baru' ?>
            </h3>
            <p style="font-size: .8rem; color: #999;">Isi detail kategori koleksi buku kita</p>
        </div>

        <form method="POST">
            <?php if ($edit_data): ?>
                <input type="hidden" name="id" value="<?= $edit_data['id'] ?>">
            <?php endif; ?>

            <div class="form-group">
                <label style="color: var(--hk-pink-dark); font-weight: 700;">🏷️ Nama Kategori *</label>
                <input type="text" name="nama_kategori" required 
                       value="<?= htmlspecialchars($edit_data['nama_kategori'] ?? '') ?>" 
                       placeholder="Contoh: Novel, Komik, Sains..."
                       style="border-radius: 12px; border: 2px solid #EEE; padding: 10px;">
            </div>

            <div class="form-group">
                <label style="color: var(--hk-pink-dark); font-weight: 700;">📝 Deskripsi Singkat</label>
                <textarea name="deskripsi" rows="4" 
                          placeholder="Penjelasan singkat tentang kategori ini..."
                          style="border-radius: 12px; border: 2px solid #EEE; padding: 10px; resize: none;"><?= htmlspecialchars($edit_data['deskripsi'] ?? '') ?></textarea>
            </div>

            <div style="display: flex; flex-direction: column; gap: 10px; margin-top: 20px;">