<?php
require_once '../includes/auth.php';
requireAdmin();
$db = getDB();

$bulan = (int)($_GET['bulan'] ?? date('m'));
$tahun = (int)($_GET['tahun'] ?? date('Y'));
$bulan_str = sprintf('%04d-%02d', $tahun, $bulan);

// --- Pengambilan Data Statistik ---
$stats_bulan = [
    'total_pinjam' => $db->query("SELECT COUNT(*) c FROM peminjaman WHERE DATE_FORMAT(tanggal_pinjam,'%Y-%m')='$bulan_str'")->fetch_assoc()['c'],
    'dikembalikan' => $db->query("SELECT COUNT(*) c FROM peminjaman WHERE status='dikembalikan' AND DATE_FORMAT(tanggal_kembali_aktual,'%Y-%m')='$bulan_str'")->fetch_assoc()['c'],
    'terlambat'    => $db->query("SELECT COUNT(*) c FROM peminjaman WHERE status='terlambat'")->fetch_assoc()['c'],
    'total_denda'  => $db->query("SELECT COALESCE(SUM(denda),0) c FROM peminjaman WHERE status='dikembalikan' AND DATE_FORMAT(tanggal_kembali_aktual,'%Y-%m')='$bulan_str'")->fetch_assoc()['c'],
    'anggota_baru' => $db->query("SELECT COUNT(*) c FROM users WHERE role='user' AND DATE_FORMAT(created_at,'%Y-%m')='$bulan_str'")->fetch_assoc()['c'],
];

// Buku terpopuler
$top_buku = $db->query("SELECT b.judul, b.pengarang, COUNT(p.id) as total
    FROM peminjaman p JOIN buku b ON p.buku_id=b.id
    WHERE DATE_FORMAT(p.tanggal_pinjam,'%Y-%m')='$bulan_str'
    GROUP BY b.id ORDER BY total DESC LIMIT 10");

// Anggota teraktif
$top_user = $db->query("SELECT u.nama, u.email, COUNT(p.id) as total
    FROM peminjaman p JOIN users u ON p.user_id=u.id
    WHERE DATE_FORMAT(p.tanggal_pinjam,'%Y-%m')='$bulan_str'
    GROUP BY u.id ORDER BY total DESC LIMIT 10");

// Rekap kategori
$per_kategori = $db->query("SELECT k.nama_kategori, COUNT(p.id) as total
    FROM peminjaman p JOIN buku b ON p.buku_id=b.id
    LEFT JOIN kategori k ON b.kategori_id=k.id
    WHERE DATE_FORMAT(p.tanggal_pinjam,'%Y-%m')='$bulan_str'
    GROUP BY k.id ORDER BY total DESC");

$nama_bulan = ['','Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
$page_title = 'Laporan Perpustakaan';
$base = '../';
include '../includes/header.php';
?>

<style>
    .report-filter { background: white; border-radius: 20px; padding: 20px; border: 2px solid var(--hk-pink-light); margin-bottom: 25px; }
    .stat-card-hk { border-radius: 20px; padding: 20px; display: flex; align-items: center; gap: 15px; color: white; transition: transform 0.3s; }
    .stat-card-hk:hover { transform: translateY(-5px); }
    .stat-card-hk.blue { background: linear-gradient(135deg, #A7C7E7, #7FB3D5); }
    .stat-card-hk.green { background: linear-gradient(135deg, #B2E2D2, #82C9B1); }
    .stat-card-hk.pink { background: linear-gradient(135deg, #FFB7D5, #FF91BC); }
    .stat-card-hk.gold { background: linear-gradient(135deg, #F9E79F, #F4D03F); color: #856404; }
    .stat-card-hk.purple { background: linear-gradient(135deg, #D7BDE2, #BB8FCE); }
    
    .stat-icon-circle { width: 50px; height: 50px; background: rgba(255,255,255,0.3); border-radius: 15px; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; }
    .stat-val { font-size: 1.8rem; font-weight: 800; line-height: 1; }
    .stat-name { font-size: 0.75rem; font-weight: 700; text-transform: uppercase; opacity: 0.9; }

    .rank-number { width: 24px; height: 24px; background: var(--hk-pink-light); color: var(--hk-pink-dark); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: 0.75rem; }
</style>

<div class="report-filter">
    <form method="GET" style="display:flex; gap:15px; align-items:flex-end; flex-wrap:wrap">
        <div style="flex: 1; min-width: 150px;">
            <label style="display:block; font-weight:700; color:var(--hk-pink-dark); margin-bottom:5px; font-size:0.85rem">📅 Pilih Bulan</label>
            <select name="bulan" style="border-radius: 12px; border: 2px solid var(--hk-pink-light);">
                <?php for ($i=1;$i<=12;$i++): ?>
                <option value="<?= $i ?>" <?= $bulan==$i?'selected':'' ?>><?= $nama_bulan[$i] ?></option>
                <?php endfor; ?>
            </select>
        </div>
        <div style="flex: 1; min-width: 120px;">
            <label style="display:block; font-weight:700; color:var(--hk-pink-dark); margin-bottom:5px; font-size:0.85rem">📅 Pilih Tahun</label>
            <select name="tahun" style="border-radius: 12px; border: 2px solid var(--hk-pink-light);">
                <?php for ($y=date('Y'); $y>=2020; $y--): ?>
                <option value="<?= $y ?>" <?= $tahun==$y?'selected':'' ?>><?= $y ?></option>
                <?php endfor; ?>
            </select>
        </div>
        <button type="submit" class="btn btn-primary" style="border-radius: 12px; padding: 10px 25px; height: 42px;">
            📊 Tampilkan Laporan
        </button>
    </form>
</div>

<div style="margin-bottom: 25px;">
    <h2 style="font-family:'Quicksand',sans-serif; color:var(--hk-pink-dark); font-weight:800; margin:0;">
        🌸 Ringkasan Aktivitas
    </h2>
    <p style="color:#999; font-size: 0.9rem;">Periode: <strong><?= $nama_bulan[$bulan] ?> <?= $tahun ?></strong></p>
</div>

<div class="stats-grid" style="margin-bottom: 30px;">
    <div class="stat-card-hk blue">
        <div class="stat-icon-circle">📚</div>
        <div>
            <div class="stat-val"><?= $stats_bulan['total_pinjam'] ?></div>
            <div class="stat-name">Peminjaman</div>
        </div>
    </div>
    <div class="stat-card-hk green">
        <div class="stat-icon-circle">✅</div>
        <div>
            <div class="stat-val"><?= $stats_bulan['dikembalikan'] ?></div>
            <div class="stat-name">Selesai</div>
        </div>
    </div>
    <div class="stat-card-hk pink">
        <div class="stat-icon-circle">🍎</div>
        <div>
            <div class="stat-val"><?= $stats_bulan['terlambat'] ?></div>
            <div class="stat-name">Terlambat</div>
        </div>
    </div>
    <div class="stat-card-hk gold">
        <div class="stat-icon-circle">💰</div>
        <div>
            <div class="stat-val" style="font-size: 1.4rem"><?= formatRupiah($stats_bulan['total_denda']) ?></div>
            <div class="stat-name">Kas Denda</div>
        </div>
    </div>
    <div class="stat-card-hk purple">
        <div class="stat-icon-circle">✨</div>
        <div>
            <div class="stat-val"><?= $stats_bulan['anggota_baru'] ?></div>
            <div class="stat-name">Member Baru</div>
        </div>
    </div>
</div>

<div style="display:grid; grid-template-columns: 1.2fr 1fr; gap:25px;">
    
    <div class="card" style="border-radius: 25px; border: 2px solid var(--hk-pink-light); overflow: hidden;">
        <div class="card-header" style="background: #FFF0F5; border-bottom: 2px solid var(--hk-pink-light);">
            <h3 style="font-family:'Quicksand',sans-serif; color:var(--hk-pink-dark); font-weight:800; margin:0; font-size: 1.1rem;">🏆 Buku Paling Dicari</h3>
        </div>
        <div class="table-responsive">
            <table class="table">
                <tbody>
                <?php if ($top_buku->num_rows > 0): $rank=1; while ($row=$top_buku->fetch_assoc()): ?>
                <tr style="border-bottom: 1px solid #FFF5F8;">
                    <td style="width: 40px;"><div class="rank-number"><?= $rank++ ?></div></td>
                    <td>
                        <div style="font-weight:700; color: #555; font-size: 0.85rem;"><?= htmlspecialchars($row['judul']) ?></div>
                        <div style="font-size:0.7rem; color:#999;"><?= htmlspecialchars($row['pengarang']) ?></div>
                    </td>
                    <td style="text-align: right;">
                        <span class="badge" style="background: var(--hk-pink-light); color: var(--hk-pink-dark); font-weight: 800;">
                            <?= $row['total'] ?>× Pinjam
                        </span>
                    </td>
                </tr>
                <?php endwhile; else: ?>
                <tr><td colspan="3"><div class="empty-state">Belum ada aktivitas bulan ini</div></td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div style="display: flex; flex-direction: column; gap: 25px;">
        <div class="card" style="border-radius: 25px; border: 2px solid var(--hk-pink-light); overflow: hidden;">
            <div class="card-header" style="background: #FFF0F5; border-bottom: 2px solid var(--hk-pink-light);">
                <h3 style="font-family:'Quicksand',sans-serif; color:var(--hk-pink-dark); font-weight:800; margin:0; font-size: 1.1rem;">🎀 Sahabat Teraktif</h3>
            </div>
            <div class="table-responsive">
                <table class="table">
                    <tbody>
                    <?php if ($top_user->num_rows > 0): while ($row=$top_user->fetch_assoc()): ?>
                    <tr style="border-bottom: 1px solid #FFF5F8;">
                        <td>
                            <div style="font-weight:700; color: #555; font-size: 0.85rem;"><?= htmlspecialchars($row['nama']) ?></div>
                            <div style="font-size:0.7rem; color:#999;"><?= htmlspecialchars($row['email']) ?></div>
                        </td>
                        <td style="text-align: right; font-weight: 800; color: var(--hk-pink);"><?= $row['total'] ?> Buku</td>
                    </tr>
                    <?php endwhile; else: ?>
                    <tr><td colspan="2"><div class="empty-state">Belum ada data</div></td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card" style="border-radius: 25px; border: 2px solid var(--hk-pink-light); padding: 20px;">
            <h3 style="font-family:'Quicksand',sans-serif; color:var(--hk-pink-dark); font-weight:800; margin-bottom:15px; font-size: 1.1rem;">📂 Berdasarkan Kategori</h3>
            <?php if ($per_kategori->num_rows > 0): while ($row=$per_kategori->fetch_assoc()): ?>
            <div style="display:flex; justify-content:space-between; align-items:center; padding:10px 0; border-bottom:1px dashed #FFE4E1;">
                <span style="font-size:0.85rem; font-weight:600; color: #666;">🎀 <?= htmlspecialchars($row['nama_kategori']??'Lain-lain') ?></span>
                <span style="background:#FDF2F8; color:var(--hk-pink); padding: 2px 10px; border-radius: 10px; font-size: 0.8rem; font-weight: 800;"><?= $row['total'] ?></span>
            </div>
            <?php endwhile; else: ?>
            <div class="empty-state">Data kosong</div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
