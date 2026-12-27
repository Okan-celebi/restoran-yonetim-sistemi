<?php
/**
 * Yönetici - Tek Merkezli İşletme Profili ve Sistem Ayarları
 */

$pageTitle = 'İşletme Ayarları | Yönetici Paneli';
$activePage = 'yonetici_ayarlar';
$rootPath = '../';

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/auth.php';

requireAuth(['Yönetici']);

$msg = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_settings') {
    $restoranAdi = trim($_POST['restoran_adi'] ?? '');
    $slogan = trim($_POST['slogan'] ?? '');
    $wifiAdi = trim($_POST['wifi_adi'] ?? '');
    $wifiSifresi = trim($_POST['wifi_sifresi'] ?? '');
    $acilisSaati = trim($_POST['acilis_saati'] ?? '09:00');
    $kapanisSaati = trim($_POST['kapanis_saati'] ?? '23:00');
    $varsayilanKaporaRaw = str_replace(',', '.', trim($_POST['varsayilan_kapora'] ?? '100'));
    $varsayilanKapora = max(0, (float)$varsayilanKaporaRaw);

    if ($restoranAdi === '') {
        $error = 'Restoran Adı boş bırakılamaz.';
    } elseif (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $acilisSaati) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $kapanisSaati)) {
        $error = 'Açılış ve kapanış saatleri geçerli SS:DD (00:00 - 23:59) formatında olmalıdır.';
    } else {
        [$ah, $am] = array_map('intval', explode(':', $acilisSaati));
        [$kh, $km] = array_map('intval', explode(':', $kapanisSaati));
        if (($kh * 60 + $km) <= ($ah * 60 + $am)) {
            $error = 'Kapanış saati, açılış saatinden sonra olmalıdır.';
        }
    }
    if ($error === '') {
        $ok = true;
        $ok = $ok && setSystemSetting('RestoranAdi', mb_substr($restoranAdi, 0, 150, 'UTF-8'), 'İşletme / Restoran Adı');
        $ok = $ok && setSystemSetting('Slogan', mb_substr($slogan, 0, 250, 'UTF-8'), 'İşletme Sloganı');
        $ok = $ok && setSystemSetting('WifiAdi', mb_substr($wifiAdi, 0, 100, 'UTF-8'), 'Misafir Wi-Fi Ağ Adı (SSID)');
        $ok = $ok && setSystemSetting('WifiSifresi', mb_substr($wifiSifresi, 0, 100, 'UTF-8'), 'Misafir Wi-Fi Şifresi');
        $ok = $ok && setSystemSetting('AcilisSaati', $acilisSaati, 'Günlük Açılış Saati');
        $ok = $ok && setSystemSetting('KapanisSaati', $kapanisSaati, 'Günlük Kapanış Saati');
        $kaporaStr = (floor($varsayilanKapora) == $varsayilanKapora) ? (string)(int)$varsayilanKapora : number_format($varsayilanKapora, 2, '.', '');
        $ok = $ok && setSystemSetting('VarsayilanKapora', $kaporaStr, 'Varsayılan Rezervasyon Kapora Tutarı (TL)');

        if ($ok) {
            $msg = 'İşletme ayarları kaydedildi ve sistem genelinde (üst bar, alt bilgi, fişler ve menü) güncellendi.';
        } else {
            $error = 'Ayarlar kaydedilirken veritabanı hatası oluştu.';
        }
    }
}

$ayarlar = [
    'RestoranAdi'      => getSystemSetting('RestoranAdi', 'Restoran Sipariş & Yönetim'),
    'Slogan'           => getSystemSetting('Slogan', 'Geleneksel lezzetler, hızlı ve modern servis'),
    'WifiAdi'          => getSystemSetting('WifiAdi', 'Restoran_Misafir'),
    'WifiSifresi'      => getSystemSetting('WifiSifresi', 'AfiyetOlsun2026'),
    'AcilisSaati'      => getSystemSetting('AcilisSaati', '09:00'),
    'KapanisSaati'     => getSystemSetting('KapanisSaati', '23:00'),
    'VarsayilanKapora' => getSystemSetting('VarsayilanKapora', '100'),
];

require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 pb-3 border-bottom gap-2">
        <div>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-1 small">
                    <li class="breadcrumb-item"><a href="index.php">Yönetici Paneli</a></li>
                    <li class="breadcrumb-item active">İşletme Ayarları</li>
                </ol>
            </nav>
            <h2 class="fw-bold mb-0"><i class="bi bi-sliders text-primary me-2"></i> İşletme Profili &amp; Sistem Ayarları</h2>
        </div>
        <a href="index.php" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Panele Dön
        </a>
    </div>

    <?php if (!empty($msg)): ?>
        <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i> <?= htmlspecialchars($msg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i> <?= htmlspecialchars($error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <!-- SOL SÜTUN: AYAR FORMU -->
        <div class="col-lg-8">
            <div class="card shadow-sm">
                <div class="card-header bg-white py-3">
                    <h5 class="mb-0 fw-bold"><i class="bi bi-building-gear text-primary me-2"></i> Genel İşletme Bilgileri</h5>
                </div>
                <div class="card-body p-4">
                    <form method="POST" action="ayarlar.php">
                        <input type="hidden" name="action" value="save_settings">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="restoran_adi" class="form-label fw-semibold">Restoran Adı <span class="text-danger">*</span></label>
                                <input type="text" id="restoran_adi" name="restoran_adi" class="form-control" maxlength="150" required
                                       value="<?= htmlspecialchars($ayarlar['RestoranAdi']) ?>" oninput="syncPreview()">
                                <small class="text-muted">Üst menü, alt bilgi, adisyon fişi ve Z-raporunda görünür.</small>
                            </div>
                            <div class="col-md-6">
                                <label for="slogan" class="form-label fw-semibold">İşletme Sloganı</label>
                                <input type="text" id="slogan" name="slogan" class="form-control" maxlength="250"
                                       value="<?= htmlspecialchars($ayarlar['Slogan']) ?>" oninput="syncPreview()">
                            </div>

                            <div class="col-md-6">
                                <label for="wifi_adi" class="form-label fw-semibold"><i class="bi bi-wifi text-success me-1"></i> Misafir Wi-Fi Adı</label>
                                <input type="text" id="wifi_adi" name="wifi_adi" class="form-control" maxlength="100"
                                       value="<?= htmlspecialchars($ayarlar['WifiAdi']) ?>" oninput="syncPreview()">
                            </div>
                            <div class="col-md-6">
                                <label for="wifi_sifresi" class="form-label fw-semibold"><i class="bi bi-key text-warning me-1"></i> Misafir Wi-Fi Şifresi</label>
                                <div class="input-group">
                                    <input type="password" id="wifi_sifresi" name="wifi_sifresi" class="form-control" maxlength="100"
                                           value="<?= htmlspecialchars($ayarlar['WifiSifresi']) ?>" oninput="syncPreview()">
                                    <button class="btn btn-outline-secondary" type="button" onclick="toggleWifiPass()" title="Göster / Gizle">
                                        <i class="bi bi-eye" id="wifiEyeIcon"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="col-md-4">
                                <label for="acilis_saati" class="form-label fw-semibold"><i class="bi bi-sunrise text-warning me-1"></i> Açılış Saati</label>
                                <input type="time" id="acilis_saati" name="acilis_saati" class="form-control" required
                                       value="<?= htmlspecialchars($ayarlar['AcilisSaati']) ?>" oninput="syncPreview()">
                            </div>
                            <div class="col-md-4">
                                <label for="kapanis_saati" class="form-label fw-semibold"><i class="bi bi-moon-stars text-primary me-1"></i> Kapanış Saati</label>
                                <input type="time" id="kapanis_saati" name="kapanis_saati" class="form-control" required
                                       value="<?= htmlspecialchars($ayarlar['KapanisSaati']) ?>" oninput="syncPreview()">
                            </div>
                            <div class="col-md-4">
                                <label for="varsayilan_kapora" class="form-label fw-semibold"><i class="bi bi-cash-coin text-success me-1"></i> Varsayılan Kapora (₺)</label>
                                <input type="number" id="varsayilan_kapora" name="varsayilan_kapora" class="form-control" min="0" step="1" required
                                       value="<?= htmlspecialchars($ayarlar['VarsayilanKapora']) ?>" oninput="syncPreview()">
                            </div>
                        </div>

                        <div class="mt-4 pt-3 border-top d-flex justify-content-end gap-2">
                            <button type="submit" class="btn btn-primary fw-bold px-4">
                                <i class="bi bi-check2-circle me-1"></i> Ayarları Kaydet
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- SAĞ SÜTUN: CANLI ÖNİZLEME -->
        <div class="col-lg-4">
            <div class="card shadow-sm border-primary">
                <div class="card-header bg-dark text-white py-3">
                    <h6 class="mb-0 fw-bold"><i class="bi bi-eye text-warning me-2"></i> Canlı İşletme Profili Önizleme</h6>
                </div>
                <div class="card-body p-4">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <i class="bi bi-cup-hot-fill text-warning fs-3"></i>
                        <h5 class="fw-bold mb-0 text-dark" id="prev_name"><?= htmlspecialchars($ayarlar['RestoranAdi']) ?></h5>
                    </div>
                    <p class="text-muted small mb-3" id="prev_slogan"><?= htmlspecialchars($ayarlar['Slogan']) ?></p>

                    <div class="list-group list-group-flush small border-top pt-2">
                        <div class="list-group-item px-0 d-flex justify-content-between">
                            <span class="text-muted"><i class="bi bi-clock me-1"></i> Çalışma Saatleri</span>
                            <strong id="prev_hours"><?= htmlspecialchars($ayarlar['AcilisSaati']) ?> - <?= htmlspecialchars($ayarlar['KapanisSaati']) ?></strong>
                        </div>
                        <div class="list-group-item px-0 d-flex justify-content-between">
                            <span class="text-muted"><i class="bi bi-wifi me-1"></i> Misafir Wi-Fi</span>
                            <strong id="prev_wifi"><?= htmlspecialchars($ayarlar['WifiAdi']) ?></strong>
                        </div>
                        <div class="list-group-item px-0 d-flex justify-content-between">
                            <span class="text-muted"><i class="bi bi-key me-1"></i> Wi-Fi Şifresi</span>
                            <code id="prev_wifi_pass"><?= htmlspecialchars($ayarlar['WifiSifresi']) ?></code>
                        </div>
                        <div class="list-group-item px-0 d-flex justify-content-between">
                            <span class="text-muted"><i class="bi bi-cash-coin me-1"></i> Varsayılan Kapora</span>
                            <strong class="text-success" id="prev_kapora"><?= htmlspecialchars($ayarlar['VarsayilanKapora']) ?> ₺</strong>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function toggleWifiPass() {
    const inp = document.getElementById('wifi_sifresi');
    const icon = document.getElementById('wifiEyeIcon');
    if (!inp) return;
    const isPass = inp.type === 'password';
    inp.type = isPass ? 'text' : 'password';
    if (icon) {
        icon.className = isPass ? 'bi bi-eye-slash' : 'bi bi-eye';
    }
}

function syncPreview() {
    document.getElementById('prev_name').textContent = document.getElementById('restoran_adi').value || 'Restoran';
    document.getElementById('prev_slogan').textContent = document.getElementById('slogan').value || '';
    document.getElementById('prev_hours').textContent = (document.getElementById('acilis_saati').value || '09:00') + ' - ' + (document.getElementById('kapanis_saati').value || '23:00');
    document.getElementById('prev_wifi').textContent = document.getElementById('wifi_adi').value || '-';
    document.getElementById('prev_wifi_pass').textContent = document.getElementById('wifi_sifresi').value || '-';
    document.getElementById('prev_kapora').textContent = (document.getElementById('varsayilan_kapora').value || '0') + ' ₺';
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
