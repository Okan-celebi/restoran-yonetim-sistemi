<?php
/**
 * Müşteri Online Masa Rezervasyonu, Ön Sipariş (Stok Ayırtmalı) ve Check-in QR Bileti
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/order_service.php';

expireOverdueReservations();

$restoranAdi = trim(getSystemSetting('RestoranAdi', 'Restoran Sipariş & Yönetim')) ?: 'Restoran Sipariş & Yönetim';
$acilisSaati = trim(getSystemSetting('AcilisSaati', '09:00')) ?: '09:00';
$kapanisSaati = trim(getSystemSetting('KapanisSaati', '23:00')) ?: '23:00';
$sonRezSaati = getLastReservationTimeSlot($acilisSaati, $kapanisSaati, 60);
$varsayilanKapora = max(0.0, (float)getSystemSetting('VarsayilanKapora', '100'));

// AJAX: Seçili tarih/saat/kişi sayısına göre masa müsaitliği
if (isset($_GET['ajax']) && $_GET['ajax'] === 'availability') {
    header('Content-Type: application/json; charset=utf-8');
    $t = trim($_GET['tarih'] ?? date('Y-m-d'));
    $s = trim($_GET['saat'] ?? '19:00');
    $k = max(1, (int)($_GET['kisi'] ?? 2));
    $list = getTablesAvailabilityForSlot($t, $s, $k);
    $out = array_map(fn($m) => [
        'masaId' => (int)$m['MasaİD'],
        'masaNo' => (int)$m['MasaNo'],
        'kapasite' => (int)$m['Kapasite'],
        'suAnDolu' => (bool)$m['SuAnDolu'],
        'saatCakismasi' => (bool)$m['SaatCakismasi'],
        'kapasiteYeterli' => (bool)$m['KapasiteYeterli'],
        'riskliMi' => (bool)$m['RiskliMi']
    ], $list);
    echo json_encode(['success' => true, 'tables' => $out], JSON_UNESCAPED_UNICODE);
    exit;
}

$pageTitle = 'Online Masa Rezervasyonu | ' . $restoranAdi;
$activePage = 'rezervasyon';
$rootPath = './';

$successMsg = '';
$errorMsg = '';
$activeTab = (($_GET['tab'] ?? '') === 'sorgula') ? 'sorgula' : 'olustur';
$presetTags = getPresetTableTags();

// POST 1: Rezervasyon Oluşturma
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_reservation') {
    $preOrderItems = json_decode($_POST['pre_order_data'] ?? '[]', true);
    if (!is_array($preOrderItems)) {
        $preOrderItems = [];
    }

    $res = createReservation([
        'ad_soyad' => $_POST['ad_soyad'] ?? '',
        'telefon' => $_POST['telefon'] ?? '',
        'kisi_sayisi' => (int)($_POST['kisi_sayisi'] ?? 2),
        'tarih' => $_POST['tarih'] ?? '',
        'saat' => $_POST['saat'] ?? '',
        'secim_modu' => $_POST['secim_modu'] ?? 'MasaSecimli',
        'masa_id' => (int)($_POST['masa_id'] ?? 0),
        'alternatif_kabul' => isset($_POST['alternatif_kabul']),
        'kapora_onay' => isset($_POST['kapora_onay']),
        'musteri_notu' => $_POST['musteri_notu'] ?? '',
        'items' => $preOrderItems
    ]);

    if ($res['success']) {
        header('Location: rezervasyon.php?bilet=' . urlencode($res['kod']) . '&created=1');
        exit;
    } else {
        $errorMsg = $res['error'] ?? 'Rezervasyon oluşturulamadı.';
    }
}

// POST 2: Müşteri Rezervasyon İptali (Kod + Telefon Doğrulamalı, IDOR Korumalı, Stok İadeli)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel_my_reservation') {
    $rezId = (int)($_POST['rezervasyon_id'] ?? 0);
    $rezKod = strtoupper(trim((string)($_POST['rezervasyon_kodu'] ?? '')));
    $telInput = trim((string)($_POST['telefon_dogrulama'] ?? $_POST['telefon'] ?? ''));
    $telDigits = preg_replace('/\D+/', '', $telInput);

    if ($rezId <= 0 || $rezKod === '' || strlen($telDigits) < 4) {
        $errorMsg = 'İptal işlemi için rezervasyon kodunuzu ve telefon numaranızı (tamamı veya son 4 hanesi) doğru girmelisiniz.';
        if ($rezKod !== '') {
            $_GET['bilet'] = $rezKod;
        }
    } else {
        $rezCheck = dbFetch("SELECT [RezervasyonİD], [RezervasyonKodu], [Telefon] FROM [Rezervasyonlar] WHERE [RezervasyonİD] = ? AND [RezervasyonKodu] = ?", [$rezId, $rezKod]);
        $dbDigits = $rezCheck ? preg_replace('/\D+/', '', (string)$rezCheck['Telefon']) : '';
        $telMatch = false;
        if ($rezCheck && $dbDigits !== '') {
            if (strlen($telDigits) === 4) {
                $telMatch = (substr($dbDigits, -4) === $telDigits);
            } else {
                $telMatch = (substr($dbDigits, -10) === substr($telDigits, -10));
            }
        }

        if (!$rezCheck || !$telMatch) {
            $errorMsg = 'Rezervasyon kodu veya telefon doğrulaması eşleşmedi. İptal işlemi güvenlik nedeniyle reddedildi.';
            $_GET['bilet'] = $rezKod;
        } else {
            $res = cancelReservation($rezId, 'İptal');
            if ($res['success']) {
                $iadeNot = ((int)$res['iadeEdilenAdet'] > 0) ? " Ayrılan {$res['iadeEdilenAdet']} adet ürün stoğu satışa iade edildi." : '';
                $successMsg = "Rezervasyonunuz (#{$res['kod']}) iptal edildi.{$iadeNot}";
                $_GET['bilet'] = $rezKod;
            } else {
                $errorMsg = $res['error'] ?? 'Rezervasyon iptal edilemedi.';
                $_GET['bilet'] = $rezKod;
            }
        }
    }
    $activeTab = 'sorgula';
}

// Bilet / Sorgulama Verisi
$biletKod = strtoupper(trim((string)($_GET['bilet'] ?? '')));
$sorguInput = trim((string)($_GET['sorgu'] ?? ''));
$biletRez = null;
$sorguSonuclari = [];

if ($biletKod !== '') {
    $biletRez = getReservationWithItemsByCode($biletKod);
    if (!$biletRez && $errorMsg === '') {
        $errorMsg = "'{$biletKod}' kodlu rezervasyon bulunamadı.";
    }
    $activeTab = 'sorgula';
} elseif ($sorguInput !== '') {
    $cleanDigits = preg_replace('/\D+/', '', $sorguInput);
    $upperInput = strtoupper(trim($sorguInput));
    if (preg_match('/^[A-Z0-9]{6}$/', $upperInput)) {
        $sorguSonuclari = dbQuery("
            SELECT r.*, m.[MasaNo], CONVERT(VARCHAR(10), r.[RezervasyonTarihi], 120) AS [TarihStr]
            FROM [Rezervasyonlar] r
            INNER JOIN [Masalar] m ON r.[MasaİD] = m.[MasaİD]
            WHERE r.[RezervasyonKodu] = ?
            ORDER BY r.[RezervasyonİD] DESC
        ", [$upperInput]);
    } elseif (strlen($cleanDigits) >= 10) {
        $last10 = substr($cleanDigits, -10);
        $sorguSonuclari = dbQuery("
            SELECT r.*, m.[MasaNo], CONVERT(VARCHAR(10), r.[RezervasyonTarihi], 120) AS [TarihStr]
            FROM [Rezervasyonlar] r
            INNER JOIN [Masalar] m ON r.[MasaİD] = m.[MasaİD]
            WHERE RIGHT(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(r.[Telefon], ' ', ''), '-', ''), '+', ''), '(', ''), ')', ''), 10) = ?
            ORDER BY r.[RezervasyonİD] DESC
        ", [$last10]);
    } else {
        $errorMsg = 'Lütfen geçerli 6 haneli rezervasyon kodunuzu veya en az 10 haneli telefon numaranızı eksiksiz giriniz.';
    }

    if (count($sorguSonuclari) === 1) {
        $biletRez = getReservationWithItemsByCode($sorguSonuclari[0]['RezervasyonKodu']);
    } elseif (empty($sorguSonuclari) && $errorMsg === '') {
        $errorMsg = 'Girilen rezervasyon kodu veya telefon numarasına ait kayıt bulunamadı.';
    }
    $activeTab = 'sorgula';
}

// Form varsayılan tarih/saat
$defaultTarih = $_POST['tarih'] ?? date('Y-m-d');
$defaultSaat = $_POST['saat'] ?? '19:00';
if (!isTimeWithinWorkingHours($defaultSaat, $acilisSaati, $kapanisSaati, 60)) {
    $defaultSaat = $acilisSaati;
}
$defaultKisi = max(1, (int)($_POST['kisi_sayisi'] ?? 2));
$masalarSlot = getTablesAvailabilityForSlot($defaultTarih, $defaultSaat, $defaultKisi);
$hasAnyTableImg = false;
foreach ($masalarSlot as $msCheck) {
    $ti = getTableImageUrl($msCheck['MasaGorseli'] ?? '', $rootPath);
    if (!empty($ti['has_image'])) {
        $hasAnyTableImg = true;
        break;
    }
}
$postedPreOrderJson = '[]';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_reservation' && !empty($_POST['pre_order_data'])) {
    $decodedPre = json_decode((string)$_POST['pre_order_data'], true);
    if (is_array($decodedPre)) {
        $postedPreOrderJson = json_encode($decodedPre, JSON_UNESCAPED_UNICODE);
    }
}

// Ön sipariş için stokta olan kategoriler & ürünler
$kategoriler = dbQuery("SELECT * FROM [Kategoriler] ORDER BY [SiraNo] ASC");
$stokluUrunler = dbQuery("
    SELECT u.*, k.[KategoriAdi]
    FROM [Ürünler] u
    INNER JOIN [Kategoriler] k ON u.[KategoriİD] = k.[KategoriİD]
    WHERE u.[AktifMi] = 1 AND u.[StokMiktarı] > 0
    ORDER BY k.[SiraNo] ASC, u.[ÜrünAdı] ASC
");
$urunlerByCat = [];
foreach ($stokluUrunler as $su) {
    $urunlerByCat[(int)$su['KategoriİD']][] = $su;
}

// Check-in QR URL tabanı
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$baseDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/mesleki_cozumleme/rezervasyon.php')), '/');
$baseAppUrl = $scheme . '://' . $host . $baseDir;

require_once __DIR__ . '/includes/header.php';
?>
<style>
@media print {
    nav.navbar, footer, .d-print-none, #appToastContainer {
        display: none !important;
    }
    body {
        background: #fff !important;
        margin: 0 !important;
        padding: 0 !important;
    }
    .container {
        max-width: 100% !important;
        padding: 0 !important;
    }
    .rez-ticket-card {
        box-shadow: none !important;
        border: 1px solid #334155 !important;
        max-width: 100% !important;
        margin: 0 auto !important;
    }
}
</style>

<div class="container py-4">
    <!-- Üst Başlık ve Sekmeler -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 pb-2 border-bottom gap-2 d-print-none">
        <div>
            <h2 class="fw-bold mb-0 fs-4">
                <i class="bi bi-calendar2-check-fill text-primary me-2"></i> Online Masa Rezervasyonu
            </h2>
            <small class="text-muted">Çalışma Saatleri: <strong><?= htmlspecialchars($acilisSaati) ?> - <?= htmlspecialchars($kapanisSaati) ?></strong> (Son Rez: <?= htmlspecialchars($sonRezSaati) ?>) • 15 dk opsiyon kuralı geçerlidir</small>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="rezervasyon.php" class="btn btn-sm <?= $activeTab === 'olustur' ? 'btn-primary fw-bold' : 'btn-outline-primary' ?>">
                <i class="bi bi-calendar-plus me-1"></i> Yeni Rezervasyon
            </a>
            <a href="rezervasyon.php?tab=sorgula" class="btn btn-sm <?= $activeTab === 'sorgula' ? 'btn-dark fw-bold' : 'btn-outline-dark' ?>">
                <i class="bi bi-ticket-perforated me-1"></i> Rezervasyonum
            </a>
            <a href="index.php" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Menüye Dön
            </a>
        </div>
    </div>

    <?php if (isset($_GET['created'])): ?>
        <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i>
            <strong>Rezervasyonunuz oluşturuldu!</strong> Check-in QR biletiniz ve 6 haneli kodunuz aşağıdadır.
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (!empty($successMsg)): ?>
        <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i> <?= htmlspecialchars($successMsg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (!empty($errorMsg)): ?>
        <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i> <?= htmlspecialchars($errorMsg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($activeTab === 'sorgula'): ?>
        <!-- SEKME 2: REZERVASYONUM (SORGULAMA, QR BİLET VE İPTAL) -->
        <div class="card shadow-sm mb-4 d-print-none">
            <div class="card-body p-3">
                <form method="GET" action="rezervasyon.php" class="row g-2 align-items-end">
                    <input type="hidden" name="tab" value="sorgula">
                    <div class="col-md-8">
                        <label for="sorguInput" class="form-label small fw-bold text-muted mb-1">6 Haneli Rezervasyon Kodu veya Telefon Numarası</label>
                        <input type="text" id="sorguInput" name="sorgu" class="form-control" value="<?= htmlspecialchars($sorguInput ?: $biletKod) ?>" placeholder="Örn: A7K9P2 veya 0555 123 45 67" required>
                    </div>
                    <div class="col-md-4 d-grid">
                        <button type="submit" class="btn btn-dark fw-semibold">
                            <i class="bi bi-search me-1"></i> Rezervasyonu Sorgula
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <?php if (!empty($sorguSonuclari) && count($sorguSonuclari) > 1 && !$biletRez): ?>
            <div class="card shadow-sm mb-4">
                <div class="card-header bg-white py-2 fw-bold">Bulunan Rezervasyonlar (<?= count($sorguSonuclari) ?>)</div>
                <div class="list-group list-group-flush">
                    <?php foreach ($sorguSonuclari as $sr): ?>
                        <a href="rezervasyon.php?bilet=<?= urlencode($sr['RezervasyonKodu']) ?>" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                            <div>
                                <span class="badge bg-dark me-2">#<?= htmlspecialchars($sr['RezervasyonKodu']) ?></span>
                                <strong><?= htmlspecialchars($sr['TarihStr']) ?> <?= htmlspecialchars($sr['RezervasyonSaati']) ?></strong>
                                <span class="text-muted small ms-2">• Masa <?= (int)$sr['MasaNo'] ?> • <?= (int)$sr['KisiSayisi'] ?> Kişi</span>
                            </div>
                            <span class="badge <?= $sr['Durum'] === 'Aktif' ? 'bg-success' : 'bg-secondary' ?>"><?= htmlspecialchars($sr['Durum']) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($biletRez): ?>
            <?php
                $isAktif = ($biletRez['Durum'] === 'Aktif');
                $rezTarihStr = date('d.m.Y', strtotime($biletRez['RezervasyonTarihi']));
                $checkinUrl = $baseAppUrl . '/garson/index.php?checkin_kod=' . urlencode($biletRez['RezervasyonKodu']);
            ?>
            <div class="card shadow border-2 <?= $isAktif ? 'border-primary' : 'border-secondary' ?> mx-auto rez-ticket-card" style="max-width: 760px;">
                <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center py-3">
                    <div>
                        <div class="small text-warning fw-bold text-uppercase"><?= htmlspecialchars($restoranAdi) ?></div>
                        <h5 class="mb-0 fw-bold">Dijital Rezervasyon &amp; Check-in Bileti</h5>
                    </div>
                    <span class="badge fs-6 <?= $isAktif ? 'bg-success' : ($biletRez['Durum'] === 'Tamamlandı' ? 'bg-info text-dark' : 'bg-danger') ?>">
                        <?= htmlspecialchars($biletRez['Durum']) ?>
                    </span>
                </div>
                <div class="card-body p-4">
                    <div class="row g-4 align-items-center">
                        <div class="col-md-5 text-center border-end">
                            <div class="d-inline-block p-2 bg-white border rounded-3 shadow-sm mb-2">
                                <div id="rezTicketQr"></div>
                            </div>
                            <div class="small text-muted">Girişte garsona okutunuz</div>
                            <div class="mt-2">
                                <span class="text-muted small d-block">Rezervasyon Kodu</span>
                                <span class="badge bg-dark fs-4 px-3 py-2 tracking-wide"><?= htmlspecialchars($biletRez['RezervasyonKodu']) ?></span>
                            </div>
                        </div>
                        <div class="col-md-7">
                            <table class="table table-sm table-borderless mb-2">
                                <tr><td class="text-muted">Misafir:</td><td class="fw-bold"><?= htmlspecialchars($biletRez['MusteriAdSoyad']) ?></td></tr>
                                <tr><td class="text-muted">Telefon:</td><td><?= htmlspecialchars($biletRez['Telefon']) ?></td></tr>
                                <tr><td class="text-muted">Tarih &amp; Saat:</td><td class="fw-bold text-primary"><?= $rezTarihStr ?> • <?= htmlspecialchars($biletRez['RezervasyonSaati']) ?></td></tr>
                                <tr><td class="text-muted">Masa &amp; Kişi:</td><td class="fw-bold">Masa <?= (int)$biletRez['MasaNo'] ?> (<?= (int)$biletRez['KisiSayisi'] ?> Kişi)</td></tr>
                                <tr><td class="text-muted">Kapora:</td><td class="fw-bold text-success"><?= number_format((float)$biletRez['KaporaTutari'], 2, ',', '.') ?> ₺ (Check-in'de düşülür)</td></tr>
                            </table>
                            <?php if (!empty($biletRez['Kalemler'])): ?>
                                <div class="bg-light p-2 rounded border mb-3">
                                    <div class="small fw-bold text-dark mb-1"><i class="bi bi-bag-check me-1 text-success"></i> Ayrılan Ön Siparişler (Check-in'de pişirilir)</div>
                                    <ul class="list-unstyled mb-0 small">
                                        <?php foreach ($biletRez['Kalemler'] as $kl): ?>
                                            <li class="d-flex justify-content-between">
                                                <span><?= (int)$kl['Adet'] ?>x <?= htmlspecialchars($kl['ÜrünAdı']) ?></span>
                                                <span class="fw-semibold"><?= number_format((float)$kl['KalemTutar'], 2, ',', '.') ?> ₺</span>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                            <?php endif; ?>

                            <div class="d-flex flex-wrap gap-2 d-print-none">
                                <button type="button" class="btn btn-outline-dark btn-sm" onclick="window.print()">
                                    <i class="bi bi-printer me-1"></i> Bileti Yazdır
                                </button>
                                <?php if ($isAktif): ?>
                                    <form method="POST" action="rezervasyon.php?tab=sorgula" class="d-flex flex-wrap align-items-center gap-2 mt-2 w-100" onsubmit="return confirm('Rezervasyonunuzu iptal etmek istediğinize emin misiniz? Ayrılan ürün stokları iade edilecektir.');">
                                        <input type="hidden" name="action" value="cancel_my_reservation">
                                        <input type="hidden" name="rezervasyon_id" value="<?= (int)$biletRez['RezervasyonİD'] ?>">
                                        <input type="hidden" name="rezervasyon_kodu" value="<?= htmlspecialchars($biletRez['RezervasyonKodu']) ?>">
                                        <input type="text" name="telefon_dogrulama" class="form-control form-control-sm" style="max-width: 190px;" placeholder="Telefon (tamamı veya son 4 hane)" required minlength="4">
                                        <button type="submit" class="btn btn-outline-danger btn-sm">
                                            <i class="bi bi-x-circle me-1"></i> Rezervasyonu İptal Et
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
            <script>
            document.addEventListener('DOMContentLoaded', function () {
                const target = document.getElementById('rezTicketQr');
                if (target && typeof QRCode !== 'undefined') {
                    new QRCode(target, {
                        text: <?= json_encode($checkinUrl) ?>,
                        width: 165,
                        height: 165,
                        colorDark: '#0f172a',
                        colorLight: '#ffffff',
                        correctLevel: QRCode.CorrectLevel.M
                    });
                }
            });
            </script>
        <?php endif; ?>

    <?php else: ?>
        <!-- SEKME 1: YENİ ONLINE REZERVASYON -->
        <form method="POST" action="rezervasyon.php" id="reservationForm">
            <input type="hidden" name="action" value="create_reservation">
            <input type="hidden" name="secim_modu" id="secim_modu_input" value="<?= htmlspecialchars($_POST['secim_modu'] ?? 'MasaSecimli') ?>">
            <input type="hidden" name="masa_id" id="secili_masa_id_input" value="<?= (int)($_POST['masa_id'] ?? 0) ?>">
            <input type="hidden" name="pre_order_data" id="pre_order_data_input" value="[]">

            <div class="row g-4">
                <!-- SOL / ÜST BÖLÜM: TARİH, MİSAFİR BİLGİLERİ VE MASA SEÇİMİ -->
                <div class="col-lg-8">
                    <!-- 1. Tarih, Saat & Misafir Bilgileri -->
                    <div class="card shadow-sm mb-3">
                        <div class="card-header bg-white py-2 px-3 fw-bold">
                            <i class="bi bi-person-lines-fill text-primary me-1"></i> 1. Tarih, Saat ve İletişim Bilgileri
                        </div>
                        <div class="card-body p-3">
                            <div class="row g-2">
                                <div class="col-6 col-md-4">
                                    <label class="form-label small fw-semibold mb-1">Tarih</label>
                                    <input type="date" name="tarih" id="rezTarih" class="form-control form-control-sm" min="<?= date('Y-m-d') ?>" value="<?= htmlspecialchars($defaultTarih) ?>" required>
                                </div>
                                <div class="col-6 col-md-4">
                                    <label class="form-label small fw-semibold mb-1">Saat (<?= htmlspecialchars($acilisSaati) ?> - <?= htmlspecialchars($sonRezSaati) ?>)</label>
                                    <input type="time" name="saat" id="rezSaat" class="form-control form-control-sm" min="<?= htmlspecialchars($acilisSaati) ?>" max="<?= htmlspecialchars($sonRezSaati) ?>" value="<?= htmlspecialchars($defaultSaat) ?>" required>
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="form-label small fw-semibold mb-1">Kişi Sayısı</label>
                                    <input type="number" name="kisi_sayisi" id="rezKisi" class="form-control form-control-sm" min="1" max="20" value="<?= $defaultKisi ?>" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold mb-1">Ad Soyad</label>
                                    <input type="text" name="ad_soyad" class="form-control form-control-sm" required maxlength="120" value="<?= htmlspecialchars($_POST['ad_soyad'] ?? '') ?>" placeholder="Örn: Zeynep Kaya">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold mb-1">Telefon Numarası</label>
                                    <input type="tel" name="telefon" class="form-control form-control-sm" required maxlength="30" value="<?= htmlspecialchars($_POST['telefon'] ?? '') ?>" placeholder="05XX XXX XX XX">
                                </div>
                                <div class="col-12">
                                    <input type="text" name="musteri_notu" class="form-control form-control-sm" maxlength="240" value="<?= htmlspecialchars($_POST['musteri_notu'] ?? '') ?>" placeholder="Özel not (İsteğe bağlı: mama sandalyesi, doğum günü vb.)">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 2. Masa Seçimi (Mod A & Mod B) -->
                    <div class="card shadow-sm mb-3">
                        <div class="card-header bg-white py-2 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <span class="fw-bold"><i class="bi bi-grid-3x3-gap text-primary me-1"></i> <?= $hasAnyTableImg ? '2. Fotoğrafla Masa Seçimi veya Otomatik Atama' : '2. Masa & Özellik Seçimi veya Otomatik Atama' ?></span>
                            <button type="button" class="btn btn-outline-success btn-sm fw-bold" id="autoAssignBtn" onclick="selectAutoAssignMode()">
                                <i class="bi bi-magic me-1"></i> İlk Boş Masaya Rezervasyon Yap
                            </button>
                        </div>
                        <div class="card-body p-3">
                            <!-- Tek Satır Yatay Etiket Filtre Çipleri -->
                            <div class="d-flex flex-nowrap overflow-x-auto gap-2 pb-2 mb-2 category-scroll-strip" id="rezTagFilters">
                                <button type="button" class="btn btn-outline-dark btn-sm rounded-pill px-3 text-nowrap active" data-tag-filter="all">Tümü</button>
                                <?php foreach ($presetTags as $tLabel => $tIcon): ?>
                                    <button type="button" class="btn btn-outline-dark btn-sm rounded-pill px-3 text-nowrap" data-tag-filter="<?= htmlspecialchars($tLabel) ?>">
                                        <i class="bi <?= $tIcon ?> me-1"></i><?= htmlspecialchars($tLabel) ?>
                                    </button>
                                <?php endforeach; ?>
                            </div>

                            <!-- Otomatik Atama Bilgi Kutusu -->
                            <div id="autoAssignAlert" class="alert alert-success py-2 px-3 small d-none mb-3">
                                <i class="bi bi-check-circle-fill me-1"></i>
                                <strong>Otomatik Masa Atama Seçildi:</strong> Seçtiğiniz tarih, saat ve kişi sayısına uygun ilk müsait masa otomatik atanacaktır.
                                <button type="button" class="btn btn-link btn-sm p-0 ms-2" onclick="clearAutoAssignMode()">Masa Seçimine Dön</button>
                            </div>

                            <!-- Masa Kartları Grid -->
                            <div class="row g-2 g-md-3" id="rezTablesGrid">
                                <?php foreach ($masalarSlot as $m): ?>
                                    <?php
                                        $mId = (int)$m['MasaİD'];
                                        $tImg = getTableImageUrl($m['MasaGorseli'] ?? '', $rootPath);
                                        $hasImg = !empty($tImg['has_image']);
                                        $tags = $m['EtiketListesi'];
                                        $capOk = $m['KapasiteYeterli'];
                                        $conflict = !empty($m['SaatCakismasi']);
                                        $suAnDolu = !empty($m['SuAnDolu']);
                                        $selectable = ($capOk && !$conflict);
                                        $statusText = !$capOk ? 'Kapasite Yetersiz' : ($conflict ? 'Bu Saatte Rezerveli' : ($suAnDolu ? 'Şu An Dolu (Telafi Onaylı)' : 'Müsait'));
                                        $statusCls = !$capOk ? 'bg-secondary' : ($conflict ? 'bg-danger' : ($suAnDolu ? 'bg-warning text-dark' : 'bg-success'));
                                    ?>
                                    <div class="col-6 col-md-4 js-rez-table-col"
                                         data-masa-id="<?= $mId ?>"
                                         data-masa-no="<?= (int)$m['MasaNo'] ?>"
                                         data-kapasite="<?= (int)$m['Kapasite'] ?>"
                                         data-risk="<?= $suAnDolu ? '1' : '0' ?>"
                                         data-conflict="<?= $conflict ? '1' : '0' ?>"
                                         data-cap-ok="<?= $capOk ? '1' : '0' ?>"
                                         data-tags="<?= htmlspecialchars(implode('|', $tags)) ?>">
                                        <div class="card h-100 rez-table-card shadow-sm <?= !$selectable ? 'capacity-disabled' : '' ?>"
                                             onclick="selectSpecificTable(<?= $mId ?>)">
                                            <?php if ($hasImg): ?>
                                                <img src="<?= htmlspecialchars($tImg['src']) ?>" class="rez-table-img" alt="Masa <?= (int)$m['MasaNo'] ?>">
                                            <?php endif; ?>
                                            <div class="card-body p-2 d-flex flex-column">
                                                <div class="d-flex justify-content-between align-items-center mb-1">
                                                    <span class="fw-bold text-dark">Masa <?= (int)$m['MasaNo'] ?></span>
                                                    <span class="badge bg-light text-dark border" style="font-size: 0.7rem;"><?= (int)$m['Kapasite'] ?> Kişi</span>
                                                </div>
                                                <?php if (!empty($tags)): ?>
                                                    <div class="d-flex flex-wrap gap-1 mb-2">
                                                        <?php foreach ($tags as $tg): ?>
                                                            <span class="badge bg-info-subtle text-dark border border-info-subtle" style="font-size: 0.65rem;"><?= htmlspecialchars($tg) ?></span>
                                                        <?php endforeach; ?>
                                                    </div>
                                                <?php endif; ?>
                                                <span class="badge <?= $statusCls ?> mt-auto js-rez-status-badge" style="font-size: 0.7rem;">
                                                    <?= $statusText ?>
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <!-- Çakışma / Dolu Masa %10 Telafi Onay Kutusu -->
                            <div id="alternatifOnayBox" class="alert alert-warning mt-3 mb-0 d-none">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="alternatif_kabul" id="alternatifKabulCheckbox" value="1">
                                    <label class="form-check-label small fw-semibold text-dark" for="alternatifKabulCheckbox">
                                        Bu masa seçtiğiniz saatte dolu olabilir; boşalmazsa uygun başka bir masaya yönlendirilmeyi ve telafi jestini (<strong>%10 indirim</strong>) kabul ediyorum.
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 3. Pişirmeden Stok Ayırtmalı Ön Sipariş (İsteğe Bağlı, Başlangıçta Kapalı) -->
                    <?php $hasPostedPreOrder = ($postedPreOrderJson !== '[]'); ?>
                    <div class="card shadow-sm">
                        <div class="card-header bg-white py-2 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <button class="btn btn-outline-success btn-sm fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#rezPreOrderWrapper" aria-expanded="<?= $hasPostedPreOrder ? 'true' : 'false' ?>">
                                <i class="bi bi-bag-heart me-1"></i> 3. Ön Sipariş Eklemek İstiyorum (Opsiyonel)
                            </button>
                            <span class="badge bg-success-subtle text-success border border-success-subtle">Şimdi pişirilmez, stoğu ayrılır</span>
                        </div>
                        <div id="rezPreOrderWrapper" class="collapse <?= $hasPostedPreOrder ? 'show' : '' ?>">
                        <div class="accordion accordion-flush" id="rezPreOrderAccordion">
                            <?php foreach ($kategoriler as $kIdx => $kat): ?>
                                <?php
                                    $cid = (int)$kat['KategoriİD'];
                                    $items = $urunlerByCat[$cid] ?? [];
                                    if (empty($items)) continue;
                                ?>
                                <div class="accordion-item">
                                    <h2 class="accordion-header">
                                        <button class="accordion-button <?= $kIdx === 0 ? '' : 'collapsed' ?> py-2 px-3 small fw-bold bg-white text-dark"
                                                type="button" data-bs-toggle="collapse" data-bs-target="#rezCat_<?= $cid ?>" data-bs-parent="#rezPreOrderAccordion">
                                            <?= htmlspecialchars($kat['KategoriAdi']) ?>
                                            <span class="badge bg-light text-secondary border ms-2"><?= count($items) ?></span>
                                        </button>
                                    </h2>
                                    <div id="rezCat_<?= $cid ?>" class="accordion-collapse collapse <?= $kIdx === 0 ? 'show' : '' ?>" data-bs-parent="#rezPreOrderAccordion">
                                        <div class="accordion-body p-0">
                                            <div class="list-group list-group-flush">
                                                <?php foreach ($items as $u): ?>
                                                    <div class="list-group-item py-2 px-3 d-flex justify-content-between align-items-center gap-2">
                                                        <div class="min-w-0">
                                                            <div class="fw-semibold small text-dark text-truncate"><?= htmlspecialchars($u['ÜrünAdı']) ?></div>
                                                            <small class="text-muted">Stok: <?= (int)$u['StokMiktarı'] ?></small>
                                                        </div>
                                                        <div class="d-flex align-items-center gap-2 flex-shrink-0">
                                                            <span class="fw-bold text-success small"><?= number_format((float)$u['Fiyat'], 2, ',', '.') ?> ₺</span>
                                                            <div class="btn-group btn-group-sm">
                                                                <button type="button" class="btn btn-outline-secondary px-2 py-0" onclick="changePreOrder(<?= (int)$u['ÜrünİD'] ?>, -1)">-</button>
                                                                <span class="btn btn-light disabled fw-bold px-2 py-0 js-pre-qty" data-id="<?= (int)$u['ÜrünİD'] ?>">0</span>
                                                                <button type="button" class="btn btn-primary px-2 py-0 fw-bold js-add-preorder-btn"
                                                                        data-id="<?= (int)$u['ÜrünİD'] ?>"
                                                                        data-name="<?= htmlspecialchars((string)$u['ÜrünAdı'], ENT_QUOTES, 'UTF-8') ?>"
                                                                        data-price="<?= (float)$u['Fiyat'] ?>"
                                                                        data-stock="<?= (int)$u['StokMiktarı'] ?>">+</button>
                                                            </div>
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

                <!-- SAĞ SÜTUN: ÖZET & KAPORA ONAY KARTI -->
                <div class="col-lg-4">
                    <div class="card shadow-sm border-primary sticky-top" style="top: 76px;">
                        <div class="card-header bg-dark text-white py-3">
                            <h6 class="mb-0 fw-bold"><i class="bi bi-shield-check text-warning me-2"></i> Rezervasyon &amp; Kapora Özeti</h6>
                        </div>
                        <div class="card-body p-3">
                            <div class="d-flex justify-content-between small mb-2">
                                <span class="text-muted">Seçilen Masa:</span>
                                <strong id="summaryTableLabel" class="text-dark">Henüz seçilmedi</strong>
                            </div>
                            <div class="d-flex justify-content-between small mb-2">
                                <span class="text-muted">Ön Sipariş (Ayrılan Stok):</span>
                                <strong id="summaryPreOrderLabel" class="text-success">0 Ürün • 0,00 ₺</strong>
                            </div>
                            <div id="summaryPreOrderList" class="small text-muted mb-3"></div>

                            <div class="p-2 rounded bg-light border mb-3 small">
                                <div class="d-flex justify-content-between fw-bold text-dark mb-1">
                                    <span>Kapora Tutarı:</span>
                                    <span class="text-primary"><?= number_format($varsayilanKapora, 2, ',', '.') ?> ₺</span>
                                </div>
                                <div class="text-muted" style="font-size: 0.76rem;">
                                    • Kapora check-in sırasında adisyonunuzdan düşülür.<br>
                                    • <strong>15 dakika opsiyon kuralı:</strong> Rezervasyon saatinden itibaren 15 dakika içinde giriş yapılmalıdır.
                                </div>
                            </div>

                            <div class="form-check mb-3">
                                <input class="form-check-input" type="checkbox" name="kapora_onay" id="kaporaOnayCheckbox" value="1" required>
                                <label class="form-check-label small fw-semibold" for="kaporaOnayCheckbox">
                                    <?= number_format($varsayilanKapora, 2, ',', '.') ?> ₺ kapora onayını ve 15 dakikalık opsiyon kuralını kabul ediyorum.
                                </label>
                            </div>

                            <button type="submit" class="btn btn-primary w-100 fw-bold py-2 shadow-sm">
                                <i class="bi bi-check2-circle me-1"></i> Rezervasyonu Tamamla
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    <?php endif; ?>
</div>

<script>
const preOrderCart = <?= $postedPreOrderJson ?>;

function escRezHtml(str) {
    return String(str ?? '').replace(/[&<>"']/g, function (c) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
}

document.addEventListener('click', function (e) {
    const btn = e.target.closest('.js-add-preorder-btn');
    if (!btn) return;
    const id = parseInt(btn.dataset.id || '0', 10);
    const name = btn.dataset.name || '';
    const price = parseFloat(btn.dataset.price || '0');
    const stock = parseInt(btn.dataset.stock || '0', 10);
    if (id > 0) {
        addPreOrder(id, name, price, stock);
    }
});

function addPreOrder(id, name, price, maxStock) {
    const item = preOrderCart.find(i => i.id === id);
    if (item) {
        if (item.quantity + 1 > maxStock) {
            alert('Maksimum mevcut stok (' + maxStock + ') kadar ayırtabilirsiniz.');
            return;
        }
        item.quantity += 1;
    } else {
        preOrderCart.push({ id, name, price, quantity: 1, maxStock });
    }
    syncPreOrderUI();
}

function changePreOrder(id, delta) {
    const idx = preOrderCart.findIndex(i => i.id === id);
    if (idx === -1) return;
    preOrderCart[idx].quantity += delta;
    if (preOrderCart[idx].quantity <= 0) {
        preOrderCart.splice(idx, 1);
    }
    syncPreOrderUI();
}

function syncPreOrderUI() {
    const preInp = document.getElementById('pre_order_data_input');
    if (preInp) {
        preInp.value = JSON.stringify(preOrderCart);
    }
    document.querySelectorAll('.js-pre-qty').forEach(el => {
        const id = parseInt(el.getAttribute('data-id'), 10);
        const found = preOrderCart.find(i => i.id === id);
        el.textContent = found ? String(found.quantity) : '0';
    });

    let count = 0;
    let total = 0;
    preOrderCart.forEach(i => { count += i.quantity; total += i.quantity * i.price; });
    const lbl = document.getElementById('summaryPreOrderLabel');
    if (lbl) lbl.textContent = `${count} Ürün • ${total.toLocaleString('tr-TR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ₺`;
    const listEl = document.getElementById('summaryPreOrderList');
    if (listEl) {
        listEl.innerHTML = preOrderCart.map(i => `<div class="d-flex justify-content-between"><span>${parseInt(i.quantity, 10)}x ${escRezHtml(i.name)}</span><span>${(i.quantity * i.price).toFixed(2)} ₺</span></div>`).join('');
    }
}

function selectAutoAssignMode() {
    document.getElementById('secim_modu_input').value = 'OtomatikAtama';
    document.getElementById('secili_masa_id_input').value = '0';
    document.querySelectorAll('.rez-table-card').forEach(c => c.classList.remove('selected'));
    document.getElementById('autoAssignAlert').classList.remove('d-none');
    document.getElementById('autoAssignBtn').classList.replace('btn-outline-success', 'btn-success');
    document.getElementById('alternatifOnayBox').classList.add('d-none');
    document.getElementById('alternatifKabulCheckbox').required = false;
    document.getElementById('summaryTableLabel').textContent = 'Otomatik (İlk Boş Masa)';
}

function clearAutoAssignMode() {
    document.getElementById('secim_modu_input').value = 'MasaSecimli';
    document.getElementById('autoAssignAlert').classList.add('d-none');
    document.getElementById('autoAssignBtn').classList.replace('btn-success', 'btn-outline-success');
    document.getElementById('summaryTableLabel').textContent = 'Henüz seçilmedi';
}

function selectSpecificTable(masaId) {
    const col = document.querySelector(`.js-rez-table-col[data-masa-id="${masaId}"]`);
    if (!col || col.getAttribute('data-cap-ok') !== '1' || col.getAttribute('data-conflict') === '1') return;

    clearAutoAssignMode();
    document.getElementById('secili_masa_id_input').value = String(masaId);
    document.querySelectorAll('.rez-table-card').forEach(c => c.classList.remove('selected'));
    const card = col.querySelector('.rez-table-card');
    if (card) card.classList.add('selected');

    const masaNo = col.getAttribute('data-masa-no');
    const isRisk = col.getAttribute('data-risk') === '1';
    document.getElementById('summaryTableLabel').textContent = `Masa ${masaNo}`;

    const altBox = document.getElementById('alternatifOnayBox');
    const altCb = document.getElementById('alternatifKabulCheckbox');
    altBox.classList.toggle('d-none', !isRisk);
    altCb.required = isRisk;
    if (!isRisk) altCb.checked = false;
}

document.addEventListener('DOMContentLoaded', function () {
    syncPreOrderUI();
    // Etiket filtreleme
    document.querySelectorAll('[data-tag-filter]').forEach(btn => {
        btn.addEventListener('click', function () {
            document.querySelectorAll('[data-tag-filter]').forEach(b => b.classList.remove('active'));
            this.classList.add('active');
            const filterTag = this.getAttribute('data-tag-filter');
            document.querySelectorAll('.js-rez-table-col').forEach(col => {
                const tags = (col.getAttribute('data-tags') || '').split('|').filter(Boolean);
                col.classList.toggle('d-none', filterTag !== 'all' && !tags.includes(filterTag));
            });
        });
    });

    // Tarih/saat/kişi değiştikçe canlı masa müsaitliği güncelle
    async function refreshAvailability() {
        const tarihEl = document.getElementById('rezTarih');
        const saatEl = document.getElementById('rezSaat');
        const kisiEl = document.getElementById('rezKisi');
        if (!tarihEl || !saatEl || !kisiEl) return;

        try {
            const url = `rezervasyon.php?ajax=availability&tarih=${encodeURIComponent(tarihEl.value)}&saat=${encodeURIComponent(saatEl.value)}&kisi=${encodeURIComponent(kisiEl.value)}`;
            const res = await fetch(url, { cache: 'no-store' });
            const data = await res.json();
            if (!data.success) return;

            const selectedId = parseInt(document.getElementById('secili_masa_id_input').value || '0', 10);
            data.tables.forEach(t => {
                const col = document.querySelector(`.js-rez-table-col[data-masa-id="${t.masaId}"]`);
                if (!col) return;
                col.setAttribute('data-risk', t.suAnDolu ? '1' : '0');
                col.setAttribute('data-conflict', t.saatCakismasi ? '1' : '0');
                col.setAttribute('data-cap-ok', t.kapasiteYeterli ? '1' : '0');

                const selectable = t.kapasiteYeterli && !t.saatCakismasi;
                const card = col.querySelector('.rez-table-card');
                const badge = col.querySelector('.js-rez-status-badge');
                if (card) card.classList.toggle('capacity-disabled', !selectable);
                if (badge) {
                    badge.className = 'badge mt-auto js-rez-status-badge ' + (!t.kapasiteYeterli ? 'bg-secondary' : (t.saatCakismasi ? 'bg-danger' : (t.suAnDolu ? 'bg-warning text-dark' : 'bg-success')));
                    badge.textContent = !t.kapasiteYeterli ? 'Kapasite Yetersiz' : (t.saatCakismasi ? 'Bu Saatte Rezerveli' : (t.suAnDolu ? 'Şu An Dolu (Telafi Onaylı)' : 'Müsait'));
                }
                if (selectedId === t.masaId) {
                    if (!selectable) {
                        clearAutoAssignMode();
                        document.getElementById('secili_masa_id_input').value = '0';
                        if (card) card.classList.remove('selected');
                    } else {
                        const altBox = document.getElementById('alternatifOnayBox');
                        const altCb = document.getElementById('alternatifKabulCheckbox');
                        altBox.classList.toggle('d-none', !t.suAnDolu);
                        altCb.required = t.suAnDolu;
                    }
                }
            });
        } catch (e) {}
    }

    ['rezTarih', 'rezSaat', 'rezKisi'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.addEventListener('change', refreshAvailability);
    });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
