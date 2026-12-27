<?php
/**
 * Mutfak Hazırlık & Sipariş Takip Paneli
 */

$pageTitle = 'Mutfak Paneli | Restoran Sipariş & Yönetim';
$activePage = 'mutfak';
$rootPath = '../';

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/order_service.php';

requireAuth(['Mutfak', 'Yönetici']);

$currentUser = currentUser();
$msg = '';
$error = '';

// Sipariş Kalemi Durumu Güncelleme (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'set_status') {
    $detayId = (int)($_POST['detay_id'] ?? 0);
    $yeniDurum = trim($_POST['yeni_durum'] ?? '');

    if ($detayId > 0 && in_array($yeniDurum, ['Hazırlanıyor', 'Hazır', 'Teslim Edildi'], true)) {
        if (updateOrderItemStatus($detayId, $yeniDurum)) {
            $msg = "Sipariş kalemi (#{$detayId}) durumu '<strong>{$yeniDurum}</strong>' olarak güncellendi.";
        } else {
            $error = "Durum güncellenirken hata oluştu.";
        }
    }
}

$filter = $_GET['filter'] ?? 'active';

$sql = "
    SELECT sd.[SiparişDetayİD], sd.[AdisyonİD], sd.[ÜrünİD], sd.[Adet], sd.[BirimFiyat], sd.[SiparişDurumu], sd.[SiparisNotu],
           u.[ÜrünAdı], k.[KategoriAdi],
           m.[MasaNo], COALESCE(sd.[OlusturmaZamani], a.[BaşlangıçZamanı]) AS [SiparisZamani],
           DATEDIFF(SECOND, COALESCE(sd.[OlusturmaZamani], a.[BaşlangıçZamanı]), GETDATE()) AS [GecenSaniye]
    FROM [SiparişDetay] sd
    INNER JOIN [Ürünler] u ON sd.[ÜrünİD] = u.[ÜrünİD]
    INNER JOIN [Kategoriler] k ON u.[KategoriİD] = k.[KategoriİD]
    INNER JOIN [Adisyonlar] a ON sd.[AdisyonİD] = a.[AdisyonİD]
    INNER JOIN [Masalar] m ON a.[MasaİD] = m.[MasaİD]
    WHERE a.[Durum] = N'Açık' AND sd.[SiparişDurumu] <> N'İptal'
";

if ($filter === 'active') {
    $sql .= " AND sd.[SiparişDurumu] = N'Hazırlanıyor'";
} elseif ($filter === 'ready') {
    $sql .= " AND sd.[SiparişDurumu] = N'Hazır'";
}

$sql .= " ORDER BY sd.[SiparişDetayİD] ASC";
$siparisler = dbQuery($sql);

$bekleyenSayisi = (int) dbColumn("
    SELECT COUNT(*) FROM [SiparişDetay] sd
    INNER JOIN [Adisyonlar] a ON sd.[AdisyonİD] = a.[AdisyonİD]
    WHERE a.[Durum] = N'Açık' AND sd.[SiparişDurumu] = N'Hazırlanıyor'
");
$hazirSayisi = (int) dbColumn("
    SELECT COUNT(*) FROM [SiparişDetay] sd
    INNER JOIN [Adisyonlar] a ON sd.[AdisyonİD] = a.[AdisyonİD]
    WHERE a.[Durum] = N'Açık' AND sd.[SiparişDurumu] = N'Hazır'
");
$toplamAcikKalem = (int) dbColumn("
    SELECT COUNT(*) FROM [SiparişDetay] sd
    INNER JOIN [Adisyonlar] a ON sd.[AdisyonİD] = a.[AdisyonİD]
    WHERE a.[Durum] = N'Açık' AND sd.[SiparişDurumu] <> N'İptal'
");

// Hızlı stok modalı için ürünler
$tumUrunler = dbQuery("
    SELECT u.[ÜrünİD], u.[ÜrünAdı], u.[StokMiktarı], u.[AktifMi], k.[KategoriAdi]
    FROM [Ürünler] u
    INNER JOIN [Kategoriler] k ON u.[KategoriİD] = k.[KategoriİD]
    ORDER BY u.[AktifMi] ASC, u.[ÜrünAdı] ASC
");

require_once __DIR__ . '/../includes/header.php';
?>

<div class="container py-3">
    <!-- Başlık ve Kontroller -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 pb-2 border-bottom gap-2">
        <h2 class="fw-bold mb-0 fs-4">
            <i class="bi bi-fire text-warning me-2"></i> Mutfak Hazırlık Paneli
        </h2>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <button type="button" class="btn btn-outline-danger btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#kitchenQuickStockModal">
                <i class="bi bi-lock-fill me-1"></i> Hızlı Stok (Tükendi)
            </button>
            <button type="button" id="soundToggleBtn" class="btn btn-outline-dark btn-sm text-nowrap" onclick="togglePanelSound()">
                <i class="bi bi-volume-up-fill me-1"></i> Sesi Açık
            </button>
            <button class="btn btn-outline-secondary btn-sm" onclick="if(window.triggerLivePoll){triggerLivePoll();}else{location.reload();}" title="Listeyi Yenile">
                <i class="bi bi-arrow-clockwise me-1"></i> Yenile
            </button>
        </div>
    </div>

    <!-- Bildirim Mesajları -->
    <?php if (!empty($msg)): ?>
        <div class="alert alert-success alert-dismissible fade show shadow-sm py-2" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i> <?= $msg ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show shadow-sm py-2" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i> <?= htmlspecialchars($error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Ekip Duyuru / Hızlı Not Modülü -->
    <?php require_once __DIR__ . '/../includes/staff_announcement_bar.php'; ?>

    <!-- Tek Satırlık Kompakt Özet & Filtre Rozetleri -->
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <a href="index.php?filter=active" class="btn btn-sm <?= ($filter === 'active') ? 'btn-warning fw-bold text-dark' : 'btn-outline-warning text-dark' ?> rounded-pill px-3">
            <i class="bi bi-hourglass-split me-1"></i> Hazırlanıyor: <span id="mutfakBekleyenCount"><?= $bekleyenSayisi ?></span>
        </a>
        <a href="index.php?filter=ready" class="btn btn-sm <?= ($filter === 'ready') ? 'btn-success fw-bold' : 'btn-outline-success' ?> rounded-pill px-3">
            <i class="bi bi-bell-fill me-1"></i> Hazır: <span id="mutfakHazirCount"><?= $hazirSayisi ?></span>
        </a>
        <a href="index.php?filter=all" class="btn btn-sm <?= ($filter === 'all') ? 'btn-dark fw-bold' : 'btn-outline-dark' ?> rounded-pill px-3">
            <i class="bi bi-list-check me-1"></i> Tümü: <span id="mutfakToplamCount"><?= $toplamAcikKalem ?></span>
        </a>
    </div>

    <!-- Sipariş Listesi Kartı -->
    <div class="card shadow-sm">
        <div class="card-header bg-white py-2 px-3 d-flex justify-content-between align-items-center">
            <h6 class="mb-0 fw-bold">
                <i class="bi bi-cup-straw me-2 text-warning"></i>
                <?php
                    if ($filter === 'active') echo "Hazırlanmayı Bekleyen Siparişler";
                    elseif ($filter === 'ready') echo "Hazır Olan ve Servis Bekleyenler";
                    else echo "Tüm Açık Sipariş Kuyruğu";
                ?>
                <span id="mutfakTitleCount">(<?= count($siparisler) ?>)</span>
            </h6>
            <small class="text-muted">5 sn canlı güncelleme</small>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width: 70px;">Sıra</th>
                        <th style="width: 110px;">Masa</th>
                        <th>Yemek / Ürün Adı &amp; Not</th>
                        <th>Miktar</th>
                        <th>Süre</th>
                        <th>Durum</th>
                        <th style="width: 190px;" class="text-end">Aşçı İşlemi</th>
                    </tr>
                </thead>
                <tbody id="mutfakOrdersBody">
                    <?php if (empty($siparisler)): ?>
                        <tr>
                            <td colspan="7" class="text-center py-5 text-muted">
                                <i class="bi bi-check2-all fs-1 text-success d-block mb-2"></i>
                                <h5>Bu filtrede bekleyen sipariş bulunmuyor!</h5>
                                <p class="small mb-0">Yeni sipariş geldiğinde bu ekranda otomatik listelenecektir.</p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($siparisler as $s): ?>
                            <?php
                                $durum = $s['SiparişDurumu'];
                                $isHazir = ($durum === 'Hazır');
                                $isTeslim = ($durum === 'Teslim Edildi');
                                $gecenSn = max(0, (int)($s['GecenSaniye'] ?? 0));
                                $gecenDk = intdiv($gecenSn, 60);
                                $sureBadgeCls = ($gecenDk >= 20) ? 'bg-danger' : (($gecenDk >= 10) ? 'bg-warning text-dark' : 'bg-success');
                            ?>
                            <tr class="<?= $isHazir ? 'table-success-subtle' : ($isTeslim ? 'table-light' : '') ?>">
                                <td class="fw-bold text-muted">#<?= (int)$s['SiparişDetayİD'] ?></td>
                                <td>
                                    <span class="badge bg-dark fs-6 px-2 py-1">Masa <?= htmlspecialchars($s['MasaNo']) ?></span>
                                </td>
                                <td>
                                    <div class="fw-bold text-dark fs-5"><?= htmlspecialchars($s['ÜrünAdı']) ?></div>
                                    <span class="badge bg-secondary-subtle text-secondary border small"><?= htmlspecialchars($s['KategoriAdi']) ?></span>
                                    <?php if (!empty($s['SiparisNotu'])): ?>
                                        <span class="badge bg-warning text-dark ms-1">
                                            <i class="bi bi-chat-left-text-fill me-1"></i> Not: <?= htmlspecialchars($s['SiparisNotu']) ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge bg-primary px-3 py-2 fs-6"><?= (int)$s['Adet'] ?> Porsiyon</span>
                                </td>
                                <td>
                                    <span class="badge <?= $sureBadgeCls ?> js-kitchen-timer" data-elapsed-sec="<?= $gecenSn ?>" title="Sipariş Saati: <?= date('H:i:s', strtotime($s['SiparisZamani'])) ?>">
                                        <i class="bi bi-stopwatch me-1"></i> <span class="js-timer-text"><?= $gecenDk ?> dk</span>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($isHazir): ?>
                                        <span class="badge bg-success px-3 py-2"><i class="bi bi-check2-circle me-1"></i> HAZIR</span>
                                    <?php elseif ($isTeslim): ?>
                                        <span class="badge bg-info text-dark px-3 py-2"><i class="bi bi-check2-all me-1"></i> Teslim Edildi</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning text-dark px-3 py-2"><i class="bi bi-hourglass-split me-1"></i> Hazırlanıyor</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <?php if (!$isHazir && !$isTeslim): ?>
                                        <form method="POST" action="index.php?filter=<?= htmlspecialchars($filter) ?>" class="d-inline">
                                            <input type="hidden" name="action" value="set_status">
                                            <input type="hidden" name="detay_id" value="<?= (int)$s['SiparişDetayİD'] ?>">
                                            <input type="hidden" name="yeni_durum" value="Hazır">
                                            <button type="submit" class="btn btn-success fw-bold shadow-sm">
                                                <i class="bi bi-bell-fill me-1"></i> HAZIR
                                            </button>
                                        </form>
                                    <?php elseif ($isHazir): ?>
                                        <div class="d-flex justify-content-end align-items-center gap-1">
                                            <form method="POST" action="index.php?filter=<?= htmlspecialchars($filter) ?>" class="d-inline">
                                                <input type="hidden" name="action" value="set_status">
                                                <input type="hidden" name="detay_id" value="<?= (int)$s['SiparişDetayİD'] ?>">
                                                <input type="hidden" name="yeni_durum" value="Teslim Edildi">
                                                <button type="submit" class="btn btn-outline-success btn-sm">
                                                    <i class="bi bi-check2-all me-1"></i> Teslim Et
                                                </button>
                                            </form>
                                            <form method="POST" action="index.php?filter=<?= htmlspecialchars($filter) ?>" class="d-inline">
                                                <input type="hidden" name="action" value="set_status">
                                                <input type="hidden" name="detay_id" value="<?= (int)$s['SiparişDetayİD'] ?>">
                                                <input type="hidden" name="yeni_durum" value="Hazırlanıyor">
                                                <button type="submit" class="btn btn-outline-secondary btn-sm" title="Hazırlanıyor Durumuna Geri Al">
                                                    <i class="bi bi-arrow-counterclockwise"></i>
                                                </button>
                                            </form>
                                        </div>
                                    <?php else: ?>
                                        <span class="badge bg-light text-muted border">Servis Tamam</span>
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

<!-- Hızlı Stok (Tükendi) Modalı -->
<div class="modal fade" id="kitchenQuickStockModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title fw-bold"><i class="bi bi-lock-fill text-warning me-2"></i> Hızlı Stok Kilidi (Tükendi / Aç)</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="input-group input-group-sm mb-3">
                    <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                    <input type="text" id="quickStockSearch" class="form-control" placeholder="Ürün adı ara..." oninput="filterQuickStockRows(this.value)">
                </div>
                <div class="list-group list-group-flush" id="quickStockList">
                    <?php foreach ($tumUrunler as $tu): ?>
                        <?php $isSatista = ((int)$tu['AktifMi'] === 1 && (int)$tu['StokMiktarı'] > 0); ?>
                        <div class="list-group-item d-flex justify-content-between align-items-center gap-2 py-2 js-quick-stock-row" data-name="<?= htmlspecialchars(mb_strtolower($tu['ÜrünAdı'], 'UTF-8')) ?>">
                            <div>
                                <div class="fw-semibold text-dark"><?= htmlspecialchars($tu['ÜrünAdı']) ?></div>
                                <small class="text-muted"><?= htmlspecialchars($tu['KategoriAdi']) ?> • Stok: <span class="js-qs-stok"><?= (int)$tu['StokMiktarı'] ?></span></small>
                            </div>
                            <div class="d-flex align-items-center gap-1 flex-shrink-0">
                                <input type="number" min="1" max="999" value="10" class="form-control form-control-sm js-qs-qty-input <?= $isSatista ? 'd-none' : '' ?>" style="width: 66px;" title="Eklenecek stok adedi">
                                <button type="button"
                                        class="btn btn-sm fw-bold js-qs-btn <?= $isSatista ? 'btn-outline-danger' : 'btn-success' ?>"
                                        onclick="toggleKitchenStock(<?= (int)$tu['ÜrünİD'] ?>, <?= $isSatista ? 0 : 1 ?>, this)">
                                    <?= $isSatista ? 'Tükendi Kapat' : 'Satışa Aç' ?>
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$initMaxSiparisId = (int) dbColumn("SELECT COALESCE(MAX(sd.[SiparişDetayİD]), 0) FROM [SiparişDetay] sd INNER JOIN [Adisyonlar] a ON sd.[AdisyonİD] = a.[AdisyonİD] WHERE a.[Durum] = N'Açık' AND sd.[SiparişDurumu] = N'Hazırlanıyor'");
$initAnnId = (int)($aktifDuyuru['DuyuruİD'] ?? 0);
?>
<script>
function filterQuickStockRows(q) {
    const query = (q || '').trim().toLocaleLowerCase('tr-TR');
    document.querySelectorAll('.js-quick-stock-row').forEach(row => {
        const name = (row.getAttribute('data-name') || '').toLocaleLowerCase('tr-TR');
        row.style.display = (query === '' || name.includes(query)) ? '' : 'none';
    });
}

async function toggleKitchenStock(urunId, targetAktif, btn) {
    btn.disabled = true;
    const row = btn.closest('.js-quick-stock-row');
    const qtyInput = row ? row.querySelector('.js-qs-qty-input') : null;
    const stokVal = Math.max(1, parseInt((qtyInput ? qtyInput.value : '10') || '10', 10));
    try {
        const body = new URLSearchParams({
            action: 'kitchen_toggle_stock',
            urun_id: String(urunId),
            aktif_mi: String(targetAktif),
            stok_miktari: String(stokVal)
        });
        const res = await fetch('../api/live_hub.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body.toString()
        });
        const data = await res.json();
        if (data.success) {
            const stokEl = row ? row.querySelector('.js-qs-stok') : null;
            if (stokEl) stokEl.textContent = data.stokMiktar;
            const nowActive = parseInt(data.aktifMi, 10) === 1;
            if (qtyInput) qtyInput.classList.toggle('d-none', nowActive);
            btn.className = `btn btn-sm fw-bold js-qs-btn ${nowActive ? 'btn-outline-danger' : 'btn-success'}`;
            btn.textContent = nowActive ? 'Tükendi Kapat' : 'Satışa Aç';
            btn.setAttribute('onclick', `toggleKitchenStock(${urunId}, ${nowActive ? 0 : 1}, this)`);
            showAppToast('Stok Güncellendi', `${data.urunAdi} durumu güncellendi.`, nowActive ? 'success' : 'warning');
        } else {
            showAppToast('Hata', data.error || 'Stok güncellenemedi.', 'danger');
        }
    } catch (e) {
        showAppToast('Bağlantı Hatası', 'Sunucuya ulaşılamadı.', 'danger');
    } finally {
        btn.disabled = false;
    }
}

document.addEventListener('DOMContentLoaded', function () {
    initLivePanel({
        panel: 'mutfak',
        filter: <?= json_encode($filter) ?>,
        initialMaxSiparisId: <?= $initMaxSiparisId ?>,
        initialAnnouncementId: <?= $initAnnId ?>
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
