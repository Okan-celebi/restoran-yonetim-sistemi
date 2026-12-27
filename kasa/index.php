<?php
/**
 * Kasa & Tahsilat Yönetim Paneli
 */

$pageTitle = 'Kasa & Tahsilat | Restoran Sipariş & Yönetim';
$activePage = 'kasa';
$rootPath = '../';

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/order_service.php';

requireAuth(['Kasa', 'Yönetici']);

$currentUser = currentUser();
$msg = '';
$error = '';
$aktifMod = getSetting('isletme_modu', 'Garsonlu');

// 1. TAHSİLAT VE ADİSYON KAPATMA (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'close_bill') {
    $adisyonId = (int)($_POST['adisyon_id'] ?? 0);
    $rawOdeme = trim($_POST['odeme_turu'] ?? 'Nakit');
    $odemeTuru = in_array($rawOdeme, ['Nakit', 'Kredi Kartı'], true) ? $rawOdeme : 'Nakit';
    $indirimTipi = isset($_POST['indirim_tipi']) ? trim($_POST['indirim_tipi']) : null;
    $indirimDegeri = isset($_POST['indirim_degeri']) ? (float)str_replace(',', '.', $_POST['indirim_degeri']) : null;

    if ($adisyonId > 0) {
        $res = closeBill($adisyonId, $odemeTuru, $indirimTipi, $indirimDegeri);
        if ($res['success']) {
            $indBilgi = ($res['indirimTutari'] > 0) ? " (İndirim: -" . number_format($res['indirimTutari'], 2, ',', '.') . " ₺)" : "";
            $msg = "Adisyon #{$res['adisyonId']} (Masa {$res['masaNo']}) kapatıldı! Net Satış: " . number_format($res['satisNetTutari'] ?? $res['toplamTutar'], 2, ',', '.') . " ₺ | Kasa Tahsilat: " . number_format($res['toplamTutar'], 2, ',', '.') . " ₺ ({$res['odemeTuru']}){$indBilgi}.";
        } else {
            $error = "Adisyon kapatılırken hata oluştu: " . $res['error'];
        }
    }
}

// 2. KASADAN DOĞRUDAN SİPARİŞ AÇMA (Kasadan Sipariş Modu Uyumu)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'kasadan_siparis') {
    $seciliMasa = (int)($_POST['kasa_masa_id'] ?? 0);
    $urunId = (int)($_POST['kasa_urun_id'] ?? 0);
    $adet = (int)($_POST['kasa_adet'] ?? 1);

    if ($seciliMasa > 0 && $urunId > 0 && $adet > 0) {
        $res = processOrder($seciliMasa, [['id' => $urunId, 'quantity' => $adet]], (int)$currentUser['id']);
        if ($res['success']) {
            $msg = "Kasadan sipariş başarıyla açıldı! Masa {$res['masaNo']} için Adisyon #{$res['adisyonId']} güncellendi (+ " . number_format($res['eklenenTutar'], 2, ',', '.') . " ₺).";
        } else {
            $error = "Kasadan sipariş oluşturulamadı: " . $res['error'];
        }
    } else {
        $error = "Lütfen geçerli bir masa, ürün ve adet seçiniz.";
    }
}

// Açık Adisyonları Çek
$acikAdisyonlar = dbQuery("
    SELECT a.[AdisyonİD], a.[MasaİD], a.[BaşlangıçZamanı],
           CASE WHEN COALESCE(a.[AraToplam], 0) > 0 THEN a.[AraToplam] ELSE COALESCE(a.[ToplamTutar], 0) END AS [AraToplam],
           COALESCE(a.[IndirimTipi], N'Yok') AS [IndirimTipi],
           COALESCE(a.[IndirimDegeri], 0) AS [IndirimDegeri],
           COALESCE(a.[IndirimTutari], 0) AS [IndirimTutari],
           COALESCE(a.[KaporaTutari], 0) AS [KaporaTutari],
           COALESCE(r.[TelafiIndirimiUygulandi], 0) AS [TelafiIndirimi],
           a.[ToplamTutar], a.[ÖdemeTürü], a.[Durum],
           m.[MasaNo], m.[Kapasite],
           k.[Ad] + ' ' + k.[Soyad] AS [PersonelAd]
    FROM [Adisyonlar] a
    INNER JOIN [Masalar] m ON a.[MasaİD] = m.[MasaİD]
    LEFT JOIN [Kullanıcılar] k ON a.[KullanıcıİD] = k.[KullanıcıİD]
    LEFT JOIN [Rezervasyonlar] r ON a.[RezervasyonİD] = r.[RezervasyonİD]
    WHERE a.[Durum] = N'Açık'
    ORDER BY a.[AdisyonİD] DESC
");

// Her açık adisyonun içindeki sipariş detaylarını hazırla
$adisyonDetaylari = [];
if (!empty($acikAdisyonlar)) {
    $ids = array_column($acikAdisyonlar, 'AdisyonİD');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $detayRows = dbQuery("
        SELECT sd.[SiparişDetayİD], sd.[AdisyonİD], sd.[Adet], sd.[BirimFiyat], sd.[SiparişDurumu], sd.[IptalSebebi],
               u.[ÜrünAdı], (sd.[Adet] * sd.[BirimFiyat]) AS [KalemTutar]
        FROM [SiparişDetay] sd
        INNER JOIN [Ürünler] u ON sd.[ÜrünİD] = u.[ÜrünİD]
        WHERE sd.[AdisyonİD] IN ({$placeholders}) AND sd.[SiparişDurumu] <> N'İptal'
        ORDER BY sd.[SiparişDetayİD] ASC
    ", $ids);

    foreach ($detayRows as $d) {
        $adisyonDetaylari[$d['AdisyonİD']][] = $d;
    }
}

// Son Kapatılan 5 Adisyon (Özet Geçmiş)
$sonKapananlar = dbQuery("
    SELECT TOP 5 a.[AdisyonİD], a.[BaşlangıçZamanı], a.[ToplamTutar], a.[ÖdemeTürü], m.[MasaNo]
    FROM [Adisyonlar] a
    INNER JOIN [Masalar] m ON a.[MasaİD] = m.[MasaİD]
    WHERE a.[Durum] = 'Kapandı'
    ORDER BY a.[AdisyonİD] DESC
");

// Kasa için Masalar ve Ürünler (Kasadan sipariş modalı için)
$masalar = dbQuery("SELECT * FROM [Masalar] ORDER BY [MasaNo] ASC");
$urunler = dbQuery("SELECT [ÜrünİD], [ÜrünAdı], [Fiyat], [StokMiktarı] FROM [Ürünler] WHERE [AktifMi] = 1 AND [StokMiktarı] > 0 ORDER BY [ÜrünAdı] ASC");

// Toplam Açık Adisyon Bakiyesi
$toplamAcikTutar = 0.0;
foreach ($acikAdisyonlar as $a) {
    $toplamAcikTutar += (float)$a['ToplamTutar'];
}

// Bekleyen müşteri masa talepleri
$masaTalepleri = dbQuery("
    SELECT [TalepİD], [MasaİD], [MasaNo], [TalepTuru],
           CONVERT(VARCHAR(8), [OlusturmaZamani], 108) AS [Saat]
    FROM [MasaTalepleri]
    WHERE [Durum] = N'Bekliyor'
    ORDER BY [TalepİD] DESC
");

require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-4">
    <!-- Başlık ve Kontroller -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 pb-2 border-bottom gap-2">
        <h2 class="fw-bold mb-0 fs-4">
            <i class="bi bi-cash-stack text-success me-2"></i> Kasa &amp; Tahsilat Paneli
        </h2>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <a href="z_raporu.php" target="_blank" class="btn btn-dark btn-sm fw-semibold">
                <i class="bi bi-printer me-1 text-warning"></i> Gün Sonu Özeti (Z-Raporu) Yazdır
            </a>
            <button class="btn btn-outline-secondary btn-sm" onclick="if(window.triggerLivePoll){triggerLivePoll();}else{location.reload();}" title="Listeyi Yenile">
                <i class="bi bi-arrow-clockwise me-1"></i> Yenile
            </button>
            <button class="btn btn-warning fw-bold shadow-sm btn-sm" data-bs-toggle="modal" data-bs-target="#kasaSiparisModal">
                <i class="bi bi-plus-circle me-1"></i> Kasadan Yeni Sipariş Aç
            </button>
        </div>
    </div>

    <!-- Bildirim Mesajları -->
    <?php if (!empty($msg)): ?>
        <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
            <i class="bi bi-check-circle-fill me-2 fs-5"></i> <?= htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2 fs-5"></i> <?= htmlspecialchars($error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Ekip Duyuru / Hızlı Not Modülü -->
    <?php require_once __DIR__ . '/../includes/staff_announcement_bar.php'; ?>

    <!-- Aktif Mod Bildirimi -->
    <?php if ($aktifMod === 'Kasadan'): ?>
        <div class="alert alert-warning d-flex align-items-center mb-4 shadow-sm border-warning" role="alert">
            <i class="bi bi-cash-coin fs-3 me-3 text-warning"></i>
            <div>
                <h6 class="alert-heading mb-1 fw-bold">Aktif Mod: Kasadan Sipariş Modu Devrede</h6>
                <p class="mb-0 small">
                    Müşteriler siparişlerini doğrudan kasada vermektedir. Yukarıdaki "<strong>Kasadan Yeni Sipariş / Adisyon Aç</strong>" butonunu kullanarak siparişi doğrudan adisyona işleyebilirsiniz.
                </p>
            </div>
        </div>
    <?php endif; ?>

    <!-- Finansal Sayaç Kartları -->
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-md-4">
            <div class="card stat-card danger shadow-sm p-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <span class="text-muted small fw-bold text-uppercase">Açık Adisyon Sayısı</span>
                        <h3 class="fw-bold mb-0 text-danger" id="kasaAcikCount"><?= count($acikAdisyonlar) ?> Masa</h3>
                    </div>
                    <div class="stat-icon bg-danger-subtle text-danger">
                        <i class="bi bi-receipt"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-sm-6 col-md-4">
            <div class="card stat-card success shadow-sm p-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <span class="text-muted small fw-bold text-uppercase">Masalardaki Açık Tutar</span>
                        <h3 class="fw-bold mb-0 text-success" id="kasaAcikTutar"><?= number_format($toplamAcikTutar, 2, ',', '.') ?> ₺</h3>
                    </div>
                    <div class="stat-icon bg-success-subtle text-success">
                        <i class="bi bi-currency-exchange"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-sm-12 col-md-4">
            <div class="card stat-card primary shadow-sm p-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <span class="text-muted small fw-bold text-uppercase">İşletme Çalışma Düzeni</span>
                        <h4 class="fw-bold mb-0 text-primary"><?= htmlspecialchars($aktifMod) ?></h4>
                    </div>
                    <div class="stat-icon bg-primary-subtle text-primary">
                        <i class="bi bi-toggles"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- AÇIK ADİSYONLAR VE TAHSİLAT KARTLARI -->
    <h4 class="fw-bold mb-3 text-dark">
        <i class="bi bi-receipt-cutoff me-2"></i> Açık Masa Adisyonları (Tahsilat Bekleyenler)
    </h4>

    <div id="kasaAcikAdisyonlarContainer">
    <?php if (empty($acikAdisyonlar)): ?>
        <div class="card shadow-sm p-5 text-center text-muted mb-4">
            <i class="bi bi-check2-circle fs-1 text-success d-block mb-2"></i>
            <h5>Şu anda açık bir masa adisyonu bulunmamaktadır.</h5>
            <p class="small">Tüm masaların hesabı kapatılmış veya henüz sipariş girilmemiştir.</p>
        </div>
    <?php else: ?>
        <div class="row g-4 mb-4">
            <?php foreach ($acikAdisyonlar as $a): ?>
                <?php 
                    $adId = $a['AdisyonİD'];
                    $detaylar = $adisyonDetaylari[$adId] ?? [];
                ?>
                <div class="col-lg-6 col-xl-4">
                    <div class="card h-100 shadow-sm border-2 border-primary">
                        <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center py-3">
                            <div>
                                <span class="badge bg-warning text-dark fs-6 me-1">Masa <?= htmlspecialchars($a['MasaNo']) ?></span>
                                <span class="small text-secondary">Adisyon #<?= $adId ?></span>
                            </div>
                            <div class="d-flex align-items-center gap-1">
                                <a href="adisyon_yazdir.php?id=<?= $adId ?>" target="_blank" class="btn btn-outline-light btn-sm py-0 px-2" title="Adisyon Fişi Yazdır">
                                    <i class="bi bi-printer"></i>
                                </a>
                                <span class="badge bg-danger">Açık</span>
                            </div>
                        </div>
                        <div class="card-body p-3 d-flex flex-column">
                            <div class="d-flex justify-content-between small text-muted mb-2 pb-2 border-bottom">
                                <span><i class="bi bi-clock me-1"></i> <?= date('H:i:s', strtotime($a['BaşlangıçZamanı'])) ?></span>
                                <span><i class="bi bi-person me-1"></i> <?= htmlspecialchars($a['PersonelAd'] ?? 'Bilinmiyor') ?></span>
                            </div>

                            <!-- Sipariş Kalemleri Listesi -->
                            <div class="flex-grow-1 overflow-auto pe-1 mb-3" style="max-height: 180px;">
                                <?php if (empty($detaylar)): ?>
                                    <p class="small text-muted text-center py-3">Henüz ürün girilmemiş.</p>
                                <?php else: ?>
                                    <table class="table table-sm table-borderless mb-0 small">
                                        <tbody>
                                            <?php foreach ($detaylar as $d): ?>
                                                <?php 
                                                    $stDurum = $d['SiparişDurumu'] ?? 'Hazırlanıyor';
                                                    $badgeClass = match($stDurum) {
                                                        'Hazır' => 'bg-success-subtle text-success border border-success-subtle',
                                                        'Teslim Edildi' => 'bg-info-subtle text-info border border-info-subtle',
                                                        default => 'bg-warning-subtle text-warning border border-warning-subtle'
                                                    };
                                                ?>
                                                <tr>
                                                    <td>
                                                        <span class="fw-semibold text-dark"><?= $d['Adet'] ?>x <?= htmlspecialchars($d['ÜrünAdı']) ?></span>
                                                        <span class="badge <?= $badgeClass ?> ms-1" style="font-size: 0.65rem;">
                                                            <?= htmlspecialchars($stDurum) ?>
                                                        </span>
                                                    </td>
                                                    <td class="text-end text-muted"><?= number_format((float)$d['KalemTutar'], 2, ',', '.') ?> ₺</td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                <?php endif; ?>
                            </div>

                            <!-- Toplam, İndirim, Alman Usulü ve Tahsilat Formu -->
                            <div class="border-top pt-3 mt-auto bg-light p-3 rounded-3 js-kasa-calc-box">
                                <?php
                                    $araToplam = (float)($a['AraToplam'] ?? $a['ToplamTutar']);
                                    $kaporaTutari = (float)($a['KaporaTutari'] ?? 0);
                                    $indTipi = (string)($a['IndirimTipi'] ?? 'Yok');
                                    $indDegeri = (float)($a['IndirimDegeri'] ?? 0);
                                    $indTutari = (float)($a['IndirimTutari'] ?? 0);
                                    $telafiVar = ((int)($a['TelafiIndirimi'] ?? 0) === 1);
                                    $hazirlananAdet = 0;
                                    foreach ($detaylar as $dt) {
                                        if (($dt['SiparişDurumu'] ?? '') === 'Hazırlanıyor') {
                                            $hazirlananAdet++;
                                        }
                                    }
                                    $satisNet = max(0.0, round($araToplam - $indTutari, 2));
                                    $kaporaMahsup = min($satisNet, $kaporaTutari);
                                ?>
                                <?php if ($telafiVar || ($indTipi === 'Yuzde' && $indDegeri > 0)): ?>
                                    <div class="badge bg-warning text-dark w-100 py-1 mb-2 text-wrap">
                                        <i class="bi bi-award-fill me-1"></i>
                                        <?= $telafiVar ? 'Rezervasyon telafi indirimi tanımlı' : 'Tanımlı indirim mevcut' ?>
                                        (<?= $indTipi === 'Yuzde' ? '%' . (float)$indDegeri : number_format($indDegeri, 2, ',', '.') . ' ₺' ?>)
                                    </div>
                                <?php endif; ?>
                                <form method="POST" action="index.php" data-adisyon-form="<?= $adId ?>" data-ara-toplam="<?= $araToplam ?>" data-kapora="<?= $kaporaTutari ?>" onsubmit="return confirmKasaClose(this, <?= (int)$a['MasaNo'] ?>, <?= $hazirlananAdet ?>)">
                                    <input type="hidden" name="action" value="close_bill">
                                    <input type="hidden" name="adisyon_id" value="<?= $adId ?>">

                                    <div class="d-flex justify-content-between small text-muted mb-1">
                                        <span>Ara Toplam:</span>
                                        <strong><?= number_format($araToplam, 2, ',', '.') ?> ₺</strong>
                                    </div>
                                    <div class="d-flex justify-content-between small text-danger mb-1 js-disc-row <?= $indTutari > 0 ? '' : 'd-none' ?>">
                                        <span>İndirim:</span>
                                        <strong class="js-disc-amt">-<?= number_format($indTutari, 2, ',', '.') ?> ₺</strong>
                                    </div>
                                    <?php if ($kaporaTutari > 0): ?>
                                        <div class="d-flex justify-content-between small text-primary mb-1">
                                            <span>Ödenen Kapora:</span>
                                            <strong class="js-kapora-mahsup">-<?= number_format($kaporaMahsup, 2, ',', '.') ?> ₺</strong>
                                        </div>
                                    <?php endif; ?>
                                    <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">
                                        <span class="fw-bold text-dark">Net Tahsilat:</span>
                                        <span class="fs-4 fw-bold text-success js-net-total">
                                            <?= number_format((float)$a['ToplamTutar'], 2, ',', '.') ?> ₺
                                        </span>
                                    </div>

                                    <!-- İndirim (% veya ₺) -->
                                    <div class="row g-1 mb-2">
                                        <div class="col-6">
                                            <select name="indirim_tipi" class="form-select form-select-sm js-disc-type" style="min-width: 110px;" onchange="markUserDiscEdited(this); recalcKasaCard(this)">
                                                <option value="Yok" <?= $indTipi === 'Yok' ? 'selected' : '' ?>>İndirim Yok</option>
                                                <option value="Yuzde" <?= $indTipi === 'Yuzde' ? 'selected' : '' ?>>% Yüzde</option>
                                                <option value="Tutar" <?= $indTipi === 'Tutar' ? 'selected' : '' ?>>₺ Sabit</option>
                                            </select>
                                        </div>
                                        <div class="col-6">
                                            <input type="number" step="0.5" min="0" name="indirim_degeri" value="<?= $indTipi === 'Yok' ? '' : htmlspecialchars((string)$indDegeri) ?>" class="form-control form-control-sm js-disc-val" placeholder="İndirim" oninput="markUserDiscEdited(this); recalcKasaCard(this)">
                                        </div>
                                    </div>

                                    <!-- Ödeme Yöntemi (Nakit / Kredi Kartı) -->
                                    <div class="btn-group w-100 mb-2" role="group">
                                        <input type="radio" class="btn-check" name="odeme_turu" id="payNakit_<?= $adId ?>" value="Nakit" checked>
                                        <label class="btn btn-outline-success btn-sm fw-semibold" for="payNakit_<?= $adId ?>">Nakit</label>
                                        <input type="radio" class="btn-check" name="odeme_turu" id="payKart_<?= $adId ?>" value="Kredi Kartı">
                                        <label class="btn btn-outline-primary btn-sm fw-semibold" for="payKart_<?= $adId ?>">Kredi Kartı</label>
                                    </div>

                                    <button type="submit" class="btn btn-success btn-sm w-100 fw-bold shadow-sm py-2">
                                        <i class="bi bi-check2-circle me-1"></i> Ödemeyi Al ve Adisyonu Kapat
                                    </button>
                                </form>

                                <!-- Alman Usulü / Kişi Sayısına Böl (Form dışında: geçersiz değer ödeme butonunu kilitlemez) -->
                                <div class="input-group input-group-sm mt-2">
                                    <span class="input-group-text bg-white">Kişi Böl</span>
                                    <input type="number" min="1" max="50" value="1" class="form-control js-split-count" oninput="recalcKasaCard(this)">
                                    <span class="input-group-text bg-white fw-bold text-primary js-split-result">Kişi Başı: <?= number_format((float)$a['ToplamTutar'], 2, ',', '.') ?> ₺</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    </div>

    <!-- Son Kapanan Adisyonlar (Geçmiş) -->
    <div class="card shadow-sm mb-4">
        <div class="card-header bg-white py-3">
            <h5 class="mb-0 fw-bold text-dark">
                <i class="bi bi-clock-history me-2"></i> Son Kapatılan Adisyonlar (Kasa Geçmişi)
            </h5>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Adisyon No</th>
                        <th>Masa</th>
                        <th>Açılış Saati</th>
                        <th>Ödeme Türü</th>
                        <th>Tahsil Edilen Tutar</th>
                        <th>Durum</th>
                        <th class="text-end">Fiş</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($sonKapananlar)): ?>
                        <tr><td colspan="7" class="text-center py-3 text-muted">Henüz kapanmış bir adisyon bulunmuyor.</td></tr>
                    <?php else: ?>
                        <?php foreach ($sonKapananlar as $k): ?>
                            <tr>
                                <td class="fw-bold text-muted">#<?= $k['AdisyonİD'] ?></td>
                                <td><span class="badge bg-secondary">Masa <?= htmlspecialchars($k['MasaNo']) ?></span></td>
                                <td><?= date('d.m.Y H:i', strtotime($k['BaşlangıçZamanı'])) ?></td>
                                <td><span class="badge bg-info text-dark"><?= htmlspecialchars($k['ÖdemeTürü'] ?? 'Nakit') ?></span></td>
                                <td class="fw-bold text-success"><?= number_format((float)$k['ToplamTutar'], 2, ',', '.') ?> ₺</td>
                                <td><span class="badge bg-success-subtle text-success border border-success">Kapandı (Tahsil Edildi)</span></td>
                                <td class="text-end">
                                    <a href="adisyon_yazdir.php?id=<?= $k['AdisyonİD'] ?>" target="_blank" class="btn btn-outline-dark btn-sm">
                                        <i class="bi bi-printer me-1"></i> Adisyon Yazdır
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Kasadan Hızlı Sipariş Açma Modal (Kasadan Sipariş Modu) -->
<div class="modal fade" id="kasaSiparisModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="index.php">
                <input type="hidden" name="action" value="kasadan_siparis">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title fw-bold"><i class="bi bi-cash-coin text-warning me-2"></i> Kasadan Yeni Sipariş Aç</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Sipariş Verilecek Masa</label>
                        <select name="kasa_masa_id" class="form-select" required>
                            <option value="">Masa Seçiniz...</option>
                            <?php foreach ($masalar as $m): ?>
                                <option value="<?= $m['MasaİD'] ?>">
                                    Masa <?= htmlspecialchars($m['MasaNo']) ?> (<?= htmlspecialchars($m['Durum']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Ürün Seçimi</label>
                        <select name="kasa_urun_id" class="form-select" required>
                            <option value="">Ürün Seçiniz...</option>
                            <?php foreach ($urunler as $u): ?>
                                <option value="<?= $u['ÜrünİD'] ?>">
                                    <?= htmlspecialchars($u['ÜrünAdı']) ?> - <?= number_format((float)$u['Fiyat'], 2, ',', '.') ?> ₺ (Stok: <?= $u['StokMiktarı'] ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Porsiyon / Adet</label>
                        <input type="number" name="kasa_adet" class="form-control" value="1" min="1" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                    <button type="submit" class="btn btn-warning fw-bold">Siparişi Aç ve Mutfağa İlet</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php
$initMaxSiparisId = (int) dbColumn("SELECT COALESCE(MAX(sd.[SiparişDetayİD]), 0) FROM [SiparişDetay] sd INNER JOIN [Adisyonlar] a ON sd.[AdisyonİD] = a.[AdisyonİD] WHERE a.[Durum] = N'Açık'");
$initTalepIds = array_map(fn($t) => (int)$t['TalepİD'], $masaTalepleri);
$initAnnId = (int)($aktifDuyuru['DuyuruİD'] ?? 0);
?>
<script>
function markUserDiscEdited(el) {
    const box = el ? el.closest('.js-kasa-calc-box') : null;
    const form = box ? box.querySelector('form[data-adisyon-form]') : null;
    if (form) form.setAttribute('data-user-disc-edited', '1');
}

function confirmKasaClose(form, masaNo, hazirlananAdet) {
    if (hazirlananAdet > 0) {
        return confirm(`DİKKAT: Masa ${masaNo} için mutfakta hâlâ 'Hazırlanıyor' durumunda ${hazirlananAdet} adet ürün bulunuyor!\n\nYine de ödemeyi alıp adisyonu kapatmak istiyor musunuz?`);
    }
    return confirm(`Masa ${masaNo} hesabı kapatılıp masa boşaltılacak. Onaylıyor musunuz?`);
}

function recalcKasaCard(el) {
    const box = el ? (el.closest('.js-kasa-calc-box') || el.closest('form[data-adisyon-form]')?.parentElement) : null;
    const form = box ? box.querySelector('form[data-adisyon-form]') : (el ? el.closest('form[data-adisyon-form]') : null);
    if (!form) return;
    const araToplam = parseFloat(form.getAttribute('data-ara-toplam') || '0');
    const kapora = Math.max(0, parseFloat(form.getAttribute('data-kapora') || '0'));
    const discTypeEl = form.querySelector('.js-disc-type');
    const discValEl = form.querySelector('.js-disc-val');
    const splitEl = (box || form).querySelector('.js-split-count');
    const discRow = form.querySelector('.js-disc-row');
    const discAmtEl = form.querySelector('.js-disc-amt');
    const kapMahsupEl = form.querySelector('.js-kapora-mahsup');
    const netEl = form.querySelector('.js-net-total');
    const splitResEl = (box || form).querySelector('.js-split-result');

    const tip = discTypeEl ? discTypeEl.value : 'Yok';
    if (tip === 'Yok' && discValEl) {
        discValEl.value = '';
    }
    let val = Math.max(0, parseFloat((discValEl ? discValEl.value : '0') || '0'));
    let indirim = 0;

    if (tip === 'Yuzde') {
        val = Math.min(100, val);
        indirim = Math.round(araToplam * (val / 100) * 100) / 100;
    } else if (tip === 'Tutar') {
        val = Math.min(araToplam, val);
        indirim = val;
    }

    const satisNet = Math.max(0, Math.round((araToplam - indirim) * 100) / 100);
    const mahsup = Math.min(satisNet, kapora);
    const net = Math.max(0, Math.round((satisNet - mahsup) * 100) / 100);
    if (discRow && discAmtEl) {
        discRow.classList.toggle('d-none', indirim <= 0);
        discAmtEl.textContent = '-' + formatTl(indirim);
    }
    if (kapMahsupEl) {
        kapMahsupEl.textContent = '-' + formatTl(mahsup);
    }
    if (netEl) netEl.textContent = formatTl(net);

    const kisi = Math.max(1, parseInt((splitEl ? splitEl.value : '1') || '1', 10));
    const kisiBasi = net / kisi;
    if (splitResEl) {
        splitResEl.textContent = `Kişi Başı: ${formatTl(kisiBasi)}`;
    }
}

document.addEventListener('DOMContentLoaded', function () {
    initLivePanel({
        panel: 'kasa',
        initialMaxSiparisId: <?= $initMaxSiparisId ?>,
        initialTalepIds: <?= json_encode($initTalepIds) ?>,
        initialAnnouncementId: <?= $initAnnId ?>
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
