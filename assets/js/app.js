// Restoran Otomasyonu Genel İstemci Scripti & Sepet Yönetimi
let cart = [];

function escapeHtml(str) {
    return String(str ?? '').replace(/[&<>"']/g, function (c) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
}

function getCartStorageKey() {
    if (typeof window.ACTIVE_CART_MASA_ID !== 'undefined' && parseInt(window.ACTIVE_CART_MASA_ID, 10) > 0) {
        return 'restaurant_cart_masa_' + parseInt(window.ACTIVE_CART_MASA_ID, 10);
    }
    const activeInp = document.querySelector('.js-active-masa-id, #orderForm input[name="masa_id"]');
    if (activeInp && parseInt(activeInp.value, 10) > 0) {
        return 'restaurant_cart_masa_' + parseInt(activeInp.value, 10);
    }
    return 'restaurant_cart';
}

function loadCart() {
    try {
        if (window.CLEAR_CART_ON_LOAD) {
            sessionStorage.removeItem(getCartStorageKey());
            sessionStorage.removeItem('restaurant_cart');
            window.CLEAR_CART_ON_LOAD = false;
            cart = [];
            updateCartUI();
            return;
        }
        const saved = sessionStorage.getItem(getCartStorageKey());
        if (saved) {
            const parsed = JSON.parse(saved);
            cart = Array.isArray(parsed) ? parsed : [];
        } else {
            cart = [];
        }
    } catch (e) {
        cart = [];
    }
    updateCartUI();
}

function saveCart() {
    try {
        sessionStorage.setItem(getCartStorageKey(), JSON.stringify(cart));
    } catch (e) {}
    updateCartUI();
}

function addToCart(id, name, price, maxStock, categoryId = null) {
    id = parseInt(id);
    price = parseFloat(price);
    maxStock = parseInt(maxStock);
    if (categoryId === null) {
        const qtyEl = document.querySelector(`.js-pos-qty[data-product-id="${id}"]`);
        const rowEl = qtyEl ? qtyEl.closest('.product-item') : null;
        if (rowEl) {
            categoryId = parseInt(rowEl.getAttribute('data-category-id') || '0', 10) || null;
        }
    }

    if (maxStock <= 0) {
        alert('Bu ürün tükenmiştir, sepete eklenemez!');
        return;
    }

    const existing = cart.find(item => item.id === id);
    if (existing) {
        if (existing.quantity + 1 > maxStock) {
            alert('Maksimum mevcut stok miktarına (' + maxStock + ') ulaştınız.');
            return;
        }
        existing.quantity += 1;
        if (categoryId && !existing.categoryId) existing.categoryId = categoryId;
    } else {
        cart.push({
            id: id,
            name: name,
            price: price,
            quantity: 1,
            maxStock: maxStock,
            categoryId: categoryId
        });
    }

    saveCart();

    // Açık değilse offcanvas bildirim toast veya minik açılış
    const countBadge = document.getElementById('cartCountBadge');
    if (countBadge) {
        countBadge.classList.add('bg-success');
        setTimeout(() => countBadge.classList.remove('bg-success'), 400);
    }
}

function changeQuantity(id, delta) {
    id = parseInt(id);
    const item = cart.find(i => i.id === id);
    if (!item) return;

    const newQty = item.quantity + delta;
    if (newQty <= 0) {
        removeFromCart(id);
        return;
    }
    if (newQty > item.maxStock) {
        alert('Maksimum mevcut stok (' + item.maxStock + ') aşılamaz.');
        return;
    }
    item.quantity = newQty;
    saveCart();
}

function removeFromCart(id) {
    id = parseInt(id);
    cart = cart.filter(i => i.id !== id);
    saveCart();
}

function clearCart() {
    cart = [];
    saveCart();
}

function updateCartUI() {
    const countBadge = document.getElementById('cartCountBadge');
    const cartItemsContainer = document.getElementById('cartItemsContainer');
    const cartTotalElement = document.getElementById('cartTotalElement');
    const cartSubmitBtn = document.getElementById('cartSubmitBtn');
    const cartDataInput = document.getElementById('cartDataInput');

    let totalCount = 0;
    let totalPrice = 0;

    cart.forEach(item => {
        totalCount += item.quantity;
        totalPrice += (item.quantity * item.price);
    });

    if (countBadge) {
        countBadge.innerText = totalCount;
    }

    if (cartTotalElement) {
        cartTotalElement.innerText = totalPrice.toLocaleString('tr-TR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ₺';
    }

    if (cartDataInput) {
        cartDataInput.value = JSON.stringify(cart);
    }
    document.querySelectorAll('.js-cart-data-input').forEach(inp => {
        inp.value = JSON.stringify(cart);
    });

    if (cartSubmitBtn) {
        cartSubmitBtn.disabled = (cart.length === 0);
    }
    document.querySelectorAll('.js-cart-submit-btn').forEach(btn => {
        btn.disabled = (cart.length === 0);
    });

    const formattedTotal = totalPrice.toLocaleString('tr-TR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ₺';
    const modalCartSummary = document.getElementById('modalCartSummaryText');
    if (modalCartSummary) {
        modalCartSummary.textContent = `Sepet: ${totalCount} Ürün • ${formattedTotal}`;
    }

    // Kategori başlıklarındaki sepet rozetlerini güncelle
    const catCounts = {};
    cart.forEach(item => {
        let cid = item.categoryId;
        if (!cid) {
            const qEl = document.querySelector(`.js-pos-qty[data-product-id="${item.id}"]`);
            const rowEl = qEl ? qEl.closest('.product-item') : null;
            if (rowEl) cid = parseInt(rowEl.getAttribute('data-category-id') || '0', 10);
        }
        if (cid) {
            catCounts[cid] = (catCounts[cid] || 0) + item.quantity;
        }
    });
    document.querySelectorAll('.js-cat-cart-badge[data-category-id]').forEach(badge => {
        const cid = parseInt(badge.getAttribute('data-category-id') || '0', 10);
        const cnt = catCounts[cid] || 0;
        badge.textContent = cnt > 0 ? `${cnt} sepette` : '0';
        badge.classList.toggle('d-none', cnt === 0);
    });
    const unifiedCartLabel = document.getElementById('unifiedCartLabel');
    if (unifiedCartLabel) {
        unifiedCartLabel.textContent = `Sepeti Gör (${totalCount} • ${formattedTotal})`;
    }
    const unifiedCartBtn = document.getElementById('unifiedCartBtn');
    if (unifiedCartBtn) {
        unifiedCartBtn.classList.toggle('btn-success', totalCount > 0);
        unifiedCartBtn.classList.toggle('btn-outline-light', totalCount === 0);
    }

    const garsonStickyBar = document.getElementById('garsonStickyCartBar');
    const garsonStickyLabel = document.getElementById('garsonStickyCartLabel');
    if (garsonStickyBar && garsonStickyLabel) {
        garsonStickyBar.classList.toggle('d-none', totalCount === 0);
        garsonStickyLabel.textContent = `Sepeti Onayla (${totalCount} Ürün • ${formattedTotal})`;
    }

    document.querySelectorAll('.js-pos-qty[data-product-id]').forEach(el => {
        const pid = parseInt(el.getAttribute('data-product-id'), 10);
        const found = cart.find(i => i.id === pid);
        el.textContent = found ? String(found.quantity) : '0';
    });

    if (cartItemsContainer) {
        if (cart.length === 0) {
            cartItemsContainer.innerHTML = `
                <div class="text-center py-5 text-muted">
                    <i class="bi bi-cart-x fs-1 d-block mb-2"></i>
                    <p class="mb-0">Sepetiniz şu anda boş.</p>
                    <small>Menüden ürün ekleyerek başlayabilirsiniz.</small>
                </div>
            `;
        } else {
            let html = '';
            cart.forEach(item => {
                const subtotal = item.quantity * item.price;
                html += `
                    <div class="cart-item-row d-flex justify-content-between align-items-center">
                        <div class="flex-grow-1 me-2">
                            <h6 class="mb-0 fw-semibold text-dark">${escapeHtml(item.name)}</h6>
                            <small class="text-muted">${item.price.toFixed(2)} ₺ / adet</small>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <div class="btn-group btn-group-sm border rounded">
                                <button type="button" class="btn btn-light" onclick="changeQuantity(${item.id}, -1)">-</button>
                                <span class="px-2 py-1 fw-bold bg-white">${item.quantity}</span>
                                <button type="button" class="btn btn-light" onclick="changeQuantity(${item.id}, 1)">+</button>
                            </div>
                            <span class="fw-bold text-dark text-nowrap ms-1">${subtotal.toFixed(2)} ₺</span>
                            <button type="button" class="btn btn-sm text-danger p-0 ms-2" onclick="removeFromCart(${item.id})" title="Sil">
                                <i class="bi bi-trash"></i>
                            </button>
                        </div>
                    </div>
                `;
            });
            cartItemsContainer.innerHTML = html;
        }
    }
}

document.addEventListener('click', function (e) {
    const addBtn = e.target.closest('.js-add-to-cart-btn');
    if (addBtn) {
        const id = parseInt(addBtn.dataset.id || '0', 10);
        const name = addBtn.dataset.name || '';
        const price = parseFloat(addBtn.dataset.price || '0');
        const stock = parseInt(addBtn.dataset.stock || '0', 10);
        const catId = addBtn.dataset.categoryId ? parseInt(addBtn.dataset.categoryId, 10) : null;
        if (id > 0) {
            addToCart(id, name, price, stock, catId);
        }
    }
});

document.addEventListener('DOMContentLoaded', function () {
    loadCart();

    // Kategori + Arama + Stokta Olanlar birleşik filtreleme
    const filterButtons = document.querySelectorAll('[data-category-filter]');
    const productItems = document.querySelectorAll('.product-item');
    const searchInput = document.getElementById('menuSearchInput');
    const stockSwitch = document.getElementById('onlyInStockSwitch');
    const emptyStateEl = document.getElementById('menuEmptyState');
    let activeCategory = 'all';

    function applyMenuFilters() {
        const query = (searchInput ? searchInput.value : '').trim().toLocaleLowerCase('tr-TR');
        const onlyInStock = stockSwitch ? stockSwitch.checked : false;

        let visibleCount = 0;
        let matchingAllCount = 0;
        const catMatchCounts = {};

        productItems.forEach(item => {
            const itemCategory = item.getAttribute('data-category-id') || '';
            const itemName = (item.getAttribute('data-product-name') || '').toLocaleLowerCase('tr-TR');
            const inStock = item.getAttribute('data-in-stock') !== '0';

            const matchSearch = (query === '' || itemName.includes(query));
            const matchStock = (!onlyInStock || inStock);

            if (matchSearch && matchStock) {
                matchingAllCount++;
                catMatchCounts[itemCategory] = (catMatchCounts[itemCategory] || 0) + 1;
            }

            const matchCat = (activeCategory === 'all' || itemCategory === activeCategory);
            const show = (matchCat && matchSearch && matchStock);
            item.style.display = show ? '' : 'none';
            if (show) visibleCount++;
        });

        filterButtons.forEach(btn => {
            const cat = btn.getAttribute('data-category-filter');
            const baseLabel = btn.getAttribute('data-base-label') || '';
            if (cat === 'all') {
                btn.textContent = `Tümü (${matchingAllCount})`;
            } else if (baseLabel !== '') {
                const c = catMatchCounts[cat] || 0;
                btn.textContent = `${baseLabel} (${c})`;
            }
        });

        if (emptyStateEl) {
            emptyStateEl.classList.toggle('d-none', visibleCount > 0);
        }
    }

    window.resetMenuFilters = function () {
        if (searchInput) searchInput.value = '';
        if (stockSwitch) stockSwitch.checked = false;
        activeCategory = 'all';
        filterButtons.forEach(btn => {
            btn.classList.toggle('active', btn.getAttribute('data-category-filter') === 'all');
        });
        applyMenuFilters();
    };

    filterButtons.forEach(button => {
        button.addEventListener('click', function (e) {
            e.preventDefault();
            filterButtons.forEach(btn => btn.classList.remove('active'));
            this.classList.add('active');
            activeCategory = this.getAttribute('data-category-filter') || 'all';
            applyMenuFilters();
        });
    });

    if (searchInput) {
        searchInput.addEventListener('input', applyMenuFilters);
    }
    if (stockSwitch) {
        stockSwitch.addEventListener('change', applyMenuFilters);
    }

    // Garson Akordeon Menü Hızlı Arama & Masa Bazlı Akordeon Hafızası
    const garsonSearchInput = document.getElementById('garsonSearchInput');
    const garsonAccordion = document.getElementById('garsonCategoryAccordion');
    if (garsonSearchInput && garsonAccordion) {
        const getAccStorageKey = () => {
            const mId = (typeof window.ACTIVE_CART_MASA_ID !== 'undefined' && parseInt(window.ACTIVE_CART_MASA_ID, 10) > 0)
                ? parseInt(window.ACTIVE_CART_MASA_ID, 10)
                : 1;
            return 'garson_open_cat_masa_' + mId;
        };

        let savedOpenCollapseId = null;
        try {
            savedOpenCollapseId = sessionStorage.getItem(getAccStorageKey());
        } catch (e) {}
        if (!savedOpenCollapseId) {
            const firstOpen = garsonAccordion.querySelector('.accordion-collapse.show');
            if (firstOpen) savedOpenCollapseId = firstOpen.id;
        }

        function applySavedAccordion() {
            const items = garsonAccordion.querySelectorAll('.js-garson-acc-item');
            let targetId = null;
            try {
                targetId = sessionStorage.getItem(getAccStorageKey());
            } catch (e) {}
            if (!targetId) {
                const firstCollapse = garsonAccordion.querySelector('.accordion-collapse');
                if (firstCollapse) targetId = firstCollapse.id;
            }
            savedOpenCollapseId = targetId;
            items.forEach(accItem => {
                accItem.classList.remove('d-none');
                accItem.querySelectorAll('.product-item').forEach(r => r.classList.remove('d-none'));
                const collapseEl = accItem.querySelector('.accordion-collapse');
                const btnEl = accItem.querySelector('.accordion-button');
                if (collapseEl && btnEl) {
                    const shouldShow = (collapseEl.id === targetId);
                    collapseEl.classList.toggle('show', shouldShow);
                    btnEl.classList.toggle('collapsed', !shouldShow);
                    btnEl.setAttribute('aria-expanded', shouldShow ? 'true' : 'false');
                }
            });
        }

        applySavedAccordion();

        window.resetGarsonSearchAndAccordion = function () {
            garsonSearchInput.value = '';
            applySavedAccordion();
        };

        garsonAccordion.addEventListener('shown.bs.collapse', function (e) {
            if (garsonSearchInput.value.trim() === '') {
                savedOpenCollapseId = e.target.id;
                try {
                    sessionStorage.setItem(getAccStorageKey(), e.target.id);
                } catch (err) {}
            }
        });

        garsonSearchInput.addEventListener('input', function () {
            const q = this.value.trim().toLocaleLowerCase('tr-TR');
            const items = garsonAccordion.querySelectorAll('.js-garson-acc-item');

            items.forEach(accItem => {
                const rows = accItem.querySelectorAll('.product-item');
                let matchCount = 0;
                rows.forEach(r => {
                    const name = (r.getAttribute('data-product-name') || '').toLocaleLowerCase('tr-TR');
                    const matched = (q === '' || name.includes(q));
                    r.classList.toggle('d-none', !matched);
                    if (matched) matchCount++;
                });

                const collapseEl = accItem.querySelector('.accordion-collapse');
                const btnEl = accItem.querySelector('.accordion-button');
                if (q !== '') {
                    accItem.classList.toggle('d-none', matchCount === 0);
                    if (collapseEl && btnEl) {
                        collapseEl.classList.toggle('show', matchCount > 0);
                        btnEl.classList.toggle('collapsed', matchCount === 0);
                    }
                } else {
                    accItem.classList.remove('d-none');
                    if (collapseEl && btnEl) {
                        const shouldShow = (savedOpenCollapseId === collapseEl.id);
                        collapseEl.classList.toggle('show', shouldShow);
                        btnEl.classList.toggle('collapsed', !shouldShow);
                    }
                }
            });
        });
    }

    // Otomatik kapanan alert mesajları
    const alerts = document.querySelectorAll('.alert-dismissible');
    alerts.forEach(alert => {
        setTimeout(() => {
            const bsAlert = bootstrap.Alert.getOrCreateInstance(alert);
            if (bsAlert) bsAlert.close();
        }, 5000);
    });

    // Bootstrap Tooltip başlatma
    const tooltipTriggerList = document.querySelectorAll('[data-bs-toggle="tooltip"]');
    tooltipTriggerList.forEach(el => {
        new bootstrap.Tooltip(el);
    });
});

function showAppToast(title, message, variant = 'primary') {
    let container = document.getElementById('appToastContainer');
    if (!container) {
        container = document.createElement('div');
        container.id = 'appToastContainer';
        const hasBar = document.body.classList.contains('has-customer-bar') || document.getElementById('garsonStickyCartBar');
        container.className = 'toast-container position-fixed bottom-0 end-0 p-3';
        container.style.zIndex = '1090';
        if (hasBar) {
            container.style.bottom = '56px';
        }
        document.body.appendChild(container);
    }

    const bgClass = {
        success: 'text-bg-success',
        warning: 'text-bg-warning',
        danger: 'text-bg-danger',
        info: 'text-bg-info',
        primary: 'text-bg-dark'
    }[variant] || 'text-bg-dark';

    const toastEl = document.createElement('div');
    toastEl.className = `toast align-items-center ${bgClass} border-0 shadow-lg mb-2`;
    toastEl.setAttribute('role', 'alert');
    toastEl.setAttribute('aria-live', 'assertive');
    toastEl.setAttribute('aria-atomic', 'true');

    const safeTitle = String(title || '').replace(/[<>&"]/g, c => ({'<':'&lt;','>':'&gt;','&':'&amp;','"':'&quot;'}[c]));
    const safeMsg = String(message || '').replace(/[<>&"]/g, c => ({'<':'&lt;','>':'&gt;','&':'&amp;','"':'&quot;'}[c]));

    toastEl.innerHTML = `
        <div class="d-flex">
            <div class="toast-body">
                <strong class="d-block mb-1">${safeTitle}</strong>
                <span>${safeMsg}</span>
            </div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
        </div>
    `;
    container.appendChild(toastEl);
    const toast = new bootstrap.Toast(toastEl, { delay: 4500 });
    toastEl.addEventListener('hidden.bs.toast', () => toastEl.remove());
    toast.show();
}
