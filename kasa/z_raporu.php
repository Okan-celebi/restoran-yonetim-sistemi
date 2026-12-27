<?php
/**
 * Gün Sonu Özeti (Z-Raporu) Yazdırma Sayfası
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/order_service.php';

requireAuth(['Kasa', 'Yönetici']);

$currentUser = currentUser();
$seciliTarih = trim($_GET['tarih'] ?? date('Y-m-d'));
$ozet = getDailyFinancialSummary($seciliTarih);
$seciliTarih = $ozet['tarih'];
$restoranAdi = trim(getSystemSetting('RestoranAdi', 'Restoran Sipariş & Yönetim')) ?: 'Restoran Sipariş & Yönetim';
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gün Sonu Özeti (Z-Raporu) - <?= htmlspecialchars($seciliTarih) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body { background: #f8fafc; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        .z-report-page {
            max-width: 860px;
            margin: 24px auto;
            background: #fff;
            border: 1px solid #dee2e6;
            border-radius: 12px;
            padding: 28px;
            box-shadow: 0 6px 20px rgba(0,0,0,0.06);
        }
        @media print {
            body { background: #fff !important; }
            .no-print { display: none !important; }
            .table-responsive { overflow: visible !important; }
            .z-report-page {
                margin: 0;
                max-width: 100%;
                border: none;
                box-shadow: none;
                padding: 8mm;
            }
        }
    </style>
</head>
<body>

<div class="container pt-3 no-print" style="max-width: 860px;">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 bg-white p-3 rounded-3 border shadow-sm">
        <form method="GET" action="z_raporu.php" class="d-flex align-items-center gap-2">
            <label for="tarihInput" class="small fw-bold text-muted mb-0">Rapor Tarihi:</label>
            <input type="date" id="tarihInput" name="tarih" class="form-control form-control-sm" value="<?= htmlspecialchars($seciliTarih) ?>">
            <button type="submit" class="btn btn-primary btn-sm">Göster</button>
        </form>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-dark btn-sm fw-bold px-3" onclick="window.print()">
                <i class="bi bi-printer me-1 text-warning"></i> Z-Raporunu Yazdır
            </button>
            <a href="index.php" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left me-1"></i> Kasaya Dön
            </a>
        </div>
    </div>
</div>

<div class="z-report-page">
    <div class="d-flex justify-content-between align-items-start border-bottom pb-3 mb-4">
        <div>
            <h3 class="fw-bold mb-1">GÜN SONU ÖZETİ (Z-RAPORU)</h3>
            <p class="text-muted mb-0 small"><?= htmlspecialchars($restoranAdi) ?></p>
        </div>
        <div class="text-end small">
            <div><strong>Rapor Tarihi:</strong> <?= date('d.m.Y', strtotime($seciliTarih)) ?></div>
            <div><strong>Oluşturma:</strong> <?= date('d.m.Y H:i:s') ?></div>
            <div><strong>Yetkili:</strong> <?= htmlspecialchars($currentUser['tam_ad']) ?> (<?= htmlspecialchars($currentUser['rol']) ?>)</div>
        </div>
    </div>

    <!-- Üst Özet Kutuları -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="p-3 border rounded-3 bg-light">
                <div class="small text-muted fw-semibold">NET CİRO</div>
                <div class="fs-4 fw-bold text-success"><?= number_format($ozet['netCiro'], 2, ',', '.') ?> ₺</div>
                <?php if ($ozet['toplamIndirim'] > 0): ?>
                    <small class="text-muted d-block">Brüt: <?= number_format($ozet['brutToplam'], 2, ',', '.') ?> ₺ | İnd: -<?= number_format($ozet['toplamIndirim'], 2, ',', '.') ?> ₺</small>
                <?php endif; ?>
                <?php if (($ozet['toplamKapora'] ?? 0) > 0): ?>
                    <small class="text-primary d-block">Kapora: <?= number_format($ozet['toplamKapora'], 2, ',', '.') ?> ₺ | Kasa: <?= number_format($ozet['toplamKasaTahsilat'], 2, ',', '.') ?> ₺</small>
                <?php endif; ?>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="p-3 border rounded-3 bg-light">
                <div class="small text-muted fw-semibold">KAPATILAN ADİSYON</div>
                <div class="fs-4 fw-bold text-primary"><?= $ozet['kapananAdet'] ?> Adet</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="p-3 border rounded-3 bg-light">
                <div class="small text-muted fw-semibold">ORTALAMA NET TUTAR</div>
                <div class="fs-4 fw-bold text-dark"><?= number_format($ozet['ortalamaNetTutar'], 2, ',', '.') ?> ₺</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="p-3 border rounded-3 bg-light">
                <div class="small text-muted fw-semibold">İPTAL ÖZETİ</div>
                <div class="fs-5 fw-bold text-danger"><?= $ozet['iptalAdet'] ?> Adet</div>
                <small class="text-muted"><?= number_format($ozet['iptalTutar'], 2, ',', '.') ?> ₺</small>
            </div>
        </div>
    </div>

    <!-- Ödeme Türü Dağılımı -->
    <div class="row g-4 mb-4">
        <div class="col-md-7">
            <h6 class="fw-bold border-bottom pb-2 mb-2">Ödeme Türü Dağılımı</h6>
            <div class="table-responsive">
            <table class="table table-sm table-bordered align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Ödeme Yöntemi</th>
                        <th class="text-center">Adisyon</th>
                        <th class="text-end">Net Tutar</th>
                        <th class="text-end">Pay (%)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($ozet['odemeDagilimi']) && ($ozet['toplamKapora'] ?? 0) <= 0): ?>
                        <tr><td colspan="4" class="text-center text-muted py-3">Seçili tarihte tahsilat kaydı bulunmuyor.</td></tr>
                    <?php else: ?>
                        <?php foreach ($ozet['odemeDagilimi'] as $od): ?>
                            <?php $pay = $ozet['netCiro'] > 0 ? ((float)$od['Tutar'] / $ozet['netCiro']) * 100 : 0; ?>
                            <tr>
                                <td class="fw-semibold"><?= htmlspecialchars($od['OdemeTuru']) ?></td>
                                <td class="text-center"><?= (int)$od['Adet'] ?></td>
                                <td class="text-end fw-bold"><?= number_format((float)$od['Tutar'], 2, ',', '.') ?> ₺</td>
                                <td class="text-end">%<?= number_format($pay, 1, ',', '.') ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (($ozet['toplamKapora'] ?? 0) > 0): ?>
                            <?php $kapPay = $ozet['netCiro'] > 0 ? ((float)$ozet['toplamKapora'] / $ozet['netCiro']) * 100 : 0; ?>
                            <tr class="table-info-subtle">
                                <td class="fw-semibold">Ön Ödeme / Kapora Mahsubu</td>
                                <td class="text-center">-</td>
                                <td class="text-end fw-bold"><?= number_format((float)$ozet['toplamKapora'], 2, ',', '.') ?> ₺</td>
                                <td class="text-end">%<?= number_format($kapPay, 1, ',', '.') ?></td>
                            </tr>
                        <?php endif; ?>
                    <?php endif; ?>
                </tbody>
            </table>
            </div>
        </div>

        <div class="col-md-5">
            <h6 class="fw-bold border-bottom pb-2 mb-2">Anlık Açık Masa Durumu</h6>
            <div class="p-3 border rounded-3">
                <div class="d-flex justify-content-between mb-2">
                    <span class="text-muted">Açık Adisyon Sayısı:</span>
                    <strong><?= $ozet['acikAdet'] ?> Masa</strong>
                </div>
                <div class="d-flex justify-content-between">
                    <span class="text-muted">Bekleyen Açık Tutar:</span>
                    <strong class="text-warning-emphasis"><?= number_format($ozet['acikTutar'], 2, ',', '.') ?> ₺</strong>
                </div>
            </div>
        </div>
    </div>

    <!-- Günün Kapatılan Adisyonları -->
    <h6 class="fw-bold border-bottom pb-2 mb-2">Seçili Tarihte Kapatılan Adisyonlar (<?= count($ozet['gununAdisyonlari']) ?>)</h6>
    <div class="table-responsive">
    <table class="table table-sm table-striped align-middle mb-0">
        <thead class="table-light">
            <tr>
                <th>Adisyon No</th>
                <th>Masa</th>
                <th>Saat</th>
                <th>Ödeme Türü</th>
                <th class="text-end">Ara Toplam</th>
                <th class="text-end">İndirim</th>
                <th class="text-end">Net Ciro</th>
                <th class="text-end">Kapora</th>
                <th class="text-end">Kasa Tahsilat</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($ozet['gununAdisyonlari'])): ?>
                <tr><td colspan="9" class="text-center text-muted py-3">Seçili tarihte kapatılmış adisyon bulunmuyor.</td></tr>
            <?php else: ?>
                <?php foreach ($ozet['gununAdisyonlari'] as $ga): ?>
                    <tr>
                        <td>#<?= (int)$ga['AdisyonİD'] ?></td>
                        <td>Masa <?= htmlspecialchars($ga['MasaNo']) ?></td>
                        <td><?= htmlspecialchars($ga['Saat']) ?></td>
                        <td><?= htmlspecialchars($ga['ÖdemeTürü'] ?? '-') ?></td>
                        <td class="text-end text-muted"><?= number_format((float)$ga['AraToplam'], 2, ',', '.') ?> ₺</td>
                        <td class="text-end text-danger"><?= (float)$ga['IndirimTutari'] > 0 ? '-' . number_format((float)$ga['IndirimTutari'], 2, ',', '.') . ' ₺' : '-' ?></td>
                        <td class="text-end fw-bold text-success"><?= number_format((float)($ga['SatisNetTutari'] ?? $ga['NetTutar']), 2, ',', '.') ?> ₺</td>
                        <td class="text-end text-primary"><?= (float)($ga['KaporaMahsup'] ?? 0) > 0 ? '-' . number_format((float)$ga['KaporaMahsup'], 2, ',', '.') . ' ₺' : '-' ?></td>
                        <td class="text-end fw-semibold"><?= number_format((float)$ga['NetTutar'], 2, ',', '.') ?> ₺</td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
    </div>
</div>

</body>
</html>
