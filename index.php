<?php
require_once 'includes/auth.php';

// Redirect jika sudah login
if (isLoggedIn()) {
    header('Location: ' . (isAdmin() ? 'admin/dashboard.php' : 'user/dashboard.php'));
    exit;
}

$error = '';
$success = '';
$tab = $_GET['tab'] ?? 'login';

// Handle Login
if ($_POST['action'] ?? '' === 'login') {
    $email = clean($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($email) || empty($password)) {
        $error = 'Email dan password wajib diisi.';
    } else {
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM users WHERE email = ? AND status = 'aktif'");
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();

        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['nama'] = $user['nama'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['foto'] = $user['foto'];
            header('Location: ' . ($user['role'] === 'admin' ? 'admin/dashboard.php' : 'user/dashboard.php'));
            exit;
        } else {
            $error = 'Email atau password salah, atau akun tidak aktif.';
        }
    }
}

// Handle Register
if ($_POST['action'] ?? '' === 'register') {
    $nama = clean($_POST['nama'] ?? '');
    $email = clean($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $konfirmasi = $_POST['konfirmasi'] ?? '';
    $no_hp = clean($_POST['no_hp'] ?? '');

    if (empty($nama) || empty($email) || empty($password)) {
        $error = 'Semua field wajib diisi.';
        $tab = 'register';
    } elseif ($password !== $konfirmasi) {
        $error = 'Password dan konfirmasi tidak cocok.';
        $tab = 'register';
    } elseif (strlen($password) < 6) {
        $error = 'Password minimal 6 karakter.';
        $tab = 'register';
    } else {
        $db = getDB();
        $check = $db->prepare("SELECT id FROM users WHERE email = ?");
        $check->bind_param('s', $email);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            $error = 'Email sudah terdaftar.';
            $tab = 'register';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $db->prepare("INSERT INTO users (nama, email, password, no_hp, role) VALUES (?, ?, ?, ?, 'user')");
            $stmt->bind_param('ssss', $nama, $email, $hash, $no_hp);
            if ($stmt->execute()) {
                $success = 'Registrasi berhasil! Silakan login.';
                $tab = 'login';
            } else {
                $error = 'Gagal mendaftar. Coba lagi.';
                $tab = 'register';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= APP_NAME ?> - Hello Kitty Library</title>
    <link href="https://fonts.googleapis.com/css2?family=Quicksand:wght@400;600;700&family=Cherry+Bomb+One&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        :root {
            --hk-pink: #FFB7D5;
            --hk-pink-dark: #FF85B3;
            --hk-pink-light: #FFE4EE;
            --hk-white: #FFFFFF;
            --hk-red: #FF0000;
            --hk-blue: #7CC0FF;
            --shadow: 0 10px 30px rgba(255, 133, 179, 0.3);
        }
        body {
            min-height: 100vh;
            background-color: var(--hk-pink-light);
            /* Pola polkadot lembut */
            background-image: radial-gradient(var(--hk-pink) 1px, transparent 1px);
            background-size: 20px 20px;
            font-family: 'Quicksand', sans-serif;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            overflow-x: hidden;
        }

        /* Elemen Dekorasi Hello Kitty */
        .deco {
            position: fixed;
            font-size: 4rem;
            opacity: 0.2;
            pointer-events: none;
            z-index: 0;
        }
        .deco-1 { top: 5%; left: 5%; transform: rotate(-15deg); }
        .deco-2 { bottom: 10%; right: 5%; transform: rotate(15deg); }
        .deco-3 { top: 50%; left: -2%; opacity: 0.1; }

        .container {
            width: 100%;
            max-width: 450px;
            padding: 20px;
            position: relative;
            z-index: 1;
        }

        .logo {
            text-align: center;
            margin-bottom: 25px;
        }
        .logo-icon {
            font-size: 4rem;
            filter: drop-shadow(0 5px 5px rgba(0,0,0,0.1));
            margin-bottom: 10px;
            display: block;
        }
        .logo h1 {
            font-family: 'Cherry Bomb One', cursive;
            font-size: 2.2rem;
            color: var(--hk-pink-dark);
            text-shadow: 2px 2px 0px var(--hk-white);
            -webkit-text-stroke: 1px var(--hk-pink-dark);
        }
        .logo p {
            color: var(--hk-pink-dark);
            font-weight: 600;
            font-size: 0.9rem;
        }

        .card {
            background: var(--hk-white);
            border-radius: 40px;
            border: 6px solid var(--hk-pink);
            box-shadow: var(--shadow);
            overflow: hidden;
        }

        .tabs {
            display: flex;
            background: var(--hk-pink-light);
        }
        .tab-btn {
            flex: 1;
            padding: 18px;
            background: none;
            border: none;
            font-family: 'Quicksand', sans-serif;
            font-weight: 700;
            font-size: 1rem;
            cursor: pointer;
            color: var(--hk-pink-dark);
            transition: all 0.3s;
        }
        .tab-btn.active {
            background: var(--hk-white);
            color: var(--hk-red);
            font-size: 1.1rem;
        }

        .tab-content { display: none; padding: 30px; }
        .tab-content.active { display: block; }

        .alert {
            padding: 12px;
            border-radius: 15px;
            font-size: 0.85rem;
            margin-bottom: 20px;
            font-weight: 600;
            border: 2px dashed;
        }
        .alert-danger { background: #FFF0F0; color: var(--hk-red); border-color: var(--hk-red); }
        .alert-success { background: #F0FFF4; color: #2D6A4F; border-color: #2D6A4F; }

        .form-group { margin-bottom: 15px; }
        .form-group label {
            display: block;
            font-size: 0.85rem;
            font-weight: 700;
            color: var(--hk-pink-dark);
            margin-left: 10px;
            margin-bottom: 5px;
        }
        .form-group input {
            width: 100%;
            padding: 12px 20px;
            border: 3px solid var(--hk-pink-light);
            border-radius: 25px;
            font-family: 'Quicksand', sans-serif;
            color: #555;
            outline: none;
            transition: all 0.2s;
        }
        .form-group input:focus {
            border-color: var(--hk-pink);
            background: #FFFBFC;
        }

        .btn-primary {
            width: 100%;
            padding: 15px;
            background: var(--hk-pink);
            background: linear-gradient(to bottom, var(--hk-pink), var(--hk-pink-dark));
            color: white;
            border: none;
            border-radius: 25px;
            font-family: 'Quicksand', sans-serif;
            font-size: 1.1rem;
            font-weight: 700;
            cursor: pointer;
            box-shadow: 0 4px 0px #D87093;
            transition: all 0.1s;
            margin-top: 10px;
        }
        .btn-primary:hover {
            transform: translateY(2px);
            box-shadow: 0 2px 0px #D87093;
        }
        .btn-primary:active {
            transform: translateY(4px);
            box-shadow: none;
        }

        .demo-info {
            margin-top: 20px;
            padding: 15px;
            background: var(--hk-pink-light);
            border-radius: 20px;
            border: 2px dotted var(--hk-pink);
            text-align: center;
        }
        .demo-info strong { color: var(--hk-red); font-size: 0.8rem; }
        .demo-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-top: 10px; }
        .demo-item {
            background: var(--hk-white);
            padding: 8px;
            border-radius: 12px;
            font-size: 0.75rem;
            color: var(--hk-pink-dark);
            font-weight: 600;
        }
        .badge-admin { color: var(--hk-red); }
        .badge-user { color: var(--hk-blue); }

        /* Pita Hello Kitty */
        .ribbon {
            position: absolute;
            top: -10px;
            right: -10px;
            width: 60px;
            height: 60px;
            background: var(--hk-red);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 10px rgba(0,0,0,0.1);
            z-index: 2;
        }
        .ribbon::before, .ribbon::after {
            content: '';
            position: absolute;
            width: 30px;
            height: 30px;
            background: var(--hk-red);
            border-radius: 50%;
        }
        .ribbon::before { left: -15px; }
        .ribbon::after { right: -15px; }
    </style>
</head>
<body>
<div class="deco deco-1">🎀</div>
<div class="deco deco-2">🌸</div>
<div class="deco deco-3">🍎</div>

<div class="container">
    <div class="logo">
        <span class="logo-icon">🐱</span>
        <h1><?= APP_NAME ?></h1>
        <p>Sweet Digital Library Access</p>
    </div>

    <div class="card" style="position: relative;">
        <div class="ribbon" title="Hello Kitty Ribbon">
            <div style="width: 15px; height: 15px; background: white; border-radius: 50%; z-index: 3;"></div>
        </div>

        <div class="tabs">
            <button class="tab-btn <?= $tab === 'login' ? 'active' : '' ?>" onclick="switchTab('login')">Login ✨</button>
            <button class="tab-btn <?= $tab === 'register' ? 'active' : '' ?>" onclick="switchTab('register')">Daftar 🎀</button>
        </div>

        <div class="tab-content <?= $tab === 'login' ? 'active' : '' ?>" id="tab-login">
            <?php if ($error && $tab === 'login'): ?>
                <div class="alert alert-danger">Oh no! <?= $error ?></div>
            <?php endif; ?>
            <?php if ($success): ?>
                <div class="alert alert-success">Yeay! <?= $success ?></div>
            <?php endif; ?>

            <form method="POST">
                <input type="hidden" name="action" value="login">
                <div class="form-group">
                    <label>Email Cantik</label>
                    <input type="email" name="email" placeholder="nama@email.com" required
                           value="<?= clean($_POST['email'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label>Password Rahasia</label>
                    <input type="password" name="password" placeholder="••••••••" required>
                </div>
                <button type="submit" class="btn-primary">Masuk Sekarang! ❤️</button>
            </form>

            <div class="demo-info">
                <strong>🐾 Akun Percobaan (pwd: password)</strong>
                <div class="demo-grid">
                    <div class="demo-item"><span class="badge-admin">ADMIN</span><br>admin@library.com</div>
                    <div class="demo-item"><span class="badge-user">USER</span><br>budi@mail.com</div>
                </div>
            </div>
        </div>

        <div class="tab-content <?= $tab === 'register' ? 'active' : '' ?>" id="tab-register">
            <?php if ($error && $tab === 'register'): ?>
                <div class="alert alert-danger">Ups! <?= $error ?></div>
            <?php endif; ?>

            <form method="POST">
                <input type="hidden" name="action" value="register">
                <div class="form-group">
                    <label>Nama Lengkap</label>
                    <input type="text" name="nama" placeholder="Siapa namamu?" required>
                </div>
                <div class="form-row" style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                    <div class="form-group">
                        <label>Email</label>
                        <input type="email" name="email" placeholder="Email aktif" required>
                    </div>
                    <div class="form-group">
                        <label>No. HP</label>
                        <input type="text" name="no_hp" placeholder="08xxx">
                    </div>
                </div>
                <div class="form-row" style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                    <div class="form-group">
                        <label>Password</label>
                        <input type="password" name="password" placeholder="Min 6 karakter" required>
                    </div>
                    <div class="form-group">
                        <label>Konfirmasi</label>
                        <input type="password" name="konfirmasi" placeholder="Ulangi lagi" required>
                    </div>
                </div>
                <button type="submit" class="btn-primary">Buat Akun Baru 🌸</button>
            </form>
        </div>
    </div>
</div>

<script>
function switchTab(tab) {
    document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
    document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));
    document.querySelector('#tab-' + tab).classList.add('active');
    // Mencari tombol yang diklik berdasarkan teks atau urutan jika perlu
    event.target.classList.add('active');
}
</script>
</body>
</html>
