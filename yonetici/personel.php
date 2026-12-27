<?php
/**
 * Yönetici Personel (Kullanıcılar) Yönetimi
 */

$pageTitle = 'Personel Yönetimi | Yönetici Paneli';
$activePage = 'yonetici_personel';
$rootPath = '../';

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/auth.php';

requireAuth(['Yönetici']);

$currentUser = currentUser();
$msg = '';
$error = '';
$hasUsernameCol = ((int) dbColumn("SELECT CASE WHEN COL_LENGTH('dbo.Kullanıcılar', 'KullaniciAdi') IS NOT NULL THEN 1 ELSE 0 END") === 1);

// PERSONEL EKLEME
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    $kullaniciAdi = trim($_POST['kullanici_adi'] ?? '');
    $ad = trim($_POST['ad'] ?? '');
    $soyad = trim($_POST['soyad'] ?? '');
    $sifre = trim($_POST['sifre'] ?? '');
    $rol = trim($_POST['rol'] ?? 'Garson');

    if (empty($ad) || empty($soyad) || empty($sifre) || empty($rol)) {
        $error = 'Tüm alanların doldurulması zorunludur.';
    } elseif (!in_array($rol, ['Yönetici', 'Garson', 'Mutfak', 'Kasa'])) {
        $error = 'Geçersiz personel rolü.';
    } elseif ($hasUsernameCol && $kullaniciAdi !== '' && (int) dbColumn("SELECT COUNT(*) FROM [Kullanıcılar] WHERE [KullaniciAdi] = ?", [$kullaniciAdi]) > 0) {
        $error = 'Bu kullanıcı adı başka bir personel tarafından kullanılıyor.';
    } else {
        // KullanıcıİD IDENTITY olduğu için INSERT sorgusuna dahil edilmez
        if ($hasUsernameCol) {
            DB::execute("
                INSERT INTO [Kullanıcılar] ([KullaniciAdi], [Ad], [Soyad], [Şifre], [Rol]) 
                VALUES (?, ?, ?, ?, ?)
            ", [$kullaniciAdi !== '' ? $kullaniciAdi : null, $ad, $soyad, $sifre, $rol]);
        } else {
            DB::execute("
                INSERT INTO [Kullanıcılar] ([Ad], [Soyad], [Şifre], [Rol]) 
                VALUES (?, ?, ?, ?)
            ", [$ad, $soyad, $sifre, $rol]);
        }
        $msg = "{$ad} {$soyad} ({$rol}) başarıyla sisteme kaydedildi.";
    }
}

// PERSONEL DÜZENLEME
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit') {
    $id = (int)($_POST['kullanici_id'] ?? 0);
    $kullaniciAdi = trim($_POST['kullanici_adi'] ?? '');
    $ad = trim($_POST['ad'] ?? '');
    $soyad = trim($_POST['soyad'] ?? '');
    $sifre = trim($_POST['sifre'] ?? '');
    $rol = trim($_POST['rol'] ?? 'Garson');

    if ($id <= 0 || empty($ad) || empty($soyad) || empty($rol)) {
        $error = 'Geçersiz kullanıcı bilgileri.';
    } elseif (!in_array($rol, ['Yönetici', 'Garson', 'Mutfak', 'Kasa'])) {
        $error = 'Geçersiz rol seçimi.';
    } elseif ($hasUsernameCol && $kullaniciAdi !== '' && (int) dbColumn("SELECT COUNT(*) FROM [Kullanıcılar] WHERE [KullaniciAdi] = ? AND [KullanıcıİD] <> ?", [$kullaniciAdi, $id]) > 0) {
        $error = 'Bu kullanıcı adı başka bir personel tarafından kullanılıyor.';
    } else {
        if ($hasUsernameCol) {
            $uAdiVal = $kullaniciAdi !== '' ? $kullaniciAdi : null;
            if (!empty($sifre)) {
                DB::execute("
                    UPDATE [Kullanıcılar] 
                    SET [KullaniciAdi] = ?, [Ad] = ?, [Soyad] = ?, [Şifre] = ?, [Rol] = ? 
                    WHERE [KullanıcıİD] = ?
                ", [$uAdiVal, $ad, $soyad, $sifre, $rol, $id]);
            } else {
                DB::execute("
                    UPDATE [Kullanıcılar] 
                    SET [KullaniciAdi] = ?, [Ad] = ?, [Soyad] = ?, [Rol] = ? 
                    WHERE [KullanıcıİD] = ?
                ", [$uAdiVal, $ad, $soyad, $rol, $id]);
            }
        } else {
            if (!empty($sifre)) {
                DB::execute("
                    UPDATE [Kullanıcılar] 
                    SET [Ad] = ?, [Soyad] = ?, [Şifre] = ?, [Rol] = ? 
                    WHERE [KullanıcıİD] = ?
                ", [$ad, $soyad, $sifre, $rol, $id]);
            } else {
                DB::execute("
                    UPDATE [Kullanıcılar] 
                    SET [Ad] = ?, [Soyad] = ?, [Rol] = ? 
                    WHERE [KullanıcıİD] = ?
                ", [$ad, $soyad, $rol, $id]);
            }
        }
        $msg = "Personel bilgileri başarıyla güncellendi.";
    }
}

// PERSONEL SİLME
if (isset($_GET['delete'])) {
    $delId = (int)$_GET['delete'];
    if ($delId === (int)$currentUser['id']) {
        $error = 'Kendi aktif yönetici hesabınızı silemezsiniz!';
    } else {
        // Kullanıcıya ait adisyon var mı?
        $adisyonSayisi = (int) dbColumn("SELECT COUNT(*) FROM [Adisyonlar] WHERE [KullanıcıİD] = ?", [$delId]);
        if ($adisyonSayisi > 0) {
            $error = "Bu personele ait geçmiş adisyon kayıtları ({$adisyonSayisi} adet) bulunduğu için silinemez.";
        } else {
            DB::execute("DELETE FROM [Kullanıcılar] WHERE [KullanıcıİD] = ?", [$delId]);
            $msg = "Personel başarıyla sistemden silindi.";
        }
    }
}

// Personelleri listele
$personeller = dbQuery("SELECT * FROM [Kullanıcılar] ORDER BY [Rol] ASC, [Ad] ASC");

require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 pb-3 border-bottom gap-2">
        <div>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-1 small">
                    <li class="breadcrumb-item"><a href="index.php">Yönetici Paneli</a></li>
                    <li class="breadcrumb-item active">Personel</li>
                </ol>
            </nav>
            <h2 class="fw-bold mb-0"><i class="bi bi-people-fill text-danger me-2"></i> Personel (Kullanıcılar) Yönetimi</h2>
        </div>
        <div class="d-flex gap-2">
            <button class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#addUserModal">
                <i class="bi bi-person-plus-fill me-1"></i> Yeni Personel Ekle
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
            <h5 class="mb-0 fw-bold">Sistem Kullanıcıları (<?= count($personeller) ?>)</h5>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width: 80px;">ID</th>
                        <th>Kullanıcı Adı</th>
                        <th>Ad Soyad</th>
                        <th>Rol</th>
                        <th>Şifre</th>
                        <th style="width: 150px;" class="text-end">İşlemler</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($personeller)): ?>
                        <tr><td colspan="6" class="text-center py-4 text-muted">Kayıtlı personel bulunamadı.</td></tr>
                    <?php else: ?>
                        <?php foreach ($personeller as $p): ?>
                            <?php 
                                $badgeClass = match($p['Rol']) {
                                    'Yönetici' => 'bg-danger',
                                    'Garson'   => 'bg-primary',
                                    'Mutfak'   => 'bg-warning text-dark',
                                    'Kasa'     => 'bg-success',
                                    default    => 'bg-secondary'
                                };
                            ?>
                            <tr>
                                <td class="text-muted">#<?= $p['KullanıcıİD'] ?></td>
                                <td>
                                    <?php if (!empty($p['KullaniciAdi'])): ?>
                                        <code class="px-2 py-1 bg-light border rounded text-dark"><?= htmlspecialchars($p['KullaniciAdi']) ?></code>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="fw-bold fs-6">
                                    <?= htmlspecialchars($p['Ad'] . ' ' . $p['Soyad']) ?>
                                    <?php if ((int)$p['KullanıcıİD'] === (int)$currentUser['id']): ?>
                                        <span class="badge bg-secondary-subtle text-secondary border ms-1">Siz</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge <?= $badgeClass ?> px-3 py-1"><?= htmlspecialchars($p['Rol']) ?></span>
                                </td>
                                <td>
                                    <span class="text-muted font-monospace small">••••••</span>
                                </td>
                                <td class="text-end">
                                    <button type="button" class="btn btn-sm btn-outline-primary me-1 js-edit-user-btn"
                                            data-id="<?= (int)$p['KullanıcıİD'] ?>"
                                            data-kullanici-adi="<?= htmlspecialchars((string)($p['KullaniciAdi'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                            data-ad="<?= htmlspecialchars((string)$p['Ad'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-soyad="<?= htmlspecialchars((string)$p['Soyad'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-rol="<?= htmlspecialchars((string)$p['Rol'], ENT_QUOTES, 'UTF-8') ?>">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <?php if ((int)$p['KullanıcıİD'] !== (int)$currentUser['id']): ?>
                                        <a href="personel.php?delete=<?= $p['KullanıcıİD'] ?>" 
                                           class="btn btn-sm btn-outline-danger" 
                                           onclick="return confirm('<?= htmlspecialchars($p['Ad'] . ' ' . $p['Soyad']) ?> sistemden silinsin mi?')">
                                            <i class="bi bi-trash"></i>
                                        </a>
                                    <?php else: ?>
                                        <button class="btn btn-sm btn-outline-secondary" disabled title="Kendinizi silemezsiniz">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Yeni Personel Modal -->
<div class="modal fade" id="addUserModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="personel.php">
                <input type="hidden" name="action" value="add">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Yeni Personel Ekle</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Kullanıcı Adı <small class="text-muted fw-normal">(Opsiyonel, giriş için)</small></label>
                        <input type="text" name="kullanici_adi" class="form-control" placeholder="Örn: garson2">
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label fw-semibold">Ad</label>
                            <input type="text" name="ad" class="form-control" required placeholder="Örn: Burak">
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold">Soyad</label>
                            <input type="text" name="soyad" class="form-control" required placeholder="Örn: Kaya">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Giriş Şifresi</label>
                        <input type="password" name="sifre" class="form-control" required placeholder="Giriş şifresi belirleyin">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Sistem Rolü</label>
                        <select name="rol" class="form-select" required>
                            <option value="Garson" selected>Garson (Servis & Sipariş)</option>
                            <option value="Yönetici">Yönetici (Tüm Yetkiler)</option>
                            <option value="Mutfak">Mutfak (Hazırlık Paneli)</option>
                            <option value="Kasa">Kasa (Tahsilat & Adisyon)</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                    <button type="submit" class="btn btn-danger">Kaydet</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Personel Düzenleme Modal -->
<div class="modal fade" id="editUserModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="personel.php">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="kullanici_id" id="edit_kullanici_id">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Personel Bilgilerini Düzenle</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Kullanıcı Adı</label>
                        <input type="text" name="kullanici_adi" id="edit_kullanici_adi" class="form-control" placeholder="Kullanıcı adı giriniz">
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label fw-semibold">Ad</label>
                            <input type="text" name="ad" id="edit_ad" class="form-control" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold">Soyad</label>
                            <input type="text" name="soyad" id="edit_soyad" class="form-control" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Yeni Şifre <small class="text-muted fw-normal">(Değiştirmeyecekseniz boş bırakın)</small></label>
                        <input type="password" name="sifre" class="form-control" placeholder="Mevcut şifreyi korumak için boş bırakın">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Sistem Rolü</label>
                        <select name="rol" id="edit_rol" class="form-select" required>
                            <option value="Garson">Garson (Servis & Sipariş)</option>
                            <option value="Yönetici">Yönetici (Tüm Yetkiler)</option>
                            <option value="Mutfak">Mutfak (Hazırlık Paneli)</option>
                            <option value="Kasa">Kasa (Tahsilat & Adisyon)</option>
                        </select>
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
function openEditUser(id, kullaniciAdi, ad, soyad, rol) {
    document.getElementById('edit_kullanici_id').value = id;
    document.getElementById('edit_kullanici_adi').value = kullaniciAdi;
    document.getElementById('edit_ad').value = ad;
    document.getElementById('edit_soyad').value = soyad;
    document.getElementById('edit_rol').value = rol;
    new bootstrap.Modal(document.getElementById('editUserModal')).show();
}

document.addEventListener('click', function (e) {
    const btn = e.target.closest('.js-edit-user-btn');
    if (!btn) return;
    openEditUser(
        btn.dataset.id,
        btn.dataset.kullaniciAdi || '',
        btn.dataset.ad || '',
        btn.dataset.soyad || '',
        btn.dataset.rol || 'Garson'
    );
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
