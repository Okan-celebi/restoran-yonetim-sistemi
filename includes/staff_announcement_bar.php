<?php
/**
 * Personel Panelleri İçin Tek Satırlık Ekip Duyuru / Hızlı Not Modülü
 */
$aktifDuyuru = dbFetch("
    SELECT TOP 1 [DuyuruİD], [Mesaj], [GonderenAd], [GonderenRol], CONVERT(VARCHAR(8), [OlusturmaZamani], 108) AS [Saat]
    FROM [EkipDuyurulari]
    WHERE [AktifMi] = 1
    ORDER BY [DuyuruİD] DESC
");
?>
<div class="card shadow-sm border-0 bg-dark text-white mb-4">
    <div class="card-body py-2 px-3">
        <div class="row align-items-center g-2">
            <div class="col-lg-7 d-flex align-items-center gap-2 flex-wrap">
                <span class="badge bg-success-subtle text-success border border-success d-inline-flex align-items-center gap-1" title="5 saniyede bir otomatik güncellenir">
                    <span class="live-dot"></span> Canlı
                </span>
                <span class="badge bg-warning text-dark">
                    <i class="bi bi-megaphone-fill me-1"></i> Ekip Notu
                </span>
                <div id="liveAnnouncementText" class="small text-light">
                    <?php if ($aktifDuyuru): ?>
                        <span class="badge bg-secondary me-1"><?= htmlspecialchars($aktifDuyuru['GonderenRol']) ?> • <?= htmlspecialchars($aktifDuyuru['GonderenAd']) ?> (<?= htmlspecialchars($aktifDuyuru['Saat']) ?>)</span>
                        <span class="fw-semibold"><?= htmlspecialchars($aktifDuyuru['Mesaj']) ?></span>
                    <?php else: ?>
                        <span class="text-secondary">Aktif ekip notu bulunmuyor.</span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="col-lg-5">
                <form id="staffAnnouncementForm" class="d-flex gap-1" onsubmit="return submitStaffAnnouncement(event);">
                    <input type="text" id="staffAnnouncementInput" class="form-control form-control-sm bg-secondary bg-opacity-25 text-white border-secondary" maxlength="240" placeholder="Ekibe hızlı not yaz (Örn: Fırın 10 dk yoğun)...">
                    <button type="submit" class="btn btn-warning btn-sm fw-bold text-nowrap">
                        <i class="bi bi-send-fill"></i> Yayınla
                    </button>
                    <button type="button" class="btn btn-outline-light btn-sm" onclick="clearStaffAnnouncement()" title="Aktif Notu Temizle">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
