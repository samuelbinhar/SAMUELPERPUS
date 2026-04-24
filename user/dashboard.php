<?php
require_once '../includes/auth.php';
requireUser();
$db = getDB();
$uid = (int)$_SESSION['user_id'];

// Update terlambat
$db->query("UPDATE peminjaman SET status='terlambat' WHERE status='dipinjam' AND tanggal_kembali_rencana < CURDATE() AND user_id=$uid");

$stats = [
    'dipinjam'     => $db->query("SELECT COUNT(*) c FROM peminjaman WHERE user_id=$uid AND status='dipinjam'")->fetch_assoc()['c'],
    'menunggu'     => $db->query("SELECT COUNT(*) c FROM peminjaman WHERE user_id=$uid AND status='menunggu'")->fetch_assoc()['c'],
    'terlambat'    => $db->query("SELECT COUNT(*) c FROM peminjaman WHERE user_id=$uid AND status='terlambat'")->fetch_assoc()['c'],
    'total_pinjam' => $db->query("SELECT COUNT(*) c FROM peminjaman WHERE user_id=$uid")->fetch_assoc()['c'],
];

$page_title = 'Beranda Hello Kitty';
$base = '../';
include '../includes/header.php';
?>

<style>
    :root {
        --hk-pink: #FFB7D5;
        --hk-pink-dark: #FF85B3;
        --hk-pink-light: #FFE4EE;
        --hk-red: #FF0000;
        --hk-blue: #7CC0FF;
    }

    /* Override gaya kartu statistik */
    .stat-card {
        border-radius: 20px !important;
        border: 3px solid var(--hk-pink-light) !important;
        transition: transform 0.2s;
    }
    .stat-card:hover { transform: scale(1.05); }
    .stat-card.blue { background: #EBF5FF; color: #5599FF; }
    .stat-card.orange { background: #FFF5E6; color: #FFA31A; }
    .stat-card.red { background: #FFE6E6; color: var(--hk-red); }
    .stat-card.green { background: #E6FFFA; color: #27AE60; }

    .card {
        border-radius: 25px !important;
        border: 4px solid var(--hk-pink-light) !important;
        box-shadow: 0 8px 20px rgba(255, 183, 213, 0.2) !important;
    }

    .btn-gold {
        background: linear-gradient(to bottom, var(--hk-pink), var(--hk-pink-dark)) !important;
        border: none !important;
        color: white !important;
        border-radius: 20px !important;
        box-shadow: 0 4px 0 #D87093 !important;
    }

    .badge-terlambat { background-color: var(--hk-red) !important; }
    .badge-dipinjam { background-color: var(--hk-blue) !important; }
    .badge-menunggu { background-color: var(--hk-pink-dark) !important; }
</style>

<div style="background:linear-gradient(135deg, var(--hk-pink), var(--hk-pink-dark)); border-radius:30px; padding:35px; margin-bottom:24px; color:#fff; position:relative; overflow:hidden; border: 5px solid #fff; box-shadow: 0 10px 25px rgba(255, 133, 179, 0.3)">
    <div style="position:absolute; right:10px; top:10px; font-size:9rem; opacity:.2; transform: rotate(15deg)">🐱</div>
    <div style="position:absolute; left:-20px; bottom:-20px; font-size:6rem; opacity:.1">🎀</div>
    
    <div style="font-size:.9rem; letter-spacing:2px; text-transform:uppercase; font-weight:bold; opacity:.9; margin-bottom:8px">✨ Konnichiwa! ✨</div>
    <h2 style="font-family:'Quicksand', sans-serif; font-size:2.2rem; font-weight:900; margin-bottom:6px; text-shadow: 2px 2px 0px rgba(0,0,0,0.1)">
        <?= htmlspecialchars($_SESSION['nama']) ?> 🎀
    </h2>
    <p style="opacity:.9; font-size:1rem; font-weight: 500">Ayo temukan buku favoritmu di dunia pink ini!</p>
    <a href="katalog.php" class="btn btn-gold" style="margin-top:20px; padding: 10px 25px; font-weight: bold">
        🌸 Jelajahi Katalog Cantik →
    </a>
</div>

<div class="stats-grid">
    <div class="stat-card blue"><div class="stat-icon">🎀</div><div><div class="stat-label">Dipinjam</div><div class="stat-value"><?= $stats['dipinjam'] ?></div></div></div>
    <div class="stat-card orange"><div class="stat-icon">🍭</div><div><div class="stat-label">Menunggu</div><div class="stat-value"><?= $stats['menunggu'] ?></div></div></div>
    <div class="stat-card red"><div class="stat-icon">🍎</div><div><div class="stat-label">Terlambat</div><div class="stat-value"><?= $stats['terlambat'] ?></div></div></div>
    <div class="stat-card green"><div class="stat-icon">🌸</div><div><div class="stat-label">Riwayat</div><div class="stat-value"><?= $stats['total_pinjam'] ?></div></div></div>
</div>

<?php if ($stats['terlambat'] > 0): ?>
<div class="alert" style="background: #FFF0F0; border: 2px dashed var(--hk-red); color: var(--hk-red); border-radius: 15px; padding: 15px; margin-bottom: 20px; font-weight: bold">
    🍎 Oh no! Ada <strong><?= $stats['terlambat'] ?> buku</strong> yang terlambat. Segera kembalikan ya, jangan lupa! 🎀
</div>
<?php endif; ?>

<div style="display:grid; grid-template-columns:3fr 2fr; gap:24px">

    <div class="card">
        <div class="card-header" style="background: var(--hk-pink-light); border-radius: 20px 20px 0 0; border-bottom: 2px solid var(--hk-pink)">
            <h3 class="card-title" style="color: var(--hk-pink-dark); font-weight: bold">🐱 Buku yang Aku Bawa</h3>
            <a href="peminjaman.php" class="btn btn-sm" style="color: var(--hk-pink-dark); font-weight: bold">Lihat Semua 🎀</a>
        </div>
        <div style="padding: 20px">
            <?php 
            $aktif = $db->query("SELECT p.*, b.judul, b.pengarang FROM peminjaman p JOIN buku b ON p.buku_id=b.id WHERE p.user_id=$uid AND p.status IN ('dipinjam','terlambat','menunggu') ORDER BY p.created_at DESC");
            if ($aktif->num_rows > 0): 
            ?>
            <?php while ($row = $aktif->fetch_assoc()): ?>
            <div style="display:flex; gap:16px; padding:15px 0; border-bottom: 2px dashed var(--hk-pink-light)">
                <div style="width:50px; height:65px; background:var(--hk-pink-light); border-radius:12px; display:flex; align-items:center; justify-content:center; font-size:1.8rem; border: 2px solid var(--hk-pink)">🍎</div>
                <div style="flex:1">
                    <div style="font-weight:700; color: var(--hk-pink-dark)"><?= htmlspecialchars($row['judul']) ?></div>
                    <div style="font-size:.8rem; color:#888"><?= htmlspecialchars($row['pengarang']) ?></div>
                    <div style="margin-top:8px">
                        <span class="badge badge-<?= $row['status'] ?>" style="border-radius: 10px; padding: 4px 12px"><?= ucfirst($row['status']) ?></span>
                        <span style="font-size:.75rem; margin-left: 10px; color: #aaa">📅 Sampai: <?= date('d M Y', strtotime($row['tanggal_kembali_rencana'])) ?></span>
                    </div>
                </div>
            </div>
            <?php endwhile; ?>
            <?php else: ?>
            <div style="text-align:center; padding:30px; color: var(--hk-pink-dark)">
                <div style="font-size:3rem">🐾</div>
                <p>Belum ada buku yang dipinjam. Ayo cari!</p>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-header" style="background: #F0F8FF; border-radius: 20px 20px 0 0; border-bottom: 2px solid var(--hk-blue)">
            <h3 class="card-title" style="color: var(--hk-blue); font-weight: bold">✨ Koleksi Baru ✨</h3>
        </div>
        <div style="padding: 20px">
            <?php 
            $buku_baru = $db->query("SELECT id, judul, pengarang, stok_tersedia FROM buku ORDER BY created_at DESC LIMIT 6");
            while ($row = $buku_baru->fetch_assoc()): 
            ?>
            <div style="display:flex; justify-content:space-between; align-items:center; padding:12px 0; border-bottom: 1px solid #f0f0f0">
                <div style="max-width: 70%">
                    <div style="font-weight:600; font-size:.85rem; color: #555"><?= htmlspecialchars($row['judul']) ?></div>
                    <div style="font-size:.7rem; color: #999"><?= htmlspecialchars($row['pengarang']) ?></div>
                </div>
                <?php if ($row['stok_tersedia'] > 0): ?>
                    <a href="katalog.php?pinjam=<?= $row['id'] ?>" class="btn btn-sm" style="background: var(--hk-pink-light); color: var(--hk-pink-dark); border-radius: 15px; font-weight: bold">Pinjam 🎀</a>
                <?php else: ?>
                    <span style="font-size:.7rem; color: var(--hk-red); font-weight: bold">Habis 🍎</span>
                <?php endif; ?>
            </div>
            <?php endwhile; ?>
        </div>
    </div>

</div>

<?php include '../includes/footer.php'; ?>