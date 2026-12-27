<?php
/**
 * Müşteri Menü Ekranı & Sipariş Oluşturma
 */

$pageTitle = 'Menü & Sipariş | Restoran Sipariş Sistemi';
$activePage = 'menu';
$rootPath = './';

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/order_service.php';

$aktifMod = getSetting('isletme_modu', 'Garsonlu');
$musteriSiparisAktif = ($aktifMod === 'Self-Servis');
$isStaffLoggedIn = isLoggedIn();

$restoranAdi = trim(getSystemSetting('RestoranAdi', 'Restoran Sipariş & Yönetim')) ?: 'Restoran Sipariş & Yönetim';
$restoranSlogan = trim(getSystemSetting('Slogan', ''));
$wifiAdi = trim(getSystemSetting('WifiAdi', ''));
$wifiSifresi = trim(getSystemSetting('WifiSifresi', ''));
$acilisSaati = trim(getSystemSetting('AcilisSaati', '09:00'));
$kapanisSaati = trim(getSystemSetting('KapanisSaati', '23:00'));
$pageTitle = 'Menü & Sipariş | ' . $restoranAdi;

$orderSuccessMessage = '';
$orderErrorMessage = '';
$clearCartJs = false;

if (!empty($_SESSION['flash_order_success'])) {
    $orderSuccessMessage = (string)$_SESSION['flash_order_success'];
    unset($_SESSION['flash_order_success']);
}
if (!empty($_SESSION['flash_clear_cart'])) {
    $clearCartJs = true;
    unset($_SESSION['flash_clear_cart']);
}

// Sipariş Gönderimi (POST) — Sadece Self-Servis modunda izinli (PRG: Post/Redirect/Get)
if ($musteriSiparisAktif && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'submit_order') {
    $seciliMasa = (int)($_POST['masa_id'] ?? 1);
    $cartDataRaw = $_POST['cart_data'] ?? '[]';
    $siparisNotu = trim($_POST['siparis_notu'] ?? '');
    $cartItems = json_decode($cartDataRaw, true);

    if (empty($cartItems) || !is_array($cartItems)) {
        $orderErrorMessage = 'Sepetinizde ürün bulunamadı.';
    } else {
        $res = processOrder($seciliMasa, $cartItems, null, $siparisNotu);
        if ($res['success']) {
            $_SESSION['flash_order_success'] = "Siparişiniz mutfağa iletildi! Masa " . $res['masaNo'] . " (Adisyon #" . $res['adisyonId'] . " • " . number_format($res['eklenenTutar'], 2, ',', '.') . " ₺)";
            $_SESSION['flash_clear_cart'] = true;
            $selfFile = basename($_SERVER['PHP_SELF'] ?? 'index.php');
            header("Location: {$selfFile}?masa=" . urlencode((string)$res['masaNo']));
            exit;
        } else {
            $orderErrorMessage = 'Sipariş oluşturulamadı: ' . $res['error'];
        }
    }
}

// Masaları çek
$masalar = dbQuery("SELECT * FROM [Masalar] ORDER BY [MasaNo] ASC");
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
$gercekMasaId = $seciliMasaObj ? (int)$seciliMasaObj['MasaİD'] : 1;
$gercekMasaNo = $seciliMasaObj ? (int)$seciliMasaObj['MasaNo'] : 1;

// Aktif açık adisyona ait canlı sipariş durumu (Kapanmış adisyonlar gösterilmez)
$aktifSiparisKalemleri = dbQuery("
    SELECT sd.[SiparişDetayİD], sd.[Adet], sd.[SiparişDurumu], u.[ÜrünAdı]
    FROM [SiparişDetay] sd
    INNER JOIN [Adisyonlar] a ON sd.[AdisyonİD] = a.[AdisyonİD]
    INNER JOIN [Ürünler] u ON sd.[ÜrünİD] = u.[ÜrünİD]
    WHERE a.[MasaİD] = ? AND a.[Durum] = N'Açık' AND sd.[SiparişDurumu] <> N'İptal'
    ORDER BY sd.[SiparişDetayİD] DESC
", [$gercekMasaId]);

// Kategorileri ve ürünleri çek
$kategoriler = dbQuery("SELECT * FROM [Kategoriler] ORDER BY [SiraNo] ASC");
$urunler = dbQuery("
    SELECT u.*, k.[KategoriAdi]
    FROM [Ürünler] u
    INNER JOIN [Kategoriler] k ON u.[KategoriİD] = k.[KategoriİD]
    ORDER BY k.[SiraNo] ASC, u.[ÜrünAdı] ASC
");

require_once __DIR__ . '/includes/header.php';
?>

<div class="container py-3">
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

    <!-- Tek Satırlık İnce Bilgi Şeridi -->
    <div class="bg-white px-3 py-2 rounded-3 shadow-sm mb-3 border d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php if ($aktifMod === 'Self-Servis'): ?>
                <span class="badge bg-primary rounded-pill"><i class="bi bi-phone me-1"></i> Self-Servis (QR)</span>
                <span class="small text-muted">Ürünleri seçip sepetten doğrudan mutfağa iletebilirsiniz.</span>
            <?php elseif ($aktifMod === 'Kasadan'): ?>
                <span class="badge bg-warning text-dark rounded-pill"><i class="bi bi-cash-coin me-1"></i> Kasadan Sipariş</span>
                <span class="small text-muted">Menüyü inceleyip siparişinizi kasadan verebilirsiniz.</span>
            <?php else: ?>
                <span class="badge bg-info text-dark rounded-pill"><i class="bi bi-person-badge me-1"></i> Garsonlu Servis</span>
                <span class="small text-muted">Siparişiniz için aşağıdaki butondan garson çağırabilirsiniz.</span>
            <?php endif; ?>
            <?php if ($acilisSaati !== '' && $kapanisSaati !== ''): ?>
                <span class="badge bg-light text-dark border rounded-pill">
                    <i class="bi bi-clock me-1 text-primary"></i> <?= htmlspecialchars($acilisSaati) ?> - <?= htmlspecialchars($kapanisSaati) ?>
                </span>
            <?php endif; ?>
            <?php if ($wifiAdi !== ''): ?>
                <span class="badge bg-light text-dark border rounded-pill" title="Misafir Wi-Fi Bilgisi">
                    <i class="bi bi-wifi me-1 text-success"></i> <?= htmlspecialchars($wifiAdi) ?><?= $wifiSifresi !== '' ? ' • ' . htmlspecialchars($wifiSifresi) : '' ?>
                </span>
            <?php endif; ?>
        </div>

        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-dark fs-6 px-3 py-2">
                <i class="bi bi-geo-alt-fill text-warning me-1"></i> Masa <?= htmlspecialchars((string)$gercekMasaNo) ?>
            </span>
            <?php if ($isStaffLoggedIn): ?>
                <div class="dropdown">
                    <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown">
                        Masa Değiştir
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow">
                        <?php foreach ($masalar as $m): ?>
                            <li>
                                <a class="dropdown-item <?= ($gercekMasaNo === (int)$m['MasaNo']) ? 'active' : '' ?>"
                                   href="?masa=<?= (int)$m['MasaNo'] ?>">
                                    Masa <?= htmlspecialchars($m['MasaNo']) ?>
                                    (<?= $m['Durum'] === 'Dolu' ? '<span class="text-danger">Dolu</span>' : '<span class="text-success">Boş</span>' ?>)
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Online Masa Rezervasyonu Şeridi -->
    <div class="bg-white px-3 py-2 rounded-3 shadow-sm mb-3 border border-primary-subtle d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-2 py-1">
                <i class="bi bi-calendar2-check-fill me-1"></i> Akıllı Rezervasyon
            </span>
            <span class="small text-muted">Masanızı fotoğrafıyla seçin, isterseniz yemeğinizi önceden ayırtın.</span>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <a href="rezervasyon.php" class="btn btn-primary btn-sm fw-semibold text-nowrap">
                <i class="bi bi-calendar-plus me-1"></i> Online Masa Rezervasyonu
            </a>
            <a href="rezervasyon.php?tab=sorgula" class="btn btn-outline-secondary btn-sm text-nowrap">
                <i class="bi bi-ticket-perforated me-1"></i> Rezervasyonum
            </a>
        </div>
    </div>

    <!-- Canlı Sipariş Durumu Şeridi (Yalnızca Aktif Açık Adisyon) -->
    <div id="customerOrderStatusStrip" class="bg-white px-3 py-2 rounded-3 shadow-sm mb-3 border border-primary-subtle <?= empty($aktifSiparisKalemleri) ? 'd-none' : '' ?>">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
            <span class="small fw-bold text-primary d-flex align-items-center gap-1">
                <span class="live-dot"></span> Canlı Sipariş Durumu
            </span>
            <span class="small text-muted">Alındı → Hazırlanıyor → Hazır</span>
        </div>
        <div id="customerOrderStatusItems" class="d-flex flex-nowrap overflow-x-auto gap-2 pb-1 category-scroll-strip">
            <?php foreach ($aktifSiparisKalemleri as $sk): ?>
                <?php
                    $st = $sk['SiparişDurumu'];
                    $stClass = match($st) {
                        'Hazır' => 'bg-success text-white',
                        'Teslim Edildi' => 'bg-info text-dark',
                        default => 'bg-warning text-dark'
                    };
                    $stLabel = ($st === 'Hazırlanıyor') ? 'Alındı / Hazırlanıyor' : (($st === 'Teslim Edildi') ? 'Servis Edildi' : 'Hazır');
                ?>
                <span class="badge <?= $stClass ?> text-nowrap px-2 py-1 fw-semibold">
                    <?= (int)$sk['Adet'] ?>x <?= htmlspecialchars($sk['ÜrünAdı']) ?> • <?= $stLabel ?>
                </span>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Arama, Stok Anahtarı ve Yatay Kaydırılabilir Kategori Şeridi -->
    <div class="bg-white p-2 p-md-3 rounded-3 shadow-sm mb-3 border">
        <div class="row g-2 align-items-center mb-2">
            <div class="col-12 col-sm-7 col-md-8">
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                    <input type="text" id="menuSearchInput" class="form-control" placeholder="Menüde ürün ara...">
                </div>
            </div>
            <div class="col-12 col-sm-5 col-md-4 d-flex justify-content-sm-end">
                <div class="form-check form-switch mb-0">
                    <input class="form-check-input" type="checkbox" id="onlyInStockSwitch">
                    <label class="form-check-label small fw-semibold text-dark" for="onlyInStockSwitch">Sadece Stokta Olanlar</label>
                </div>
            </div>
        </div>

        <div class="d-flex flex-nowrap overflow-x-auto gap-2 pb-1 category-scroll-strip">
            <button class="btn btn-outline-dark btn-sm rounded-pill px-3 text-nowrap active" data-category-filter="all" data-base-label="Tümü">
                Tümü (<?= count($urunler) ?>)
            </button>
            <?php foreach ($kategoriler as $kat): ?>
                <?php
                    $katCount = 0;
                    foreach ($urunler as $ur) {
                        if ((int)$ur['KategoriİD'] === (int)$kat['KategoriİD']) {
                            $katCount++;
                        }
                    }
                ?>
                <button class="btn btn-outline-dark btn-sm rounded-pill px-3 text-nowrap"
                        data-category-filter="<?= (int)$kat['KategoriİD'] ?>"
                        data-base-label="<?= htmlspecialchars($kat['KategoriAdi'], ENT_QUOTES, 'UTF-8') ?>">
                    <?= htmlspecialchars($kat['KategoriAdi']) ?> (<?= $katCount ?>)
                </button>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Ürün Listesi Kartları (Mobilde 2 Sütun, Eşit Yükseklik) -->
    <div class="row g-2 g-md-3" id="productsGrid">
        <div class="col-12 d-none" id="menuEmptyState">
            <div class="card shadow-sm border-0 p-4 text-center text-muted my-2">
                <i class="bi bi-search fs-1 text-secondary d-block mb-2"></i>
                <h6 class="fw-bold text-dark mb-1">Aradığınız kritere uygun ürün bulunamadı</h6>
                <p class="small mb-3">Arama kelimesini değiştirebilir veya filtreleri sıfırlayabilirsiniz.</p>
                <div>
                    <button type="button" class="btn btn-outline-primary btn-sm rounded-pill px-3" onclick="if(window.resetMenuFilters)resetMenuFilters();">
                        <i class="bi bi-arrow-counterclockwise me-1"></i> Filtreleri Temizle
                    </button>
                </div>
            </div>
        </div>
        <?php foreach ($urunler as $u): ?>
            <?php
                $isTukendi = ((int)$u['AktifMi'] === 0 || (int)$u['StokMiktarı'] <= 0);
                $imgInfo = getProductImageUrl($u['GorselYolu'] ?? '', $u['KategoriAdi'] ?? '', $rootPath);
                $hasImg = !empty($imgInfo['has_image']);
                $aciklama = trim((string)($u['Aciklama'] ?? ''));
                if ($aciklama === '') {
                    $aciklama = 'Şefimizin özenle hazırladığı özel lezzet.';
                }
            ?>
            <div class="col-6 col-md-4 col-lg-3 product-item"
                 data-category-id="<?= $u['KategoriİD'] ?>"
                 data-product-name="<?= htmlspecialchars($u['ÜrünAdı']) ?>"
                 data-in-stock="<?= $isTukendi ? '0' : '1' ?>">
                <div class="card shadow-sm card-hover product-card h-100 d-flex flex-column <?= $hasImg ? '' : 'product-card-no-img' ?> <?= $isTukendi ? 'disabled-product' : '' ?>">
                    <?php if ($hasImg): ?>
                        <div class="product-img-wrapper position-relative" style="height: 145px;">
                            <img src="<?= htmlspecialchars($imgInfo['src']) ?>"
                                 onerror="this.onerror=null;const w=this.closest('.product-img-wrapper');if(w){const c=w.closest('.product-card');w.remove();if(c){c.classList.add('product-card-no-img');}}"
                                 alt="<?= htmlspecialchars($u['ÜrünAdı']) ?>"
                                 loading="lazy">
                            <?php if ($isTukendi): ?>
                                <span class="badge bg-danger position-absolute top-0 end-0 m-2">
                                    <i class="bi bi-x-circle me-1"></i> TÜKENDİ
                                </span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <div class="card-body d-flex flex-column p-2 p-md-3">
                        <?php if (!$hasImg): ?>
                            <div class="d-flex justify-content-between align-items-center gap-1 mb-1">
                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle" style="font-size: 0.68rem;">
                                    <?= htmlspecialchars($u['KategoriAdi']) ?>
                                </span>
                                <?php if ($isTukendi): ?>
                                    <span class="badge bg-danger" style="font-size: 0.65rem;">TÜKENDİ</span>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <h6 class="card-title fw-bold mb-1 text-dark">
                            <?= htmlspecialchars($u['ÜrünAdı']) ?>
                        </h6>

                        <p class="card-text text-muted small flex-grow-1 product-desc-clamp mb-2" style="font-size: 0.78rem;">
                            <?= htmlspecialchars($aciklama) ?>
                        </p>

                        <div class="d-flex justify-content-between align-items-center mt-auto pt-2 border-top gap-1">
                            <span class="product-price fs-6 text-nowrap"><?= number_format((float)$u['Fiyat'], 2, ',', '.') ?> ₺</span>
                            <?php if ($isTukendi): ?>
                                <button type="button" class="btn btn-secondary btn-sm rounded-pill px-2 px-md-3" disabled title="Bu ürün tükenmiştir">
                                    <i class="bi bi-lock"></i>
                                </button>
                            <?php elseif ($musteriSiparisAktif): ?>
                                <button type="button" class="btn btn-primary btn-sm rounded-pill px-2 px-md-3 js-add-to-cart-btn"
                                        data-id="<?= (int)$u['ÜrünİD'] ?>"
                                        data-name="<?= htmlspecialchars((string)$u['ÜrünAdı'], ENT_QUOTES, 'UTF-8') ?>"
                                        data-price="<?= (float)$u['Fiyat'] ?>"
                                        data-stock="<?= (int)$u['StokMiktarı'] ?>"
                                        data-category-id="<?= (int)$u['KategoriİD'] ?>">
                                    <i class="bi bi-plus-lg"></i> <span class="d-none d-sm-inline">Ekle</span>
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- Tek Birleşik Kompakt Mobil Alt Bar -->
<div class="customer-action-bar fixed-bottom border-top border-secondary text-white py-2 px-2 px-md-3 shadow-lg">
    <div class="container d-flex flex-wrap justify-content-between align-items-center gap-1 gap-sm-2">
        <?php if ($aktifMod === 'Kasadan'): ?>
            <div class="d-flex align-items-center gap-2 py-1 w-100 justify-content-center justify-content-md-between">
                <span class="badge bg-secondary text-white d-none d-md-inline">Masa <?= $gercekMasaNo ?></span>
                <span class="small fw-semibold text-warning text-center">
                    <i class="bi bi-cash-coin me-1"></i> Sipariş ve ödeme işlemleri kasadan yapılmaktadır.
                </span>
            </div>
        <?php else: ?>
            <div class="d-flex align-items-center gap-1 gap-sm-2 flex-wrap">
                <span class="badge bg-secondary text-white d-none d-md-inline">Masa <?= $gercekMasaNo ?></span>
                <button type="button" class="btn btn-warning btn-sm fw-bold px-2 px-sm-3 text-nowrap js-table-call-btn" data-call-type="Garson Çağır">
                    <i class="bi bi-bell-fill me-1"></i> <span class="js-btn-label">Garson Çağır</span>
                </button>
                <button type="button" class="btn btn-outline-light btn-sm fw-bold px-2 px-sm-3 text-nowrap js-table-call-btn" data-call-type="Hesap İste">
                    <i class="bi bi-receipt me-1"></i> <span class="js-btn-label">Hesap İste</span>
                </button>
            </div>
            <?php if ($musteriSiparisAktif): ?>
                <button type="button" id="unifiedCartBtn" class="btn btn-outline-light btn-sm fw-bold px-2 px-sm-3 text-nowrap ms-auto" data-bs-toggle="offcanvas" data-bs-target="#cartOffcanvas">
                    <i class="bi bi-bag-check-fill me-1"></i> <span id="unifiedCartLabel">Sepeti Gör (0 • 0,00 ₺)</span>
                </button>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    document.body.classList.add('has-customer-bar');

    const masaId = <?= $gercekMasaId ?>;
    const masaNo = <?= $gercekMasaNo ?>;
    const COOLDOWN_MS = 30000;

    function getCooldownKey(type) {
        return `table_call_${masaId}_${type}`;
    }

    function updateButtonsUI() {
        const now = Date.now();
        document.querySelectorAll('.js-table-call-btn').forEach(btn => {
            const type = btn.getAttribute('data-call-type');
            const labelEl = btn.querySelector('.js-btn-label');
            const until = parseInt(localStorage.getItem(getCooldownKey(type)) || '0', 10);
            const rem = Math.ceil((until - now) / 1000);

            if (rem > 0) {
                btn.disabled = true;
                labelEl.textContent = `${type} (${rem}s)`;
            } else {
                btn.disabled = false;
                labelEl.textContent = type;
            }
        });
    }

    setInterval(updateButtonsUI, 1000);
    updateButtonsUI();

    document.querySelectorAll('.js-table-call-btn').forEach(btn => {
        btn.addEventListener('click', async function () {
            const type = this.getAttribute('data-call-type');
            const now = Date.now();
            const until = parseInt(localStorage.getItem(getCooldownKey(type)) || '0', 10);
            if (until > now) return;

            this.disabled = true;
            try {
                const body = new URLSearchParams({
                    action: 'create_table_request',
                    masa_id: String(masaId),
                    masa_no: String(masaNo),
                    talep_turu: type
                });
                const res = await fetch('api/live_hub.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: body.toString()
                });
                const data = await res.json();
                if (data.success) {
                    localStorage.setItem(getCooldownKey(type), String(Date.now() + COOLDOWN_MS));
                    updateButtonsUI();
                    showAppToast('Talebiniz İletildi', data.message || `${type} talebiniz ekibimize iletildi.`, 'success');
                } else if (data.cooldown && data.remaining) {
                    localStorage.setItem(getCooldownKey(type), String(Date.now() + (data.remaining * 1000)));
                    updateButtonsUI();
                    showAppToast('Lütfen Bekleyin', data.error || 'Kısa süre önce talep gönderdiniz.', 'warning');
                } else {
                    this.disabled = false;
                    showAppToast('Hata', data.error || 'Talep gönderilemedi.', 'danger');
                }
            } catch (err) {
                this.disabled = false;
                showAppToast('Bağlantı Hatası', 'Sunucuya ulaşılamadı.', 'danger');
            }
        });
    });

    // Canlı Sipariş Durumu Şeridi Polling (8 sn)
    async function pollCustomerOrderStatus() {
        try {
            const res = await fetch(`api/live_hub.php?action=customer_order_status&masa_id=${masaId}`, { cache: 'no-store' });
            if (!res.ok) return;
            const data = await res.json();
            if (!data.success) return;

            const strip = document.getElementById('customerOrderStatusStrip');
            const itemsEl = document.getElementById('customerOrderStatusItems');
            if (!strip || !itemsEl) return;

            const items = data.items || [];
            if (items.length === 0) {
                strip.classList.add('d-none');
                itemsEl.innerHTML = '';
                return;
            }

            strip.classList.remove('d-none');
            itemsEl.innerHTML = items.map(sk => {
                const st = sk.SiparişDurumu;
                const cls = st === 'Hazır' ? 'bg-success text-white' : (st === 'Teslim Edildi' ? 'bg-info text-dark' : 'bg-warning text-dark');
                const lbl = st === 'Hazırlanıyor' ? 'Alındı / Hazırlanıyor' : (st === 'Teslim Edildi' ? 'Servis Edildi' : 'Hazır');
                const name = String(sk.ÜrünAdı || '').replace(/[<>&"]/g, c => ({'<':'&lt;','>':'&gt;','&':'&amp;','"':'&quot;'}[c]));
                return `<span class="badge ${cls} text-nowrap px-2 py-1 fw-semibold">${parseInt(sk.Adet, 10)}x ${name} • ${lbl}</span>`;
            }).join('');
        } catch (e) {}
    }
    setInterval(pollCustomerOrderStatus, 8000);
});
</script>

<!-- Sepet Offcanvas Bileşeni (Sadece Self-Servis modunda aktif) -->
<?php if ($musteriSiparisAktif): ?>
<div class="offcanvas offcanvas-end" tabindex="-1" id="cartOffcanvas">
    <div class="offcanvas-header bg-dark text-white">
        <h5 class="offcanvas-title fw-bold">
            <i class="bi bi-bag-check-fill text-warning me-2"></i> Masa <?= $gercekMasaNo ?> Sepeti
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas"></button>
    </div>
    <div class="offcanvas-body d-flex flex-column">
        <div id="cartItemsContainer" class="flex-grow-1 overflow-auto pe-1">
            <!-- JavaScript ile dinamik render edilecek -->
        </div>

        <div class="border-top pt-3 mt-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="fs-5 fw-bold text-dark">Toplam Tutar:</span>
                <span class="fs-4 fw-bold text-success" id="cartTotalElement">0,00 ₺</span>
            </div>

            <form method="POST" action="<?= htmlspecialchars(basename($_SERVER['PHP_SELF'])) ?>?masa=<?= $gercekMasaNo ?>" id="orderForm">
                <input type="hidden" name="action" value="submit_order">
                <input type="hidden" name="masa_id" value="<?= $gercekMasaId ?>">
                <input type="hidden" name="cart_data" id="cartDataInput" value="[]">

                <div class="mb-3">
                    <label for="customerOrderNote" class="form-label small fw-semibold text-muted mb-1">Sipariş Notu (İsteğe Bağlı)</label>
                    <input type="text" id="customerOrderNote" name="siparis_notu" class="form-control form-control-sm" maxlength="240" placeholder="Örn: Soğansız, az pişmiş, buzsuz...">
                </div>

                <div class="d-grid gap-2">
                    <button type="submit" class="btn btn-success btn-lg fw-bold shadow-sm" id="cartSubmitBtn" disabled>
                        <i class="bi bi-send-check me-2"></i> Siparişi Onayla ve Gönder
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="clearCart()">
                        <i class="bi bi-trash me-1"></i> Sepeti Temizle
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($clearCartJs): ?>
<script>
    window.CLEAR_CART_ON_LOAD = true;
    sessionStorage.removeItem('restaurant_cart');
    sessionStorage.removeItem('restaurant_cart_masa_<?= $gercekMasaId ?>');
    if (typeof cart !== 'undefined') {
        cart = [];
        updateCartUI();
    }
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
