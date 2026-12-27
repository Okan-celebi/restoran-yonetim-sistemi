<?php
/**
 * Personel Giriş Paneli
 */

$pageTitle = 'Personel Girişi | Restoran Yönetim Sistemi';
$activePage = 'login';
$rootPath = './';

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/auth.php';

// Zaten giriş yapmışsa kendi paneline yönlendir
if (isLoggedIn()) {
    $cur = currentUser();
    $dest = getRoleDashboardUrl($cur['rol'] ?? '', $rootPath);
    header("Location: {$dest}");
    exit;
}

$errorMessage = '';
$successMessage = '';

if (isset($_GET['logout'])) {
    $successMessage = 'Başarıyla çıkış yaptınız.';
}
if (isset($_GET['auth_required'])) {
    $errorMessage = 'Lütfen erişmek istediğiniz panel için yetkili kullanıcı ile giriş yapınız.';
}

// POST ile giriş talebi
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $kullaniciGirdisi = trim($_POST['kullanici'] ?? '');
    $sifre = trim($_POST['sifre'] ?? '');

    if (empty($kullaniciGirdisi) || empty($sifre)) {
        $errorMessage = 'Lütfen kullanıcı adı ve şifrenizi giriniz.';
    } else {
        // Kullanıcılar tablosunda KullaniciAdi, Ad, Soyad veya "Ad Soyad" ile ara
        $hasUsernameCol = ((int) dbColumn("SELECT CASE WHEN COL_LENGTH('dbo.Kullanıcılar', 'KullaniciAdi') IS NOT NULL THEN 1 ELSE 0 END") === 1);
        if ($hasUsernameCol) {
            $user = dbFetch("
                SELECT TOP 1 * FROM [Kullanıcılar]
                WHERE [KullaniciAdi] = ?
                   OR [Ad] = ?
                   OR [Soyad] = ?
                   OR ([Ad] + ' ' + [Soyad]) = ?
                ORDER BY CASE WHEN [KullaniciAdi] = ? THEN 0 ELSE 1 END, [KullanıcıİD] ASC
            ", [$kullaniciGirdisi, $kullaniciGirdisi, $kullaniciGirdisi, $kullaniciGirdisi, $kullaniciGirdisi]);
        } else {
            $user = dbFetch("
                SELECT TOP 1 * FROM [Kullanıcılar]
                WHERE [Ad] = ?
                   OR [Soyad] = ?
                   OR ([Ad] + ' ' + [Soyad]) = ?
                ORDER BY [KullanıcıİD] ASC
            ", [$kullaniciGirdisi, $kullaniciGirdisi, $kullaniciGirdisi]);
        }

        if ($user) {
            $dbSifre = $user['Şifre'] ?? '';
            $sifreDogru = ($sifre === $dbSifre) || password_verify($sifre, $dbSifre);

            if ($sifreDogru) {
                loginUser($user);
                $rol = $user['Rol'] ?? '';
                $hedef = getRoleDashboardUrl($rol, $rootPath);
                header("Location: {$hedef}");
                exit;
            } else {
                $errorMessage = 'Girdiğiniz şifre hatalıdır.';
            }
        } else {
            $errorMessage = 'Belirtilen kullanıcı adı ile kayıtlı personel bulunamadı.';
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="container py-5">
    <div class="card login-card shadow-lg">
        <div class="card-header bg-dark text-white text-center py-4 rounded-top-4 border-0">
            <div class="d-inline-flex p-3 rounded-circle bg-warning text-dark mb-2">
                <i class="bi bi-shield-lock-fill fs-3"></i>
            </div>
            <h4 class="fw-bold mb-1">Personel Giriş Paneli</h4>
            <span class="text-secondary small">Restoran & Kafe Otomasyonu</span>
        </div>

        <div class="card-body p-4 p-md-5">
            <?php if (!empty($errorMessage)): ?>
                <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-2 fs-5"></i>
                    <div><?= htmlspecialchars($errorMessage) ?></div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if (!empty($successMessage)): ?>
                <div class="alert alert-success alert-dismissible fade show d-flex align-items-center" role="alert">
                    <i class="bi bi-check-circle-fill me-2 fs-5"></i>
                    <div><?= htmlspecialchars($successMessage) ?></div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <form method="POST" action="login.php" id="loginForm">
                <div class="mb-3">
                    <label for="kullanici" class="form-label fw-semibold">Personel Adı / Kullanıcı</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light"><i class="bi bi-person"></i></span>
                        <input type="text" class="form-control" id="kullanici" name="kullanici" 
                               placeholder="Kullanıcı adınızı giriniz" required autofocus 
                               value="<?= htmlspecialchars($_POST['kullanici'] ?? '') ?>">
                    </div>
                </div>

                <div class="mb-4">
                    <label for="sifre" class="form-label fw-semibold">Giriş Şifresi</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light"><i class="bi bi-key"></i></span>
                        <input type="password" class="form-control" id="sifre" name="sifre" 
                               placeholder="Şifrenizi giriniz" required>
                    </div>
                </div>

                <div class="d-grid gap-2 mb-3">
                    <button type="submit" class="btn btn-primary btn-lg fw-semibold shadow-sm">
                        <i class="bi bi-box-arrow-in-right me-1"></i> Sisteme Giriş Yap
                    </button>
                </div>

                <div class="text-center">
                    <a href="index.php" class="text-decoration-none small text-muted">
                        <i class="bi bi-arrow-left"></i> Müşteri Menüsüne Geri Dön
                    </a>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
