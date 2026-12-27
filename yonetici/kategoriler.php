<?php
/**
 * Yönetici Kategori Yönetimi
 */

$pageTitle = 'Kategori Yönetimi | Yönetici Paneli';
$activePage = 'yonetici_kategoriler';
$rootPath = '../';

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/auth.php';

requireAuth(['Yönetici']);

$msg = '';
$error = '';

// KATEGORİ EKLEME
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    $ad = trim($_POST['kategori_adi'] ?? '');
    $sira = (int)($_POST['sira_no'] ?? 1);

    if (empty($ad)) {
        $error = 'Kategori adı boş bırakılamaz.';
    } else {
        $varMi = (int) dbColumn("SELECT COUNT(*) FROM [Kategoriler] WHERE LOWER([KategoriAdi]) = LOWER(?)", [$ad]);
        if ($varMi > 0) {
            $error = 'Bu isimde bir kategori zaten mevcuttur.';
        } else {
            $newId = getNextId('Kategoriler', 'KategoriİD');
            DB::execute("INSERT INTO [Kategoriler] ([KategoriİD], [KategoriAdi], [SiraNo]) VALUES (?, ?, ?)", [$newId, $ad, $sira]);
            $msg = "'{$ad}' kategorisi başarıyla eklendi.";
        }
    }
}

// KATEGORİ DÜZENLEME
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit') {
    $id = (int)($_POST['kategori_id'] ?? 0);
    $ad = trim($_POST['kategori_adi'] ?? '');
    $sira = (int)($_POST['sira_no'] ?? 1);

    if ($id <= 0 || empty($ad)) {
        $error = 'Geçersiz kategori bilgileri.';
    } else {
        $varMi = (int) dbColumn("SELECT COUNT(*) FROM [Kategoriler] WHERE LOWER([KategoriAdi]) = LOWER(?) AND [KategoriİD] <> ?", [$ad, $id]);
        if ($varMi > 0) {
            $error = 'Bu isimde başka bir kategori zaten mevcuttur.';
        } else {
            DB::execute("UPDATE [Kategoriler] SET [KategoriAdi] = ?, [SiraNo] = ? WHERE [KategoriİD] = ?", [$ad, $sira, $id]);
            $msg = "Kategori başarıyla güncellendi.";
        }
    }
}

// KATEGORİ SİLME
if (isset($_GET['delete'])) {
    $delId = (int)$_GET['delete'];
    // Bu kategoriye ait ürün var mı kontrol et
    $urunSayisi = (int) dbColumn("SELECT COUNT(*) FROM [Ürünler] WHERE [KategoriİD] = ?", [$delId]);
    if ($urunSayisi > 0) {
        $error = "Bu kategori altında {$urunSayisi} adet ürün bulunmaktadır. Önce ürünleri silmeli veya başka kategoriye taşımalısınız.";
    } else {
        DB::execute("DELETE FROM [Kategoriler] WHERE [KategoriİD] = ?", [$delId]);
        $msg = "Kategori başarıyla silindi.";
    }
}

// Kategorileri listele
$kategoriler = dbQuery("
    SELECT k.*, (SELECT COUNT(*) FROM [Ürünler] u WHERE u.[KategoriİD] = k.[KategoriİD]) AS [UrunSayisi]
    FROM [Kategoriler] k
    ORDER BY k.[SiraNo] ASC, k.[KategoriAdi] ASC
");

require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 pb-3 border-bottom gap-2">
        <div>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-1 small">
                    <li class="breadcrumb-item"><a href="index.php">Yönetici Paneli</a></li>
                    <li class="breadcrumb-item active">Kategoriler</li>
                </ol>
            </nav>
            <h2 class="fw-bold mb-0"><i class="bi bi-tags-fill text-warning me-2"></i> Kategori Yönetimi</h2>
        </div>
        <div class="d-flex gap-2">
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addCategoryModal">
                <i class="bi bi-plus-lg me-1"></i> Yeni Kategori Ekle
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
            <h5 class="mb-0 fw-bold">Mevcut Kategoriler (<?= count($kategoriler) ?>)</h5>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width: 80px;">Sıra</th>
                        <th style="width: 90px;">ID</th>
                        <th>Kategori Adı</th>
                        <th>Bağlı Ürün Sayısı</th>
                        <th style="width: 150px;" class="text-end">İşlemler</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($kategoriler)): ?>
                        <tr><td colspan="5" class="text-center py-4 text-muted">Kayıtlı kategori bulunamadı.</td></tr>
                    <?php else: ?>
                        <?php foreach ($kategoriler as $k): ?>
                            <tr>
                                <td class="fw-bold text-center">
                                    <span class="badge bg-secondary-subtle text-secondary border"><?= $k['SiraNo'] ?></span>
                                </td>
                                <td class="text-muted">#<?= $k['KategoriİD'] ?></td>
                                <td class="fw-semibold text-dark fs-6"><?= htmlspecialchars($k['KategoriAdi']) ?></td>
                                <td>
                                    <span class="badge bg-info-subtle text-info border border-info-subtle">
                                        <?= $k['UrunSayisi'] ?> Ürün
                                    </span>
                                </td>
                                <td class="text-end">
                                    <button type="button" class="btn btn-sm btn-outline-primary me-1 js-edit-cat-btn"
                                            data-id="<?= (int)$k['KategoriİD'] ?>"
                                            data-name="<?= htmlspecialchars((string)$k['KategoriAdi'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-sira="<?= (int)$k['SiraNo'] ?>">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <a href="kategoriler.php?delete=<?= $k['KategoriİD'] ?>" 
                                       class="btn btn-sm btn-outline-danger" 
                                       onclick="return confirm('Bu kategoriyi silmek istediğinizden emin misiniz?')">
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

<!-- Yeni Kategori Modal -->
<div class="modal fade" id="addCategoryModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="kategoriler.php">
                <input type="hidden" name="action" value="add">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Yeni Kategori Ekle</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Kategori Adı</label>
                        <input type="text" name="kategori_adi" class="form-control" required placeholder="Örn: Sıcak İçecekler">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Menü Listeleme Sıra No</label>
                        <input type="number" name="sira_no" class="form-control" value="<?= count($kategoriler) + 1 ?>" required min="1">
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

<!-- Kategori Düzenle Modal -->
<div class="modal fade" id="editCategoryModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="kategoriler.php">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="kategori_id" id="edit_kategori_id">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Kategori Düzenle</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Kategori Adı</label>
                        <input type="text" name="kategori_adi" id="edit_kategori_adi" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Sıra No</label>
                        <input type="number" name="sira_no" id="edit_sira_no" class="form-control" required min="1">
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
function openEditCategory(id, name, sira) {
    document.getElementById('edit_kategori_id').value = id;
    document.getElementById('edit_kategori_adi').value = name;
    document.getElementById('edit_sira_no').value = sira;
    new bootstrap.Modal(document.getElementById('editCategoryModal')).show();
}

document.addEventListener('click', function (e) {
    const btn = e.target.closest('.js-edit-cat-btn');
    if (!btn) return;
    openEditCategory(btn.dataset.id, btn.dataset.name || '', btn.dataset.sira || '1');
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
