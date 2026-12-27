<?php
/**
 * Yönetici - Baskı & Tasarım Merkezi
 * 1) Otomatik Sabit A4 PDF Menü Üreticisi (QR kodsuz, akıllı yoğunluk ölçeklemeli)
 * 2) Toplu Masa QR Kartı (Stand) Oluşturucu (2x2 / 2x3 / 3x3 A4 kesim çizgili)
 */

$pageTitle = 'Baskı & Tasarım Merkezi | Yönetici Paneli';
$activePage = 'yonetici_baski';
$rootPath = '../';

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/auth.php';

requireAuth(['Yönetici']);

$aktifSekme = (($_GET['sekme'] ?? 'menu') === 'qr') ? 'qr' : 'menu';

// SistemAyarlari tablosundan işletme profili
$restoranAdi = trim(getSystemSetting('RestoranAdi', 'Restoran Sipariş & Yönetim')) ?: 'Restoran Sipariş & Yönetim';
$restoranSlogan = trim(getSystemSetting('Slogan', 'Geleneksel lezzetler, hızlı ve modern servis'));
$wifiAdi = trim(getSystemSetting('WifiAdi', ''));
$wifiSifresi = trim(getSystemSetting('WifiSifresi', ''));
$acilisSaati = trim(getSystemSetting('AcilisSaati', '09:00'));
$kapanisSaati = trim(getSystemSetting('KapanisSaati', '23:00'));

// Kategoriler & Ürünler
$kategoriler = dbQuery("SELECT * FROM [Kategoriler] ORDER BY [SiraNo] ASC, [KategoriAdi] ASC");
$urunler = dbQuery("
    SELECT u.*, k.[KategoriAdi], k.[SiraNo]
    FROM [Ürünler] u
    INNER JOIN [Kategoriler] k ON u.[KategoriİD] = k.[KategoriİD]
    ORDER BY k.[SiraNo] ASC, u.[ÜrünAdı] ASC
");

$kategoriliUrunler = [];
foreach ($kategoriler as $kat) {
    $kategoriliUrunler[(int)$kat['KategoriİD']] = [
        'kategori' => $kat,
        'urunler' => []
    ];
}
foreach ($urunler as $u) {
    $kid = (int)$u['KategoriİD'];
    if (!isset($kategoriliUrunler[$kid])) {
        $kategoriliUrunler[$kid] = [
            'kategori' => ['KategoriİD' => $kid, 'KategoriAdi' => $u['KategoriAdi']],
            'urunler' => []
        ];
    }
    $imgInfo = getProductImageUrl($u['GorselYolu'] ?? '', $u['KategoriAdi'] ?? '', $rootPath);
    $u['_has_img'] = !empty($imgInfo['has_image']);
    $u['_img_src'] = $imgInfo['src'] ?? '';
    $u['_tukendi'] = ((int)$u['AktifMi'] === 0 || (int)$u['StokMiktarı'] <= 0);
    $kategoriliUrunler[$kid]['urunler'][] = $u;
}

// Masalar (MasaNo artan sırada)
$masalar = dbQuery("SELECT * FROM [Masalar] ORDER BY [MasaNo] ASC");

// Varsayılan QR temel URL
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$baseDir = rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/mesleki_cozumleme/yonetici/baski_merkezi.php'))), '/');
$defaultBaseUrl = $scheme . '://' . $host . $baseDir;

require_once __DIR__ . '/../includes/header.php';
?>

<link href="https://fonts.googleapis.com/css2?family=Merriweather:wght@700;900&display=swap" rel="stylesheet">
<style id="dynamicPrintPageStyle">
@page {
    size: A4 portrait;
    margin: 10mm;
}
</style>
<style>
/* Baskı Merkezi Önizleme ve A4 Yerleşim Stilleri */
.print-preview-stage {
    background: #e2e8f0;
    border-radius: 14px;
    padding: 20px;
    overflow-x: auto;
    max-width: 100%;
    min-height: 760px;
}

.a4-sheet {
    background: #ffffff;
    color: #111827;
    margin: 0 auto 20px auto;
    box-shadow: 0 12px 32px rgba(15, 23, 42, 0.16);
    border-radius: 4px;
    box-sizing: border-box;
    --menu-accent: #b45309;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
}

.a4-sheet.orient-portrait {
    width: 210mm;
    height: auto;
    min-height: 297mm;
    padding: 12mm 13mm;
}

.a4-sheet.orient-landscape {
    width: 297mm;
    height: auto;
    min-height: 210mm;
    padding: 10mm 12mm;
}

/* Baskı Güvenli 3 Tema */
.a4-sheet.theme-white {
    background: #ffffff;
    color: #111827;
}
.a4-sheet.theme-white .pm-card {
    background: #ffffff;
    border-color: #e5e7eb;
}

.a4-sheet.theme-cream {
    background: #fbf6ec;
    color: #2b1d12;
}
.a4-sheet.theme-cream .pm-card {
    background: #fffdf8;
    border-color: #e6dac4;
}
.a4-sheet.theme-cream .pm-muted {
    color: #6b5344 !important;
}

.a4-sheet.theme-dark {
    background: #141923;
    color: #f8fafc;
}
.a4-sheet.theme-dark .pm-card {
    background: #1e2533;
    border-color: #334155;
}
.a4-sheet.theme-dark .pm-muted {
    color: #cbd5e1 !important;
}

/* Menü Başlık & Tipografi */
.pm-header {
    border-bottom: 2.5px solid var(--menu-accent);
    padding-bottom: 8px;
    margin-bottom: 12px;
    text-align: center;
}
.pm-title {
    font-family: 'Merriweather', Georgia, serif;
    font-weight: 900;
    letter-spacing: 0.4px;
    color: var(--menu-accent);
    margin: 0;
    font-size: 20pt;
}
.pm-slogan {
    font-size: 9.5pt;
    margin-top: 3px;
}

/* Kategori Blokları (Sayfa/Sütun ortasında bölünmez) */
.print-menu-category {
    break-inside: avoid;
    page-break-inside: avoid;
    margin-bottom: 12px;
}
.pm-cat-title {
    font-family: 'Merriweather', Georgia, serif;
    font-weight: 700;
    font-size: 11.5pt;
    color: var(--menu-accent);
    border-bottom: 1.5px solid var(--menu-accent);
    padding-bottom: 3px;
    margin-bottom: 7px;
    display: flex;
    justify-content: space-between;
    align-items: baseline;
}

/* Sütun Düzenleri */
.a4-sheet.orient-landscape .pm-body {
    column-count: 3;
    column-gap: 7mm;
}
.a4-sheet.orient-portrait.density-balanced .pm-body,
.a4-sheet.orient-portrait.density-compact .pm-body {
    column-count: 2;
    column-gap: 8mm;
}
.a4-sheet.orient-portrait.density-spacious .pm-body {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 10px 14px;
}
.a4-sheet.orient-portrait.density-spacious .print-menu-category {
    grid-column: span 2;
}
.a4-sheet.orient-portrait.density-spacious .pm-items-wrap {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 8px;
}

/* Ürün Satır / Kart Yoğunlukları */
.pm-card {
    border: 1px solid #e5e7eb;
    border-radius: 8px;
    padding: 7px 9px;
    display: flex;
    align-items: center;
    gap: 9px;
    break-inside: avoid;
    page-break-inside: avoid;
    margin-bottom: 6px;
}
.a4-sheet.density-spacious .pm-items-wrap .pm-card {
    margin-bottom: 0;
}
.pm-thumb {
    border-radius: 6px;
    object-fit: cover;
    flex-shrink: 0;
}
.density-spacious .pm-thumb {
    width: 60px;
    height: 60px;
}
.density-balanced .pm-thumb {
    width: 40px;
    height: 40px;
}
.density-compact .pm-thumb {
    width: 28px;
    height: 28px;
}

.pm-name {
    font-weight: 700;
    line-height: 1.25;
}
.density-spacious .pm-name { font-size: 10.5pt; }
.density-balanced .pm-name { font-size: 9.5pt; }
.density-compact .pm-name  { font-size: 8.6pt; }

.pm-desc {
    line-height: 1.28;
    margin-top: 2px;
}
.density-spacious .pm-desc { font-size: 8.4pt; }
.density-balanced .pm-desc { font-size: 7.8pt; }
.density-compact .pm-desc  { font-size: 7.5pt; }

.pm-price {
    font-weight: 800;
    color: var(--menu-accent);
    white-space: nowrap;
    margin-left: auto;
    padding-left: 6px;
}
.density-spacious .pm-price { font-size: 10.5pt; }
.density-balanced .pm-price { font-size: 9.5pt; }
.density-compact .pm-price  { font-size: 8.8pt; }

.density-compact .pm-card {
    padding: 4px 7px;
    margin-bottom: 4px;
    border-radius: 5px;
    gap: 6px;
}
.density-compact .pm-cat-title {
    font-size: 10pt;
    margin-bottom: 4px;
}
.density-compact .print-menu-category {
    margin-bottom: 8px;
}

/* Medya/Açıklama Gizleme Modları */
.a4-sheet.hide-images .pm-thumb { display: none !important; }
.a4-sheet.hide-descs .pm-desc { display: none !important; }

.pm-footer {
    border-top: 1px dashed #94a3b8;
    margin-top: 10px;
    padding-top: 6px;
    font-size: 8pt;
    display: flex;
    justify-content: space-between;
}

/* Toplu Masa QR Stand A4 Sayfası */
.qr-a4-sheet {
    width: 210mm;
    height: 297mm;
    background: #ffffff;
    color: #0f172a;
    padding: 10mm;
    margin: 0 auto 20px auto;
    box-shadow: 0 12px 32px rgba(15, 23, 42, 0.16);
    box-sizing: border-box;
    display: grid;
    gap: 5mm;
    break-after: page;
    page-break-after: always;
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
}
.qr-a4-sheet:last-child {
    break-after: auto;
    page-break-after: auto;
}
.qr-a4-sheet.layout-4 {
    grid-template-columns: repeat(2, 1fr);
    grid-template-rows: repeat(2, 1fr);
}
.qr-a4-sheet.layout-6 {
    grid-template-columns: repeat(2, 1fr);
    grid-template-rows: repeat(3, 1fr);
}
.qr-a4-sheet.layout-9 {
    grid-template-columns: repeat(3, 1fr);
    grid-template-rows: repeat(3, 1fr);
}

.qr-stand-card {
    border: 1px dashed #475569;
    border-radius: 8px;
    padding: 10px;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    align-items: center;
    text-align: center;
    background: #ffffff;
    break-inside: avoid;
    page-break-inside: avoid;
    overflow: hidden;
}
.qr-stand-restoran {
    font-family: 'Merriweather', Georgia, serif;
    font-weight: 700;
    color: #0f172a;
    line-height: 1.2;
}
.qr-stand-masa {
    font-weight: 900;
    letter-spacing: 0.5px;
    background: #0f172a;
    color: #ffffff;
    padding: 3px 14px;
    border-radius: 50px;
    display: inline-block;
}
.qr-stand-img-box {
    background: #ffffff;
    padding: 6px;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}
.layout-4 .qr-stand-restoran { font-size: 13pt; }
.layout-4 .qr-stand-masa { font-size: 15pt; }
.layout-4 .qr-stand-cta { font-size: 10pt; }
.layout-4 .qr-stand-wifi { font-size: 8.5pt; }

.layout-6 .qr-stand-restoran { font-size: 10.5pt; }
.layout-6 .qr-stand-masa { font-size: 12pt; }
.layout-6 .qr-stand-cta { font-size: 8.8pt; }
.layout-6 .qr-stand-wifi { font-size: 7.5pt; }

.layout-9 .qr-stand-restoran { font-size: 8.8pt; }
.layout-9 .qr-stand-masa { font-size: 10pt; padding: 2px 10px; }
.layout-9 .qr-stand-cta { font-size: 7.5pt; }
.layout-9 .qr-stand-wifi { font-size: 6.8pt; }

/* Baskı İzolasyonu (@media print) */
@media print {
    nav.navbar, footer, .no-print, #appToastContainer {
        display: none !important;
    }
    html, body {
        background: #ffffff !important;
        margin: 0 !important;
        padding: 0 !important;
    }
    main, .container-fluid, .print-preview-stage {
        margin: 0 !important;
        padding: 0 !important;
        background: transparent !important;
        box-shadow: none !important;
        border: none !important;
        overflow: visible !important;
    }
    .a4-sheet, .qr-a4-sheet {
        box-shadow: none !important;
        margin: 0 !important;
        border-radius: 0 !important;
        width: 100% !important;
    }
    .a4-sheet.orient-portrait {
        height: auto !important;
        min-height: 297mm !important;
        overflow: visible !important;
        padding: 12mm 13mm !important;
    }
    .a4-sheet.orient-landscape {
        height: auto !important;
        min-height: 210mm !important;
        overflow: visible !important;
        padding: 10mm 12mm !important;
    }
    .qr-a4-sheet {
        height: 277mm !important;
        padding: 0 !important;
    }
}
</style>

<div class="container-fluid px-3 px-lg-4 py-3">
    <!-- Üst Başlık, Sekmeler ve Yazdır Butonu (Yazdırmada Gizlenir) -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-3 mb-3 border-bottom no-print">
        <div>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-1 small">
                    <li class="breadcrumb-item"><a href="index.php">Yönetici Paneli</a></li>
                    <li class="breadcrumb-item active">Baskı &amp; Tasarım Merkezi</li>
                </ol>
            </nav>
            <h2 class="fw-bold mb-0 fs-4">
                <i class="bi bi-printer-fill text-primary me-2"></i> Baskı &amp; Tasarım Merkezi
            </h2>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2">
            <div class="btn-group" role="group" aria-label="Baskı Sekmeleri">
                <button type="button" id="tabBtnMenu" class="btn btn-sm <?= $aktifSekme === 'menu' ? 'btn-primary fw-bold' : 'btn-outline-primary' ?>" onclick="switchPrintTab('menu')">
                    <i class="bi bi-file-earmark-richtext me-1"></i> A4 Menü Üreticisi (PDF)
                </button>
                <button type="button" id="tabBtnQr" class="btn btn-sm <?= $aktifSekme === 'qr' ? 'btn-dark fw-bold' : 'btn-outline-dark' ?>" onclick="switchPrintTab('qr')">
                    <i class="bi bi-qr-code me-1"></i> Masa QR Standları
                </button>
            </div>
            <button type="button" id="mainA4PrintBtn" class="btn btn-success btn-sm fw-bold px-3 shadow-sm" onclick="triggerA4Print()">
                <i class="bi bi-printer me-1"></i> PDF Olarak Kaydet / Yazdır
            </button>
            <a href="index.php" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left me-1"></i> Panele Dön
            </a>
        </div>
    </div>

    <!-- =======================================================================
         SEKME 1: OTOMATİK SABİT A4 PDF MENÜ ÜRETİCİSİ
         ======================================================================= -->
    <div id="tabPanelMenu" class="row g-3 <?= $aktifSekme === 'menu' ? '' : 'd-none' ?>">
        <!-- Sol Ayar Paneli -->
        <div class="col-lg-3 no-print">
            <div class="card shadow-sm sticky-top" style="top: 74px;">
                <div class="card-header bg-dark text-white py-2 px-3">
                    <h6 class="mb-0 fw-bold small"><i class="bi bi-sliders text-warning me-1"></i> A4 Menü Tasarım Ayarları</h6>
                </div>
                <div class="card-body p-3">
                    <div class="mb-3">
                        <label class="form-label small fw-bold mb-1">Kağıt: Sabit A4 • Sayfa Yönü</label>
                        <div class="btn-group w-100 btn-group-sm" role="group">
                            <input type="radio" class="btn-check" name="menu_orient" id="orientPortrait" value="portrait" checked onchange="updateMenuPreview()">
                            <label class="btn btn-outline-dark" for="orientPortrait"><i class="bi bi-file-earmark me-1"></i>Dikey</label>
                            <input type="radio" class="btn-check" name="menu_orient" id="orientLandscape" value="landscape" onchange="updateMenuPreview()">
                            <label class="btn btn-outline-dark" for="orientLandscape"><i class="bi bi-columns-gap me-1"></i>Yatay (3 Sütun)</label>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="menuDensitySelect" class="form-label small fw-bold mb-1">Yoğunluk Ölçekleme</label>
                        <select id="menuDensitySelect" class="form-select form-select-sm" onchange="updateMenuPreview()">
                            <option value="auto" selected>Otomatik (Ürün Sayısına Göre)</option>
                            <option value="spacious">Ferah Kart &amp; Büyük Görsel (1-20)</option>
                            <option value="balanced">Dengeli 2 Sütun &amp; Kare Görsel (21-40)</option>
                            <option value="compact">Kompakt Okunaklı Liste (41+)</option>
                        </select>
                        <small class="text-primary fw-semibold d-block mt-1" id="densityStatusNote"></small>
                    </div>

                    <div class="mb-3">
                        <label for="menuThemeSelect" class="form-label small fw-bold mb-1">Baskı Teması</label>
                        <select id="menuThemeSelect" class="form-select form-select-sm" onchange="updateMenuPreview()">
                            <option value="white" selected>Sade Beyaz (Ekonomik Baskı)</option>
                            <option value="cream">Sıcak Krem / Kafe</option>
                            <option value="dark">Koyu Modern</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold mb-1">Vurgu Rengi</label>
                        <div class="d-flex align-items-center gap-2">
                            <input type="color" id="menuAccentInput" class="form-control form-control-color form-control-sm" value="#b45309" oninput="updateMenuPreview()">
                            <div class="d-flex gap-1">
                                <?php foreach (['#b45309', '#991b1b', '#15803d', '#1d4ed8', '#334155'] as $hex): ?>
                                    <button type="button" class="btn btn-sm border rounded-circle p-0" style="width:22px;height:22px;background:<?= $hex ?>;" onclick="setMenuAccent('<?= $hex ?>')" title="<?= $hex ?>"></button>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <hr class="my-2">

                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" id="hideSoldOutSwitch" checked onchange="updateMenuPreview()">
                        <label class="form-check-label small fw-semibold" for="hideSoldOutSwitch">Tükenen ürünleri gizle</label>
                    </div>

                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" id="hideMediaDescSwitch" onchange="updateMenuPreview()">
                        <label class="form-check-label small fw-semibold" for="hideMediaDescSwitch">Fotoğrafları / açıklamaları gizle</label>
                    </div>

                    <div id="mediaDescSubSelectWrap" class="ps-3 mb-2 d-none">
                        <select id="mediaDescSubSelect" class="form-select form-select-sm" onchange="updateMenuPreview()">
                            <option value="both" selected>Fotoğraf ve Açıklamaları Gizle</option>
                            <option value="images">Yalnızca Fotoğrafları Gizle</option>
                            <option value="descs">Yalnızca Açıklamaları Gizle</option>
                        </select>
                    </div>

                    <div class="alert alert-info py-2 px-2 small mb-0 mt-3">
                        <i class="bi bi-info-circle me-1"></i>
                        Basılı menüde QR kod bulunmaz. Başlık <strong>İşletme Ayarları</strong>ndan otomatik alınır.
                    </div>
                </div>
            </div>
        </div>

        <!-- Sağ Canlı A4 Önizleme & Baskı Alanı -->
        <div class="col-lg-9 min-w-0">
            <div class="print-preview-stage" id="menuPrintRoot">
                <div class="a4-sheet orient-portrait theme-white density-balanced" id="menuPrintSheet">
                    <div class="pm-header">
                        <h1 class="pm-title"><?= htmlspecialchars($restoranAdi) ?></h1>
                        <?php if ($restoranSlogan !== ''): ?>
                            <div class="pm-slogan pm-muted text-muted"><?= htmlspecialchars($restoranSlogan) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="pm-body" id="menuPrintBody">
                        <?php foreach ($kategoriliUrunler as $grup): ?>
                            <?php
                                $kat = $grup['kategori'];
                                $uList = $grup['urunler'];
                                if (empty($uList)) continue;
                            ?>
                            <div class="print-menu-category js-pm-category">
                                <div class="pm-cat-title">
                                    <span><?= htmlspecialchars($kat['KategoriAdi']) ?></span>
                                </div>
                                <div class="pm-items-wrap">
                                    <?php foreach ($uList as $u): ?>
                                        <div class="pm-card js-pm-item" data-sold-out="<?= $u['_tukendi'] ? '1' : '0' ?>">
                                            <?php if ($u['_has_img']): ?>
                                                <img src="<?= htmlspecialchars($u['_img_src']) ?>" class="pm-thumb" alt="<?= htmlspecialchars($u['ÜrünAdı']) ?>" onerror="this.remove();">
                                            <?php endif; ?>
                                            <div class="min-w-0 flex-grow-1">
                                                <div class="pm-name">
                                                    <?= htmlspecialchars($u['ÜrünAdı']) ?>
                                                    <?php if ($u['_tukendi']): ?>
                                                        <span class="badge bg-danger ms-1" style="font-size: 6.5pt;">TÜKENDİ</span>
                                                    <?php endif; ?>
                                                </div>
                                                <?php if (!empty($u['Aciklama'])): ?>
                                                    <div class="pm-desc pm-muted text-muted"><?= htmlspecialchars($u['Aciklama']) ?></div>
                                                <?php endif; ?>
                                            </div>
                                            <div class="pm-price"><?= number_format((float)$u['Fiyat'], 2, ',', '.') ?> ₺</div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="pm-footer pm-muted text-muted">
                        <span>Çalışma Saatleri: <?= htmlspecialchars($acilisSaati) ?> - <?= htmlspecialchars($kapanisSaati) ?></span>
                        <span>Fiyatlarımıza KDV dahildir • Afiyet olsun</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- =======================================================================
         SEKME 2: TOPLU MASA QR KARTI (STAND) OLUŞTURUCU
         ======================================================================= -->
    <div id="tabPanelQr" class="row g-3 <?= $aktifSekme === 'qr' ? '' : 'd-none' ?>">
        <!-- Sol Ayar Paneli -->
        <div class="col-lg-3 no-print">
            <div class="card shadow-sm sticky-top" style="top: 74px;">
                <div class="card-header bg-dark text-white py-2 px-3">
                    <h6 class="mb-0 fw-bold small"><i class="bi bi-qr-code text-warning me-1"></i> A4 QR Stand Ayarları</h6>
                </div>
                <div class="card-body p-3">
                    <div class="mb-3">
                        <label for="qrBaseUrlInput" class="form-label small fw-bold mb-1">Temel Site Adresi (Canlı / Yerel Ağ IP)</label>
                        <input type="text" id="qrBaseUrlInput" class="form-control form-control-sm" value="<?= htmlspecialchars($defaultBaseUrl) ?>" placeholder="Örn: http://192.168.1.35/mesleki_cozumleme" oninput="renderQrSheets()">
                        <small class="text-muted d-block" style="font-size: 0.72rem;">Telefondan okutma için <code>localhost</code> yerine yerel ağ IP'nizi (ör. <code>http://192.168.1.35/mesleki_cozumleme</code>) veya alan adınızı yazabilirsiniz.</small>
                    </div>

                    <div class="mb-3">
                        <label for="qrLayoutSelect" class="form-label small fw-bold mb-1">A4 Yerleşim / Kart Boyutu</label>
                        <select id="qrLayoutSelect" class="form-select form-select-sm" onchange="renderQrSheets()">
                            <option value="4">Büyük Masa Standı (A4'te 4 Adet • 2x2)</option>
                            <option value="6" selected>Orta Masa Kartı (A4'te 6 Adet • 2x3)</option>
                            <option value="9">Küçük Masa Etiketi / Sticker (A4'te 9 Adet • 3x3)</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold mb-1">Basılacak Masalar</label>
                        <div class="btn-group w-100 btn-group-sm mb-2" role="group">
                            <input type="radio" class="btn-check" name="qr_table_scope" id="qrScopeAll" value="all" checked onchange="toggleQrTableScope()">
                            <label class="btn btn-outline-dark" for="qrScopeAll">Tüm Masalar</label>
                            <input type="radio" class="btn-check" name="qr_table_scope" id="qrScopeSelected" value="selected" onchange="toggleQrTableScope()">
                            <label class="btn btn-outline-dark" for="qrScopeSelected">Seçili Masalar</label>
                        </div>
                        <div id="qrTableCheckboxesBox" class="border rounded p-2 bg-light d-none" style="max-height: 170px; overflow-y: auto;">
                            <div class="d-flex justify-content-between mb-1 pb-1 border-bottom">
                                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" onclick="setAllQrTables(true)">Tümünü Seç</button>
                                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none text-danger" onclick="setAllQrTables(false)">Temizle</button>
                            </div>
                            <div class="d-flex flex-wrap gap-1">
                                <?php foreach ($masalar as $m): ?>
                                    <?php $mNo = (int)$m['MasaNo']; ?>
                                    <input type="checkbox" class="btn-check js-qr-table-cb" id="qrCb_<?= $mNo ?>" value="<?= $mNo ?>" checked onchange="renderQrSheets()">
                                    <label class="btn btn-outline-primary btn-sm py-0 px-2" for="qrCb_<?= $mNo ?>">M<?= $mNo ?></label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" id="qrShowWifiSwitch" <?= $wifiAdi !== '' ? 'checked' : '' ?> onchange="renderQrSheets()">
                        <label class="form-check-label small fw-semibold" for="qrShowWifiSwitch">Alt satırda Wi-Fi bilgisini göster</label>
                    </div>
                    <?php if ($wifiAdi !== ''): ?>
                        <div class="small text-muted bg-light p-2 rounded border">
                            <strong>Wi-Fi:</strong> <?= htmlspecialchars($wifiAdi) ?><br>
                            <strong>Şifre:</strong> <?= htmlspecialchars($wifiSifresi) ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Sağ Canlı A4 Önizleme & Baskı Alanı -->
        <div class="col-lg-9 min-w-0">
            <div class="print-preview-stage" id="qrPrintRoot">
                <!-- JS ile A4 sayfalarına chunklanarak render edilir -->
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
<script>
const PRINT_RESTAURANT_NAME = <?= json_encode($restoranAdi, JSON_UNESCAPED_UNICODE) ?>;
const PRINT_WIFI_NAME = <?= json_encode($wifiAdi, JSON_UNESCAPED_UNICODE) ?>;
const PRINT_WIFI_PASS = <?= json_encode($wifiSifresi, JSON_UNESCAPED_UNICODE) ?>;
const PRINT_TABLES = <?= json_encode(array_map(fn($m) => ['id' => (int)$m['MasaİD'], 'no' => (int)$m['MasaNo'], 'kapasite' => (int)$m['Kapasite']], $masalar), JSON_UNESCAPED_UNICODE) ?>;
let currentPrintTab = <?= json_encode($aktifSekme) ?>;

function applyDynamicPageRule() {
    const styleEl = document.getElementById('dynamicPrintPageStyle');
    if (!styleEl) return;
    if (currentPrintTab === 'menu') {
        const isLandscape = document.getElementById('orientLandscape')?.checked;
        const theme = document.getElementById('menuThemeSelect')?.value || 'white';
        const bg = theme === 'dark' ? '#141923' : (theme === 'cream' ? '#fbf6ec' : '#ffffff');
        const orient = isLandscape ? 'landscape' : 'portrait';
        styleEl.textContent = `@page { size: A4 ${orient}; margin: 0; } @media print { html, body { background: ${bg} !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; } }`;
    } else {
        styleEl.textContent = '@page { size: A4 portrait; margin: 10mm; }';
    }
}

function switchPrintTab(tab) {
    currentPrintTab = (tab === 'qr') ? 'qr' : 'menu';
    document.getElementById('tabPanelMenu').classList.toggle('d-none', currentPrintTab !== 'menu');
    document.getElementById('tabPanelQr').classList.toggle('d-none', currentPrintTab !== 'qr');

    const btnMenu = document.getElementById('tabBtnMenu');
    const btnQr = document.getElementById('tabBtnQr');
    btnMenu.className = 'btn btn-sm ' + (currentPrintTab === 'menu' ? 'btn-primary fw-bold' : 'btn-outline-primary');
    btnQr.className = 'btn btn-sm ' + (currentPrintTab === 'qr' ? 'btn-dark fw-bold' : 'btn-outline-dark');

    if (window.history && window.history.replaceState) {
        window.history.replaceState(null, '', 'baski_merkezi.php?sekme=' + currentPrintTab);
    }
    applyDynamicPageRule();
    if (currentPrintTab === 'qr') {
        renderQrSheets();
    } else {
        const printBtn = document.getElementById('mainA4PrintBtn');
        if (printBtn) printBtn.disabled = false;
    }
}

function setMenuAccent(hex) {
    const inp = document.getElementById('menuAccentInput');
    if (inp) {
        inp.value = hex;
        updateMenuPreview();
    }
}

function updateMenuPreview() {
    const sheet = document.getElementById('menuPrintSheet');
    if (!sheet) return;

    const isLandscape = document.getElementById('orientLandscape')?.checked;
    const theme = document.getElementById('menuThemeSelect')?.value || 'white';
    const accent = document.getElementById('menuAccentInput')?.value || '#b45309';
    const hideSoldOut = document.getElementById('hideSoldOutSwitch')?.checked ?? true;
    const hideMediaDesc = document.getElementById('hideMediaDescSwitch')?.checked ?? false;
    const subMode = document.getElementById('mediaDescSubSelect')?.value || 'both';
    const densityChoice = document.getElementById('menuDensitySelect')?.value || 'auto';

    document.getElementById('mediaDescSubSelectWrap')?.classList.toggle('d-none', !hideMediaDesc);

    // Tükenen ürünleri ve boş kategorileri gizle/göster
    let visibleCount = 0;
    document.querySelectorAll('.js-pm-category').forEach(catEl => {
        let catVisible = 0;
        catEl.querySelectorAll('.js-pm-item').forEach(itemEl => {
            const isSoldOut = itemEl.getAttribute('data-sold-out') === '1';
            const hide = hideSoldOut && isSoldOut;
            itemEl.classList.toggle('d-none', hide);
            if (!hide) {
                catVisible++;
                visibleCount++;
            }
        });
        catEl.classList.toggle('d-none', catVisible === 0);
    });

    // Ürün sayısına göre otomatik yoğunluk ölçekleme
    let effectiveDensity = densityChoice;
    if (densityChoice === 'auto') {
        if (visibleCount <= 20) effectiveDensity = 'spacious';
        else if (visibleCount <= 40) effectiveDensity = 'balanced';
        else effectiveDensity = 'compact';
    }

    const densityLabels = {
        spacious: 'Ferah Kart & Büyük Görsel',
        balanced: 'Dengeli 2 Sütun & Kare Görsel',
        compact: 'Kompakt Okunaklı Liste'
    };
    const noteEl = document.getElementById('densityStatusNote');
    if (noteEl) {
        noteEl.textContent = `${visibleCount} görünür ürün → ${densityLabels[effectiveDensity] || ''}`;
    }

    sheet.className = `a4-sheet orient-${isLandscape ? 'landscape' : 'portrait'} theme-${theme} density-${effectiveDensity}`;
    if (hideMediaDesc) {
        if (subMode === 'both' || subMode === 'images') sheet.classList.add('hide-images');
        if (subMode === 'both' || subMode === 'descs') sheet.classList.add('hide-descs');
    }
    sheet.style.setProperty('--menu-accent', accent);
    applyDynamicPageRule();
}

function toggleQrTableScope() {
    const isSelectedMode = document.getElementById('qrScopeSelected')?.checked;
    document.getElementById('qrTableCheckboxesBox')?.classList.toggle('d-none', !isSelectedMode);
    renderQrSheets();
}

function setAllQrTables(checked) {
    document.querySelectorAll('.js-qr-table-cb').forEach(cb => { cb.checked = checked; });
    renderQrSheets();
}

function renderQrSheets() {
    const root = document.getElementById('qrPrintRoot');
    if (!root) return;

    const baseUrl = (document.getElementById('qrBaseUrlInput')?.value || '').trim().replace(/\/+$/, '');
    const perPage = parseInt(document.getElementById('qrLayoutSelect')?.value || '6', 10);
    const showWifi = document.getElementById('qrShowWifiSwitch')?.checked && PRINT_WIFI_NAME !== '';
    const isSelectedMode = document.getElementById('qrScopeSelected')?.checked;

    let tables = PRINT_TABLES.slice();
    if (isSelectedMode) {
        const checkedNos = new Set(
            Array.from(document.querySelectorAll('.js-qr-table-cb:checked')).map(cb => parseInt(cb.value, 10))
        );
        tables = tables.filter(t => checkedNos.has(t.no));
    }

    const printBtn = document.getElementById('mainA4PrintBtn');
    if (tables.length === 0) {
        if (printBtn && currentPrintTab === 'qr') printBtn.disabled = true;
        root.innerHTML = '<div class="alert alert-warning text-center my-4 d-print-none no-print">Yazdırılacak masa seçilmedi. Lütfen en az 1 masa seçiniz.</div>';
        return;
    }
    if (printBtn) printBtn.disabled = false;

    const qrPx = perPage === 4 ? 175 : (perPage === 6 ? 132 : 96);
    root.innerHTML = '';

    for (let i = 0; i < tables.length; i += perPage) {
        const chunk = tables.slice(i, i + perPage);
        const sheet = document.createElement('div');
        sheet.className = `qr-a4-sheet layout-${perPage}`;

        chunk.forEach(t => {
            const card = document.createElement('div');
            card.className = 'qr-stand-card';
            const targetUrl = `${baseUrl}/menu.php?masa=${t.no}`;
            const wifiHtml = showWifi
                ? `<div class="qr-stand-wifi text-muted border-top pt-1 w-100 mt-1"><i class="bi bi-wifi me-1"></i><strong>${escPrint(PRINT_WIFI_NAME)}</strong>${PRINT_WIFI_PASS ? ' • Şifre: <code>' + escPrint(PRINT_WIFI_PASS) + '</code>' : ''}</div>`
                : '';

            card.innerHTML = `
                <div class="w-100">
                    <div class="qr-stand-restoran mb-1">${escPrint(PRINT_RESTAURANT_NAME)}</div>
                    <div class="qr-stand-masa">MASA ${t.no}</div>
                </div>
                <div class="qr-stand-img-box my-1">
                    <div class="js-qr-slot"></div>
                </div>
                <div class="w-100">
                    <div class="qr-stand-cta fw-bold text-dark">Sipariş &amp; Menü İçin Okutun</div>
                    ${wifiHtml}
                </div>
            `;
            sheet.appendChild(card);

            const slot = card.querySelector('.js-qr-slot');
            if (slot && typeof QRCode !== 'undefined') {
                new QRCode(slot, {
                    text: targetUrl,
                    width: qrPx,
                    height: qrPx,
                    colorDark: '#000000',
                    colorLight: '#ffffff',
                    correctLevel: QRCode.CorrectLevel.M
                });
                // Canvas'ı baskı sırasında kaybolmaması için PNG img'e dönüştür
                const cvs = slot.querySelector('canvas');
                if (cvs) {
                    const img = document.createElement('img');
                    img.src = cvs.toDataURL('image/png');
                    img.width = qrPx;
                    img.height = qrPx;
                    img.alt = 'Masa ' + t.no + ' QR';
                    slot.innerHTML = '';
                    slot.appendChild(img);
                }
            }
        });

        root.appendChild(sheet);
    }
}

function escPrint(str) {
    return String(str ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

function triggerA4Print() {
    if (currentPrintTab === 'qr') {
        const printBtn = document.getElementById('mainA4PrintBtn');
        if (printBtn && printBtn.disabled) {
            return;
        }
    }
    applyDynamicPageRule();
    window.print();
}

document.addEventListener('DOMContentLoaded', function () {
    updateMenuPreview();
    renderQrSheets();
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
