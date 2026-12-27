<?php
/**
 * Yönetici Ürün & Stok Yönetimi
 */

$pageTitle = 'Ürün & Stok Yönetimi | Yönetici Paneli';
$activePage = 'yonetici_urunler';
$rootPath = '../';

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/auth.php';

requireAuth(['Yönetici']);

$msg = '';
$error = '';
$presetDrinks = getPresetDrinkImages();

/**
 * Yerel yüklenmiş ürün görselini (uploads/urunler/...) güvenli şekilde diskten siler
 */
function deleteLocalUploadedImage(?string $path): void {
    $clean = ltrim(str_replace('\\', '/', trim((string)$path)), '/');
    if (strpos($clean, 'uploads/urunler/') !== 0) {
        return;
    }
    $abs = __DIR__ . '/../' . $clean;
    if (is_file($abs)) {
        @unlink($abs);
    }
}

/**
 * Ürün görseli yükleme ve URL doğrulama yardımcısı
 */
function handleProductImageInput(string $fileField, string $urlInput, string $existingPath = ''): array {
    $uploadDir = __DIR__ . '/../uploads/urunler/';
    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0755, true);
    }

    if (isset($_FILES[$fileField]) && ($_FILES[$fileField]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $file = $_FILES[$fileField];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'Görsel yüklenirken sunucu hatası oluştu (Kod: ' . (int)$file['error'] . ').'];
        }

        $maxSize = 3 * 1024 * 1024; // 3 MB
        if ((int)$file['size'] > $maxSize) {
            return ['ok' => false, 'error' => 'Görsel dosya boyutu en fazla 3 MB olabilir.'];
        }

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $allowedExt = ['jpg', 'jpeg', 'png', 'webp'];
        if (!in_array($ext, $allowedExt, true)) {
            return ['ok' => false, 'error' => 'Yalnızca JPG, PNG veya WEBP formatında görsel yükleyebilirsiniz.'];
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);
        $allowedMime = ['image/jpeg', 'image/png', 'image/webp'];
        if (!in_array($mime, $allowedMime, true)) {
            return ['ok' => false, 'error' => 'Geçersiz görsel dosya içeriği tespit edildi.'];
        }

        $safeExt = ($ext === 'jpeg') ? 'jpg' : $ext;
        $newName = 'urun_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $safeExt;
        $destPath = $uploadDir . $newName;

        if (!move_uploaded_file($file['tmp_name'], $destPath)) {
            return ['ok' => false, 'error' => 'Görsel dosyası sunucuya kaydedilemedi.'];
        }

        return ['ok' => true, 'path' => 'uploads/urunler/' . $newName];
    }

    $cleanUrl = trim($urlInput);
    if ($cleanUrl === '') {
        return ['ok' => true, 'path' => ''];
    }

    if (preg_match('#^(https?://|uploads/|assets/)#i', $cleanUrl)) {
        return ['ok' => true, 'path' => $cleanUrl];
    }

    return ['ok' => false, 'error' => 'Görsel URL adresi http://, https://, uploads/ veya assets/ ile başlamalıdır.'];
}

// TEK TIKLA FOTOĞRAF KALDIRMA
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'remove_image') {
    $id = (int)($_POST['urun_id'] ?? 0);
    if ($id > 0) {
        $mevcut = dbFetch("SELECT [ÜrünAdı], [GorselYolu] FROM [Ürünler] WHERE [ÜrünİD] = ?", [$id]);
        if ($mevcut) {
            deleteLocalUploadedImage($mevcut['GorselYolu'] ?? '');
            DB::execute("UPDATE [Ürünler] SET [GorselYolu] = NULL WHERE [ÜrünİD] = ?", [$id]);
            $msg = "'{$mevcut['ÜrünAdı']}' ürününün fotoğrafı kaldırıldı (menüde fotoğrafsız kompakt metin düzenine geçti).";
        }
    }
}

// ÜRÜN EKLEME
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    $katId = (int)($_POST['kategori_id'] ?? 0);
    $ad = trim($_POST['urun_adi'] ?? '');
    $aciklama = trim($_POST['aciklama'] ?? '');
    $fiyat = (float)str_replace(',', '.', $_POST['fiyat'] ?? '0');
    $stok = (int)($_POST['stok'] ?? 0);
    $aktif = isset($_POST['aktif']) ? 1 : 0;

    if ($stok <= 0) {
        $aktif = 0;
    }

    if (empty($ad) || $katId <= 0 || $fiyat <= 0) {
        $error = 'Lütfen kategori, ürün adı ve geçerli bir fiyat giriniz.';
    } else {
        $imgRes = handleProductImageInput('gorsel_dosya', $_POST['gorsel_url'] ?? '');
        if (!$imgRes['ok']) {
            $error = $imgRes['error'];
        } else {
            $newId = getNextId('Ürünler', 'ÜrünİD');
            DB::execute("
                INSERT INTO [Ürünler] ([ÜrünİD], [KategoriİD], [ÜrünAdı], [Aciklama], [GorselYolu], [Fiyat], [StokMiktarı], [AktifMi])
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ", [$newId, $katId, $ad, $aciklama !== '' ? $aciklama : null, $imgRes['path'] !== '' ? $imgRes['path'] : null, $fiyat, $stok, $aktif]);
            $msg = "'{$ad}' ürünü başarıyla eklendi.";
        }
    }
}

// ÜRÜN DÜZENLEME
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit') {
    $id = (int)($_POST['urun_id'] ?? 0);
    $katId = (int)($_POST['kategori_id'] ?? 0);
    $ad = trim($_POST['urun_adi'] ?? '');
    $aciklama = trim($_POST['aciklama'] ?? '');
    $fiyat = (float)str_replace(',', '.', $_POST['fiyat'] ?? '0');
    $stok = (int)($_POST['stok'] ?? 0);
    $aktif = isset($_POST['aktif']) ? 1 : 0;

    if ($stok <= 0) {
        $aktif = 0; // Stok kilidi kuralı
    }

    if ($id <= 0 || empty($ad) || $katId <= 0 || $fiyat <= 0) {
        $error = 'Lütfen geçerli bir ürün adı, kategori ve 0 ₺’den büyük bir fiyat giriniz.';
    } else {
        $mevcut = dbFetch("SELECT [GorselYolu] FROM [Ürünler] WHERE [ÜrünİD] = ?", [$id]);
        $oldPath = (string)($mevcut['GorselYolu'] ?? '');
        $removeImage = (($_POST['remove_image'] ?? '0') === '1');
        $hasNewUpload = isset($_FILES['gorsel_dosya']) && ($_FILES['gorsel_dosya']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

        if ($removeImage && !$hasNewUpload) {
            deleteLocalUploadedImage($oldPath);
            $imgRes = ['ok' => true, 'path' => ''];
        } else {
            $imgRes = handleProductImageInput('gorsel_dosya', $_POST['gorsel_url'] ?? '', $oldPath);
            if ($imgRes['ok'] && $imgRes['path'] !== $oldPath) {
                deleteLocalUploadedImage($oldPath);
            }
        }

        if (!$imgRes['ok']) {
            $error = $imgRes['error'];
        } else {
            DB::execute("
                UPDATE [Ürünler]
                SET [KategoriİD] = ?, [ÜrünAdı] = ?, [Aciklama] = ?, [GorselYolu] = ?, [Fiyat] = ?, [StokMiktarı] = ?, [AktifMi] = ?
                WHERE [ÜrünİD] = ?
            ", [$katId, $ad, $aciklama !== '' ? $aciklama : null, $imgRes['path'] !== '' ? $imgRes['path'] : null, $fiyat, $stok, $aktif, $id]);
            $msg = "Ürün bilgileri, görseli ve stok durumu başarıyla güncellendi.";
        }
    }
}

// HIZLI AKTİF / PASİF (STOK KİLİDİ) DEĞİŞTİRME
if (isset($_GET['toggle_active'])) {
    $toggleId = (int)$_GET['toggle_active'];
    $urun = dbFetch("SELECT [AktifMi], [StokMiktarı], [ÜrünAdı] FROM [Ürünler] WHERE [ÜrünİD] = ?", [$toggleId]);
    if ($urun) {
        $yeniDurum = ((int)$urun['AktifMi'] === 1) ? 0 : 1;
        if ($yeniDurum === 1 && (int)$urun['StokMiktarı'] <= 0) {
            $error = "'{$urun['ÜrünAdı']}' ürününün stoğu 0 olduğu için aktifleştirilemez. Lütfen önce stok ekleyiniz.";
        } else {
            DB::execute("UPDATE [Ürünler] SET [AktifMi] = ? WHERE [ÜrünİD] = ?", [$yeniDurum, $toggleId]);
            $msg = "'{$urun['ÜrünAdı']}' durumu " . ($yeniDurum ? 'Aktif' : 'Pasif (Kilitli)') . " olarak güncellendi.";
        }
    }
}

// ÜRÜN SİLME
if (isset($_GET['delete'])) {
    $delId = (int)$_GET['delete'];
    $siparisDetaySayisi = (int) dbColumn("SELECT COUNT(*) FROM [SiparişDetay] WHERE [ÜrünİD] = ?", [$delId]);
    $rezKalemSayisi = (int) dbColumn("SELECT COUNT(*) FROM [RezervasyonKalemleri] WHERE [ÜrünİD] = ?", [$delId]);
    if ($siparisDetaySayisi > 0) {
        $error = "Bu ürün geçmiş adisyonlarda ({$siparisDetaySayisi} adet) yer aldığı için silinemez. Bunun yerine ürünü 'Pasif' yapabilirsiniz.";
    } elseif ($rezKalemSayisi > 0) {
        $error = "Bu ürün geçmiş veya aktif rezervasyon ön siparişlerinde ({$rezKalemSayisi} adet) yer aldığı için silinemez. Bunun yerine ürünü 'Pasif' yapabilirsiniz.";
    } else {
        try {
            $mevcut = dbFetch("SELECT [GorselYolu] FROM [Ürünler] WHERE [ÜrünİD] = ?", [$delId]);
            DB::execute("DELETE FROM [Ürünler] WHERE [ÜrünİD] = ?", [$delId]);
            if ($mevcut) {
                deleteLocalUploadedImage($mevcut['GorselYolu'] ?? '');
            }
            $msg = "Ürün başarıyla silindi.";
        } catch (Throwable $e) {
            $error = "Ürün silinemedi: İlişkili geçmiş kayıtlar bulunduğu için bunun yerine ürünü 'Pasif' yapabilirsiniz.";
        }
    }
}

// Kategoriler
$kategoriler = dbQuery("SELECT * FROM [Kategoriler] ORDER BY [SiraNo] ASC");

// Filtre
$selectedKat = isset($_GET['kat']) ? (int)$_GET['kat'] : 0;
$sql = "
    SELECT u.*, k.[KategoriAdi]
    FROM [Ürünler] u
    INNER JOIN [Kategoriler] k ON u.[KategoriİD] = k.[KategoriİD]
";
$params = [];
if ($selectedKat > 0) {
    $sql .= " WHERE u.[KategoriİD] = ?";
    $params[] = $selectedKat;
}
$sql .= " ORDER BY k.[SiraNo] ASC, u.[ÜrünAdı] ASC";
$urunler = dbQuery($sql, $params);

require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 pb-3 border-bottom gap-2">
        <div>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-1 small">
                    <li class="breadcrumb-item"><a href="index.php">Yönetici Paneli</a></li>
                    <li class="breadcrumb-item active">Ürünler & Stok</li>
                </ol>
            </nav>
            <h2 class="fw-bold mb-0"><i class="bi bi-egg-fried text-success me-2"></i> Ürün & Stok Yönetimi</h2>
        </div>
        <div class="d-flex gap-2">
            <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addProductModal">
                <i class="bi bi-plus-lg me-1"></i> Yeni Ürün Ekle
            </button>
            <a href="index.php" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Panele Dön
            </a>
        </div>
    </div>

    <?php if (!empty($msg)): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i> <?= htmlspecialchars($msg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i> <?= htmlspecialchars($error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Kategori Filtresi -->
    <div class="card mb-4 shadow-sm">
        <div class="card-body p-3 d-flex flex-wrap align-items-center gap-2">
            <span class="small fw-bold text-muted me-2"><i class="bi bi-funnel"></i> Kategoriye Göre Filtrele:</span>
            <a href="urunler.php" class="btn btn-sm <?= ($selectedKat === 0) ? 'btn-dark' : 'btn-outline-dark' ?> rounded-pill">
                Tümü (<?= (int)dbColumn("SELECT COUNT(*) FROM [Ürünler]") ?>)
            </a>
            <?php foreach ($kategoriler as $k): ?>
                <a href="urunler.php?kat=<?= $k['KategoriİD'] ?>" class="btn btn-sm <?= ($selectedKat === (int)$k['KategoriİD']) ? 'btn-dark' : 'btn-outline-dark' ?> rounded-pill">
                    <?= htmlspecialchars($k['KategoriAdi']) ?>
                </a>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Ürün Listesi Tablosu -->
    <div class="card shadow-sm">
        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <h5 class="mb-0 fw-bold">Kayıtlı Ürünler (<?= count($urunler) ?>)</h5>
            <span class="small text-muted">Görsel URL veya yerel fotoğraf yükleme desteklenir</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width: 65px;">Görsel</th>
                        <th style="width: 65px;">ID</th>
                        <th>Kategori</th>
                        <th>Ürün Adı & Açıklama</th>
                        <th>Birim Fiyat</th>
                        <th>Kalan Stok</th>
                        <th>
                            Satış Durumu
                            <i class="bi bi-info-circle text-muted ms-1" data-bs-toggle="tooltip" title="Stoğu sıfırlanan ürünler otomatik olarak satışa kapatılır."></i>
                        </th>
                        <th style="width: 140px;" class="text-end">İşlemler</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($urunler)): ?>
                        <tr><td colspan="8" class="text-center py-4 text-muted">Kayıtlı ürün bulunamadı.</td></tr>
                    <?php else: ?>
                        <?php foreach ($urunler as $u): ?>
                            <?php
                                $isPasif = ((int)$u['AktifMi'] === 0 || (int)$u['StokMiktarı'] <= 0);
                                $imgInfo = getProductImageUrl($u['GorselYolu'] ?? '', $u['KategoriAdi'] ?? '', $rootPath);
                                $hasImg = !empty($imgInfo['has_image']);
                            ?>
                            <tr class="<?= $isPasif ? 'table-light' : '' ?>">
                                <td>
                                    <?php if ($hasImg): ?>
                                        <img src="<?= htmlspecialchars($imgInfo['src']) ?>"
                                             alt="<?= htmlspecialchars($u['ÜrünAdı']) ?>"
                                             class="rounded border"
                                             style="width: 48px; height: 48px; object-fit: cover;">
                                    <?php else: ?>
                                        <span class="d-inline-flex align-items-center justify-content-center rounded border bg-light text-muted" style="width: 48px; height: 48px;" title="Fotoğraf yok (menüde kompakt metin kartı)">
                                            <i class="bi bi-card-text fs-5"></i>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-muted">#<?= $u['ÜrünİD'] ?></td>
                                <td>
                                    <span class="badge bg-secondary-subtle text-secondary border">
                                        <?= htmlspecialchars($u['KategoriAdi']) ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="fw-bold text-dark"><?= htmlspecialchars($u['ÜrünAdı']) ?></div>
                                    <?php if (!empty($u['Aciklama'])): ?>
                                        <small class="text-muted d-block text-truncate" style="max-width: 280px;" title="<?= htmlspecialchars($u['Aciklama']) ?>">
                                            <?= htmlspecialchars($u['Aciklama']) ?>
                                        </small>
                                    <?php endif; ?>
                                </td>
                                <td class="text-success fw-bold text-nowrap">
                                    <?= number_format((float)$u['Fiyat'], 2, ',', '.') ?> ₺
                                </td>
                                <td>
                                    <?php if ((int)$u['StokMiktarı'] <= 0): ?>
                                        <span class="badge bg-danger">0 Porsiyon (Bitti)</span>
                                    <?php elseif ((int)$u['StokMiktarı'] <= 5): ?>
                                        <span class="badge bg-warning text-dark"><?= $u['StokMiktarı'] ?> Porsiyon (Kritik)</span>
                                    <?php else: ?>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle"><?= $u['StokMiktarı'] ?> Porsiyon</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ((int)$u['AktifMi'] === 1 && (int)$u['StokMiktarı'] > 0): ?>
                                        <a href="urunler.php?toggle_active=<?= $u['ÜrünİD'] ?><?= $selectedKat ? '&kat='.$selectedKat : '' ?>"
                                           class="badge bg-success text-decoration-none" title="Tıkla ve Pasif Yap">
                                            <i class="bi bi-check-circle me-1"></i> Aktif (Satışta)
                                        </a>
                                    <?php else: ?>
                                        <a href="urunler.php?toggle_active=<?= $u['ÜrünİD'] ?><?= $selectedKat ? '&kat='.$selectedKat : '' ?>"
                                           class="badge bg-danger text-decoration-none" title="Tıkla ve Aktif Yap">
                                            <i class="bi bi-lock me-1"></i> Pasif (Kilitli)
                                        </a>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end text-nowrap">
                                    <?php if ($hasImg): ?>
                                        <form method="POST" action="urunler.php<?= $selectedKat ? '?kat='.$selectedKat : '' ?>" class="d-inline">
                                            <input type="hidden" name="action" value="remove_image">
                                            <input type="hidden" name="urun_id" value="<?= (int)$u['ÜrünİD'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-warning text-dark me-1" title="Fotoğrafı Kaldır"
                                                    onclick="return confirm('Bu ürünün fotoğrafı kaldırılsın mı?')">
                                                <i class="bi bi-image-alt"></i> <span class="d-none d-xl-inline">Fotoğrafı Kaldır</span>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    <button class="btn btn-sm btn-outline-primary me-1"
                                            onclick='openEditProduct(<?= json_encode($u, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>)'>
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <a href="urunler.php?delete=<?= $u['ÜrünİD'] ?><?= $selectedKat ? '&kat='.$selectedKat : '' ?>"
                                       class="btn btn-sm btn-outline-danger"
                                       onclick="return confirm('Bu ürünü silmek istediğinizden emin misiniz?')">
                                        <i class="bi bi-trash"></i>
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

<!-- Yeni Ürün Modal -->
<div class="modal fade" id="addProductModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST" action="urunler.php" enctype="multipart/form-data">
                <input type="hidden" name="action" value="add">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title fw-bold"><i class="bi bi-plus-circle text-warning me-2"></i> Yeni Ürün Ekle</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Kategori</label>
                            <select name="kategori_id" class="form-select" required>
                                <option value="">Seçiniz...</option>
                                <?php foreach ($kategoriler as $k): ?>
                                    <option value="<?= $k['KategoriİD'] ?>"><?= htmlspecialchars($k['KategoriAdi']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Ürün Adı</label>
                            <input type="text" name="urun_adi" class="form-control" required placeholder="Örn: Karışık Pide">
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Kısa Açıklama</label>
                            <input type="text" name="aciklama" class="form-control" maxlength="300" placeholder="İştah açıcı kısa bir ürün açıklaması yazınız...">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Fiyat (₺)</label>
                            <input type="number" step="0.5" name="fiyat" class="form-control" required min="0" placeholder="150.00">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Stok Miktarı</label>
                            <input type="number" name="stok" class="form-control" required min="0" value="20">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Fotoğraf Yükle (JPG, PNG, WEBP - Maks. 3 MB)</label>
                            <input type="file" name="gorsel_dosya" id="add_gorsel_dosya" class="form-control" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" onchange="previewUploadFile(this, 'add')">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">veya Görsel URL Adresi</label>
                            <input type="text" name="gorsel_url" id="add_gorsel_url" class="form-control" placeholder="https://... (Boş bırakılırsa fotoğrafsız kart)" oninput="previewUrlInput(this.value, 'add')">
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold small text-muted mb-1">
                                <i class="bi bi-cup-straw text-primary me-1"></i> Hazır İçecek Görseli Kütüphanesi (1 Tıkla Seç)
                            </label>
                            <div class="d-flex flex-wrap gap-2">
                                <?php foreach ($presetDrinks as $pd): ?>
                                    <button type="button" class="preset-drink-btn d-flex align-items-center gap-2 small"
                                            onclick="selectPresetDrink('add', '<?= htmlspecialchars($pd['path']) ?>', this)">
                                        <img src="../<?= htmlspecialchars($pd['path']) ?>" alt="<?= htmlspecialchars($pd['label']) ?>" style="width: 30px; height: 24px; object-fit: cover;" class="rounded">
                                        <span class="fw-semibold text-dark"><?= htmlspecialchars($pd['label']) ?></span>
                                    </button>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <div class="col-12 d-flex flex-wrap align-items-center justify-content-between gap-3 pt-1">
                            <div class="d-flex align-items-center gap-3">
                                <img id="add_img_preview" src="" class="rounded border d-none" style="width: 84px; height: 60px; object-fit: cover;" alt="Önizleme">
                                <span id="add_no_img_badge" class="badge bg-light text-muted border py-2 px-3">
                                    <i class="bi bi-card-text me-1"></i> Fotoğrafsız (Kompakt Metin Kartı)
                                </span>
                                <button type="button" id="add_remove_img_btn" class="btn btn-outline-danger btn-sm d-none" onclick="clearProductModalImage('add')">
                                    <i class="bi bi-x-circle me-1"></i> Fotoğrafı Kaldır
                                </button>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="aktif" id="add_aktif" value="1" checked>
                                <label class="form-check-label fw-semibold" for="add_aktif">Menüde Hemen Satışa Açılsın</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                    <button type="submit" class="btn btn-success">Kaydet</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Ürün Düzenleme Modal -->
<div class="modal fade" id="editProductModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST" action="urunler.php" enctype="multipart/form-data">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="urun_id" id="edit_urun_id">
                <input type="hidden" name="remove_image" id="edit_remove_image" value="0">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title fw-bold"><i class="bi bi-pencil-square text-warning me-2"></i> Ürün Düzenle</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Kategori</label>
                            <select name="kategori_id" id="edit_kategori_id" class="form-select" required>
                                <?php foreach ($kategoriler as $k): ?>
                                    <option value="<?= $k['KategoriİD'] ?>"><?= htmlspecialchars($k['KategoriAdi']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Ürün Adı</label>
                            <input type="text" name="urun_adi" id="edit_urun_adi" class="form-control" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Kısa Açıklama</label>
                            <input type="text" name="aciklama" id="edit_aciklama" class="form-control" maxlength="300">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Fiyat (₺)</label>
                            <input type="number" step="0.5" name="fiyat" id="edit_fiyat" class="form-control" required min="0.5">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Stok Miktarı</label>
                            <input type="number" name="stok" id="edit_stok" class="form-control" required min="0">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Yeni Fotoğraf Yükle (JPG, PNG, WEBP - Maks. 3 MB)</label>
                            <input type="file" name="gorsel_dosya" id="edit_gorsel_dosya" class="form-control" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" onchange="previewUploadFile(this, 'edit')">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">veya Görsel URL Adresi</label>
                            <input type="text" name="gorsel_url" id="edit_gorsel_url" class="form-control" placeholder="https://... veya uploads/urunler/..." oninput="previewUrlInput(this.value, 'edit')">
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold small text-muted mb-1">
                                <i class="bi bi-cup-straw text-primary me-1"></i> Hazır İçecek Görseli Kütüphanesi (1 Tıkla Seç)
                            </label>
                            <div class="d-flex flex-wrap gap-2">
                                <?php foreach ($presetDrinks as $pd): ?>
                                    <button type="button" class="preset-drink-btn d-flex align-items-center gap-2 small"
                                            onclick="selectPresetDrink('edit', '<?= htmlspecialchars($pd['path']) ?>', this)">
                                        <img src="../<?= htmlspecialchars($pd['path']) ?>" alt="<?= htmlspecialchars($pd['label']) ?>" style="width: 30px; height: 24px; object-fit: cover;" class="rounded">
                                        <span class="fw-semibold text-dark"><?= htmlspecialchars($pd['label']) ?></span>
                                    </button>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <div class="col-12 d-flex flex-wrap align-items-center justify-content-between gap-3 pt-1">
                            <div class="d-flex align-items-center gap-3">
                                <img id="edit_img_preview" src="" class="rounded border d-none" style="width: 84px; height: 60px; object-fit: cover;" alt="Önizleme">
                                <span id="edit_no_img_badge" class="badge bg-light text-muted border py-2 px-3 d-none">
                                    <i class="bi bi-card-text me-1"></i> Fotoğrafsız (Kompakt Metin Kartı)
                                </span>
                                <button type="button" id="edit_remove_img_btn" class="btn btn-outline-danger btn-sm d-none" onclick="clearProductModalImage('edit')">
                                    <i class="bi bi-x-circle me-1"></i> Fotoğrafı Kaldır
                                </button>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="aktif" id="edit_aktif" value="1">
                                <label class="form-check-label fw-semibold" for="edit_aktif">Satışta / Menüde Aktif</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                    <button type="submit" class="btn btn-primary">Güncelle</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function resolveClientImg(path) {
    if (!path) return '';
    if (/^https?:\/\//i.test(path) || /^data:/i.test(path)) return path;
    return '../' + path.replace(/^\/+/, '');
}

function setModalImagePreview(prefix, src) {
    const img = document.getElementById(prefix + '_img_preview');
    const badge = document.getElementById(prefix + '_no_img_badge');
    const remBtn = document.getElementById(prefix + '_remove_img_btn');
    const hasSrc = Boolean(src && src.trim() !== '');
    if (img) {
        img.src = hasSrc ? src : '';
        img.classList.toggle('d-none', !hasSrc);
    }
    if (badge) badge.classList.toggle('d-none', hasSrc);
    if (remBtn) remBtn.classList.toggle('d-none', !hasSrc);
}

function previewUrlInput(val, prefix) {
    const rmFlag = document.getElementById(prefix + '_remove_image');
    if (rmFlag) rmFlag.value = val.trim() === '' ? '1' : '0';
    setModalImagePreview(prefix, resolveClientImg(val.trim()));
}

function previewUploadFile(input, prefix) {
    if (input.files && input.files[0]) {
        const rmFlag = document.getElementById(prefix + '_remove_image');
        if (rmFlag) rmFlag.value = '0';
        const reader = new FileReader();
        reader.onload = function (e) {
            setModalImagePreview(prefix, e.target.result);
        };
        reader.readAsDataURL(input.files[0]);
    }
}

function selectPresetDrink(prefix, relPath, btnEl) {
    const urlInput = document.getElementById(prefix + '_gorsel_url');
    const fileInput = document.getElementById(prefix + '_gorsel_dosya');
    const rmFlag = document.getElementById(prefix + '_remove_image');
    if (urlInput) urlInput.value = relPath;
    if (fileInput) fileInput.value = '';
    if (rmFlag) rmFlag.value = '0';

    if (btnEl && btnEl.parentElement) {
        btnEl.parentElement.querySelectorAll('.preset-drink-btn').forEach(b => b.classList.remove('active'));
        btnEl.classList.add('active');
    }
    setModalImagePreview(prefix, resolveClientImg(relPath));
}

function clearProductModalImage(prefix) {
    const urlInput = document.getElementById(prefix + '_gorsel_url');
    const fileInput = document.getElementById(prefix + '_gorsel_dosya');
    const rmFlag = document.getElementById(prefix + '_remove_image');
    if (urlInput) urlInput.value = '';
    if (fileInput) fileInput.value = '';
    if (rmFlag) rmFlag.value = '1';
    const modal = document.getElementById(prefix === 'edit' ? 'editProductModal' : 'addProductModal');
    if (modal) {
        modal.querySelectorAll('.preset-drink-btn').forEach(b => b.classList.remove('active'));
    }
    setModalImagePreview(prefix, '');
}

function openEditProduct(u) {
    document.getElementById('edit_urun_id').value = u.ÜrünİD;
    document.getElementById('edit_kategori_id').value = u.KategoriİD;
    document.getElementById('edit_urun_adi').value = u.ÜrünAdı;
    document.getElementById('edit_aciklama').value = u.Aciklama || '';
    document.getElementById('edit_fiyat').value = parseFloat(u.Fiyat);
    document.getElementById('edit_stok').value = parseInt(u.StokMiktarı);
    document.getElementById('edit_aktif').checked = (parseInt(u.AktifMi) === 1);
    document.getElementById('edit_gorsel_url').value = u.GorselYolu || '';
    document.getElementById('edit_gorsel_dosya').value = '';
    document.getElementById('edit_remove_image').value = '0';
    document.querySelectorAll('#editProductModal .preset-drink-btn').forEach(b => b.classList.remove('active'));
    setModalImagePreview('edit', resolveClientImg(u.GorselYolu || ''));
    new bootstrap.Modal(document.getElementById('editProductModal')).show();
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
