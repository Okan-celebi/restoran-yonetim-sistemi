<?php
/**
 * Termal Adisyon Fişi Yazdırma (80mm Format)
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/order_service.php';

requireAuth(['Kasa', 'Yönetici', 'Garson']);

$adisyonId = (int)($_GET['id'] ?? 0);
$receipt = getBillReceiptData($adisyonId);
$adisyon = $receipt['adisyon'] ?? null;
$kalemler = $receipt['kalemler'] ?? [];
$restoranAdi = trim(getSystemSetting('RestoranAdi', 'Restoran Sipariş & Yönetim')) ?: 'Restoran Sipariş & Yönetim';
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Adisyon Fişi #<?= $adisyonId ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body {
            background: #f1f5f9;
            font-family: 'Courier New', Courier, monospace;
        }
        .receipt-sheet {
            width: 100%;
            max-width: 320px;
            margin: 24px auto;
            background: #fff;
            padding: 18px 16px;
            border: 1px dashed #cbd5e1;
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.08);
            color: #000;
            font-size: 13px;
        }
        .receipt-divider {
            border-top: 1px dashed #334155;
            margin: 10px 0;
        }
        @media print {
            body {
                background: #fff !important;
                margin: 0;
            }
            .no-print {
                display: none !important;
            }
            .receipt-sheet {
                margin: 0 auto;
                border: none;
                box-shadow: none;
                width: 80mm;
                max-width: 80mm;
                padding: 4mm;
            }
        }
    </style>
</head>
<body>

<div class="container text-center pt-3 no-print">
    <div class="d-inline-flex gap-2">
        <button type="button" class="btn btn-dark btn-sm fw-bold px-3" onclick="window.print()">
            <i class="bi bi-printer me-1 text-warning"></i> Adisyonu Yazdır
        </button>
        <a href="index.php" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Kasaya Dön
        </a>
    </div>
</div>

<?php if (!$adisyon): ?>
    <div class="receipt-sheet text-center py-5">
        <p class="fw-bold mb-1">Adisyon Bulunamadı</p>
        <small>Geçersiz adisyon numarası (#<?= $adisyonId ?>).</small>
    </div>
<?php else: ?>
    <?php
        $araToplam = $receipt['araToplam'];
        $indirimTutari = $receipt['indirimTutari'];
        $satisNetTutari = $receipt['satisNetTutari'];
        $kaporaTutari = (float)($receipt['kaporaTutari'] ?? 0);
        $kaporaMahsup = (float)($receipt['kaporaMahsup'] ?? 0);
        $odenecekKalan = (float)($receipt['odenecekKalanTutar'] ?? $receipt['netTutar']);
        $kdvHaric = $receipt['kdvHaric'];
        $kdvTutar = $receipt['kdvTutari'];
        $tarihKaynak = $adisyon['KapanışZamanı'] ?: $adisyon['BaşlangıçZamanı'];
    ?>
    <div class="receipt-sheet">
        <div class="text-center mb-2">
            <div class="fw-bold fs-6"><?= htmlspecialchars(mb_strtoupper($restoranAdi, 'UTF-8')) ?></div>
            <div class="small">ADİSYON / HESAP FİŞİ</div>
        </div>

        <div class="receipt-divider"></div>

        <div class="d-flex justify-content-between">
            <span>Adisyon No:</span>
            <strong>#<?= (int)$adisyon['AdisyonİD'] ?></strong>
        </div>
        <div class="d-flex justify-content-between">
            <span>Masa:</span>
            <strong>Masa <?= htmlspecialchars($adisyon['MasaNo']) ?></strong>
        </div>
        <div class="d-flex justify-content-between">
            <span>Tarih / Saat:</span>
            <span><?= date('d.m.Y H:i', strtotime($tarihKaynak)) ?></span>
        </div>
        <div class="d-flex justify-content-between">
            <span>Personel:</span>
            <span><?= htmlspecialchars($adisyon['PersonelAd'] ?? '-') ?></span>
        </div>
        <div class="d-flex justify-content-between">
            <span>Durum:</span>
            <span><?= htmlspecialchars($adisyon['Durum']) ?> (<?= htmlspecialchars($adisyon['ÖdemeTürü'] ?? '-') ?>)</span>
        </div>

        <div class="receipt-divider"></div>

        <table class="w-100" style="border-collapse: collapse;">
            <thead>
                <tr style="border-bottom: 1px solid #94a3b8;">
                    <th class="text-start pb-1">Ürün</th>
                    <th class="text-center pb-1">Ad</th>
                    <th class="text-end pb-1">Tutar</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($kalemler)): ?>
                    <tr><td colspan="3" class="text-center py-2">Kalem bulunmuyor.</td></tr>
                <?php else: ?>
                    <?php foreach ($kalemler as $k): ?>
                        <?php $isIkram = (($k['IptalSebebi'] ?? '') === 'İkram'); ?>
                        <tr>
                            <td class="py-1 pe-1">
                                <?= htmlspecialchars($k['ÜrünAdı']) ?>
                                <?= $isIkram ? '<small>(İkram)</small>' : '' ?>
                            </td>
                            <td class="text-center py-1"><?= (int)$k['Adet'] ?></td>
                            <td class="text-end py-1 text-nowrap"><?= number_format((float)$k['KalemTutar'], 2, ',', '.') ?> ₺</td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <div class="receipt-divider"></div>

        <div class="d-flex justify-content-between small">
            <span>Ara Toplam:</span>
            <span><?= number_format($araToplam, 2, ',', '.') ?> ₺</span>
        </div>
        <?php if ($indirimTutari > 0): ?>
            <div class="d-flex justify-content-between small">
                <span>İndirim:</span>
                <span>-<?= number_format($indirimTutari, 2, ',', '.') ?> ₺</span>
            </div>
        <?php endif; ?>
        <div class="d-flex justify-content-between small fw-bold">
            <span>Net Satış Tutarı:</span>
            <span><?= number_format($satisNetTutari, 2, ',', '.') ?> ₺</span>
        </div>
        <div class="d-flex justify-content-between small">
            <span>KDV Hariç Tutar:</span>
            <span><?= number_format($kdvHaric, 2, ',', '.') ?> ₺</span>
        </div>
        <div class="d-flex justify-content-between small">
            <span>KDV (%10 Dahil):</span>
            <span><?= number_format($kdvTutar, 2, ',', '.') ?> ₺</span>
        </div>
        <?php if ($kaporaTutari > 0 || $kaporaMahsup > 0): ?>
            <div class="d-flex justify-content-between small">
                <span>Ödenen Kapora:</span>
                <span>-<?= number_format($kaporaMahsup, 2, ',', '.') ?> ₺</span>
            </div>
        <?php endif; ?>
        <div class="d-flex justify-content-between fw-bold fs-6 mt-2 pt-1 border-top border-dark">
            <span>KASADA ÖDENECEK KALAN:</span>
            <span><?= number_format($odenecekKalan, 2, ',', '.') ?> ₺</span>
        </div>

        <div class="receipt-divider"></div>

        <div class="text-center small mt-2">
            <div>Bizi tercih ettiğiniz için teşekkür ederiz!</div>
            <div class="text-muted">Mali değeri yoktur - Bilgi fişidir.</div>
        </div>
    </div>
<?php endif; ?>

</body>
</html>
