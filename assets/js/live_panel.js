/**
 * Personel Panelleri (Mutfak, Garson, Kasa) Canlı AJAX Güncelleme,
 * Web Audio API Bildirim Sesi ve Ekip İletişim Modülü
 */

function escHtml(str) {
    return String(str ?? '').replace(/[&<>"']/g, function (c) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
}

function getLiveHubUrl() {
    const root = (typeof window.APP_ROOT === 'string' && window.APP_ROOT !== '') ? window.APP_ROOT : '../';
    return root.replace(/\/+$/, '/') + 'api/live_hub.php';
}

function formatTl(num) {
    return parseFloat(num || 0).toLocaleString('tr-TR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ₺';
}

function formatDurationMin(dk) {
    if (dk === null || dk === undefined || isNaN(dk) || dk < 0) return '';
    const m = parseInt(dk, 10);
    if (m < 60) return `${m} dk`;
    return `${Math.floor(m / 60)}s ${m % 60}dk`;
}

/* ============================================================================
   WEB AUDIO API BİLDİRİM SESİ (Harici Dosyasız, Autoplay Uyumlu)
   ============================================================================ */
let audioCtx = null;

function isSoundEnabled() {
    try {
        return localStorage.getItem('restoran_sound_enabled') !== '0';
    } catch (e) {
        return true;
    }
}

function updateSoundToggleBtn() {
    const btn = document.getElementById('soundToggleBtn');
    if (!btn) return;
    const enabled = isSoundEnabled();
    btn.className = `btn btn-sm text-nowrap ${enabled ? 'btn-outline-dark' : 'btn-outline-secondary'}`;
    btn.innerHTML = enabled
        ? '<i class="bi bi-volume-up-fill text-success me-1"></i> Sesi Açık'
        : '<i class="bi bi-volume-mute-fill text-danger me-1"></i> Ses Kapalı';
}

function unlockAudioContext() {
    const Ctx = window.AudioContext || window.webkitAudioContext;
    if (!Ctx) return;
    if (!audioCtx) {
        audioCtx = new Ctx();
    }
    if (audioCtx.state === 'suspended') {
        audioCtx.resume().catch(() => {});
    }
}

function togglePanelSound() {
    const next = !isSoundEnabled();
    try {
        localStorage.setItem('restoran_sound_enabled', next ? '1' : '0');
    } catch (e) {}
    updateSoundToggleBtn();
    if (next) {
        unlockAudioContext();
        playNotificationTone('soft');
    }
}

function playNotificationTone(type = 'alert') {
    if (!isSoundEnabled()) return;
    const Ctx = window.AudioContext || window.webkitAudioContext;
    if (!Ctx) return;
    try {
        if (!audioCtx) audioCtx = new Ctx();
        if (audioCtx.state === 'suspended') {
            audioCtx.resume().catch(() => {});
        }
        if (audioCtx.state !== 'running') return;

        const now = audioCtx.currentTime;
        const notes = (type === 'soft') ? [587.33] : [659.25, 880.0];
        notes.forEach((freq, idx) => {
            const osc = audioCtx.createOscillator();
            const gain = audioCtx.createGain();
            osc.type = 'sine';
            osc.frequency.setValueAtTime(freq, now + idx * 0.14);
            gain.gain.setValueAtTime(0.001, now + idx * 0.14);
            gain.gain.exponentialRampToValueAtTime(0.14, now + idx * 0.14 + 0.02);
            gain.gain.exponentialRampToValueAtTime(0.001, now + idx * 0.14 + 0.18);
            osc.connect(gain);
            gain.connect(audioCtx.destination);
            osc.start(now + idx * 0.14);
            osc.stop(now + idx * 0.14 + 0.19);
        });
    } catch (e) {}
}

document.addEventListener('pointerdown', unlockAudioContext, { once: true });
document.addEventListener('keydown', unlockAudioContext, { once: true });

/* ============================================================================
   EKİP DUYURUSU VE MASA TALEPLERİ
   ============================================================================ */
function renderAnnouncement(duyuru) {
    const el = document.getElementById('liveAnnouncementText');
    if (!el) return;
    if (duyuru && duyuru.Mesaj) {
        el.innerHTML = `<span class="badge bg-secondary me-1">${escHtml(duyuru.GonderenRol)} • ${escHtml(duyuru.GonderenAd)} (${escHtml(duyuru.Saat || '')})</span>`
            + `<span class="fw-semibold">${escHtml(duyuru.Mesaj)}</span>`;
    } else {
        el.innerHTML = `<span class="text-secondary">Aktif ekip notu bulunmuyor.</span>`;
    }
}

async function submitStaffAnnouncement(event) {
    event.preventDefault();
    const input = document.getElementById('staffAnnouncementInput');
    if (!input) return false;
    const msg = input.value.trim();
    if (!msg) return false;

    try {
        const body = new URLSearchParams({ action: 'post_announcement', mesaj: msg });
        const res = await fetch(getLiveHubUrl(), {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body.toString()
        });
        const data = await res.json();
        if (data.success) {
            input.value = '';
            renderAnnouncement(data.duyuru);
            if (window.livePanelState) {
                window.livePanelState.lastAnnouncementId = data.duyuru ? parseInt(data.duyuru.DuyuruİD, 10) : 0;
            }
            showAppToast('Ekip Notu Yayınlandı', 'Notunuz tüm personel ekranlarında görüntülendi.', 'success');
        } else {
            showAppToast('Hata', data.error || 'Duyuru yayınlanamadı.', 'danger');
        }
    } catch (e) {
        showAppToast('Bağlantı Hatası', 'Duyuru gönderilemedi.', 'danger');
    }
    return false;
}

async function clearStaffAnnouncement() {
    try {
        const body = new URLSearchParams({ action: 'clear_announcement' });
        const res = await fetch(getLiveHubUrl(), {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body.toString()
        });
        const data = await res.json();
        if (data.success) {
            renderAnnouncement(null);
            showAppToast('Temizlendi', 'Aktif ekip notu kaldırıldı.', 'info');
        }
    } catch (e) {}
}

async function resolveTableRequest(talepId, btnEl) {
    if (btnEl) btnEl.disabled = true;
    try {
        const body = new URLSearchParams({ action: 'resolve_table_request', talep_id: String(talepId) });
        const res = await fetch(getLiveHubUrl(), {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body.toString()
        });
        const data = await res.json();
        if (data.success) {
            const row = document.querySelector(`.js-bell-call-row[data-talep-id="${parseInt(talepId, 10)}"]`);
            if (row) row.remove();
            const remainingRows = document.querySelectorAll('.js-bell-call-row').length;
            updateNavCallBadges(remainingRows);
            if (remainingRows === 0) {
                const listEl = document.getElementById('bellCallsList');
                if (listEl) {
                    listEl.innerHTML = `<div class="text-center text-muted small py-3"><i class="bi bi-check2-circle text-success d-block fs-4 mb-1"></i>Bekleyen masa çağrısı bulunmuyor.</div>`;
                    listEl.setAttribute('data-calls-sig', '');
                }
            }
            showAppToast('Talep Kapatıldı', 'Müşteri masa talebi ilgilenildi olarak kapatıldı.', 'success');
            if (typeof window.triggerLivePoll === 'function') {
                window.triggerLivePoll();
            }
        } else {
            if (btnEl) btnEl.disabled = false;
            showAppToast('Hata', data.error || 'Talep kapatılamadı.', 'danger');
        }
    } catch (e) {
        if (btnEl) btnEl.disabled = false;
        showAppToast('Bağlantı Hatası', 'Sunucuya ulaşılamadı.', 'danger');
    }
}

function updateNavCallBadges(count) {
    document.querySelectorAll('.js-nav-call-badge').forEach(b => {
        b.textContent = count;
        if (count > 0) b.classList.remove('d-none');
        else b.classList.add('d-none');
    });
    const bellDropBadge = document.getElementById('bellDropdownCountBadge');
    if (bellDropBadge) {
        bellDropBadge.textContent = `${count} Bekleyen`;
    }
    const bellIcon = document.getElementById('staffCallBellIcon');
    if (bellIcon) {
        bellIcon.classList.toggle('text-warning', count > 0);
    }
}

function renderBellCalls(talepler) {
    const listEl = document.getElementById('bellCallsList');
    updateNavCallBadges(talepler.length);
    if (!listEl) return;

    const sig = talepler.map(t => `${t.TalepİD}:${t.Durum || ''}`).join('|');
    if (listEl.getAttribute('data-calls-sig') === sig) {
        return;
    }
    listEl.setAttribute('data-calls-sig', sig);

    if (talepler.length === 0) {
        listEl.innerHTML = `
            <div class="text-center text-muted small py-3">
                <i class="bi bi-check2-circle text-success d-block fs-4 mb-1"></i>
                Bekleyen masa çağrısı bulunmuyor.
            </div>`;
        return;
    }

    listEl.innerHTML = talepler.map(t => {
        const isHesap = t.TalepTuru === 'Hesap İste';
        const badgeCls = isHesap ? 'bg-danger' : 'bg-warning text-dark';
        const tid = parseInt(t.TalepİD, 10);
        return `
            <div class="d-flex justify-content-between align-items-center gap-2 p-2 border-bottom js-bell-call-row" data-talep-id="${tid}">
                <div class="min-w-0">
                    <div class="d-flex align-items-center gap-1 mb-1">
                        <span class="badge bg-dark">Masa ${escHtml(t.MasaNo)}</span>
                        <span class="badge ${badgeCls}">${escHtml(t.TalepTuru)}</span>
                    </div>
                    <small class="text-muted"><i class="bi bi-clock me-1"></i>${escHtml(t.Saat || '')}</small>
                </div>
                <button type="button" class="btn btn-success btn-sm fw-bold text-nowrap" onclick="resolveTableRequest(${tid}, this)">
                    <i class="bi bi-check2-circle me-1"></i> İlgilenildi
                </button>
            </div>`;
    }).join('');
}

/* ============================================================================
   CANLI PANEL POLLING BAŞLATICI
   ============================================================================ */
function initLivePanel(config) {
    updateSoundToggleBtn();
    window.livePanelConfig = config;

    const state = {
        initialized: false,
        lastMaxSiparisId: config.initialMaxSiparisId || 0,
        lastHazirIds: new Set(config.initialHazirIds || []),
        lastTalepIds: new Set(config.initialTalepIds || []),
        lastAnnouncementId: config.initialAnnouncementId || 0,
        lastBillSignature: '',
        lastRezSignature: '',
        lastKasaSignature: ''
    };
    window.livePanelState = state;

    if (config.panel === 'mutfak') {
        setInterval(() => {
            document.querySelectorAll('.js-kitchen-timer[data-elapsed-sec]').forEach(el => {
                const sec = parseInt(el.getAttribute('data-elapsed-sec') || '0', 10) + 15;
                el.setAttribute('data-elapsed-sec', String(sec));
                const dk = Math.floor(sec / 60);
                const txt = el.querySelector('.js-timer-text');
                if (txt) txt.textContent = `${dk} dk`;
                el.classList.remove('bg-success', 'bg-warning', 'text-dark', 'bg-danger');
                if (dk >= 20) el.classList.add('bg-danger');
                else if (dk >= 10) el.classList.add('bg-warning', 'text-dark');
                else el.classList.add('bg-success');
            });
        }, 15000);
    }

    let pollTimerId = null;

    async function poll() {
        try {
            const curCfg = window.livePanelConfig || config;
            const params = new URLSearchParams({
                action: 'poll',
                panel: curCfg.panel
            });
            if (curCfg.filter) params.set('filter', curCfg.filter);
            if (curCfg.masa) params.set('masa', String(curCfg.masa));

            const res = await fetch(getLiveHubUrl() + '?' + params.toString(), { cache: 'no-store' });
            if (res.status === 401 || res.status === 403) {
                if (pollTimerId) {
                    clearInterval(pollTimerId);
                    pollTimerId = null;
                }
                return;
            }
            if (!res.ok) return;
            const data = await res.json();
            if (!data.success) return;

            const curAnnId = data.duyuru ? parseInt(data.duyuru.DuyuruİD, 10) : 0;
            renderAnnouncement(data.duyuru || null);
            if (state.initialized && curAnnId > 0 && curAnnId !== state.lastAnnouncementId) {
                showAppToast(`Ekip Notu (${data.duyuru.GonderenRol})`, data.duyuru.Mesaj, 'info');
            }
            state.lastAnnouncementId = curAnnId;

            const talepler = data.talepler || [];
            renderBellCalls(talepler);
            if (curCfg.panel === 'garson' || curCfg.panel === 'kasa') {
                if (state.initialized) {
                    let hasNewCall = false;
                    talepler.forEach(t => {
                        const tid = parseInt(t.TalepİD, 10);
                        if (!state.lastTalepIds.has(tid)) {
                            hasNewCall = true;
                            showAppToast(`Masa ${t.MasaNo} Çağrısı`, `${t.TalepTuru} talebi geldi.`, t.TalepTuru === 'Hesap İste' ? 'danger' : 'warning');
                        }
                    });
                    if (hasNewCall) playNotificationTone('alert');
                }
            }
            state.lastTalepIds = new Set(talepler.map(t => parseInt(t.TalepİD, 10)));

            if (curCfg.panel === 'mutfak') {
                updateMutfakDOM(data, curCfg.filter || 'active', state);
            } else if (curCfg.panel === 'garson') {
                updateGarsonDOM(data, curCfg.masa || 1, state);
            } else if (curCfg.panel === 'kasa') {
                updateKasaDOM(data, state);
            }

            state.initialized = true;
        } catch (e) {
            // Sessiz yeniden deneme
        }
    }

    window.triggerLivePoll = poll;
    pollTimerId = setInterval(poll, 5000);
}

// initLivePanel kullanılmayan personel sayfalarında da üst bar Bildirim Zili'ni canlı tut
document.addEventListener('DOMContentLoaded', function () {
    const bellWrapper = document.getElementById('staffCallBellWrapper');
    if (!bellWrapper || window.livePanelState) return;

    let navBellTimerId = null;
    let knownCallIds = new Set(
        Array.from(document.querySelectorAll('.js-bell-call-row[data-talep-id]')).map(el => parseInt(el.getAttribute('data-talep-id'), 10))
    );

    async function pollNavbarCalls() {
        if (window.livePanelState) return;
        try {
            const res = await fetch(getLiveHubUrl() + '?action=poll_calls', { cache: 'no-store' });
            if (res.status === 401 || res.status === 403) {
                if (navBellTimerId) {
                    clearInterval(navBellTimerId);
                    navBellTimerId = null;
                }
                return;
            }
            if (!res.ok) return;
            const data = await res.json();
            if (!data.success) return;
            const talepler = data.talepler || [];
            renderBellCalls(talepler);
            talepler.forEach(t => {
                const tid = parseInt(t.TalepİD, 10);
                if (!knownCallIds.has(tid) && typeof showAppToast === 'function') {
                    showAppToast(`Masa ${t.MasaNo} Çağrısı`, `${t.TalepTuru} talebi geldi.`, t.TalepTuru === 'Hesap İste' ? 'danger' : 'warning');
                }
            });
            knownCallIds = new Set(talepler.map(t => parseInt(t.TalepİD, 10)));
        } catch (e) {}
    }

    navBellTimerId = setInterval(pollNavbarCalls, 5000);
});

/* ============================================================================
   MUTFAK DOM GÜNCELLEME
   ============================================================================ */
function updateMutfakDOM(data, filter, state) {
    const bekEl = document.getElementById('mutfakBekleyenCount');
    const hazEl = document.getElementById('mutfakHazirCount');
    const topEl = document.getElementById('mutfakToplamCount');
    const titleCount = document.getElementById('mutfakTitleCount');
    if (bekEl) bekEl.textContent = String(data.bekleyenSayisi ?? 0);
    if (hazEl) hazEl.textContent = String(data.hazirSayisi ?? 0);
    if (topEl) topEl.textContent = String(data.toplamAcikKalem ?? 0);
    if (titleCount) titleCount.textContent = `(${(data.siparisler || []).length})`;

    const maxId = parseInt(data.maxBekleyenId || 0, 10);
    if (state.initialized && maxId > state.lastMaxSiparisId) {
        showAppToast('Yeni Mutfak Siparişi', 'Mutfağa yeni sipariş kalemi düştü!', 'warning');
        playNotificationTone('alert');
    }
    if (maxId > state.lastMaxSiparisId) {
        state.lastMaxSiparisId = maxId;
    }

    const tbody = document.getElementById('mutfakOrdersBody');
    if (!tbody) return;
    const rows = data.siparisler || [];
    if (rows.length === 0) {
        tbody.innerHTML = `
            <tr>
                <td colspan="7" class="text-center py-5 text-muted">
                    <i class="bi bi-check2-all fs-1 text-success d-block mb-2"></i>
                    <h5>Bu filtrede bekleyen sipariş bulunmuyor!</h5>
                    <p class="small mb-0">Yeni sipariş geldiğinde bu ekranda otomatik listelenecektir.</p>
                </td>
            </tr>`;
        return;
    }

    tbody.innerHTML = rows.map(s => {
        const durum = s.SiparişDurumu;
        const isHazir = durum === 'Hazır';
        const isTeslim = durum === 'Teslim Edildi';
        const rowCls = isHazir ? 'table-success-subtle' : (isTeslim ? 'table-light' : '');
        const gecenSn = Math.max(0, parseInt(s.GecenSaniye || 0, 10));
        const gecenDk = Math.floor(gecenSn / 60);
        const sureCls = gecenDk >= 20 ? 'bg-danger' : (gecenDk >= 10 ? 'bg-warning text-dark' : 'bg-success');

        const noteHtml = s.SiparisNotu
            ? `<span class="badge bg-warning text-dark ms-1"><i class="bi bi-chat-left-text-fill me-1"></i> Not: ${escHtml(s.SiparisNotu)}</span>`
            : '';

        const badgeHtml = isHazir
            ? '<span class="badge bg-success px-3 py-2"><i class="bi bi-check2-circle me-1"></i> HAZIR</span>'
            : (isTeslim
                ? '<span class="badge bg-info text-dark px-3 py-2"><i class="bi bi-check2-all me-1"></i> Teslim Edildi</span>'
                : '<span class="badge bg-warning text-dark px-3 py-2"><i class="bi bi-hourglass-split me-1"></i> Hazırlanıyor</span>');

        let actionHtml = '<span class="badge bg-light text-muted border">Servis Tamam</span>';
        if (!isHazir && !isTeslim) {
            actionHtml = `
                <form method="POST" action="index.php?filter=${escHtml(filter)}" class="d-inline">
                    <input type="hidden" name="action" value="set_status">
                    <input type="hidden" name="detay_id" value="${parseInt(s.SiparişDetayİD, 10)}">
                    <input type="hidden" name="yeni_durum" value="Hazır">
                    <button type="submit" class="btn btn-success fw-bold shadow-sm">
                        <i class="bi bi-bell-fill me-1"></i> HAZIR
                    </button>
                </form>`;
        } else if (isHazir) {
            actionHtml = `
                <div class="d-flex justify-content-end align-items-center gap-1">
                    <form method="POST" action="index.php?filter=${escHtml(filter)}" class="d-inline">
                        <input type="hidden" name="action" value="set_status">
                        <input type="hidden" name="detay_id" value="${parseInt(s.SiparişDetayİD, 10)}">
                        <input type="hidden" name="yeni_durum" value="Teslim Edildi">
                        <button type="submit" class="btn btn-outline-success btn-sm">
                            <i class="bi bi-check2-all me-1"></i> Teslim Et
                        </button>
                    </form>
                    <form method="POST" action="index.php?filter=${escHtml(filter)}" class="d-inline">
                        <input type="hidden" name="action" value="set_status">
                        <input type="hidden" name="detay_id" value="${parseInt(s.SiparişDetayİD, 10)}">
                        <input type="hidden" name="yeni_durum" value="Hazırlanıyor">
                        <button type="submit" class="btn btn-outline-secondary btn-sm" title="Hazırlanıyor Durumuna Geri Al">
                            <i class="bi bi-arrow-counterclockwise"></i>
                        </button>
                    </form>
                </div>`;
        }

        return `
            <tr class="${rowCls}">
                <td class="fw-bold text-muted">#${parseInt(s.SiparişDetayİD, 10)}</td>
                <td><span class="badge bg-dark fs-6 px-2 py-1">Masa ${escHtml(s.MasaNo)}</span></td>
                <td>
                    <div class="fw-bold text-dark fs-5">${escHtml(s.ÜrünAdı)}</div>
                    <span class="badge bg-secondary-subtle text-secondary border small">${escHtml(s.KategoriAdi)}</span>
                    ${noteHtml}
                </td>
                <td><span class="badge bg-primary px-3 py-2 fs-6">${parseInt(s.Adet, 10)} Porsiyon</span></td>
                <td>
                    <span class="badge ${sureCls} js-kitchen-timer" data-elapsed-sec="${gecenSn}" title="Sipariş Saati: ${escHtml(s.Saat || '')}">
                        <i class="bi bi-stopwatch me-1"></i> <span class="js-timer-text">${gecenDk} dk</span>
                    </span>
                </td>
                <td>${badgeHtml}</td>
                <td class="text-end">${actionHtml}</td>
            </tr>`;
    }).join('');
}

/* ============================================================================
   GARSON DOM GÜNCELLEME (Sepeti ve açık modalı sıfırlamaz)
   ============================================================================ */
function updateGarsonDOM(data, seciliMasaNo, state) {
    const hazirlar = data.hazirBildirimler || [];
    const curHazirIds = new Set(hazirlar.map(h => parseInt(h.SiparişDetayİD, 10)));
    let hasNewReady = false;
    if (state.initialized) {
        hazirlar.forEach(h => {
            const hid = parseInt(h.SiparişDetayİD, 10);
            if (!state.lastHazirIds.has(hid)) {
                hasNewReady = true;
                showAppToast(`Mutfakta Hazır! (Masa ${h.MasaNo})`, `${h.Adet}x ${h.ÜrünAdı} servise hazır.`, 'success');
            }
        });
        if (hasNewReady) {
            playNotificationTone('alert');
        }
    }
    state.lastHazirIds = curHazirIds;

    const hazirWrap = document.getElementById('garsonHazirCard');
    const hazirBody = document.getElementById('garsonHazirBody');
    const hazirTitle = document.getElementById('garsonHazirTitle');
    if (hazirWrap && hazirBody && hazirTitle) {
        if (hazirlar.length === 0) {
            hazirWrap.classList.add('d-none');
            hazirBody.innerHTML = '';
        } else {
            hazirWrap.classList.remove('d-none');
            hazirTitle.innerHTML = `<i class="bi bi-bell-fill me-1"></i> Mutfaktan Hazır Çağrısı! (${hazirlar.length} Yemek Servise Hazır)`;
            hazirBody.innerHTML = hazirlar.map(hb => `
                <div class="col-md-6 col-lg-4">
                    <div class="card p-2 shadow-sm border-0 h-100 bg-white">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="badge bg-dark">Masa ${escHtml(hb.MasaNo)}</span>
                            <span class="badge bg-success-subtle text-success border border-success">Mutfakta Hazır</span>
                        </div>
                        <div class="fw-bold text-dark mb-2">${parseInt(hb.Adet, 10)}x ${escHtml(hb.ÜrünAdı)}</div>
                        <form method="POST" action="index.php?masa=${parseInt(seciliMasaNo, 10)}">
                            <input type="hidden" name="action" value="deliver_item">
                            <input type="hidden" name="detay_id" value="${parseInt(hb.SiparişDetayİD, 10)}">
                            <button type="submit" class="btn btn-success btn-sm w-100 fw-bold">
                                <i class="bi bi-check2-all me-1"></i> Masaya Teslim Edildi
                            </button>
                        </form>
                    </div>
                </div>
            `).join('');
        }
    }

    const masalarGrid = document.getElementById('garsonMasalarGrid');
    if (masalarGrid && Array.isArray(data.masalar)) {
        masalarGrid.innerHTML = data.masalar.map(m => {
            const isSelected = (parseInt(m.MasaNo, 10) === parseInt(seciliMasaNo, 10));
            const isDolu = (m.Durum === 'Dolu');
            const hazirAdet = parseInt(m.HazirAdet || 0, 10);
            const hesapIstiyor = parseInt(m.HesapIstiyor || 0, 10) > 0;
            const tutar = parseFloat(m.GuncelAdisyonTutari || 0);
            const sure = isDolu && m.AcikDakika !== null ? formatDurationMin(m.AcikDakika) : '';

            let tileCls = 'border-success bg-success-subtle text-success';
            if (hazirAdet > 0) tileCls = 'border-primary bg-primary-subtle text-primary';
            else if (hesapIstiyor) tileCls = 'border-warning bg-warning-subtle text-dark';
            else if (isDolu) tileCls = 'border-danger bg-danger-subtle text-danger';
            if (isSelected) tileCls += ' pos-selected-ring shadow-sm';

            const rezBadge = m.YaklasanRezSaati
                ? `<span class="badge bg-warning text-dark mt-1 text-wrap" style="font-size:0.64rem;"><i class="bi bi-calendar-event me-1"></i>${escHtml(m.YaklasanRezSaati)} Rezerveli • Maks 1 Saat</span>`
                : '';

            return `
                <div class="col-4 col-sm-3 col-md-2">
                    <a href="index.php?masa=${parseInt(m.MasaNo, 10)}"
                       onclick="return openGarsonMasaModal(${parseInt(m.MasaNo, 10)}, ${parseInt(m.MasaİD, 10)});"
                       class="card text-decoration-none h-100 text-center p-2 border-2 ${tileCls}">
                        <div class="fw-bold text-dark">Masa ${parseInt(m.MasaNo, 10)}</div>
                        <div class="fw-bold small">${(isDolu || tutar > 0) ? formatTl(tutar) : 'Boş'}</div>
                        <small class="text-muted" style="font-size:0.72rem;min-height:16px;">${sure || '&nbsp;'}</small>
                        ${rezBadge}
                    </a>
                </div>`;
        }).join('');
    }

    // Rezervasyon sayacı ve modal listesi (Modal açıkken asla sıfırlanmaz)
    const rezList = data.aktifRezervasyonlar || [];
    const rezCountBadge = document.getElementById('garsonRezCountBadge');
    if (rezCountBadge) {
        rezCountBadge.textContent = String(rezList.length);
    }
    const rezModalEl = document.getElementById('garsonRezervasyonModal');
    const rezModalOpen = rezModalEl ? rezModalEl.classList.contains('show') : false;
    const rezContainer = document.getElementById('garsonRezervasyonListContainer');
    if (rezContainer && !rezModalOpen) {
        const rezSig = JSON.stringify(rezList.map(r => [r.RezervasyonİD, r.MasaDurumu, (r.Kalemler || []).length]));
        if (state.lastRezSignature !== rezSig) {
            state.lastRezSignature = rezSig;
            const bosMasalar = (data.masalar || []).filter(m => m.Durum !== 'Dolu' && !m.AcikAdisyonId);
            if (rezList.length === 0) {
                rezContainer.innerHTML = `<div class="col-12"><div class="card border-0 shadow-sm p-4 text-center text-muted"><i class="bi bi-calendar-x fs-2 d-block mb-2"></i>Şu anda bekleyen aktif rezervasyon bulunmuyor.</div></div>`;
            } else {
                rezContainer.innerHTML = rezList.map(rz => {
                    const rzId = parseInt(rz.RezervasyonİD, 10);
                    const masaDolu = (rz.MasaDurumu === 'Dolu');
                    const kalanDk = parseInt(rz.KalanDakika ?? 999, 10);
                    const searchKey = `${rz.RezervasyonKodu || ''} ${rz.MusteriAdSoyad || ''} ${rz.Telefon || ''}`.toLocaleLowerCase('tr-TR');
                    const kalemler = rz.Kalemler || [];
                    const kalemBox = kalemler.length > 0
                        ? `<div class="bg-light p-2 rounded border mb-2 small"><div class="fw-bold text-dark mb-1" style="font-size:0.75rem;">Ayrılan Ön Sipariş (Check-in ile mutfağa düşer):</div>${kalemler.map(kl => `<div>• ${parseInt(kl.Adet, 10)}x ${escHtml(kl.ÜrünAdı)}</div>`).join('')}</div>`
                        : '';
                    const noteBox = rz.MusteriNotu
                        ? `<div class="small text-warning-emphasis mb-2"><i class="bi bi-chat-left-text me-1"></i>${escHtml(rz.MusteriNotu)}</div>`
                        : '';
                    const altSelect = masaDolu
                        ? `<select name="alternatif_masa_id" class="form-select form-select-sm" style="max-width:170px;" required><option value="">Alternatif Boş Masa...</option>${bosMasalar.map(bm => `<option value="${parseInt(bm.MasaİD, 10)}">Masa ${parseInt(bm.MasaNo, 10)} (${parseInt(bm.Kapasite, 10)}K)</option>`).join('')}</select><button type="submit" class="btn btn-warning btn-sm fw-bold text-dark"><i class="bi bi-box-arrow-in-right me-1"></i> Alternatife Check-in (+%10)</button>`
                        : `<button type="submit" class="btn btn-success btn-sm fw-bold"><i class="bi bi-box-arrow-in-right me-1"></i> Check-in Yap</button>`;

                    const kaporaChkHtml = parseFloat(rz.KaporaTutari || 0) > 0
                        ? `<input type="hidden" name="kapora_form_present" value="1"><div class="form-check w-100 mb-1"><input class="form-check-input" type="checkbox" name="kapora_dogrulandi" id="kaporaChkLive_${rzId}" value="1" checked><label class="form-check-label small fw-semibold text-dark" for="kaporaChkLive_${rzId}">Kapora doğrulandı / hesaptan düşülsün</label></div>`
                        : '';

                    return `
                        <div class="col-md-6 js-garson-rez-item" data-search="${escHtml(searchKey)}">
                            <div class="card border-0 shadow-sm h-100 ${kalanDk <= 90 ? 'border-start border-4 border-warning' : ''}">
                                <div class="card-body p-3 d-flex flex-column">
                                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                        <div>
                                            <span class="badge bg-dark me-1">#${escHtml(rz.RezervasyonKodu)}</span>
                                            <span class="badge bg-primary">Masa ${parseInt(rz.MasaNo, 10)}</span>
                                            <span class="badge ${masaDolu ? 'bg-danger' : 'bg-success'}">${masaDolu ? 'Masa Şu An Dolu' : 'Masa Boş'}</span>
                                        </div>
                                        <span class="badge bg-warning text-dark">${escHtml(rz.Tarih)} • ${escHtml(rz.RezervasyonSaati)}</span>
                                    </div>
                                    <div class="fw-bold text-dark">${escHtml(rz.MusteriAdSoyad)} <small class="text-muted fw-normal">• ${escHtml(rz.Telefon)} • ${parseInt(rz.KisiSayisi, 10)} Kişi</small></div>
                                    <small class="text-success fw-semibold mb-2">Ödenen Kapora: ${formatTl(rz.KaporaTutari)}</small>
                                    ${noteBox}
                                    ${kalemBox}
                                    <div class="mt-auto pt-2 border-top d-flex flex-wrap gap-2 align-items-center">
                                        <form method="POST" action="index.php" class="d-flex flex-wrap gap-1 flex-grow-1">
                                            <input type="hidden" name="action" value="checkin_reservation">
                                            <input type="hidden" name="rezervasyon_id" value="${rzId}">
                                            ${kaporaChkHtml}
                                            ${altSelect}
                                        </form>
                                        <form method="POST" action="index.php" class="d-inline" onsubmit="return confirm('Rezervasyon Gelmedi olarak işaretlensin ve ayrılan stoklar iade edilsin mi?');">
                                            <input type="hidden" name="action" value="cancel_reservation">
                                            <input type="hidden" name="rezervasyon_id" value="${rzId}">
                                            <input type="hidden" name="yeni_durum" value="Gelmedi">
                                            <button type="submit" class="btn btn-outline-secondary btn-sm">Gelmedi</button>
                                        </form>
                                        <form method="POST" action="index.php" class="d-inline" onsubmit="return confirm('Rezervasyon iptal edilip stoklar iade edilsin mi?');">
                                            <input type="hidden" name="action" value="cancel_reservation">
                                            <input type="hidden" name="rezervasyon_id" value="${rzId}">
                                            <input type="hidden" name="yeni_durum" value="İptal">
                                            <button type="submit" class="btn btn-outline-danger btn-sm">İptal</button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>`;
                }).join('');
            }
        }
    }

    // Açık adisyon tablosu güncelle (İptal modalı açıkken veya veri değişmemişken DOM'u elleme; açık masa modalını ve akordeonu sıfırlama)
    const cancelModalEl = document.getElementById('cancelCompModal');
    const cancelModalOpen = cancelModalEl ? cancelModalEl.classList.contains('show') : false;
    const billContainer = document.getElementById('garsonOpenBillContainer');
    if (billContainer && !cancelModalOpen) {
        const kalemler = data.seciliMasaKalemleri || [];
        const adId = parseInt(data.seciliAdisyonId || 0, 10);
        const billSig = JSON.stringify({ m: parseInt(seciliMasaNo, 10), a: adId, t: data.seciliTutar || 0, c: data.seciliKapora || 0, it: data.seciliIndirimTipi || 'Yok', id: data.seciliIndirimDegeri || 0, k: kalemler });
        if (state.lastBillSignature === billSig) {
            return;
        }
        state.lastBillSignature = billSig;

        if (adId <= 0 || kalemler.length === 0) {
            billContainer.innerHTML = `
                <div class="card shadow-sm border-0 bg-white">
                    <div class="card-body text-center py-4 text-muted">
                        <i class="bi bi-receipt fs-2 d-block mb-2 text-secondary"></i>
                        <div class="fw-semibold text-dark small mb-1">Masa ${parseInt(seciliMasaNo, 10)} için açık adisyon bulunmuyor</div>
                        <small>Sağdaki akordeon menüden ürün ekleyip "Mutfağa İlet" butonuna basabilirsiniz.</small>
                    </div>
                </div>`;
        } else {
            const rowsHtml = kalemler.map(k => {
                const kDurum = k.SiparişDurumu;
                const kSebep = k.IptalSebebi || '';
                const isIptal = (kDurum === 'İptal');
                const isIkram = (kSebep === 'İkram');
                const isHazir = (kDurum === 'Hazır');
                const isTeslim = (kDurum === 'Teslim Edildi');
                const trCls = isIptal ? 'table-light text-muted opacity-75' : (isHazir ? 'table-success-subtle' : '');
                const noteHtml = k.SiparisNotu ? `<small class="d-block text-warning-emphasis" style="font-size:0.72rem;">Not: ${escHtml(k.SiparisNotu)}</small>` : '';
                const tutarCell = isIkram
                    ? '<span class="badge bg-success">İkram</span>'
                    : (isIptal ? `<span class="text-decoration-line-through">${formatTl(k.KalemTutar)}</span>` : formatTl(k.KalemTutar));
                const durumCell = isIptal
                    ? `<span class="badge bg-danger-subtle text-danger border border-danger-subtle" style="font-size:0.68rem;">İptal</span>`
                    : (isIkram ? '<span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size:0.68rem;">İkram</span>'
                    : (isHazir ? '<span class="badge bg-success" style="font-size:0.68rem;">Hazır</span>'
                    : (isTeslim ? '<span class="badge bg-info text-dark" style="font-size:0.68rem;">Teslim</span>'
                    : '<span class="badge bg-warning text-dark" style="font-size:0.68rem;">Hazırlanıyor</span>')));

                let actionCell = '<small class="text-muted">-</small>';
                if (!isIptal) {
                    const deliverBtn = isHazir ? `
                        <form method="POST" action="index.php?masa=${parseInt(seciliMasaNo, 10)}" class="d-inline js-active-masa-action">
                            <input type="hidden" name="action" value="deliver_item">
                            <input type="hidden" name="detay_id" value="${parseInt(k.SiparişDetayİD, 10)}">
                            <button type="submit" class="btn btn-success btn-sm py-0 px-1 fw-bold" title="Teslim Edildi"><i class="bi bi-check2-all"></i></button>
                        </form>` : '';
                    const repeatBtn = `
                        <form method="POST" action="index.php?masa=${parseInt(seciliMasaNo, 10)}" class="d-inline js-active-masa-action">
                            <input type="hidden" name="action" value="repeat_item">
                            <input type="hidden" name="detay_id" value="${parseInt(k.SiparişDetayİD, 10)}">
                            <button type="submit" class="btn btn-outline-primary btn-sm py-0 px-1 fw-bold" title="+1 Tekrar Sipariş">+1</button>
                        </form>`;
                    const cancelBtn = !isIkram ? `
                        <button type="button" class="btn btn-outline-danger btn-sm py-0 px-1 js-cancel-comp-btn"
                                data-detay-id="${parseInt(k.SiparişDetayİD, 10)}"
                                data-urun-adi="${escHtml(k.ÜrünAdı)}" title="İptal / İkram"><i class="bi bi-x-lg"></i></button>` : '';
                    actionCell = `${deliverBtn} ${repeatBtn} ${cancelBtn}`;
                }

                return `
                    <tr class="${trCls}">
                        <td><span class="fw-semibold small ${isIptal ? 'text-decoration-line-through' : 'text-dark'}">${escHtml(k.ÜrünAdı)}</span>${noteHtml}</td>
                        <td class="text-center"><span class="badge bg-secondary">${parseInt(k.Adet, 10)}</span></td>
                        <td class="text-end fw-bold text-nowrap small">${tutarCell}</td>
                        <td>${durumCell}</td>
                        <td class="text-end text-nowrap">${actionCell}</td>
                    </tr>`;
            }).join('');

            const kaporaVal = parseFloat(data.seciliKapora || 0);
            const kaporaBadge = kaporaVal > 0 ? `<span class="badge bg-info text-dark">Kapora: -${formatTl(kaporaVal)}</span>` : '';
            const indBadge = (data.seciliIndirimTipi === 'Yuzde' && parseFloat(data.seciliIndirimDegeri || 0) > 0)
                ? `<span class="badge bg-success">%${parseInt(data.seciliIndirimDegeri, 10)} İndirim</span>` : '';

            billContainer.innerHTML = `
                <div class="card shadow-sm border-primary">
                    <div class="card-header bg-white py-2 px-3 d-flex flex-wrap justify-content-between align-items-center gap-1">
                        <span class="fw-bold text-dark small"><i class="bi bi-receipt me-1 text-primary"></i> Masa ${parseInt(seciliMasaNo, 10)} Açık Adisyon (#${adId})</span>
                        <div class="d-flex align-items-center gap-1">
                            ${kaporaBadge}
                            ${indBadge}
                            <span class="badge bg-danger fs-6">${formatTl(data.seciliTutar)}</span>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr><th>Ürün</th><th class="text-center">Ad</th><th class="text-end">Tutar</th><th>Durum</th><th class="text-end">İşlem</th></tr>
                            </thead>
                            <tbody>${rowsHtml}</tbody>
                        </table>
                    </div>
                </div>`;
        }
    }
}

/* ============================================================================
   KASA DOM GÜNCELLEME (Form/indirim/bölme değerlerini korur)
   ============================================================================ */
function updateKasaDOM(data, state) {
    const countEl = document.getElementById('kasaAcikCount');
    const tutarEl = document.getElementById('kasaAcikTutar');
    if (countEl) countEl.textContent = `${data.acikAdisyonSayisi} Masa`;
    if (tutarEl) tutarEl.textContent = formatTl(data.toplamAcikTutar);

    const maxSid = parseInt(data.maxSiparisId || 0, 10);
    if (state.initialized && maxSid > state.lastMaxSiparisId) {
        showAppToast('Yeni Adisyon Hareketi', 'Masalardan yeni sipariş işlendi.', 'info');
    }
    if (maxSid > state.lastMaxSiparisId) {
        state.lastMaxSiparisId = maxSid;
    }

    const modalOpen = document.querySelector('.modal.show');
    const activeTag = document.activeElement ? document.activeElement.tagName : '';
    if (modalOpen || activeTag === 'SELECT' || activeTag === 'INPUT') return;

    const container = document.getElementById('kasaAcikAdisyonlarContainer');
    if (!container) return;

    const adisyonlar = data.acikAdisyonlar || [];
    const kasaSig = JSON.stringify(adisyonlar.map(a => ({
        id: a.AdisyonİD,
        t: a.ToplamTutar,
        at: a.AraToplam,
        it: a.IndirimTipi,
        iv: a.IndirimDegeri,
        kp: a.KaporaTutari,
        k: (a.Kalemler || []).map(d => [d.SiparişDetayİD, d.Adet, d.SiparişDurumu, d.IptalSebebi])
    })));
    if (state.lastKasaSignature === kasaSig) {
        return;
    }
    state.lastKasaSignature = kasaSig;

    // Mevcut kullanıcı seçimlerini sakla
    const savedState = {};
    container.querySelectorAll('.js-kasa-calc-box').forEach(box => {
        const form = box.querySelector('form[data-adisyon-form]');
        if (!form) return;
        const id = form.getAttribute('data-adisyon-form');
        const pay = form.querySelector('input[name="odeme_turu"]:checked');
        const discType = form.querySelector('select[name="indirim_tipi"]');
        const discVal = form.querySelector('input[name="indirim_degeri"]');
        const splitInput = box.querySelector('.js-split-count');
        savedState[id] = {
            pay: pay ? pay.value : 'Nakit',
            userEdited: form.getAttribute('data-user-disc-edited') === '1',
            discType: discType ? discType.value : 'Yok',
            discVal: discVal ? discVal.value : '0',
            split: splitInput ? splitInput.value : '1'
        };
    });

    if (adisyonlar.length === 0) {
        container.innerHTML = `
            <div class="card shadow-sm p-5 text-center text-muted mb-4">
                <i class="bi bi-check2-circle fs-1 text-success d-block mb-2"></i>
                <h5>Şu anda açık bir masa adisyonu bulunmamaktadır.</h5>
            </div>`;
        return;
    }

    container.innerHTML = `<div class="row g-4 mb-4">` + adisyonlar.map(a => {
        const adId = parseInt(a.AdisyonİD, 10);
        const prev = savedState[String(adId)];
        const stSaved = {
            pay: prev ? prev.pay : 'Nakit',
            userEdited: prev ? prev.userEdited : false,
            discType: (prev && prev.userEdited) ? prev.discType : (a.IndirimTipi || 'Yok'),
            discVal: (prev && prev.userEdited) ? prev.discVal : String(a.IndirimDegeri || 0),
            split: prev ? prev.split : '1'
        };
        const araToplam = parseFloat(a.AraToplam || a.ToplamTutar || 0);
        const kaporaTutari = parseFloat(a.KaporaTutari || 0);
        const telafiVar = parseInt(a.TelafiIndirimi || 0, 10) === 1;
        const kalemler = a.Kalemler || [];
        const hazirlananAdet = kalemler.filter(d => (d.SiparişDurumu || '') === 'Hazırlanıyor').length;
        const telafiBadge = (telafiVar || ((a.IndirimTipi || '') === 'Yuzde' && parseFloat(a.IndirimDegeri || 0) > 0))
            ? `<div class="badge bg-warning text-dark w-100 py-1 mb-2 text-wrap"><i class="bi bi-award-fill me-1"></i>${telafiVar ? 'Rezervasyon telafi indirimi tanımlı' : 'Tanımlı indirim mevcut'} (${a.IndirimTipi === 'Yuzde' ? '%' + parseFloat(a.IndirimDegeri) : formatTl(a.IndirimDegeri)})</div>`
            : '';

        const kalemHtml = kalemler.length === 0
            ? `<p class="small text-muted text-center py-3">Henüz ürün girilmemiş.</p>`
            : `<table class="table table-sm table-borderless mb-0 small"><tbody>` + kalemler.map(d => {
                const st = d.SiparişDurumu || 'Hazırlanıyor';
                const isIkram = (d.IptalSebebi === 'İkram');
                const bCls = st === 'Hazır'
                    ? 'bg-success-subtle text-success border border-success-subtle'
                    : (st === 'Teslim Edildi' ? 'bg-info-subtle text-info border border-info-subtle' : 'bg-warning-subtle text-warning border border-warning-subtle');
                return `<tr>
                    <td><span class="fw-semibold text-dark">${parseInt(d.Adet, 10)}x ${escHtml(d.ÜrünAdı)}</span>
                    ${isIkram ? '<span class="badge bg-success ms-1" style="font-size:0.65rem;">İkram</span>' : `<span class="badge ${bCls} ms-1" style="font-size:0.65rem;">${escHtml(st)}</span>`}</td>
                    <td class="text-end text-muted">${formatTl(d.KalemTutar)}</td>
                </tr>`;
            }).join('') + `</tbody></table>`;

        return `
            <div class="col-lg-6 col-xl-4">
                <div class="card h-100 shadow-sm border-2 border-primary">
                    <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center py-2 px-3">
                        <div>
                            <span class="badge bg-warning text-dark fs-6 me-1">Masa ${escHtml(a.MasaNo)}</span>
                            <span class="small text-secondary">Adisyon #${adId}</span>
                        </div>
                        <div class="d-flex align-items-center gap-1">
                            <a href="adisyon_yazdir.php?id=${adId}" target="_blank" class="btn btn-outline-light btn-sm py-0 px-2" title="Adisyon Fişi Yazdır">
                                <i class="bi bi-printer"></i>
                            </a>
                            <span class="badge bg-danger">Açık</span>
                        </div>
                    </div>
                    <div class="card-body p-3 d-flex flex-column">
                        <div class="d-flex justify-content-between small text-muted mb-2 pb-2 border-bottom">
                            <span><i class="bi bi-clock me-1"></i> ${escHtml(a.Saat || '')}</span>
                            <span><i class="bi bi-person me-1"></i> ${escHtml(a.PersonelAd || 'Bilinmiyor')}</span>
                        </div>
                        <div class="flex-grow-1 overflow-auto pe-1 mb-3" style="max-height: 165px;">
                            ${kalemHtml}
                        </div>
                        <div class="border-top pt-3 mt-auto bg-light p-3 rounded-3 js-kasa-calc-box">
                            ${telafiBadge}
                            <form method="POST" action="index.php" data-adisyon-form="${adId}" data-ara-toplam="${araToplam}" data-kapora="${kaporaTutari}" data-user-disc-edited="${stSaved.userEdited ? '1' : '0'}" onsubmit="return confirmKasaClose(this, ${parseInt(a.MasaNo, 10)}, ${hazirlananAdet})">
                                <input type="hidden" name="action" value="close_bill">
                                <input type="hidden" name="adisyon_id" value="${adId}">

                                <div class="d-flex justify-content-between small text-muted mb-1">
                                    <span>Ara Toplam:</span>
                                    <strong>${formatTl(araToplam)}</strong>
                                </div>
                                <div class="d-flex justify-content-between small text-danger mb-1 js-disc-row d-none">
                                    <span>İndirim:</span>
                                    <strong class="js-disc-amt">-0,00 ₺</strong>
                                </div>
                                ${kaporaTutari > 0 ? `<div class="d-flex justify-content-between small text-primary mb-1"><span>Ödenen Kapora:</span><strong class="js-kapora-mahsup">-${formatTl(kaporaTutari)}</strong></div>` : ''}
                                <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">
                                    <span class="fw-bold text-dark">Net Tahsilat:</span>
                                    <span class="fs-4 fw-bold text-success js-net-total">${formatTl(araToplam)}</span>
                                </div>

                                <!-- İndirim -->
                                <div class="row g-1 mb-2">
                                    <div class="col-5">
                                        <select name="indirim_tipi" class="form-select form-select-sm js-disc-type" onchange="if(window.markUserDiscEdited)markUserDiscEdited(this); recalcKasaCard(this)">
                                            <option value="Yok" ${stSaved.discType === 'Yok' ? 'selected' : ''}>İndirim Yok</option>
                                            <option value="Yuzde" ${stSaved.discType === 'Yuzde' ? 'selected' : ''}>% Yüzde</option>
                                            <option value="Tutar" ${stSaved.discType === 'Tutar' ? 'selected' : ''}>₺ Sabit</option>
                                        </select>
                                    </div>
                                    <div class="col-7">
                                        <input type="number" step="0.5" min="0" name="indirim_degeri" value="${escHtml(stSaved.discVal)}" class="form-control form-control-sm js-disc-val" placeholder="İndirim" oninput="if(window.markUserDiscEdited)markUserDiscEdited(this); recalcKasaCard(this)">
                                    </div>
                                </div>

                                <!-- Ödeme Yöntemi -->
                                <div class="btn-group w-100 mb-2" role="group">
                                    <input type="radio" class="btn-check" name="odeme_turu" id="payNakit_${adId}" value="Nakit" ${stSaved.pay === 'Nakit' ? 'checked' : ''}>
                                    <label class="btn btn-outline-success btn-sm fw-semibold" for="payNakit_${adId}">Nakit</label>
                                    <input type="radio" class="btn-check" name="odeme_turu" id="payKart_${adId}" value="Kredi Kartı" ${stSaved.pay === 'Kredi Kartı' ? 'checked' : ''}>
                                    <label class="btn btn-outline-primary btn-sm fw-semibold" for="payKart_${adId}">Kredi Kartı</label>
                                </div>

                                <button type="submit" class="btn btn-success btn-sm w-100 fw-bold shadow-sm py-2">
                                    <i class="bi bi-check2-circle me-1"></i> Ödemeyi Al ve Adisyonu Kapat
                                </button>
                            </form>

                            <!-- Alman Usulü / Kişi Sayısına Böl (Form dışında) -->
                            <div class="input-group input-group-sm mt-2">
                                <span class="input-group-text bg-white">Kişi Böl</span>
                                <input type="number" min="1" max="50" value="${escHtml(stSaved.split)}" class="form-control js-split-count" oninput="recalcKasaCard(this)">
                                <span class="input-group-text bg-white fw-bold text-primary js-split-result">Kişi Başı: ${formatTl(araToplam)}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>`;
    }).join('') + `</div>`;

    container.querySelectorAll('form[data-adisyon-form]').forEach(form => {
        const el = form.querySelector('.js-disc-type');
        if (el && typeof window.recalcKasaCard === 'function') {
            window.recalcKasaCard(el);
        }
    });
}
