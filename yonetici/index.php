<?php
/**
 * Yönetici (Admin) Kontrol Paneli & İşletme Modu Yönetimi
 */

$pageTitle = 'Yönetici Paneli | Restoran Yönetim Sistemi';
$activePage = 'yonetici_dashboard';
$rootPath = '../';

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/order_service.php';

// Yalnızca Yönetici rolü erişebilir
requireAuth(['Yönetici']);

$user = currentUser();
$statusMessage = '';

// İşletme Modu Güncelleme
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_mode') {
    $yeniMod = trim($_POST['isletme_modu'] ?? 'Garsonlu');
    if (in_array($yeniMod, ['Garsonlu', 'Kasadan', 'Self-Servis'])) {
        setSetting('isletme_modu', $yeniMod);
        $statusMessage = "İşletme çalışma modu başarıyla '<strong>{$yeniMod}</strong>' olarak güncellendi ve kaydedildi.";
    }
}

// Aktif mod
$aktifMod = getSetting('isletme_modu', 'Garsonlu');

// Veritabanı Sayaçları
$toplamMasa = (int) dbColumn("SELECT COUNT(*) FROM [Masalar]");
$bosMasa = (int) dbColumn("SELECT COUNT(*) FROM [Masalar] WHERE [Durum] = 'Boş'");
$doluMasa = (int) dbColumn("SELECT COUNT(*) FROM [Masalar] WHERE [Durum] = 'Dolu'");
$toplamUrun = (int) dbColumn("SELECT COUNT(*) FROM [Ürünler]");
$pasifUrun = (int) dbColumn("SELECT COUNT(*) FROM [Ürünler] WHERE [AktifMi] = 0 OR [StokMiktarı] <= 0");
$toplamKategori = (int) dbColumn("SELECT COUNT(*) FROM [Kategoriler]");
$toplamPersonel = (int) dbColumn("SELECT COUNT(*) FROM [Kullanıcılar]");
$aktifAdisyon = (int) dbColumn("SELECT COUNT(*) FROM [Adisyonlar] WHERE [Durum] = 'Açık'");

// Günlük Ciro ve Satış Analizi (Tek Kaynak Net Tutar)
$gunlukOzet = getDailyFinancialSummary();
$bugunkuCiro = $gunlukOzet['netCiro'];
$bugunkuAdisyonSayisi = $gunlukOzet['kapananAdet'];
$ortalamaMasaTutari = $gunlukOzet['ortalamaNetTutar'];
$toplamKapananAdisyon = (int) dbColumn("SELECT COUNT(*) FROM [Adisyonlar] WHERE [Durum] = N'Kapandı'");

// Kritik Stok (StokMiktarı <= 5)
$kritikStokUrunler = dbQuery("
    SELECT [ÜrünİD], [ÜrünAdı], [StokMiktarı]
    FROM [Ürünler]
    WHERE [StokMiktarı] <= 5
    ORDER BY [StokMiktarı] ASC, [ÜrünAdı] ASC
");

// Chart.js (a): En Çok Satan 5 Ürün (İptal ve 0 TL ikram kalemleri hariç)
$enCokSatanUrunler = dbQuery("
    SELECT TOP 5 u.[ÜrünAdı], SUM(sd.[Adet]) AS [ToplamAdet], SUM(sd.[Adet] * sd.[BirimFiyat]) AS [ToplamTutar]
    FROM [SiparişDetay] sd
    INNER JOIN [Adisyonlar] a ON sd.[AdisyonİD] = a.[AdisyonİD]
    INNER JOIN [Ürünler] u ON sd.[ÜrünİD] = u.[ÜrünİD]
    WHERE a.[Durum] <> N'İptal'
      AND sd.[SiparişDurumu] <> N'İptal'
      AND COALESCE(sd.[IptalSebebi], N'') <> N'İkram'
      AND COALESCE(sd.[BirimFiyat], 0) > 0
    GROUP BY u.[ÜrünİD], u.[ÜrünAdı]
    ORDER BY SUM(sd.[Adet]) DESC, SUM(sd.[Adet] * sd.[BirimFiyat]) DESC
");

// Chart.js (b): Kategori Bazlı Satış Dağılımı (Kapalı adisyonların gerçek net satış tutarına göre)
$kategoriSatis = dbQuery("
    SELECT k.[KategoriAdi],
           ROUND(SUM((sd.[Adet] * sd.[BirimFiyat]) * oran.[IndirimOrani]), 2) AS [ToplamTutar],
           SUM(sd.[Adet]) AS [ToplamAdet]
    FROM [SiparişDetay] sd
    INNER JOIN [Adisyonlar] a ON sd.[AdisyonİD] = a.[AdisyonİD]
    INNER JOIN [Ürünler] u ON sd.[ÜrünİD] = u.[ÜrünİD]
    INNER JOIN [Kategoriler] k ON u.[KategoriİD] = k.[KategoriİD]
    CROSS APPLY (
        SELECT CASE
            WHEN COALESCE(a.[AraToplam], 0) > 0
            THEN CASE
                WHEN (a.[AraToplam] - COALESCE(a.[IndirimTutari], 0)) > 0
                THEN (a.[AraToplam] - COALESCE(a.[IndirimTutari], 0)) / a.[AraToplam]
                ELSE 0
            END
            ELSE 1.0
        END AS [IndirimOrani]
    ) oran
    WHERE a.[Durum] = N'Kapandı'
      AND sd.[SiparişDurumu] <> N'İptal'
      AND COALESCE(sd.[IptalSebebi], N'') <> N'İkram'
      AND COALESCE(sd.[BirimFiyat], 0) > 0
    GROUP BY k.[KategoriİD], k.[KategoriAdi]
    ORDER BY ROUND(SUM((sd.[Adet] * sd.[BirimFiyat]) * oran.[IndirimOrani]), 2) DESC
");

// Açık Adisyonlar ve Sipariş Özeti
$acikAdisyonlar = dbQuery("
    SELECT a.[AdisyonİD], a.[MasaİD], a.[BaşlangıçZamanı], a.[ToplamTutar], a.[Durum],
           m.[MasaNo], k.[Ad] + ' ' + k.[Soyad] AS [PersonelAd]
    FROM [Adisyonlar] a
    LEFT JOIN [Masalar] m ON a.[MasaİD] = m.[MasaİD]
    LEFT JOIN [Kullanıcılar] k ON a.[KullanıcıİD] = k.[KullanıcıİD]
    WHERE a.[Durum] = 'Açık'
    ORDER BY a.[AdisyonİD] DESC
");

require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-4">
    <!-- Başlık ve Kısayollar -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 pb-2 border-bottom gap-2">
        <h2 class="fw-bold mb-0 fs-4">
            <i class="bi bi-shield-shaded text-danger me-2"></i> Yönetici Kontrol Paneli
        </h2>
        <div class="d-flex flex-wrap gap-2">
            <a href="ayarlar.php" class="btn btn-primary btn-sm fw-semibold">
                <i class="bi bi-sliders me-1"></i> İşletme Ayarları
            </a>
            <a href="export_csv.php" class="btn btn-success btn-sm fw-semibold">
                <i class="bi bi-file-earmark-excel me-1"></i> Excel'e Aktar
            </a>
            <a href="baski_merkezi.php" class="btn btn-dark btn-sm">
                <i class="bi bi-printer-fill me-1 text-warning"></i> Baskı &amp; Tasarım Merkezi
            </a>
            <a href="../kasa/z_raporu.php" target="_blank" class="btn btn-outline-success btn-sm">
                <i class="bi bi-printer me-1"></i> Gün Sonu Özeti (Z-Raporu) Yazdır
            </a>
        </div>
    </div>

    <?php if (!empty($kritikStokUrunler)): ?>
        <div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 px-3 mb-3 shadow-sm border-warning">
            <div class="small">
                <strong class="text-danger"><i class="bi bi-exclamation-triangle-fill me-1"></i> Kritik Stok (<?= count($kritikStokUrunler) ?> Ürün):</strong>
                <?php
                    $kritikListe = array_map(fn($ku) => htmlspecialchars($ku['ÜrünAdı']) . ' (' . (int)$ku['StokMiktarı'] . ')', array_slice($kritikStokUrunler, 0, 6));
                    echo implode(', ', $kritikListe);
                    if (count($kritikStokUrunler) > 6) echo ' ...';
                ?>
            </div>
            <a href="urunler.php" class="btn btn-warning btn-sm fw-bold py-0 px-2">Stok Yönetimi</a>
        </div>
    <?php endif; ?>

    <?php if (!empty($statusMessage)): ?>
        <div class="alert alert-success alert-dismissible fade show d-flex align-items-center shadow-sm" role="alert">
            <i class="bi bi-check-circle-fill fs-4 me-2"></i>
            <div><?= $statusMessage ?></div>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- İŞLETME ÇALIŞMA MODU YÖNETİMİ -->
    <div class="card mb-4 shadow-sm border-primary">
        <div class="card-header bg-primary text-white py-2 px-3 d-flex justify-content-between align-items-center">
            <h6 class="mb-0 fw-bold">
                <i class="bi bi-toggles me-2"></i> İşletme Çalışma Modu
            </h6>
            <span class="badge bg-white text-primary fw-bold px-3 py-1">
                Aktif Mod: <?= htmlspecialchars($aktifMod) ?>
            </span>
        </div>
        <div class="card-body p-3">
            <form method="POST" action="index.php">
                <input type="hidden" name="action" value="update_mode">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="card h-100 p-3 border-2 cursor-pointer <?= ($aktifMod === 'Garsonlu') ? 'border-primary bg-primary-subtle' : 'border-light bg-light' ?>" style="cursor: pointer;">
                            <div class="d-flex align-items-center gap-2 mb-2">
                                <input class="form-check-input mt-0" type="radio" name="isletme_modu" value="Garsonlu" <?= ($aktifMod === 'Garsonlu') ? 'checked' : '' ?> onchange="this.form.submit()">
                                <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-person-badge text-primary me-1"></i> Garsonlu Servis Modu</h6>
                            </div>
                            <small class="text-muted ps-4">Müşteriler QR menüyü inceler; siparişler garson tarafından hızlı POS ekranından masaya işlenir.</small>
                        </label>
                    </div>

                    <div class="col-md-4">
                        <label class="card h-100 p-3 border-2 cursor-pointer <?= ($aktifMod === 'Kasadan') ? 'border-warning bg-warning-subtle' : 'border-light bg-light' ?>" style="cursor: pointer;">
                            <div class="d-flex align-items-center gap-2 mb-2">
                                <input class="form-check-input mt-0" type="radio" name="isletme_modu" value="Kasadan" <?= ($aktifMod === 'Kasadan') ? 'checked' : '' ?> onchange="this.form.submit()">
                                <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-cash-coin text-warning me-1"></i> Kasadan Sipariş Modu</h6>
                            </div>
                            <small class="text-muted ps-4">Müşteri siparişi doğrudan kasada verir, kasa görevlisi adisyona işler ve mutfağa iletir.</small>
                        </label>
                    </div>

                    <div class="col-md-4">
                        <label class="card h-100 p-3 border-2 cursor-pointer <?= ($aktifMod === 'Self-Servis') ? 'border-success bg-success-subtle' : 'border-light bg-light' ?>" style="cursor: pointer;">
                            <div class="d-flex align-items-center gap-2 mb-2">
                                <input class="form-check-input mt-0" type="radio" name="isletme_modu" value="Self-Servis" <?= ($aktifMod === 'Self-Servis') ? 'checked' : '' ?> onchange="this.form.submit()">
                                <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-phone text-success me-1"></i> Self-Servis (QR) Modu</h6>
                            </div>
                            <small class="text-muted ps-4">Müşteri masadaki QR kod ile menüyü açıp doğrudan kendi siparişini mutfağa iletir.</small>
                        </label>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- İstatistik ve Sayaç Kartları -->
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <div class="card stat-card primary shadow-sm p-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <span class="text-muted small fw-semibold text-uppercase">Toplam Masa</span>
                        <h3 class="fw-bold mb-0 mt-1"><?= $toplamMasa ?></h3>
                        <span class="small text-muted"><?= $bosMasa ?> Boş / <span class="text-danger fw-bold"><?= $doluMasa ?> Dolu</span></span>
                    </div>
                    <div class="stat-icon bg-primary-subtle text-primary">
                        <i class="bi bi-grid-3x3-gap-fill"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-sm-6 col-xl-3">
            <div class="card stat-card success shadow-sm p-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <span class="text-muted small fw-semibold text-uppercase">Menü Ürünleri</span>
                        <h3 class="fw-bold mb-0 mt-1"><?= $toplamUrun ?></h3>
                        <span class="small text-muted"><?= $toplamKategori ?> Kategori Altında</span>
                    </div>
                    <div class="stat-icon bg-success-subtle text-success">
                        <i class="bi bi-card-list"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-sm-6 col-xl-3">
            <div class="card stat-card danger shadow-sm p-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <span class="text-muted small fw-semibold text-uppercase">
                            Stok Kilitli Ürünler
                            <i class="bi bi-info-circle text-muted ms-1" data-bs-toggle="tooltip" title="Stoğu tükenen ürünler menüde otomatik olarak kilitlenir."></i>
                        </span>
                        <h3 class="fw-bold mb-0 mt-1"><?= $pasifUrun ?></h3>
                        <span class="small text-danger">Tükenen / Pasif Ürün</span>
                    </div>
                    <div class="stat-icon bg-danger-subtle text-danger">
                        <i class="bi bi-lock-fill"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-sm-6 col-xl-3">
            <div class="card stat-card info shadow-sm p-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <span class="text-muted small fw-semibold text-uppercase">Açık Adisyon</span>
                        <h3 class="fw-bold mb-0 mt-1"><?= $aktifAdisyon ?></h3>
                        <span class="small text-info">Aktif Masa Hesabı</span>
                    </div>
                    <div class="stat-icon bg-info-subtle text-info">
                        <i class="bi bi-receipt"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Günlük Ciro ve Satış Performans Kartları -->
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="card stat-card success shadow-sm p-3 h-100">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <span class="text-muted small fw-semibold text-uppercase">Bugünkü Toplam Ciro (₺)</span>
                        <h3 class="fw-bold mb-0 mt-1 text-success"><?= number_format($bugunkuCiro, 2, ',', '.') ?> ₺</h3>
                        <span class="small text-muted">Bugün kapatılan tahsilatlar toplamı</span>
                    </div>
                    <div class="stat-icon bg-success-subtle text-success">
                        <i class="bi bi-currency-exchange"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="card stat-card primary shadow-sm p-3 h-100">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <span class="text-muted small fw-semibold text-uppercase">Kapatılan Adisyon Sayısı</span>
                        <h3 class="fw-bold mb-0 mt-1 text-primary"><?= $bugunkuAdisyonSayisi ?></h3>
                        <span class="small text-muted">Bugün (Toplam geçmiş: <?= $toplamKapananAdisyon ?> adisyon)</span>
                    </div>
                    <div class="stat-icon bg-primary-subtle text-primary">
                        <i class="bi bi-check2-square"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="card stat-card warning shadow-sm p-3 h-100">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <span class="text-muted small fw-semibold text-uppercase">Ortalama Masa Tutarı (₺)</span>
                        <h3 class="fw-bold mb-0 mt-1 text-dark"><?= number_format($ortalamaMasaTutari, 2, ',', '.') ?> ₺</h3>
                        <span class="small text-muted">Bugünkü adisyon başına ortalama</span>
                    </div>
                    <div class="stat-icon bg-warning-subtle text-warning">
                        <i class="bi bi-graph-up-arrow"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Satış Analizi Grafikleri (Chart.js) -->
    <div class="row g-4 mb-4">
        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-bar-chart-fill text-primary me-2"></i> En Çok Satan 5 Ürün</h6>
                    <span class="badge bg-primary-subtle text-primary border">Adet Bazlı</span>
                </div>
                <div class="card-body">
                    <?php if (empty($enCokSatanUrunler)): ?>
                        <div class="text-center text-muted py-5">Henüz satış verisi bulunmuyor.</div>
                    <?php else: ?>
                        <div style="height: 280px; position: relative;">
                            <canvas id="topProductsChart"></canvas>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-pie-chart-fill text-warning me-2"></i> Kategori Bazlı Satış Dağılımı</h6>
                    <span class="badge bg-warning-subtle text-dark border">Ciro Bazlı (₺)</span>
                </div>
                <div class="card-body">
                    <?php if (empty($kategoriSatis)): ?>
                        <div class="text-center text-muted py-5">Henüz kategori satış verisi bulunmuyor.</div>
                    <?php else: ?>
                        <div style="height: 280px; position: relative;">
                            <canvas id="categorySalesChart"></canvas>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Hızlı Yönetim Modülleri -->
    <h4 class="fw-bold mb-3 text-dark">
        <i class="bi bi-sliders me-2"></i> İşletme Yönetimi
    </h4>
    <div class="row g-4 mb-4">
        <div class="col-sm-6 col-lg-3">
            <div class="card h-100 shadow-sm card-hover border-top border-4 border-warning">
                <div class="card-body p-4 text-center">
                    <i class="bi bi-tags-fill fs-1 text-warning mb-2 d-block"></i>
                    <h5 class="fw-bold text-dark">Kategoriler</h5>
                    <p class="text-muted small mb-3">Menü kategori başlıklarını ve sıralamalarını yönetin.</p>
                    <a href="kategoriler.php" class="btn btn-outline-warning text-dark btn-sm rounded-pill px-3">
                        <i class="bi bi-arrow-right-circle me-1"></i> Kategori Yönetimi
                    </a>
                </div>
            </div>
        </div>

        <div class="col-sm-6 col-lg-3">
            <div class="card h-100 shadow-sm card-hover border-top border-4 border-success">
                <div class="card-body p-4 text-center">
                    <i class="bi bi-egg-fried fs-1 text-success mb-2 d-block"></i>
                    <h5 class="fw-bold text-dark">Ürünler & Stok</h5>
                    <p class="text-muted small mb-3">Fiyat, porsiyon stok miktarı ve stok kilidi durumunu yönetin.</p>
                    <a href="urunler.php" class="btn btn-outline-success btn-sm rounded-pill px-3">
                        <i class="bi bi-arrow-right-circle me-1"></i> Ürün Yönetimi
                    </a>
                </div>
            </div>
        </div>

        <div class="col-sm-6 col-lg-3">
            <div class="card h-100 shadow-sm card-hover border-top border-4 border-primary">
                <div class="card-body p-4 text-center">
                    <i class="bi bi-grid-3x3 fs-1 text-primary mb-2 d-block"></i>
                    <h5 class="fw-bold text-dark">Masalar & QR</h5>
                    <p class="text-muted small mb-3">Salon masa numaralarını, kapasitesini ve masa QR kodlarını yönetin.</p>
                    <div class="d-flex justify-content-center gap-2 flex-wrap">
                        <a href="masalar.php" class="btn btn-outline-primary btn-sm rounded-pill px-3">
                            <i class="bi bi-arrow-right-circle me-1"></i> Masalar
                        </a>
                        <a href="baski_merkezi.php?sekme=qr" class="btn btn-dark btn-sm rounded-pill px-3">
                            <i class="bi bi-qr-code me-1 text-warning"></i> QR Standları
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-sm-6 col-lg-3">
            <div class="card h-100 shadow-sm card-hover border-top border-4 border-danger">
                <div class="card-body p-4 text-center">
                    <i class="bi bi-people-fill fs-1 text-danger mb-2 d-block"></i>
                    <h5 class="fw-bold text-dark">Personel</h5>
                    <p class="text-muted small mb-3">Kullanıcıları, rollerini (Yönetici, Garson, Mutfak, Kasa) yönetin.</p>
                    <a href="personel.php" class="btn btn-outline-danger btn-sm rounded-pill px-3">
                        <i class="bi bi-arrow-right-circle me-1"></i> Personel Yönetimi
                    </a>
                </div>
            </div>
        </div>

        <div class="col-sm-6 col-lg-3">
            <div class="card h-100 shadow-sm card-hover border-top border-4 border-info">
                <div class="card-body p-4 text-center">
                    <i class="bi bi-sliders fs-1 text-info mb-2 d-block"></i>
                    <h5 class="fw-bold text-dark">İşletme Ayarları</h5>
                    <p class="text-muted small mb-3">Restoran adı, slogan, Wi-Fi, çalışma saatleri ve kapora ayarları.</p>
                    <a href="ayarlar.php" class="btn btn-outline-info text-dark btn-sm rounded-pill px-3">
                        <i class="bi bi-arrow-right-circle me-1"></i> İşletme Ayarları
                    </a>
                </div>
            </div>
        </div>

        <div class="col-sm-6 col-lg-3">
            <div class="card h-100 shadow-sm card-hover border-top border-4 border-dark">
                <div class="card-body p-4 text-center">
                    <i class="bi bi-printer-fill fs-1 text-dark mb-2 d-block"></i>
                    <h5 class="fw-bold text-dark">Baskı &amp; Tasarım</h5>
                    <p class="text-muted small mb-3">Otomatik A4 PDF menü ve kesim çizgili toplu masa QR standları üretin.</p>
                    <a href="baski_merkezi.php" class="btn btn-dark btn-sm rounded-pill px-3">
                        <i class="bi bi-arrow-right-circle me-1 text-warning"></i> Baskı Merkezi
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Aktif Açık Adisyonlar Tablosu -->
    <div class="card shadow-sm mb-4">
        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <h5 class="mb-0 fw-bold text-dark">
                <i class="bi bi-receipt-cutoff me-2"></i> Aktif Açık Masalar ve Adisyonlar
            </h5>
            <span class="badge bg-primary rounded-pill"><?= count($acikAdisyonlar) ?> Açık Adisyon</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Adisyon No</th>
                        <th>Masa</th>
                        <th>Sorumlu Personel</th>
                        <th>Açılış Saati</th>
                        <th>Güncel Tutar</th>
                        <th>Durum</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($acikAdisyonlar)): ?>
                        <tr>
                            <td colspan="6" class="text-center py-4 text-muted">
                                <i class="bi bi-inbox fs-3 d-block mb-1"></i>
                                Şu anda açık bir adisyon bulunmamaktadır.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($acikAdisyonlar as $a): ?>
                            <tr>
                                <td class="fw-bold text-primary">#<?= $a['AdisyonİD'] ?></td>
                                <td>
                                    <span class="badge bg-dark fs-6">Masa <?= htmlspecialchars($a['MasaNo']) ?></span>
                                </td>
                                <td><?= htmlspecialchars($a['PersonelAd'] ?? 'Bilinmiyor') ?></td>
                                <td><?= date('d.m.Y H:i', strtotime($a['BaşlangıçZamanı'])) ?></td>
                                <td class="fw-bold text-success fs-6">
                                    <?= number_format((float)$a['ToplamTutar'], 2, ',', '.') ?> ₺
                                </td>
                                <td>
                                    <span class="badge bg-danger">Açık / Masada</span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const topLabels = <?= json_encode(array_column($enCokSatanUrunler, 'ÜrünAdı'), JSON_UNESCAPED_UNICODE) ?>;
    const topValues = <?= json_encode(array_map(fn($r) => (int)$r['ToplamAdet'], $enCokSatanUrunler)) ?>;
    const topCtx = document.getElementById('topProductsChart');
    if (topCtx && topLabels.length > 0) {
        new Chart(topCtx, {
            type: 'bar',
            data: {
                labels: topLabels,
                datasets: [{
                    label: 'Satılan Adet',
                    data: topValues,
                    backgroundColor: ['#0d6efd', '#198754', '#ffc107', '#0dcaf0', '#6f42c1'],
                    borderRadius: 6
                }]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false }
                },
                scales: {
                    x: { beginAtZero: true, ticks: { precision: 0 } }
                }
            }
        });
    }

    const catLabels = <?= json_encode(array_column($kategoriSatis, 'KategoriAdi'), JSON_UNESCAPED_UNICODE) ?>;
    const catValues = <?= json_encode(array_map(fn($r) => round((float)$r['ToplamTutar'], 2), $kategoriSatis)) ?>;
    const catCtx = document.getElementById('categorySalesChart');
    if (catCtx && catLabels.length > 0) {
        new Chart(catCtx, {
            type: 'doughnut',
            data: {
                labels: catLabels,
                datasets: [{
                    data: catValues,
                    backgroundColor: ['#0d6efd', '#198754', '#ffc107', '#dc3545', '#0dcaf0', '#6f42c1', '#fd7e14', '#20c997', '#6c757d'],
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'right' }
                }
            }
        });
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
