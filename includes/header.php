<?php
/**
 * Ortak Arayüz Başlığı (Header)
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/auth.php';

$restoranAdi = trim(getSystemSetting('RestoranAdi', 'Restoran Sipariş & Yönetim')) ?: 'Restoran Sipariş & Yönetim';
$pageTitle = $pageTitle ?? $restoranAdi;
$activePage = $activePage ?? '';
$isLoggedIn = isLoggedIn();
$currentUser = currentUser();
$rootPath = $rootPath ?? './';

// Aktif işletme modu
$aktifMod = getSetting('isletme_modu', 'Garsonlu');
$modBadgeInfo = match($aktifMod) {
    'Garsonlu'   => ['icon' => 'bi-person-badge', 'class' => 'bg-info text-dark', 'label' => 'Garsonlu Servis'],
    'Kasadan'    => ['icon' => 'bi-cash-coin', 'class' => 'bg-warning text-dark', 'label' => 'Kasadan Sipariş'],
    'Self-Servis'=> ['icon' => 'bi-phone', 'class' => 'bg-primary text-white', 'label' => 'Self-Servis (QR)'],
    default      => ['icon' => 'bi-gear', 'class' => 'bg-secondary text-white', 'label' => $aktifMod]
};

// Bekleyen müşteri masa çağrıları (personel oturumunda üst bar bildirim zili için)
$canSeeCallBell = ($isLoggedIn && hasRole(['Garson', 'Kasa', 'Yönetici']));
$bekleyenTaleplerNav = [];
$bekleyenTalepSayisi = 0;
if ($canSeeCallBell) {
    try {
        $bekleyenTaleplerNav = dbQuery("
            SELECT [TalepİD], [MasaİD], [MasaNo], [TalepTuru],
                   CONVERT(VARCHAR(8), [OlusturmaZamani], 108) AS [Saat]
            FROM [MasaTalepleri]
            WHERE [Durum] = N'Bekliyor'
            ORDER BY [TalepİD] DESC
        ");
        $bekleyenTalepSayisi = count($bekleyenTaleplerNav);
    } catch (Exception $e) {
        $bekleyenTaleplerNav = [];
        $bekleyenTalepSayisi = 0;
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Custom CSS -->
    <link href="<?= htmlspecialchars(assetUrl('assets/css/style.css', $rootPath)) ?>" rel="stylesheet">
    <script>window.APP_ROOT = <?= json_encode($rootPath) ?>;</script>
    <?php if ($isLoggedIn): ?>
        <script src="<?= htmlspecialchars(assetUrl('assets/js/live_panel.js', $rootPath)) ?>" defer></script>
    <?php endif; ?>
</head>
<body class="bg-light d-flex flex-column min-vh-100">

<!-- Üst Navigasyon Çubuğu -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark sticky-top shadow-sm">
    <div class="container-fluid px-3 px-lg-4">
        <a class="navbar-brand d-flex align-items-center gap-2 fw-bold text-truncate" style="max-width: 260px;" href="<?= $rootPath ?>index.php" title="<?= htmlspecialchars($restoranAdi) ?>">
            <i class="bi bi-cup-hot-fill text-warning fs-4 flex-shrink-0"></i>
            <span class="text-truncate"><?= htmlspecialchars($restoranAdi) ?></span>
        </a>

        <!-- Aktif İşletme Modu Rozeti -->
        <div class="d-flex align-items-center me-2">
            <span class="badge <?= $modBadgeInfo['class'] ?> d-flex align-items-center gap-1 px-2 py-1 rounded-pill" title="Aktif İşletme Çalışma Modu">
                <i class="bi <?= $modBadgeInfo['icon'] ?>"></i>
                <span class="small fw-semibold"><?= $modBadgeInfo['label'] ?></span>
            </span>
        </div>

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarContent">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="navbarContent">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <li class="nav-item">
                    <a class="nav-link <?= ($activePage === 'menu') ? 'active' : '' ?>" href="<?= $rootPath ?>index.php">
                        <i class="bi bi-book me-1"></i> Menü
                    </a>
                </li>
                <?php if ($isLoggedIn && (hasRole('Garson') || hasRole('Yönetici'))): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= ($activePage === 'garson') ? 'active' : '' ?>" href="<?= $rootPath ?>garson/index.php">
                            <i class="bi bi-person-badge me-1"></i> Garson Paneli
                        </a>
                    </li>
                <?php endif; ?>
                <?php if ($isLoggedIn && (hasRole('Mutfak') || hasRole('Yönetici'))): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= ($activePage === 'mutfak') ? 'active' : '' ?>" href="<?= $rootPath ?>mutfak/index.php">
                            <i class="bi bi-fire me-1"></i> Mutfak Paneli
                        </a>
                    </li>
                <?php endif; ?>
                <?php if ($isLoggedIn && (hasRole('Kasa') || hasRole('Yönetici'))): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= ($activePage === 'kasa') ? 'active' : '' ?>" href="<?= $rootPath ?>kasa/index.php">
                            <i class="bi bi-cash-stack me-1"></i> Kasa Paneli
                        </a>
                    </li>
                <?php endif; ?>
                <?php if ($isLoggedIn && hasRole('Yönetici')): ?>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle text-warning <?= (strpos($activePage, 'yonetici') !== false) ? 'active' : '' ?>" href="#" role="button" data-bs-toggle="dropdown">
                            <i class="bi bi-shield-lock me-1"></i> Yönetici Paneli
                        </a>
                        <ul class="dropdown-menu shadow">
                            <li><a class="dropdown-item" href="<?= $rootPath ?>yonetici/index.php"><i class="bi bi-speedometer2 me-2"></i> Kontrol Paneli & Analiz</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><h6 class="dropdown-header">İşletme Yönetimi</h6></li>
                            <li><a class="dropdown-item" href="<?= $rootPath ?>yonetici/kategoriler.php"><i class="bi bi-tags me-2"></i> Kategori Yönetimi</a></li>
                            <li><a class="dropdown-item" href="<?= $rootPath ?>yonetici/urunler.php"><i class="bi bi-egg-fried me-2"></i> Ürün & Stok Yönetimi</a></li>
                            <li><a class="dropdown-item" href="<?= $rootPath ?>yonetici/masalar.php"><i class="bi bi-grid-3x3 me-2"></i> Masa Yönetimi</a></li>
                            <li><a class="dropdown-item" href="<?= $rootPath ?>yonetici/baski_merkezi.php"><i class="bi bi-printer-fill me-2"></i> Baskı &amp; Tasarım Merkezi</a></li>
                            <li><a class="dropdown-item" href="<?= $rootPath ?>yonetici/personel.php"><i class="bi bi-people me-2"></i> Personel (Kullanıcılar)</a></li>
                            <li><a class="dropdown-item" href="<?= $rootPath ?>yonetici/ayarlar.php"><i class="bi bi-sliders me-2"></i> İşletme Ayarları</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="<?= $rootPath ?>kasa/z_raporu.php"><i class="bi bi-printer me-2"></i> Gün Sonu Özeti (Z-Raporu)</a></li>
                        </ul>
                    </li>
                <?php endif; ?>
            </ul>

            <div class="d-flex align-items-center gap-2 flex-nowrap">
                <?php if ($canSeeCallBell): ?>
                    <div class="dropdown" id="staffCallBellWrapper">
                        <button class="btn btn-outline-light btn-sm position-relative d-inline-flex align-items-center justify-content-center px-2 py-1"
                                type="button" id="staffCallBellBtn" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" title="Masa Çağrıları (Garson / Hesap)">
                            <i class="bi bi-bell-fill fs-5 <?= $bekleyenTalepSayisi > 0 ? 'text-warning' : '' ?>" id="staffCallBellIcon"></i>
                            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger js-nav-call-badge <?= $bekleyenTalepSayisi > 0 ? '' : 'd-none' ?>" id="bellCallCountBadge">
                                <?= $bekleyenTalepSayisi ?>
                            </span>
                        </button>
                        <div class="dropdown-menu dropdown-menu-end shadow-lg p-0 bell-dropdown-menu" id="bellCallsDropdownMenu">
                            <div class="px-3 py-2 bg-dark text-white d-flex justify-content-between align-items-center rounded-top">
                                <span class="small fw-bold"><i class="bi bi-bell-fill text-warning me-1"></i> Masa Çağrıları</span>
                                <span class="badge bg-danger rounded-pill" id="bellDropdownCountBadge"><?= $bekleyenTalepSayisi ?> Bekleyen</span>
                            </div>
                            <div id="bellCallsList" class="p-2" style="max-height: 320px; overflow-y: auto;">
                                <?php if (empty($bekleyenTaleplerNav)): ?>
                                    <div class="text-center text-muted small py-3">
                                        <i class="bi bi-check2-circle text-success d-block fs-4 mb-1"></i>
                                        Bekleyen masa çağrısı bulunmuyor.
                                    </div>
                                <?php else: ?>
                                    <?php foreach ($bekleyenTaleplerNav as $t): ?>
                                        <?php $isHesap = ($t['TalepTuru'] === 'Hesap İste'); ?>
                                        <div class="d-flex justify-content-between align-items-center gap-2 p-2 border-bottom js-bell-call-row" data-talep-id="<?= (int)$t['TalepİD'] ?>">
                                            <div class="min-w-0">
                                                <div class="d-flex align-items-center gap-1 mb-1">
                                                    <span class="badge bg-dark">Masa <?= htmlspecialchars($t['MasaNo']) ?></span>
                                                    <span class="badge <?= $isHesap ? 'bg-danger' : 'bg-warning text-dark' ?>"><?= htmlspecialchars($t['TalepTuru']) ?></span>
                                                </div>
                                                <small class="text-muted"><i class="bi bi-clock me-1"></i><?= htmlspecialchars($t['Saat']) ?></small>
                                            </div>
                                            <button type="button" class="btn btn-success btn-sm fw-bold text-nowrap" onclick="resolveTableRequest(<?= (int)$t['TalepİD'] ?>, this)">
                                                <i class="bi bi-check2-circle me-1"></i> İlgilenildi
                                            </button>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
                <?php
                    $showCartBtn = ($activePage === 'garson') || ($activePage === 'menu' && $aktifMod === 'Self-Servis');
                ?>
                <?php if ($showCartBtn): ?>
                    <button class="btn btn-warning btn-sm position-relative d-inline-flex align-items-center justify-content-center px-2 py-1 text-nowrap" type="button" data-bs-toggle="offcanvas" data-bs-target="#cartOffcanvas" title="Sipariş Sepeti">
                        <i class="bi bi-bag-check-fill fs-5"></i>
                        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" id="cartCountBadge">
                            0
                        </span>
                    </button>
                <?php endif; ?>

                <?php if ($isLoggedIn && $currentUser): ?>
                    <?php 
                        $badgeClass = match($currentUser['rol']) {
                            'Yönetici' => 'bg-danger',
                            'Garson'   => 'bg-primary',
                            'Mutfak'   => 'bg-warning text-dark',
                            'Kasa'     => 'bg-success',
                            default    => 'bg-secondary'
                        };
                        $dashUrl = getRoleDashboardUrl($currentUser['rol'], $rootPath);
                    ?>
                    <div class="dropdown">
                        <button class="btn btn-outline-light btn-sm dropdown-toggle d-flex align-items-center gap-2 text-nowrap" type="button" data-bs-toggle="dropdown">
                            <i class="bi bi-person-circle"></i>
                            <span><?= htmlspecialchars($currentUser['tam_ad']) ?></span>
                            <span class="badge <?= $badgeClass ?>"><?= htmlspecialchars($currentUser['rol']) ?></span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow">
                            <li><h6 class="dropdown-header">Aktif Kullanıcı</h6></li>
                            <li>
                                <a class="dropdown-item fw-semibold" href="<?= $dashUrl ?>">
                                    <i class="bi bi-speedometer2 me-2"></i> <?= htmlspecialchars($currentUser['rol']) ?> Paneli
                                </a>
                            </li>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <a class="dropdown-item text-danger" href="<?= $rootPath ?>logout.php">
                                    <i class="bi bi-box-arrow-right me-2"></i> Çıkış Yap
                                </a>
                            </li>
                        </ul>
                    </div>
                <?php else: ?>
                    <a href="<?= $rootPath ?>login.php" class="btn btn-outline-warning btn-sm d-flex align-items-center gap-2 text-nowrap">
                        <i class="bi bi-shield-lock-fill"></i>
                        <span class="d-none d-sm-inline">Personel Girişi</span>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>

<main class="flex-grow-1">
