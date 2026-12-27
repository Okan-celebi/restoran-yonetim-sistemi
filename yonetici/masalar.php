<?php
/**
 * Yönetici Masa Yönetimi
 */

$pageTitle = 'Masa Yönetimi | Yönetici Paneli';
$activePage = 'yonetici_masalar';
$rootPath = '../';

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/auth.php';

requireAuth(['Yönetici']);

$msg = '';
$error = '';
$presetTags = getPresetTableTags();

function deleteLocalTableImage(?string $path): void {
    $clean = ltrim(str_replace('\\', '/', trim((string)$path)), '/');
    if (strpos($clean, 'uploads/masalar/') !== 0) {
        return;
    }
    $abs = __DIR__ . '/../' . $clean;
    if (is_file($abs)) {
        @unlink($abs);
    }
}

function handleTableImageUpload(string $fileField, string $existingPath = ''): array {
    $uploadDir = __DIR__ . '/../uploads/masalar/';
    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0755, true);
    }

    if (isset($_FILES[$fileField]) && ($_FILES[$fileField]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $file = $_FILES[$fileField];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'Masa görseli yüklenirken hata oluştu (Kod: ' . (int)$file['error'] . ').'];
        }
        if ((int)$file['size'] > 3 * 1024 * 1024) {
            return ['ok' => false, 'error' => 'Masa görseli en fazla 3 MB olabilir.'];
        }
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            return ['ok' => false, 'error' => 'Yalnızca JPG, PNG veya WEBP formatında görsel yükleyebilirsiniz.'];
        }
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return ['ok' => false, 'error' => 'Geçersiz görsel dosya içeriği tespit edildi.'];
        }
        $safeExt = ($ext === 'jpeg') ? 'jpg' : $ext;
        $newName = 'masa_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $safeExt;
        if (!move_uploaded_file($file['tmp_name'], $uploadDir . $newName)) {
            return ['ok' => false, 'error' => 'Masa görseli sunucuya kaydedilemedi.'];
        }
        return ['ok' => true, 'path' => 'uploads/masalar/' . $newName];
    }

    return ['ok' => true, 'path' => $existingPath];
}

function normalizeSelectedTags($rawTags, array $presetTags): ?string {
    if (!is_array($rawTags)) {
        return null;
    }
    $allowed = array_keys($presetTags);
    $clean = [];
    foreach ($rawTags as $t) {
        $val = trim((string)$t);
        if (in_array($val, $allowed, true) && !in_array($val, $clean, true)) {
            $clean[] = $val;
        }
    }
    return empty($clean) ? null : implode(', ', $clean);
}

// TEK TIKLA MASA FOTOĞRAFI KALDIRMA
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'remove_image') {
    $id = (int)($_POST['masa_id'] ?? 0);
    if ($id > 0) {
        $mevcut = dbFetch("SELECT [MasaNo], [MasaGorseli] FROM [Masalar] WHERE [MasaİD] = ?", [$id]);
        if ($mevcut) {
            deleteLocalTableImage($mevcut['MasaGorseli'] ?? '');
            DB::execute("UPDATE [Masalar] SET [MasaGorseli] = NULL WHERE [MasaİD] = ?", [$id]);
            $msg = "Masa {$mevcut['MasaNo']} fotoğrafı kaldırıldı.";
        }
    }
}

// MASA EKLEME
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    $masaNo = (int)($_POST['masa_no'] ?? 0);
    $kapasite = (int)($_POST['kapasite'] ?? 4);
    $durum = trim($_POST['durum'] ?? 'Boş');
    $etiketler = normalizeSelectedTags($_POST['etiketler'] ?? [], $presetTags);

    if ($masaNo <= 0 || $kapasite <= 0) {
        $error = 'Geçerli bir masa numarası ve kişi kapasitesi giriniz.';
    } else {
        $varMi = (int) dbColumn("SELECT COUNT(*) FROM [Masalar] WHERE [MasaNo] = ?", [$masaNo]);
        if ($varMi > 0) {
            $error = "Masa {$masaNo} zaten mevcut!";
        } else {
            $imgRes = handleTableImageUpload('masa_gorsel');
            if (!$imgRes['ok']) {
                $error = $imgRes['error'];
            } else {
                $newId = getNextId('Masalar', 'MasaİD');
                DB::execute("
                    INSERT INTO [Masalar] ([MasaİD], [MasaNo], [Kapasite], [Durum], [MasaGorseli], [OzellikEtiketleri])
                    VALUES (?, ?, ?, ?, ?, ?)
                ", [
                    $newId,
                    $masaNo,
                    $kapasite,
                    $durum,
                    $imgRes['path'] !== '' ? $imgRes['path'] : null,
                    $etiketler
                ]);
                $msg = "Masa {$masaNo} başarıyla eklendi.";
            }
        }
    }
}

// MASA DÜZENLEME
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit') {
    $id = (int)($_POST['masa_id'] ?? 0);
    $masaNo = (int)($_POST['masa_no'] ?? 0);
    $kapasite = (int)($_POST['kapasite'] ?? 4);
    $durum = trim($_POST['durum'] ?? 'Boş');
    $etiketler = normalizeSelectedTags($_POST['etiketler'] ?? [], $presetTags);

    if ($id <= 0 || $masaNo <= 0 || $kapasite <= 0) {
        $error = 'Geçersiz masa bilgileri.';
    } elseif ((int) dbColumn("SELECT COUNT(*) FROM [Masalar] WHERE [MasaNo] = ? AND [MasaİD] <> ?", [$masaNo, $id]) > 0) {
        $error = "Masa {$masaNo} numarası başka bir masada zaten kayıtlı!";
    } else {
        $mevcut = dbFetch("SELECT [MasaGorseli] FROM [Masalar] WHERE [MasaİD] = ?", [$id]);
        $oldPath = (string)($mevcut['MasaGorseli'] ?? '');
        $removeImage = (($_POST['remove_image'] ?? '0') === '1');
        $hasNewUpload = isset($_FILES['masa_gorsel']) && ($_FILES['masa_gorsel']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

        if ($removeImage && !$hasNewUpload) {
            deleteLocalTableImage($oldPath);
            $imgRes = ['ok' => true, 'path' => ''];
        } else {
            $imgRes = handleTableImageUpload('masa_gorsel', $oldPath);
            if ($imgRes['ok'] && $imgRes['path'] !== $oldPath) {
                deleteLocalTableImage($oldPath);
            }
        }

        if (!$imgRes['ok']) {
            $error = $imgRes['error'];
        } else {
            DB::execute("
                UPDATE [Masalar]
                SET [MasaNo] = ?, [Kapasite] = ?, [Durum] = ?, [MasaGorseli] = ?, [OzellikEtiketleri] = ?
                WHERE [MasaİD] = ?
            ", [
                $masaNo,
                $kapasite,
                $durum,
                $imgRes['path'] !== '' ? $imgRes['path'] : null,
                $etiketler,
                $id
            ]);
            $msg = "Masa {$masaNo} fotoğrafı ve özellik etiketleri güncellendi.";
        }
    }
}

// MASA SİLME
if (isset($_GET['delete'])) {
    $delId = (int)$_GET['delete'];
    $acikAdisyon = (int) dbColumn("SELECT COUNT(*) FROM [Adisyonlar] WHERE [MasaİD] = ? AND [Durum] = N'Açık'", [$delId]);
    $gecmisAdisyon = (int) dbColumn("SELECT COUNT(*) FROM [Adisyonlar] WHERE [MasaİD] = ? AND [Durum] <> N'Açık'", [$delId]);
    $rezSayisi = (int) dbColumn("SELECT COUNT(*) FROM [Rezervasyonlar] WHERE [MasaİD] = ? OR [AtananMasaİD] = ?", [$delId, $delId]);
    $talepSayisi = (int) dbColumn("SELECT COUNT(*) FROM [MasaTalepleri] WHERE [MasaİD] = ?", [$delId]);

    if ($acikAdisyon > 0) {
        $error = "Bu masada açık bir adisyon bulunmaktadır. Adisyon kapatılmadan masa silinemez!";
    } elseif ($gecmisAdisyon > 0) {
        $error = "Bu masaya ait {$gecmisAdisyon} adet geçmiş adisyon (mali kayıt) bulunduğu için silinemez.";
    } elseif ($rezSayisi > 0) {
        $error = "Bu masaya bağlı {$rezSayisi} adet rezervasyon kaydı bulunduğu için silinemez.";
    } elseif ($talepSayisi > 0) {
        $error = "Bu masaya bağlı {$talepSayisi} adet masa çağrı geçmişi bulunduğu için silinemez.";
    } else {
        try {
            $mevcut = dbFetch("SELECT [MasaGorseli] FROM [Masalar] WHERE [MasaİD] = ?", [$delId]);
            DB::execute("DELETE FROM [Masalar] WHERE [MasaİD] = ?", [$delId]);
            if ($mevcut) {
                deleteLocalTableImage($mevcut['MasaGorseli'] ?? '');
            }
            $msg = "Masa başarıyla silindi.";
        } catch (Throwable $e) {
            $error = "Masa silinemedi: İlişkili geçmiş kayıtlar bulunduğu için veritabanı bütünlüğü korundu.";
        }
    }
}

// Masaları listele
$masalar = dbQuery("
    SELECT m.*, 
           (SELECT COUNT(*) FROM [Adisyonlar] a WHERE a.[MasaİD] = m.[MasaİD] AND a.[Durum] = 'Açık') AS [AcikAdisyonSayisi],
           (SELECT COALESCE(SUM(a.[ToplamTutar]), 0) FROM [Adisyonlar] a WHERE a.[MasaİD] = m.[MasaİD] AND a.[Durum] = 'Açık') AS [GuncelAdisyonTutari]
    FROM [Masalar] m
    ORDER BY m.[MasaNo] ASC
");

require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 pb-3 border-bottom gap-2">
        <div>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-1 small">
                    <li class="breadcrumb-item"><a href="index.php">Yönetici Paneli</a></li>
                    <li class="breadcrumb-item active">Masalar</li>
                </ol>
            </nav>
            <h2 class="fw-bold mb-0"><i class="bi bi-grid-3x3 text-primary me-2"></i> Masa Yönetimi</h2>
        </div>
        <div class="d-flex gap-2">
            <a href="baski_merkezi.php?sekme=qr" class="btn btn-dark">
                <i class="bi bi-qr-code me-1 text-warning"></i> Masa QR Standları
            </a>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addTableModal">
                <i class="bi bi-plus-lg me-1"></i> Yeni Masa Ekle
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

    <div class="card shadow-sm">
        <div class="card-header bg-white py-3">
            <h5 class="mb-0 fw-bold">Salon Masaları (<?= count($masalar) ?>)</h5>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width: 72px;">Görsel</th>
                        <th style="width: 65px;">ID</th>
                        <th>Masa &amp; Özellik Etiketleri</th>
                        <th>Kapasite</th>
                        <th>Doluluk Durumu</th>
                        <th>Açık Hesap</th>
                        <th style="width: 210px;" class="text-end">İşlemler</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($masalar)): ?>
                        <tr><td colspan="7" class="text-center py-4 text-muted">Kayıtlı masa bulunamadı.</td></tr>
                    <?php else: ?>
                        <?php foreach ($masalar as $m): ?>
                            <?php
                                $isDolu = ($m['Durum'] === 'Dolu');
                                $tImg = getTableImageUrl($m['MasaGorseli'] ?? '', $rootPath);
                                $hasImg = !empty($tImg['has_image']);
                                $tags = parseTableTags($m['OzellikEtiketleri'] ?? '');
                            ?>
                            <tr>
                                <td>
                                    <?php if ($hasImg): ?>
                                        <img src="<?= htmlspecialchars($tImg['src']) ?>" alt="Masa <?= htmlspecialchars($m['MasaNo']) ?>"
                                             class="rounded border" style="width: 56px; height: 42px; object-fit: cover;">
                                    <?php else: ?>
                                        <span class="d-inline-flex align-items-center justify-content-center rounded border bg-light text-muted" style="width: 56px; height: 42px;" title="Masa fotoğrafı yok">
                                            <i class="bi bi-image"></i>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-muted">#<?= $m['MasaİD'] ?></td>
                                <td>
                                    <div class="fw-bold fs-6">
                                        <i class="bi bi-table text-secondary me-1"></i> Masa <?= htmlspecialchars($m['MasaNo']) ?>
                                    </div>
                                    <?php if (!empty($tags)): ?>
                                        <div class="d-flex flex-wrap gap-1 mt-1">
                                            <?php foreach ($tags as $tg): ?>
                                                <?php $ico = $presetTags[$tg] ?? 'bi-tag-fill'; ?>
                                                <span class="badge bg-info-subtle text-dark border border-info-subtle" style="font-size: 0.7rem;">
                                                    <i class="bi <?= $ico ?> me-1 text-primary"></i><?= htmlspecialchars($tg) ?>
                                                </span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border"><?= $m['Kapasite'] ?> Kişilik</span>
                                </td>
                                <td>
                                    <?php if ($isDolu): ?>
                                        <span class="badge bg-danger"><i class="bi bi-record-fill me-1"></i> Dolu (Masada Müşteri Var)</span>
                                    <?php else: ?>
                                        <span class="badge bg-success"><i class="bi bi-check me-1"></i> Boş (Müsait)</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($m['AcikAdisyonSayisi'] > 0): ?>
                                        <span class="fw-bold text-danger"><?= number_format((float)$m['GuncelAdisyonTutari'], 2, ',', '.') ?> ₺</span>
                                    <?php else: ?>
                                        <span class="text-muted small">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end text-nowrap">
                                    <?php if ($hasImg): ?>
                                        <form method="POST" action="masalar.php" class="d-inline">
                                            <input type="hidden" name="action" value="remove_image">
                                            <input type="hidden" name="masa_id" value="<?= (int)$m['MasaİD'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-warning text-dark me-1" title="Fotoğrafı Kaldır"
                                                    onclick="return confirm('Masa <?= $m['MasaNo'] ?> fotoğrafı kaldırılsın mı?')">
                                                <i class="bi bi-image-alt"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    <button class="btn btn-sm btn-outline-primary me-1"
                                            onclick='openEditTable(<?= json_encode($m, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>)'>
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <a href="masalar.php?delete=<?= $m['MasaİD'] ?>"
                                       class="btn btn-sm btn-outline-danger"
                                       onclick="return confirm('Masa <?= $m['MasaNo'] ?> silinsin mi?')">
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

<!-- Yeni Masa Modal -->
<div class="modal fade" id="addTableModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST" action="masalar.php" enctype="multipart/form-data">
                <input type="hidden" name="action" value="add">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title fw-bold"><i class="bi bi-plus-circle text-warning me-2"></i> Yeni Masa Ekle</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Masa Numarası</label>
                            <input type="number" name="masa_no" class="form-control" required min="1" value="<?= count($masalar) + 1 ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Kapasite (Kişi Sayısı)</label>
                            <input type="number" name="kapasite" class="form-control" required min="1" value="4">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Masa Durumu</label>
                            <select name="durum" class="form-select">
                                <option value="Boş" selected>Boş (Müsait)</option>
                                <option value="Dolu">Dolu</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Masa Özellik Etiketleri</label>
                            <div class="d-flex flex-wrap gap-2">
                                <?php foreach ($presetTags as $tagLabel => $tagIcon): ?>
                                    <?php $cbId = 'add_tag_' . md5($tagLabel); ?>
                                    <input type="checkbox" class="btn-check" name="etiketler[]" id="<?= $cbId ?>" value="<?= htmlspecialchars($tagLabel) ?>">
                                    <label class="btn btn-outline-primary btn-sm rounded-pill" for="<?= $cbId ?>">
                                        <i class="bi <?= $tagIcon ?> me-1"></i><?= htmlspecialchars($tagLabel) ?>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Masa Fotoğrafı (JPG, PNG, WEBP - Maks. 3 MB)</label>
                            <input type="file" name="masa_gorsel" id="add_masa_gorsel" class="form-control" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" onchange="previewTableFile(this, 'add')">
                            <div class="mt-2 d-flex align-items-center gap-2">
                                <img id="add_masa_preview" src="" class="rounded border d-none" style="width: 96px; height: 64px; object-fit: cover;" alt="Masa Önizleme">
                                <button type="button" id="add_masa_remove_btn" class="btn btn-outline-danger btn-sm d-none" onclick="clearTableModalImage('add')">
                                    <i class="bi bi-x-circle me-1"></i> Fotoğrafı Kaldır
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                    <button type="submit" class="btn btn-primary">Kaydet</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Masa Düzenleme Modal -->
<div class="modal fade" id="editTableModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST" action="masalar.php" enctype="multipart/form-data">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="masa_id" id="edit_masa_id">
                <input type="hidden" name="remove_image" id="edit_masa_remove_image" value="0">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title fw-bold"><i class="bi bi-pencil-square text-warning me-2"></i> Masa Düzenle</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Masa Numarası</label>
                            <input type="number" name="masa_no" id="edit_masa_no" class="form-control" required min="1">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Kapasite (Kişi Sayısı)</label>
                            <input type="number" name="kapasite" id="edit_kapasite" class="form-control" required min="1">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Masa Durumu</label>
                            <select name="durum" id="edit_durum" class="form-select">
                                <option value="Boş">Boş (Müsait)</option>
                                <option value="Dolu">Dolu</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Masa Özellik Etiketleri</label>
                            <div class="d-flex flex-wrap gap-2">
                                <?php foreach ($presetTags as $tagLabel => $tagIcon): ?>
                                    <?php $cbId = 'edit_tag_' . md5($tagLabel); ?>
                                    <input type="checkbox" class="btn-check js-edit-table-tag" name="etiketler[]" id="<?= $cbId ?>" value="<?= htmlspecialchars($tagLabel) ?>">
                                    <label class="btn btn-outline-primary btn-sm rounded-pill" for="<?= $cbId ?>">
                                        <i class="bi <?= $tagIcon ?> me-1"></i><?= htmlspecialchars($tagLabel) ?>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Masa Fotoğrafı (JPG, PNG, WEBP - Maks. 3 MB)</label>
                            <input type="file" name="masa_gorsel" id="edit_masa_gorsel" class="form-control" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" onchange="previewTableFile(this, 'edit')">
                            <div class="mt-2 d-flex align-items-center gap-3">
                                <img id="edit_masa_preview" src="" class="rounded border d-none" style="width: 96px; height: 64px; object-fit: cover;" alt="Masa Önizleme">
                                <span id="edit_masa_no_img" class="badge bg-light text-muted border py-2 px-3">
                                    <i class="bi bi-card-text me-1"></i> Fotoğraf Yok
                                </span>
                                <button type="button" id="edit_masa_remove_btn" class="btn btn-outline-danger btn-sm d-none" onclick="clearTableModalImage('edit')">
                                    <i class="bi bi-x-circle me-1"></i> Fotoğrafı Kaldır
                                </button>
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
function setTablePreview(prefix, src) {
    const img = document.getElementById(prefix + '_masa_preview');
    const noImg = document.getElementById(prefix + '_masa_no_img');
    const remBtn = document.getElementById(prefix + '_masa_remove_btn');
    const hasSrc = Boolean(src && src.trim() !== '');
    if (img) {
        img.src = hasSrc ? src : '';
        img.classList.toggle('d-none', !hasSrc);
    }
    if (noImg) noImg.classList.toggle('d-none', hasSrc);
    if (remBtn) remBtn.classList.toggle('d-none', !hasSrc);
}

function previewTableFile(input, prefix) {
    if (input.files && input.files[0]) {
        const rm = document.getElementById(prefix + '_masa_remove_image');
        if (rm) rm.value = '0';
        const reader = new FileReader();
        reader.onload = function (e) {
            setTablePreview(prefix, e.target.result);
        };
        reader.readAsDataURL(input.files[0]);
    }
}

function clearTableModalImage(prefix) {
    const fileInp = document.getElementById(prefix + '_masa_gorsel');
    const rm = document.getElementById(prefix + '_masa_remove_image');
    if (fileInp) fileInp.value = '';
    if (rm) rm.value = '1';
    setTablePreview(prefix, '');
}

function openEditTable(m) {
    document.getElementById('edit_masa_id').value = m.MasaİD;
    document.getElementById('edit_masa_no').value = m.MasaNo;
    document.getElementById('edit_kapasite').value = m.Kapasite;
    document.getElementById('edit_durum').value = m.Durum;
    document.getElementById('edit_masa_gorsel').value = '';
    document.getElementById('edit_masa_remove_image').value = '0';

    const tags = String(m.OzellikEtiketleri || '').split(',').map(s => s.trim()).filter(Boolean);
    document.querySelectorAll('.js-edit-table-tag').forEach(cb => {
        cb.checked = tags.includes(cb.value);
    });

    const gorsel = String(m.MasaGorseli || '').trim();
    const previewSrc = gorsel ? (/^https?:\/\//i.test(gorsel) ? gorsel : '../' + gorsel.replace(/^\/+/, '')) : '';
    setTablePreview('edit', previewSrc);

    new bootstrap.Modal(document.getElementById('editTableModal')).show();
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
