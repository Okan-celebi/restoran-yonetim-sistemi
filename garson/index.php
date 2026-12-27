<?php
/**
 * Garson Servis & Mobil Hızlı POS Paneli
 */

$pageTitle = 'Garson Paneli | Restoran Sipariş & Yönetim';
$activePage = 'garson';
$rootPath = '../';

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/order_service.php';

requireAuth(['Garson', 'Yönetici']);
expireOverdueReservations();

$currentUser = currentUser();
$orderSuccessMessage = '';
$orderErrorMessage = '';
$clearCartJs = false;

// 1. "Teslim Edildi" Onayı (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'deliver_item') {
    $detayId = (int)($_POST['detay_id'] ?? 0);
    if ($detayId > 0) {
        if (deliverOrderItem($detayId)) {
            $orderSuccessMessage = "Sipariş (#{$detayId}) masaya teslim edildi olarak işaretlendi.";
        } else {
            $orderErrorMessage = "Teslimat onaylanırken hata oluştu.";
        }
    }
}

// 2. Tek Tıkla "+1" Tekrar Sipariş (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'repeat_item') {
    $detayId = (int)($_POST['detay_id'] ?? 0);
    $res = repeatOrderItem($detayId, (int)$currentUser['id']);
    if ($res['success']) {
        $orderSuccessMessage = "Masa {$res['masaNo']} için +1 tekrar sipariş mutfağa iletildi.";
    } else {
        $orderErrorMessage = $res['error'] ?? 'Tekrar sipariş oluşturulamadı.';
    }
}

// 3. Sebep Seçmeli "İptal / İkram" İşlemi (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'cancel_or_comp_item') {
    $detayId = (int)($_POST['detay_id'] ?? 0);
    $sebep = trim($_POST['sebep'] ?? '');
    $res = cancelOrCompOrderItem($detayId, $sebep);
    if ($res['success']) {
        $orderSuccessMessage = $res['message'];
    } else {
        $orderErrorMessage = $res['error'] ?? 'İşlem tamamlanamadı.';
    }
}

// 4. Garson Sipariş Gönderimi (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'submit_order') {
    $seciliMasa = (int)($_POST['masa_id'] ?? 1);
    $cartDataRaw = $_POST['cart_data'] ?? '[]';
    $siparisNotu = trim($_POST['siparis_notu'] ?? '');
    $cartItems = json_decode($cartDataRaw, true);

    if (empty($cartItems) || !is_array($cartItems)) {
        $orderErrorMessage = 'Sepette ürün bulunamadı.';
    } else {
        $res = processOrder($seciliMasa, $cartItems, (int)$currentUser['id'], $siparisNotu);
        if ($res['success']) {
            $orderSuccessMessage = "Masa " . htmlspecialchars($res['masaNo']) . " için sipariş mutfağa iletildi! (Adisyon #" . $res['adisyonId'] . " • " . number_format($res['eklenenTutar'], 2, ',', '.') . " ₺)";
            $clearCartJs = true;
        } else {
            $orderErrorMessage = 'Sipariş işlenemedi: ' . $res['error'];
        }
    }
}

// 5. Rezervasyon Check-in (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'checkin_reservation') {
    $rezId = (int)($_POST['rezervasyon_id'] ?? 0);
    $altMasaId = (int)($_POST['alternatif_masa_id'] ?? 0);
    $kaporaDogrulandi = isset($_POST['kapora_form_present']) ? !empty($_POST['kapora_dogrulandi']) : true;
    $res = checkinReservation($rezId, $altMasaId > 0 ? $altMasaId : null, (int)$currentUser['id'], $kaporaDogrulandi);
    if ($res['success']) {
        $telafiNot = $res['telafiIndirimi'] ? " (Masa {$res['asilMasaNo']} dolu olduğu için Masa {$res['masaNo']} açıldı ve %10 telafi indirimi uygulandı)" : '';
        $mutfakNot = ((int)$res['mutfakKalemSayisi'] > 0) ? " {$res['mutfakKalemSayisi']} ön sipariş kalemi mutfağa iletildi." : '';
        $orderSuccessMessage = "Rezervasyon #{$res['kod']} Check-in tamamlandı! Masa {$res['masaNo']} (Adisyon #{$res['adisyonId']}){$telafiNot}{$mutfakNot}";
        $_GET['masa'] = $res['masaNo'];
    } else {
        $orderErrorMessage = 'Check-in yapılamadı: ' . ($res['error'] ?? 'Bilinmeyen hata.');
    }
}

// 6. Rezervasyon İptal / Gelmedi (POST - Stok İadeli)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'cancel_reservation') {
    $rezId = (int)($_POST['rezervasyon_id'] ?? 0);
    $yeniDurum = (($_POST['yeni_durum'] ?? '') === 'Gelmedi') ? 'Gelmedi' : 'İptal';
    $res = cancelReservation($rezId, $yeniDurum);
    if ($res['success']) {
        $iadeNot = ((int)$res['iadeEdilenAdet'] > 0) ? " Ayrılan {$res['iadeEdilenAdet']} adet ürün stoğu satışa iade edildi." : '';
        $orderSuccessMessage = "Rezervasyon #{$res['kod']} '{$res['durum']}' olarak güncellendi.{$iadeNot}";
    } else {
        $orderErrorMessage = 'Rezervasyon güncellenemedi: ' . ($res['error'] ?? 'Bilinmeyen hata.');
    }
}

// Mutfaktan "Hazır" durumuna getirilen yemekler
$hazirBildirimler = dbQuery("
    SELECT sd.[SiparişDetayİD], sd.[AdisyonİD], sd.[Adet],
           u.[ÜrünAdı],
           m.[MasaNo], m.[MasaİD], a.[BaşlangıçZamanı]
    FROM [SiparişDetay] sd
    INNER JOIN [Ürünler] u ON sd.[ÜrünİD] = u.[ÜrünİD]
    INNER JOIN [Adisyonlar] a ON sd.[AdisyonİD] = a.[AdisyonİD]
    INNER JOIN [Masalar] m ON a.[MasaİD] = m.[MasaİD]
    WHERE a.[Durum] = N'Açık' AND sd.[SiparişDurumu] = N'Hazır'
    ORDER BY sd.[SiparişDetayİD] ASC
");

// Bekleyen müşteri masa talepleri
$masaTalepleri = dbQuery("
    SELECT [TalepİD], [MasaİD], [MasaNo], [TalepTuru],
           CONVERT(VARCHAR(8), [OlusturmaZamani], 108) AS [Saat]
    FROM [MasaTalepleri]
    WHERE [Durum] = N'Bekliyor'
    ORDER BY [TalepİD] DESC
");

// Masaları çek (Renk kodlama, açık kalma süresi ve 90 dk kala rezervasyon uyarısı ile)
$masalar = dbQuery("
    SELECT m.*,
           (SELECT TOP 1 a.[AdisyonİD] FROM [Adisyonlar] a WHERE a.[MasaİD] = m.[MasaİD] AND a.[Durum] = N'Açık' ORDER BY a.[AdisyonİD] DESC) AS [AcikAdisyonId],
           (SELECT COALESCE(SUM(a.[ToplamTutar]), 0) FROM [Adisyonlar] a WHERE a.[MasaİD] = m.[MasaİD] AND a.[Durum] = N'Açık') AS [GuncelAdisyonTutari],
           (SELECT TOP 1 COALESCE(a.[KaporaTutari], 0) FROM [Adisyonlar] a WHERE a.[MasaİD] = m.[MasaİD] AND a.[Durum] = N'Açık' ORDER BY a.[AdisyonİD] DESC) AS [AcikKaporaTutari],
           (SELECT TOP 1 COALESCE(a.[IndirimTipi], N'Yok') FROM [Adisyonlar] a WHERE a.[MasaİD] = m.[MasaİD] AND a.[Durum] = N'Açık' ORDER BY a.[AdisyonİD] DESC) AS [AcikIndirimTipi],
           (SELECT TOP 1 COALESCE(a.[IndirimDegeri], 0) FROM [Adisyonlar] a WHERE a.[MasaİD] = m.[MasaİD] AND a.[Durum] = N'Açık' ORDER BY a.[AdisyonİD] DESC) AS [AcikIndirimDegeri],
           (SELECT TOP 1 DATEDIFF(MINUTE, a.[BaşlangıçZamanı], GETDATE()) FROM [Adisyonlar] a WHERE a.[MasaİD] = m.[MasaİD] AND a.[Durum] = N'Açık' ORDER BY a.[AdisyonİD] DESC) AS [AcikDakika],
           (SELECT COUNT(*) FROM [SiparişDetay] sd INNER JOIN [Adisyonlar] a ON sd.[AdisyonİD] = a.[AdisyonİD] WHERE a.[MasaİD] = m.[MasaİD] AND a.[Durum] = N'Açık' AND sd.[SiparişDurumu] = N'Hazır') AS [HazirAdet],
           (SELECT COUNT(*) FROM [MasaTalepleri] mt WHERE mt.[MasaİD] = m.[MasaİD] AND mt.[Durum] = N'Bekliyor' AND mt.[TalepTuru] = N'Hesap İste') AS [HesapIstiyor],
           (SELECT TOP 1 r.[RezervasyonSaati] FROM [Rezervasyonlar] r WHERE r.[MasaİD] = m.[MasaİD] AND r.[Durum] = N'Aktif' AND DATEDIFF(MINUTE, GETDATE(), r.[RezervasyonZamani]) BETWEEN -15 AND 90 ORDER BY r.[RezervasyonZamani] ASC) AS [YaklasanRezSaati]
    FROM [Masalar] m
    ORDER BY m.[MasaNo] ASC
");

$aktifRezervasyonlar = getActiveReservationsForStaff();
$bosMasalarListesi = array_values(array_filter($masalar, fn($m) => ($m['Durum'] ?? '') !== 'Dolu' && empty($m['AcikAdisyonId'])));
$checkinKodParam = strtoupper(trim((string)($_GET['checkin_kod'] ?? '')));

// Seçili Masa
$seciliMasaNo = isset($_GET['masa']) ? (int)$_GET['masa'] : 1;
$seciliMasaObj = null;
foreach ($masalar as $m) {
    if ((int)$m['MasaNo'] === $seciliMasaNo || (int)$m['MasaİD'] === $seciliMasaNo) {
        $seciliMasaObj = $m;
        break;
    }
}
if (!$seciliMasaObj && !empty($masalar)) {
    $seciliMasaObj = $masalar[0];
}
$gercekMasaNo = $seciliMasaObj ? (int)$seciliMasaObj['MasaNo'] : 1;
$gercekMasaId = $seciliMasaObj ? (int)$seciliMasaObj['MasaİD'] : 1;

// Seçili masanın açık adisyon kalemleri
$seciliMasaKalemleri = [];
if ($seciliMasaObj && !empty($seciliMasaObj['AcikAdisyonId'])) {
    $seciliMasaKalemleri = dbQuery("
        SELECT sd.[SiparişDetayİD], sd.[AdisyonİD], sd.[ÜrünİD], sd.[Adet], sd.[BirimFiyat], sd.[SiparişDurumu], sd.[IptalSebebi], sd.[SiparisNotu],
               u.[ÜrünAdı], (sd.[Adet] * sd.[BirimFiyat]) AS [KalemTutar]
        FROM [SiparişDetay] sd
        INNER JOIN [Ürünler] u ON sd.[ÜrünİD] = u.[ÜrünİD]
        WHERE sd.[AdisyonİD] = ?
        ORDER BY sd.[SiparişDetayİD] ASC
    ", [(int)$seciliMasaObj['AcikAdisyonId']]);
}

// Menü Ürünleri ve Kategorileri
$kategoriler = dbQuery("SELECT * FROM [Kategoriler] ORDER BY [SiraNo] ASC");
$urunler = dbQuery("
    SELECT u.*, k.[KategoriAdi]
    FROM [Ürünler] u
    INNER JOIN [Kategoriler] k ON u.[KategoriİD] = k.[KategoriİD]
    ORDER BY k.[SiraNo] ASC, u.[ÜrünAdı] ASC
");

$urunlerByCat = [];
foreach ($urunler as $u) {
    $urunlerByCat[(int)$u['KategoriİD']][] = $u;
}
$autoOpenMasaModal = isset($_GET['masa']) || ($_SERVER['REQUEST_METHOD'] === 'POST');

function formatDurationMinutes(?int $dk): string {
    if ($dk === null || $dk < 0) return '';
    if ($dk < 60) return $dk . ' dk';
    $saat = intdiv($dk, 60);
    $kalan = $dk % 60;
    return "{$saat}s {$kalan}dk";
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-3 pb-5">
    <!-- Başlık -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 pb-2 border-bottom gap-2">
        <h2 class="fw-bold mb-0 fs-4">
            <i class="bi bi-person-badge text-primary me-2"></i> Garson Servis &amp; Hızlı POS
        </h2>
        <div class="d-flex align-items-center gap-2">
            <button type="button" id="garsonRezBtn" class="btn btn-warning btn-sm fw-bold text-nowrap" data-bs-toggle="modal" data-bs-target="#garsonRezervasyonModal">
                <i class="bi bi-calendar2-check-fill me-1"></i> Rezervasyonlar / Check-in
                <span class="badge bg-dark text-warning ms-1" id="garsonRezCountBadge"><?= count($aktifRezervasyonlar) ?></span>
            </button>
            <button type="button" id="soundToggleBtn" class="btn btn-outline-dark btn-sm text-nowrap" onclick="togglePanelSound()">
                <i class="bi bi-volume-up-fill me-1"></i> Sesi Açık
            </button>
        </div>
    </div>

    <!-- Bildirim Mesajları -->
    <?php if (!empty($orderSuccessMessage)): ?>
        <div class="alert alert-success alert-dismissible fade show d-flex align-items-center shadow-sm py-2" role="alert">
            <i class="bi bi-check-circle-fill fs-5 me-2"></i>
            <div class="small fw-semibold"><?= htmlspecialchars($orderSuccessMessage) ?></div>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (!empty($orderErrorMessage)): ?>
        <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center shadow-sm py-2" role="alert">
            <i class="bi bi-exclamation-triangle-fill fs-5 me-2"></i>
            <div class="small fw-semibold"><?= htmlspecialchars($orderErrorMessage) ?></div>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Ekip Duyuru / Hızlı Not Modülü -->
    <?php require_once __DIR__ . '/../includes/staff_announcement_bar.php'; ?>

    <!-- MUTFAK HAZIR BİLDİRİMLERİ ALANI -->
    <div id="garsonHazirCard" class="card mb-3 border-success border-2 shadow-sm <?= empty($hazirBildirimler) ? 'd-none' : '' ?>">
        <div class="card-header bg-success text-white py-2 d-flex justify-content-between align-items-center">
            <span class="fw-bold small" id="garsonHazirTitle">
                <i class="bi bi-bell-fill me-1"></i> Mutfaktan Hazır Çağrısı! (<?= count($hazirBildirimler) ?> Yemek Servise Hazır)
            </span>
            <span class="badge bg-white text-success fw-bold">Anlık</span>
        </div>
        <div class="card-body p-2 bg-success-subtle">
            <div class="row g-2" id="garsonHazirBody">
                <?php foreach ($hazirBildirimler as $hb): ?>
                    <div class="col-md-6 col-lg-4">
                        <div class="card p-2 shadow-sm border-0 h-100 bg-white">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="badge bg-dark">Masa <?= htmlspecialchars($hb['MasaNo']) ?></span>
                                <span class="badge bg-success-subtle text-success border border-success">Mutfakta Hazır</span>
                            </div>
                            <div class="fw-bold text-dark mb-2"><?= $hb['Adet'] ?>x <?= htmlspecialchars($hb['ÜrünAdı']) ?></div>
                            <form method="POST" action="index.php?masa=<?= $gercekMasaNo ?>">
                                <input type="hidden" name="action" value="deliver_item">
                                <input type="hidden" name="detay_id" value="<?= $hb['SiparişDetayİD'] ?>">
                                <button type="submit" class="btn btn-success btn-sm w-100 fw-bold">
                                    <i class="bi bi-check2-all me-1"></i> Masaya Teslim Edildi
                                </button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Kompakt Renk Kodlu Masa Kartları -->
    <div class="card shadow-sm mb-3">
        <div class="card-header bg-white py-2 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span class="fw-bold small"><i class="bi bi-grid-3x3-gap me-1"></i> Salon Masaları</span>
            <div class="d-flex flex-wrap align-items-center gap-2 small">
                <span class="badge bg-success-subtle text-success border border-success-subtle">Boş</span>
                <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Dolu</span>
                <span class="badge bg-warning-subtle text-dark border border-warning">Hesap İstiyor</span>
                <span class="badge bg-primary-subtle text-primary border border-primary">Yemek Hazır</span>
                <span class="badge bg-dark ms-1">Seçili: Masa <span class="js-active-masa-no"><?= $gercekMasaNo ?></span></span>
            </div>
        </div>
        <div class="card-body p-2">
            <div class="row g-2" id="garsonMasalarGrid">
                <?php foreach ($masalar as $m): ?>
                    <?php
                        $isSelected = ($gercekMasaId === (int)$m['MasaİD']);
                        $isDolu = ($m['Durum'] === 'Dolu');
                        $hazirAdet = (int)($m['HazirAdet'] ?? 0);
                        $hesapIstiyor = (int)($m['HesapIstiyor'] ?? 0) > 0;
                        $tutar = (float)($m['GuncelAdisyonTutari'] ?? 0);
                        $sureStr = formatDurationMinutes($m['AcikDakika'] !== null ? (int)$m['AcikDakika'] : null);

                        if ($hazirAdet > 0) {
                            $tileCls = 'border-primary bg-primary-subtle text-primary';
                        } elseif ($hesapIstiyor) {
                            $tileCls = 'border-warning bg-warning-subtle text-dark';
                        } elseif ($isDolu) {
                            $tileCls = 'border-danger bg-danger-subtle text-danger';
                        } else {
                            $tileCls = 'border-success bg-success-subtle text-success';
                        }
                        if ($isSelected) {
                            $tileCls .= ' pos-selected-ring shadow-sm';
                        }
                    ?>
                    <div class="col-4 col-sm-3 col-md-2">
                        <a href="index.php?masa=<?= (int)$m['MasaNo'] ?>"
                           onclick="return openGarsonMasaModal(<?= (int)$m['MasaNo'] ?>, <?= (int)$m['MasaİD'] ?>);"
                           class="card text-decoration-none h-100 text-center p-2 border-2 <?= $tileCls ?>">
                            <div class="fw-bold text-dark">Masa <?= (int)$m['MasaNo'] ?></div>
                            <div class="fw-bold small">
                                <?= ($isDolu || $tutar > 0) ? number_format($tutar, 2, ',', '.') . ' ₺' : 'Boş' ?>
                            </div>
                            <small class="text-muted" style="font-size: 0.72rem; min-height: 16px;">
                                <?= $isDolu && $sureStr !== '' ? $sureStr : '&nbsp;' ?>
                            </small>
                            <?php if (!empty($m['YaklasanRezSaati'])): ?>
                                <span class="badge bg-warning text-dark mt-1 text-wrap" style="font-size: 0.64rem;">
                                    <i class="bi bi-calendar-event me-1"></i><?= htmlspecialchars($m['YaklasanRezSaati']) ?> Rezerveli • Maks 1 Saat
                                </span>
                            <?php endif; ?>
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="text-center text-muted small mt-2 pt-2 border-top">
                <i class="bi bi-hand-index-thumb me-1 text-primary"></i>
                Masa kartına tıkladığınızda aktif adisyon ve hızlı sipariş ekranı doğrudan açılır.
            </div>
        </div>
    </div>
</div>

<!-- MASA AKTİF ADİSYON & AKORDEON SİPARİŞ MODALI (Aşağı kaydırmadan doğrudan açılır) -->
<div class="modal fade" id="garsonMasaModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-fullscreen-lg-down modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white py-2 px-3">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <span class="badge bg-warning text-dark fs-6">Masa <span class="js-active-masa-no"><?= $gercekMasaNo ?></span></span>
                    <h5 class="modal-title fw-bold mb-0 fs-6">Aktif Adisyon &amp; Hızlı Sipariş Girişi</h5>
                </div>
                <button type="button" class="btn btn-outline-light btn-sm ms-auto" data-bs-dismiss="modal">
                    <i class="bi bi-grid-3x3-gap me-1"></i> Masalara Dön
                </button>
            </div>

            <div class="modal-body p-2 p-md-3 bg-light">
                <div class="row g-3">
                    <!-- SOL SÜTUN: SEÇİLİ MASANIN AKTİF ADİSYONU -->
                    <div class="col-12 col-lg-5">
                        <div id="garsonOpenBillContainer">
                            <?php if ($seciliMasaObj && !empty($seciliMasaKalemleri)): ?>
                                <div class="card shadow-sm border-primary">
                                    <div class="card-header bg-white py-2 px-3 d-flex flex-wrap justify-content-between align-items-center gap-1">
                                        <span class="fw-bold text-dark small">
                                            <i class="bi bi-receipt me-1 text-primary"></i> Masa <?= $gercekMasaNo ?> Açık Adisyon (#<?= (int)$seciliMasaObj['AcikAdisyonId'] ?>)
                                        </span>
                                        <div class="d-flex align-items-center gap-1">
                                            <?php if ((float)($seciliMasaObj['AcikKaporaTutari'] ?? 0) > 0): ?>
                                                <span class="badge bg-info text-dark" title="Ödenen Kapora">Kapora: -<?= number_format((float)$seciliMasaObj['AcikKaporaTutari'], 0, ',', '.') ?> ₺</span>
                                            <?php endif; ?>
                                            <?php if (($seciliMasaObj['AcikIndirimTipi'] ?? 'Yok') === 'Yuzde' && (float)($seciliMasaObj['AcikIndirimDegeri'] ?? 0) > 0): ?>
                                                <span class="badge bg-success">%<?= (int)$seciliMasaObj['AcikIndirimDegeri'] ?> İndirim</span>
                                            <?php endif; ?>
                                            <span class="badge bg-danger fs-6">
                                                <?= number_format((float)$seciliMasaObj['GuncelAdisyonTutari'], 2, ',', '.') ?> ₺
                                            </span>
                                        </div>
                                    </div>
                                    <div class="table-responsive">
                                        <table class="table table-sm table-hover align-middle mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Ürün</th>
                                                    <th class="text-center">Ad</th>
                                                    <th class="text-end">Tutar</th>
                                                    <th>Durum</th>
                                                    <th class="text-end">İşlem</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($seciliMasaKalemleri as $k): ?>
                                                    <?php
                                                        $kDurum = $k['SiparişDurumu'];
                                                        $kSebep = $k['IptalSebebi'] ?? '';
                                                        $isIptal = ($kDurum === 'İptal');
                                                        $isIkram = ($kSebep === 'İkram');
                                                        $isHazir = ($kDurum === 'Hazır');
                                                        $isTeslim = ($kDurum === 'Teslim Edildi');
                                                    ?>
                                                    <tr class="<?= $isIptal ? 'table-light text-muted opacity-75' : ($isHazir ? 'table-success-subtle' : '') ?>">
                                                        <td>
                                                            <span class="fw-semibold small <?= $isIptal ? 'text-decoration-line-through' : 'text-dark' ?>">
                                                                <?= htmlspecialchars($k['ÜrünAdı']) ?>
                                                            </span>
                                                            <?php if (!empty($k['SiparisNotu'])): ?>
                                                                <small class="d-block text-warning-emphasis" style="font-size: 0.72rem;">Not: <?= htmlspecialchars($k['SiparisNotu']) ?></small>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td class="text-center"><span class="badge bg-secondary"><?= (int)$k['Adet'] ?></span></td>
                                                        <td class="text-end fw-bold text-nowrap small">
                                                            <?php if ($isIkram): ?>
                                                                <span class="badge bg-success">İkram</span>
                                                            <?php elseif ($isIptal): ?>
                                                                <span class="text-decoration-line-through"><?= number_format((float)$k['KalemTutar'], 2, ',', '.') ?> ₺</span>
                                                            <?php else: ?>
                                                                <?= number_format((float)$k['KalemTutar'], 2, ',', '.') ?> ₺
                                                            <?php endif; ?>
                                                        </td>
                                                        <td>
                                                            <?php if ($isIptal): ?>
                                                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle" style="font-size: 0.68rem;">İptal</span>
                                                            <?php elseif ($isIkram): ?>
                                                                <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size: 0.68rem;">İkram</span>
                                                            <?php elseif ($isHazir): ?>
                                                                <span class="badge bg-success" style="font-size: 0.68rem;">Hazır</span>
                                                            <?php elseif ($isTeslim): ?>
                                                                <span class="badge bg-info text-dark" style="font-size: 0.68rem;">Teslim</span>
                                                            <?php else: ?>
                                                                <span class="badge bg-warning text-dark" style="font-size: 0.68rem;">Hazırlanıyor</span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td class="text-end text-nowrap">
                                                            <?php if (!$isIptal): ?>
                                                                <?php if ($isHazir): ?>
                                                                    <form method="POST" action="index.php?masa=<?= $gercekMasaNo ?>" class="d-inline js-active-masa-action">
                                                                        <input type="hidden" name="action" value="deliver_item">
                                                                        <input type="hidden" name="detay_id" value="<?= (int)$k['SiparişDetayİD'] ?>">
                                                                        <button type="submit" class="btn btn-success btn-sm py-0 px-1 fw-bold" title="Teslim Edildi">
                                                                            <i class="bi bi-check2-all"></i>
                                                                        </button>
                                                                    </form>
                                                                <?php endif; ?>
                                                                <form method="POST" action="index.php?masa=<?= $gercekMasaNo ?>" class="d-inline js-active-masa-action">
                                                                    <input type="hidden" name="action" value="repeat_item">
                                                                    <input type="hidden" name="detay_id" value="<?= (int)$k['SiparişDetayİD'] ?>">
                                                                    <button type="submit" class="btn btn-outline-primary btn-sm py-0 px-1 fw-bold" title="+1 Tekrar Sipariş">+1</button>
                                                                </form>
                                                                <?php if (!$isIkram): ?>
                                                                    <button type="button" class="btn btn-outline-danger btn-sm py-0 px-1 js-cancel-comp-btn"
                                                                            data-detay-id="<?= (int)$k['SiparişDetayİD'] ?>"
                                                                            data-urun-adi="<?= htmlspecialchars((string)$k['ÜrünAdı'], ENT_QUOTES, 'UTF-8') ?>"
                                                                            title="İptal / İkram">
                                                                        <i class="bi bi-x-lg"></i>
                                                                    </button>
                                                                <?php endif; ?>
                                                            <?php else: ?>
                                                                <small class="text-muted">-</small>
                                                            <?php endif; ?>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            <?php else: ?>
                                <div class="card shadow-sm border-0 bg-white">
                                    <div class="card-body text-center py-4 text-muted">
                                        <i class="bi bi-receipt fs-2 d-block mb-2 text-secondary"></i>
                                        <div class="fw-semibold text-dark small mb-1">Masa <?= $gercekMasaNo ?> için açık adisyon bulunmuyor</div>
                                        <small>Sağdaki akordeon menüden ürün ekleyip "Mutfağa İlet" butonuna basabilirsiniz.</small>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- SAĞ SÜTUN: AKORDEON KATEGORİLER İLE HIZLI SİPARİŞ MENÜSÜ -->
                    <div class="col-12 col-lg-7">
                        <div class="card shadow-sm border-0">
                            <div class="card-header bg-white py-2 px-3">
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                                    <input type="text" id="garsonSearchInput" class="form-control" placeholder="Tüm kategorilerde hızlı ürün ara...">
                                </div>
                            </div>
                            <div class="accordion accordion-flush" id="garsonCategoryAccordion">
                                <?php foreach ($kategoriler as $katIdx => $kat): ?>
                                    <?php
                                        $katId = (int)$kat['KategoriİD'];
                                        $katUrunler = $urunlerByCat[$katId] ?? [];
                                        if (empty($katUrunler)) continue;
                                        $isFirst = ($katIdx === 0);
                                    ?>
                                    <div class="accordion-item js-garson-acc-item" data-category-id="<?= $katId ?>">
                                        <h2 class="accordion-header" id="garsonHeading_<?= $katId ?>">
                                            <button class="accordion-button <?= $isFirst ? '' : 'collapsed' ?> py-2 px-3 fw-bold bg-white text-dark"
                                                    type="button"
                                                    data-bs-toggle="collapse"
                                                    data-bs-target="#garsonCollapse_<?= $katId ?>"
                                                    aria-expanded="<?= $isFirst ? 'true' : 'false' ?>"
                                                    aria-controls="garsonCollapse_<?= $katId ?>">
                                                <span><?= htmlspecialchars($kat['KategoriAdi']) ?></span>
                                                <span class="badge bg-light text-secondary border ms-2"><?= count($katUrunler) ?></span>
                                                <span class="badge bg-primary ms-auto me-2 d-none js-cat-cart-badge" data-category-id="<?= $katId ?>">0</span>
                                            </button>
                                        </h2>
                                        <div id="garsonCollapse_<?= $katId ?>"
                                             class="accordion-collapse collapse <?= $isFirst ? 'show' : '' ?>"
                                             aria-labelledby="garsonHeading_<?= $katId ?>"
                                             data-bs-parent="#garsonCategoryAccordion">
                                            <div class="accordion-body p-0">
                                                <div class="list-group list-group-flush">
                                                    <?php foreach ($katUrunler as $u): ?>
                                                        <?php $isTukendi = ((int)$u['AktifMi'] === 0 || (int)$u['StokMiktarı'] <= 0); ?>
                                                        <div class="list-group-item pos-product-row py-2 px-3 d-flex justify-content-between align-items-center gap-2 product-item <?= $isTukendi ? 'bg-light opacity-50' : '' ?>"
                                                             data-category-id="<?= $katId ?>"
                                                             data-product-name="<?= htmlspecialchars($u['ÜrünAdı']) ?>"
                                                             data-in-stock="<?= $isTukendi ? '0' : '1' ?>">
                                                            <div class="min-w-0 flex-grow-1">
                                                                <span class="fw-semibold text-dark small text-truncate d-inline-block" style="max-width: 100%;"><?= htmlspecialchars($u['ÜrünAdı']) ?></span>
                                                                <?php if ($isTukendi): ?>
                                                                    <span class="badge bg-danger ms-1" style="font-size: 0.65rem;">TÜKENDİ</span>
                                                                <?php endif; ?>
                                                            </div>
                                                            <div class="d-flex align-items-center gap-2 flex-shrink-0">
                                                                <span class="fw-bold text-success text-nowrap small"><?= number_format((float)$u['Fiyat'], 2, ',', '.') ?> ₺</span>
                                                                <?php if ($isTukendi): ?>
                                                                    <button type="button" class="btn btn-secondary btn-sm py-0 px-2" disabled><i class="bi bi-lock"></i></button>
                                                                <?php else: ?>
                                                                    <div class="btn-group btn-group-sm" role="group">
                                                                        <button type="button" class="btn btn-outline-secondary px-2 py-0" onclick="changeQuantity(<?= (int)$u['ÜrünİD'] ?>, -1)">-</button>
                                                                        <span class="btn btn-light disabled fw-bold px-2 py-0 js-pos-qty" data-product-id="<?= (int)$u['ÜrünİD'] ?>">0</span>
                                                                        <button type="button" class="btn btn-primary px-2 py-0 fw-bold js-add-to-cart-btn"
                                                                                data-id="<?= (int)$u['ÜrünİD'] ?>"
                                                                                data-name="<?= htmlspecialchars((string)$u['ÜrünAdı'], ENT_QUOTES, 'UTF-8') ?>"
                                                                                data-price="<?= (float)$u['Fiyat'] ?>"
                                                                                data-stock="<?= (int)$u['StokMiktarı'] ?>"
                                                                                data-category-id="<?= $katId ?>">+</button>
                                                                    </div>
                                                                <?php endif; ?>
                                                            </div>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer bg-white border-top py-2 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="fw-bold text-dark small text-nowrap" id="modalCartSummaryText">Sepet: 0 Ürün • 0,00 ₺</span>
                    <button type="button" class="btn btn-outline-dark btn-sm" data-bs-toggle="offcanvas" data-bs-target="#cartOffcanvas">
                        <i class="bi bi-bag-check me-1"></i> Sepet Detayı
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="clearCart()">Temizle</button>
                </div>
                <form method="POST" action="index.php?masa=<?= $gercekMasaNo ?>" class="d-flex align-items-center gap-2 flex-grow-1 justify-content-end js-active-masa-order-form">
                    <input type="hidden" name="action" value="submit_order">
                    <input type="hidden" name="masa_id" class="js-active-masa-id" value="<?= $gercekMasaId ?>">
                    <input type="hidden" name="cart_data" class="js-cart-data-input" value="[]">
                    <input type="text" name="siparis_notu" class="form-control form-control-sm" style="max-width: 220px;" maxlength="240" placeholder="Mutfak notu (isteğe bağlı)">
                    <button type="submit" class="btn btn-success btn-sm fw-bold px-3 text-nowrap js-cart-submit-btn" disabled>
                        <i class="bi bi-send-check me-1"></i> Mutfağa İlet (Masa <span class="js-active-masa-no"><?= $gercekMasaNo ?></span>)
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Garson Sabit Alt Onay Çubuğu (Modal kapalıyken sepette ürün varsa görünür) -->
<div id="garsonStickyCartBar" class="customer-action-bar fixed-bottom border-top border-secondary py-2 px-3 d-none shadow-lg">
    <div class="container d-flex justify-content-between align-items-center gap-2">
        <span class="badge bg-warning text-dark fw-bold">Masa <span class="js-active-masa-no"><?= $gercekMasaNo ?></span></span>
        <button type="button" class="btn btn-success btn-sm fw-bold px-3 flex-grow-1 flex-sm-grow-0" data-bs-toggle="offcanvas" data-bs-target="#cartOffcanvas">
            <i class="bi bi-bag-check-fill me-1"></i> <span id="garsonStickyCartLabel">Sepeti Onayla (0 Ürün • 0,00 ₺)</span>
        </button>
    </div>
</div>

<!-- REZERVASYONLAR & CHECK-IN MODALI -->
<div class="modal fade" id="garsonRezervasyonModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white py-2 px-3">
                <h5 class="modal-title fw-bold fs-6">
                    <i class="bi bi-calendar2-check-fill text-warning me-2"></i> Aktif Rezervasyonlar &amp; Hızlı Check-in
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body bg-light p-3">
                <div class="input-group input-group-sm mb-3">
                    <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                    <input type="text" id="garsonRezSearchInput" class="form-control" placeholder="Rezervasyon kodu, misafir adı veya telefon ara..." value="<?= htmlspecialchars($checkinKodParam) ?>" oninput="filterGarsonReservations(this.value)">
                </div>

                <div id="garsonRezervasyonListContainer" class="row g-3">
                    <?php if (empty($aktifRezervasyonlar)): ?>
                        <div class="col-12">
                            <div class="card border-0 shadow-sm p-4 text-center text-muted">
                                <i class="bi bi-calendar-x fs-2 d-block mb-2"></i>
                                Şu anda bekleyen aktif rezervasyon bulunmuyor.
                            </div>
                        </div>
                    <?php else: ?>
                        <?php foreach ($aktifRezervasyonlar as $rz): ?>
                            <?php
                                $rzId = (int)$rz['RezervasyonİD'];
                                $masaDolu = (($rz['MasaDurumu'] ?? '') === 'Dolu');
                                $kalanDk = (int)($rz['KalanDakika'] ?? 999);
                                $searchKey = mb_strtolower($rz['RezervasyonKodu'] . ' ' . $rz['MusteriAdSoyad'] . ' ' . $rz['Telefon'], 'UTF-8');
                            ?>
                            <div class="col-md-6 js-garson-rez-item" data-search="<?= htmlspecialchars($searchKey) ?>">
                                <div class="card border-0 shadow-sm h-100 <?= $kalanDk <= 90 ? 'border-start border-4 border-warning' : '' ?>">
                                    <div class="card-body p-3 d-flex flex-column">
                                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                            <div>
                                                <span class="badge bg-dark me-1">#<?= htmlspecialchars($rz['RezervasyonKodu']) ?></span>
                                                <span class="badge bg-primary">Masa <?= (int)$rz['MasaNo'] ?></span>
                                                <span class="badge <?= $masaDolu ? 'bg-danger' : 'bg-success' ?>"><?= $masaDolu ? 'Masa Şu An Dolu' : 'Masa Boş' ?></span>
                                            </div>
                                            <span class="badge bg-warning text-dark"><?= htmlspecialchars($rz['Tarih']) ?> • <?= htmlspecialchars($rz['RezervasyonSaati']) ?></span>
                                        </div>

                                        <div class="fw-bold text-dark"><?= htmlspecialchars($rz['MusteriAdSoyad']) ?> <small class="text-muted fw-normal">• <?= htmlspecialchars($rz['Telefon']) ?> • <?= (int)$rz['KisiSayisi'] ?> Kişi</small></div>
                                        <small class="text-success fw-semibold mb-2">Ödenen Kapora: <?= number_format((float)$rz['KaporaTutari'], 2, ',', '.') ?> ₺</small>

                                        <?php if (!empty($rz['MusteriNotu'])): ?>
                                            <div class="small text-warning-emphasis mb-2"><i class="bi bi-chat-left-text me-1"></i><?= htmlspecialchars($rz['MusteriNotu']) ?></div>
                                        <?php endif; ?>

                                        <?php if (!empty($rz['Kalemler'])): ?>
                                            <div class="bg-light p-2 rounded border mb-2 small">
                                                <div class="fw-bold text-dark mb-1" style="font-size: 0.75rem;">Ayrılan Ön Sipariş (Check-in ile mutfağa düşer):</div>
                                                <?php foreach ($rz['Kalemler'] as $kl): ?>
                                                    <div>• <?= (int)$kl['Adet'] ?>x <?= htmlspecialchars($kl['ÜrünAdı']) ?></div>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>

                                        <div class="mt-auto pt-2 border-top d-flex flex-wrap gap-2 align-items-center">
                                            <form method="POST" action="index.php" class="d-flex flex-wrap gap-1 flex-grow-1">
                                                <input type="hidden" name="action" value="checkin_reservation">
                                                <input type="hidden" name="rezervasyon_id" value="<?= $rzId ?>">
                                                <?php if ((float)($rz['KaporaTutari'] ?? 0) > 0): ?>
                                                    <input type="hidden" name="kapora_form_present" value="1">
                                                    <div class="form-check w-100 mb-1">
                                                        <input class="form-check-input" type="checkbox" name="kapora_dogrulandi" id="kaporaChk_<?= $rzId ?>" value="1" checked>
                                                        <label class="form-check-label small fw-semibold text-dark" for="kaporaChk_<?= $rzId ?>">Kapora doğrulandı / hesaptan düşülsün</label>
                                                    </div>
                                                <?php endif; ?>
                                                <?php if ($masaDolu): ?>
                                                    <select name="alternatif_masa_id" class="form-select form-select-sm" style="max-width: 170px;" required>
                                                        <option value="">Alternatif Boş Masa...</option>
                                                        <?php foreach ($bosMasalarListesi as $bm): ?>
                                                            <option value="<?= (int)$bm['MasaİD'] ?>">Masa <?= (int)$bm['MasaNo'] ?> (<?= (int)$bm['Kapasite'] ?>K)</option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                    <button type="submit" class="btn btn-warning btn-sm fw-bold text-dark">
                                                        <i class="bi bi-box-arrow-in-right me-1"></i> Alternatife Check-in (+%10)
                                                    </button>
                                                <?php else: ?>
                                                    <button type="submit" class="btn btn-success btn-sm fw-bold">
                                                        <i class="bi bi-box-arrow-in-right me-1"></i> Check-in Yap
                                                    </button>
                                                <?php endif; ?>
                                            </form>

                                            <form method="POST" action="index.php" class="d-inline" onsubmit="return confirm('Rezervasyon Gelmedi olarak işaretlensin ve ayrılan stoklar iade edilsin mi?');">
                                                <input type="hidden" name="action" value="cancel_reservation">
                                                <input type="hidden" name="rezervasyon_id" value="<?= $rzId ?>">
                                                <input type="hidden" name="yeni_durum" value="Gelmedi">
                                                <button type="submit" class="btn btn-outline-secondary btn-sm">Gelmedi</button>
                                            </form>
                                            <form method="POST" action="index.php" class="d-inline" onsubmit="return confirm('Rezervasyon iptal edilip stoklar iade edilsin mi?');">
                                                <input type="hidden" name="action" value="cancel_reservation">
                                                <input type="hidden" name="rezervasyon_id" value="<?= $rzId ?>">
                                                <input type="hidden" name="yeni_durum" value="İptal">
                                                <button type="submit" class="btn btn-outline-danger btn-sm">İptal</button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- İptal / İkram Sebep Seçim Modalı -->
<div class="modal fade" id="cancelCompModal" tabindex="-1">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="index.php?masa=<?= $gercekMasaNo ?>" class="js-active-masa-action">
                <input type="hidden" name="action" value="cancel_or_comp_item">
                <input type="hidden" name="detay_id" id="cancel_comp_detay_id">
                <div class="modal-header bg-dark text-white py-2">
                    <h6 class="modal-title fw-bold">İptal / İkram İşlemi</h6>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-2">Ürün: <strong id="cancel_comp_urun_adi" class="text-dark"></strong></p>
                    <label class="form-label small fw-bold">İşlem / Sebep Seçiniz</label>
                    <select name="sebep" class="form-select form-select-sm" required>
                        <option value="Müşteri Vazgeçti">İptal - Müşteri Vazgeçti (Stok İade)</option>
                        <option value="Hatalı Giriş">İptal - Hatalı Giriş (Stok İade)</option>
                        <option value="İkram">İkram - Tutar 0,00 ₺ (Stok Düşülü Kalır)</option>
                    </select>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Vazgeç</button>
                    <button type="submit" class="btn btn-danger btn-sm fw-bold">Onayla</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Garson Sepet Offcanvas -->
<div class="offcanvas offcanvas-end" tabindex="-1" id="cartOffcanvas">
    <div class="offcanvas-header bg-dark text-white">
        <h5 class="offcanvas-title fw-bold">
            <i class="bi bi-bag-check-fill text-warning me-2"></i> Masa <span class="js-active-masa-no"><?= $gercekMasaNo ?></span> Siparişi
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas"></button>
    </div>
    <div class="offcanvas-body d-flex flex-column">
        <div id="cartItemsContainer" class="flex-grow-1 overflow-auto pe-1"></div>

        <div class="border-top pt-3 mt-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="fs-5 fw-bold text-dark">Toplam Tutar:</span>
                <span class="fs-4 fw-bold text-success" id="cartTotalElement">0,00 ₺</span>
            </div>

            <form method="POST" action="index.php?masa=<?= $gercekMasaNo ?>" id="orderForm" class="js-active-masa-order-form">
                <input type="hidden" name="action" value="submit_order">
                <input type="hidden" name="masa_id" class="js-active-masa-id" value="<?= $gercekMasaId ?>">
                <input type="hidden" name="cart_data" id="cartDataInput" class="js-cart-data-input" value="[]">

                <div class="mb-3">
                    <label for="waiterOrderNote" class="form-label small fw-semibold text-muted mb-1">Mutfak Sipariş Notu (İsteğe Bağlı)</label>
                    <input type="text" id="waiterOrderNote" name="siparis_notu" class="form-control form-control-sm" maxlength="240" placeholder="Örn: Az pişmiş, soğansız...">
                </div>

                <div class="d-grid gap-2">
                    <button type="submit" class="btn btn-success btn-lg fw-bold shadow-sm js-cart-submit-btn" id="cartSubmitBtn" disabled>
                        <i class="bi bi-send-check me-2"></i> Mutfağa İlet (Masa <span class="js-active-masa-no"><?= $gercekMasaNo ?></span>)
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="clearCart()">
                        <i class="bi bi-trash me-1"></i> Sepeti Temizle
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php if ($clearCartJs): ?>
<script>
    sessionStorage.removeItem('restaurant_cart_masa_<?= $gercekMasaId ?>');
    sessionStorage.removeItem('restaurant_cart');
    if (typeof cart !== 'undefined') {
        cart = [];
        updateCartUI();
    }
</script>
<?php endif; ?>

<?php
$initHazirIds = array_map(fn($h) => (int)$h['SiparişDetayİD'], $hazirBildirimler);
$initTalepIds = array_map(fn($t) => (int)$t['TalepİD'], $masaTalepleri);
$initAnnId = (int)($aktifDuyuru['DuyuruİD'] ?? 0);
?>
<script>
window.ACTIVE_CART_MASA_ID = <?= $gercekMasaId ?>;

function openCancelCompModal(detayId, urunAdi) {
    document.getElementById('cancel_comp_detay_id').value = detayId;
    document.getElementById('cancel_comp_urun_adi').textContent = urunAdi;
    new bootstrap.Modal(document.getElementById('cancelCompModal')).show();
}

document.addEventListener('click', function (e) {
    const btn = e.target.closest('.js-cancel-comp-btn');
    if (!btn) return;
    openCancelCompModal(btn.dataset.detayId, btn.dataset.urunAdi || '');
});

function openGarsonMasaModal(masaNo, masaId) {
    const prevMasaId = window.ACTIVE_CART_MASA_ID;
    window.ACTIVE_CART_MASA_ID = parseInt(masaId, 10);
    if (window.livePanelConfig) {
        window.livePanelConfig.masa = parseInt(masaNo, 10);
    }
    document.querySelectorAll('.js-active-masa-no').forEach(el => el.textContent = String(masaNo));
    document.querySelectorAll('.js-active-masa-id').forEach(el => el.value = String(masaId));
    document.querySelectorAll('.js-active-masa-order-form, .js-active-masa-action').forEach(f => {
        f.setAttribute('action', 'index.php?masa=' + parseInt(masaNo, 10));
    });

    if (prevMasaId !== window.ACTIVE_CART_MASA_ID && typeof window.resetGarsonSearchAndAccordion === 'function') {
        window.resetGarsonSearchAndAccordion();
    }
    if (typeof loadCart === 'function') {
        loadCart();
    }

    if (window.history && window.history.replaceState) {
        window.history.replaceState(null, '', 'index.php?masa=' + parseInt(masaNo, 10));
    }

    const modalEl = document.getElementById('garsonMasaModal');
    if (modalEl) {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
    if (typeof window.triggerLivePoll === 'function') {
        window.triggerLivePoll();
    }
    return false;
}

document.addEventListener('DOMContentLoaded', function () {
    initLivePanel({
        panel: 'garson',
        masa: <?= $gercekMasaNo ?>,
        initialHazirIds: <?= json_encode($initHazirIds) ?>,
        initialTalepIds: <?= json_encode($initTalepIds) ?>,
        initialAnnouncementId: <?= $initAnnId ?>
    });

    <?php if ($autoOpenMasaModal): ?>
    const modalEl = document.getElementById('garsonMasaModal');
    if (modalEl) {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
    <?php endif; ?>

    <?php if ($checkinKodParam !== ''): ?>
    filterGarsonReservations(<?= json_encode($checkinKodParam) ?>);
    const rezModalEl = document.getElementById('garsonRezervasyonModal');
    if (rezModalEl) {
        bootstrap.Modal.getOrCreateInstance(rezModalEl).show();
    }
    <?php endif; ?>
});

function filterGarsonReservations(q) {
    const query = (q || '').trim().toLocaleLowerCase('tr-TR');
    document.querySelectorAll('.js-garson-rez-item').forEach(el => {
        const hay = (el.getAttribute('data-search') || '').toLocaleLowerCase('tr-TR');
        el.classList.toggle('d-none', query !== '' && !hay.includes(query));
    });
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
