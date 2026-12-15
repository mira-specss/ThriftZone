/**
 * assets/js/main.js
 * ThriftZone – global JavaScript helpers.
 * No frameworks, plain ES6+.
 */

/* ── Utility: format price as Indonesian Rupiah ── */
function formatRupiah(num) {
    return 'Rp' + parseInt(num, 10)
        .toLocaleString('id-ID')       // e.g. 50.000
        .replace(/,/g, '.');           // ensure dots (id-ID already uses dots)
}

/* ── Wishlist / Cart add buttons: show toast feedback ── */
function showToast(message, type = 'success') {
    // Remove existing toasts
    document.querySelectorAll('.tz-toast').forEach(t => t.remove());

    const toast = document.createElement('div');
    toast.className = 'tz-toast tz-toast-' + type;
    toast.textContent = message;
    toast.style.cssText = `
        position: fixed;
        bottom: 24px;
        left: 50%;
        transform: translateX(-50%) translateY(0);
        background: ${type === 'success' ? '#0D9488' : '#EF4444'};
        color: #fff;
        padding: 12px 24px;
        border-radius: 50px;
        font-family: 'Poppins', sans-serif;
        font-size: 14px;
        font-weight: 600;
        box-shadow: 0 4px 16px rgba(0,0,0,.2);
        z-index: 9999;
        opacity: 0;
        transition: opacity .25s ease;
        pointer-events: none;
    `;
    document.body.appendChild(toast);

    // Fade in
    requestAnimationFrame(() => {
        toast.style.opacity = '1';
    });

    // Fade out and remove after 2.5 s
    setTimeout(() => {
        toast.style.opacity = '0';
        setTimeout(() => toast.remove(), 300);
    }, 2500);
}

/* ── Shared client-side photo optimizer (max 1600px, > 1.5 MB) ── */
window.optimizeImageFile = function (file) {
    return new Promise(resolve => {
        const optimizable = ['image/jpeg', 'image/png', 'image/webp'].includes(file?.type);
        if (!file || !optimizable || file.size <= 1.5 * 1024 * 1024) {
            resolve({ file, optimized: false });
            return;
        }

        const img = new Image();
        const objUrl = URL.createObjectURL(file);
        img.onload = function () {
            URL.revokeObjectURL(objUrl);
            const maxDim = 1600;
            let w = img.naturalWidth;
            let h = img.naturalHeight;
            if (w > maxDim || h > maxDim) {
                const ratio = Math.min(maxDim / w, maxDim / h);
                w = Math.round(w * ratio);
                h = Math.round(h * ratio);
            }
            const canvas = document.createElement('canvas');
            canvas.width = w;
            canvas.height = h;
            const ctx = canvas.getContext('2d');
            if (!ctx) {
                resolve({ file, optimized: false });
                return;
            }
            ctx.drawImage(img, 0, 0, w, h);

            const targetMime = file.type === 'image/png' ? 'image/png' : 'image/webp';
            canvas.toBlob(function (blob) {
                if (!blob || blob.size >= file.size) {
                    resolve({ file, optimized: false });
                    return;
                }
                const actualMime = blob.type || targetMime;
                const actualExt = actualMime === 'image/png' ? 'png' : (actualMime === 'image/webp' ? 'webp' : 'jpg');
                const baseName = (file.name || 'photo').replace(/\.[^.]+$/, '');
                const optFile = new File([blob], baseName + '.' + actualExt, {
                    type: actualMime,
                    lastModified: Date.now()
                });
                resolve({ file: optFile, optimized: true, width: w, height: h, beforeSize: file.size });
            }, targetMime, 0.85);
        };
        img.onerror = function () {
            URL.revokeObjectURL(objUrl);
            resolve({ file, optimized: false });
        };
        img.src = objUrl;
    });
};

/* ── Add to Cart (item detail page) ── */
document.addEventListener('DOMContentLoaded', function () {
    /* Mobile hamburger menu */
    const hamburgerBtn = document.getElementById('hamburgerBtn');
    const mobileNav = document.getElementById('mobileNav');
    if (hamburgerBtn && mobileNav) {
        hamburgerBtn.addEventListener('click', function () {
            const opening = mobileNav.hasAttribute('hidden');
            mobileNav.toggleAttribute('hidden', !opening);
            hamburgerBtn.setAttribute('aria-expanded', String(opening));
        });
        // Close the menu if the window grows to desktop size
        window.addEventListener('resize', function () {
            if (window.innerWidth > 768) {
                mobileNav.setAttribute('hidden', '');
                hamburgerBtn.setAttribute('aria-expanded', 'false');
            }
        });
    }
    /* Add to Cart button */
    const addCartBtn = document.getElementById('addCartBtn');
    if (addCartBtn) {
        addCartBtn.addEventListener('click', async function () {
            const itemId = this.dataset.itemId;
            addCartBtn.disabled = true;
            try {
                const res = await fetch('/api/cart.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'add', item_id: itemId })
                });
                const data = await res.json();
                if (data.success) {
                    showToast('✓ Ditambahkan ke keranjang!');
                    // Update badge in header
                    const badge = document.querySelector('.header-nav .nav-icon-link[href*="cart"] .badge');
                    if (badge) badge.textContent = data.cart_count;
                } else {
                    showToast(data.message || 'Gagal menambahkan.', 'error');
                    addCartBtn.disabled = false;
                }
            } catch {
                showToast('Koneksi error.', 'error');
                addCartBtn.disabled = false;
            }
        });
    }

    /* Add to Wishlist button */
    const addWishBtn = document.getElementById('addWishBtn');
    if (addWishBtn) {
        addWishBtn.addEventListener('click', async function () {
            const itemId = this.dataset.itemId;
            const isWished = this.dataset.wished === '1';
            try {
                const res = await fetch('/api/wishlist.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: isWished ? 'remove' : 'add',
                        item_id: itemId
                    })
                });
                const data = await res.json();
                if (data.success) {
                    if (data.wished) {
                        this.dataset.wished = '1';
                        this.innerHTML = '<i class="bi bi-heart-fill"></i> Di Wishlist';
                        this.classList.add('btn-primary');
                        this.classList.remove('btn-outline');
                    } else {
                        this.dataset.wished = '0';
                        this.innerHTML = '<i class="bi bi-heart"></i> Tambah Wishlist';
                        this.classList.remove('btn-primary');
                        this.classList.add('btn-outline');
                    }
                    showToast(data.message);
                } else {
                    showToast(data.message || 'Gagal.', 'error');
                }
            } catch {
                showToast('Koneksi error.', 'error');
            }
        });
    }

    /* Remove from cart (cart.php inline buttons) */
    document.querySelectorAll('.remove-cart-btn').forEach(btn => {
        btn.addEventListener('click', async function () {
            const itemId = this.dataset.itemId;
            const row = this.closest('tr');
            try {
                const res = await fetch('/api/cart.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'remove', item_id: itemId })
                });
                const data = await res.json();
                if (data.success) {
                    row?.remove();
                    // Update subtotal
                    const subEl = document.getElementById('cartSubtotal');
                    if (subEl && data.subtotal !== undefined) {
                        subEl.textContent = formatRupiah(data.subtotal);
                    }
                    if (data.cart_count === 0) {
                        location.reload();
                    }
                    showToast('Item dihapus dari keranjang.');
                } else {
                    showToast(data.message || 'Gagal menghapus.', 'error');
                }
            } catch {
                showToast('Koneksi error.', 'error');
            }
        });
    });

    /* Remove from wishlist (wishlist.php inline buttons) */
    document.querySelectorAll('.remove-wish-btn').forEach(btn => {
        btn.addEventListener('click', async function () {
            const itemId = this.dataset.itemId;
            const card = this.closest('.item-card-wrap');
            try {
                const res = await fetch('/api/wishlist.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'remove', item_id: itemId })
                });
                const data = await res.json();
                if (data.success) {
                    card?.remove();
                    showToast('Dihapus dari wishlist.');
                    const grid = document.getElementById('wishlistGrid');
                    if (grid && grid.children.length === 0) location.reload();
                } else {
                    showToast(data.message || 'Gagal.', 'error');
                }
            } catch {
                showToast('Koneksi error.', 'error');
            }
        });
    });

    /* Multi-photo gallery picker (min 1, max 8) + smart client-side compression on sell page */
    const photoInput      = document.getElementById('photoInput');
    const photoPicker     = document.getElementById('photoPickerInput');
    const addMoreBtn      = document.getElementById('addMorePhotosBtn');
    const multiGrid       = document.getElementById('multiPhotoGrid');
    const slotCounter     = document.getElementById('photoSlotCounter');
    const photoOptInfo    = document.getElementById('photoOptimizeInfo');

    if (photoInput && multiGrid && photoPicker && addMoreBtn) {
        const maxPhotos = parseInt(photoInput.dataset.maxPhotos || '8', 10) || 8;
        let selectedPhotos = []; // Array of { file, url }

        function syncInputFiles() {
            if (typeof DataTransfer === 'undefined') return;
            const dt = new DataTransfer();
            selectedPhotos.forEach(item => dt.items.add(item.file));
            photoInput.files = dt.files;
        }

        function renderMultiPhotoGrid() {
            // Remove existing preview tiles (keep addMoreBtn at the end)
            multiGrid.querySelectorAll('.multi-photo-tile').forEach(el => el.remove());

            selectedPhotos.forEach((entry, idx) => {
                const tile = document.createElement('div');
                tile.className = 'multi-photo-tile' + (idx === 0 ? ' is-cover' : '');
                tile.innerHTML = `
                    <img src="${entry.url}" alt="Foto ${idx + 1}">
                    <span class="multi-photo-badge ${idx === 0 ? 'badge-cover' : ''}">
                        ${idx === 0 ? 'Foto Utama' : '#' + (idx + 1)}
                    </span>
                    <button type="button" class="multi-photo-remove" data-idx="${idx}" title="Hapus foto">&times;</button>
                    <div class="multi-photo-controls">
                        ${idx > 0 ? `<button type="button" class="mp-ctrl-btn mp-left" data-idx="${idx}" title="Geser kiri"><i class="bi bi-arrow-left"></i></button>` : ''}
                        ${idx > 0 ? `<button type="button" class="mp-ctrl-btn mp-cover" data-idx="${idx}" title="Jadikan Foto Utama"><i class="bi bi-star-fill"></i></button>` : ''}
                        ${idx < selectedPhotos.length - 1 ? `<button type="button" class="mp-ctrl-btn mp-right" data-idx="${idx}" title="Geser kanan"><i class="bi bi-arrow-right"></i></button>` : ''}
                    </div>
                `;
                multiGrid.insertBefore(tile, addMoreBtn);
            });

            if (slotCounter) {
                slotCounter.textContent = `${selectedPhotos.length} / ${maxPhotos} foto`;
            }
            addMoreBtn.style.display = selectedPhotos.length >= maxPhotos ? 'none' : '';
            syncInputFiles();
        }

        addMoreBtn.addEventListener('click', function () {
            if (selectedPhotos.length >= maxPhotos) {
                showToast(`Maksimal ${maxPhotos} foto per barang.`, 'error');
                return;
            }
            photoPicker.value = '';
            photoPicker.click();
        });

        photoPicker.addEventListener('change', async function () {
            const incoming = [...(this.files || [])];
            if (incoming.length === 0) return;

            const remaining = maxPhotos - selectedPhotos.length;
            if (incoming.length > remaining) {
                showToast(`Maksimal ${maxPhotos} foto per barang. Hanya ${remaining} foto pertama yang ditambahkan.`, 'error');
            }
            const batch = incoming.slice(0, Math.max(0, remaining));
            let optimizedCount = 0;

            for (const rawFile of batch) {
                let finalFile = rawFile;
                if (typeof window.optimizeImageFile === 'function') {
                    const res = await window.optimizeImageFile(rawFile);
                    if (res && res.optimized && res.file) {
                        finalFile = res.file;
                        optimizedCount++;
                    }
                }
                const objUrl = URL.createObjectURL(finalFile);
                selectedPhotos.push({ file: finalFile, url: objUrl });
            }

            if (photoOptInfo && optimizedCount > 0) {
                photoOptInfo.textContent = `${optimizedCount} foto beresolusi tinggi otomatis dioptimalkan agar upload multi-foto lebih cepat.`;
                photoOptInfo.style.display = 'block';
            }

            renderMultiPhotoGrid();
        });

        multiGrid.addEventListener('click', function (e) {
            const removeBtn = e.target.closest('.multi-photo-remove');
            if (removeBtn) {
                const idx = parseInt(removeBtn.dataset.idx, 10);
                if (!isNaN(idx) && selectedPhotos[idx]) {
                    URL.revokeObjectURL(selectedPhotos[idx].url);
                    selectedPhotos.splice(idx, 1);
                    renderMultiPhotoGrid();
                }
                return;
            }
            const coverBtn = e.target.closest('.mp-cover');
            if (coverBtn) {
                const idx = parseInt(coverBtn.dataset.idx, 10);
                if (!isNaN(idx) && idx > 0 && selectedPhotos[idx]) {
                    const [moved] = selectedPhotos.splice(idx, 1);
                    selectedPhotos.unshift(moved);
                    renderMultiPhotoGrid();
                    showToast('Foto dijadikan Sampul Utama (Slide #1).');
                }
                return;
            }
            const leftBtn = e.target.closest('.mp-left');
            if (leftBtn) {
                const idx = parseInt(leftBtn.dataset.idx, 10);
                if (!isNaN(idx) && idx > 0 && selectedPhotos[idx]) {
                    const tmp = selectedPhotos[idx - 1];
                    selectedPhotos[idx - 1] = selectedPhotos[idx];
                    selectedPhotos[idx] = tmp;
                    renderMultiPhotoGrid();
                }
                return;
            }
            const rightBtn = e.target.closest('.mp-right');
            if (rightBtn) {
                const idx = parseInt(rightBtn.dataset.idx, 10);
                if (!isNaN(idx) && idx < selectedPhotos.length - 1 && selectedPhotos[idx]) {
                    const tmp = selectedPhotos[idx + 1];
                    selectedPhotos[idx + 1] = selectedPhotos[idx];
                    selectedPhotos[idx] = tmp;
                    renderMultiPhotoGrid();
                }
            }
        });

        renderMultiPhotoGrid();
    }

    /* Checkout form client-side validation */
    const checkoutForm = document.getElementById('checkoutForm');
    if (checkoutForm) {
        checkoutForm.addEventListener('submit', function (e) {
            let valid = true;
            const fields = ['fullname', 'address', 'phone', 'postal'];
            fields.forEach(id => {
                const el = document.getElementById(id);
                if (!el) return;
                if (!el.value.trim()) {
                    el.classList.add('is-invalid');
                    valid = false;
                } else {
                    el.classList.remove('is-invalid');
                }
            });
            // Phone: digits only, 8-15 chars
            const phone = document.getElementById('phone');
            if (phone && phone.value && !/^\d{8,15}$/.test(phone.value.replace(/\s/g, ''))) {
                phone.classList.add('is-invalid');
                valid = false;
            }
            // Postal: 5 digits
            const postal = document.getElementById('postal');
            if (postal && postal.value && !/^\d{5}$/.test(postal.value.trim())) {
                postal.classList.add('is-invalid');
                valid = false;
            }
            if (!valid) {
                e.preventDefault();
                showToast('Mohon lengkapi semua kolom dengan benar.', 'error');
            }
        });
    }

    /* Sell / Consignment form client-side validation */
    const sellForm = document.getElementById('sellForm');
    if (sellForm) {
        sellForm.addEventListener('submit', function (e) {
            let valid = true;
            ['title', 'price', 'category_id', 'courier_name', 'tracking_number'].forEach(id => {
                const el = document.getElementById(id);
                if (el && !el.value.trim()) {
                    el.classList.add('is-invalid');
                    valid = false;
                } else if (el) {
                    el.classList.remove('is-invalid');
                }
            });
            const photoEl = document.getElementById('photoInput');
            const maxPhotos = parseInt(photoEl?.dataset?.maxPhotos || '8', 10) || 8;
            if (photoEl && (!photoEl.files || photoEl.files.length === 0)) {
                photoEl.classList.add('is-invalid');
                valid = false;
            } else if (photoEl && photoEl.files.length > maxPhotos) {
                photoEl.classList.add('is-invalid');
                valid = false;
            } else if (photoEl) {
                photoEl.classList.remove('is-invalid');
            }
            if (!valid) {
                e.preventDefault();
                showToast(`Mohon lengkapi semua kolom wajib termasuk 1–${maxPhotos} foto barang, kurir, & nomor resi.`, 'error');
            }
        });
    }

});

/* Cancel order (payment page + My Orders) */
document.addEventListener('click', async function (e) {
    const btn = e.target.closest('.cancel-order-btn');
    if (!btn) return;
    if (!confirm('Yakin ingin membatalkan pesanan ini? Barang akan tersedia lagi untuk pembeli lain.')) return;

    btn.disabled = true;
    try {
        const res = await fetch('/api/cancel_order.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ order_id: btn.dataset.orderId })
        });
        const data = await res.json();
        if (data.success) {
            showToast('Pesanan dibatalkan.');
            setTimeout(() => { window.location.href = '/orders.php'; }, 700);
        } else {
            showToast(data.message || 'Gagal membatalkan.', 'error');
            btn.disabled = false;
        }
    } catch {
        showToast('Koneksi error.', 'error');
        btn.disabled = false;
    }
});

/* Complete order ("Pesanan Selesai" -> Release Escrow, Eco-Impact & Digital Wardrobe) */
document.addEventListener('click', async function (e) {
    const btn = e.target.closest('.complete-order-btn');
    if (!btn) return;

    const ok = confirm(
        'Konfirmasi pesanan telah diterima dengan baik?\n\n' +
        'Dana Escrow akan dilepas ke Seller, Eco-Impact Points dikreditkan, dan barang otomatis masuk ke Digital Wardrobe kamu.'
    );
    if (!ok) return;

    btn.disabled = true;
    const prevHtml = btn.innerHTML;
    btn.innerHTML = '<i class="bi bi-hourglass-split"></i> Memproses…';

    try {
        const res = await fetch('/api/order_action.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'complete',
                order_id: parseInt(btn.dataset.orderId, 10)
            })
        });
        const data = await res.json();
        if (data.success) {
            const eco = data.eco_earned || {};
            const ecoMsg = eco.points_earned
                ? ` (+${eco.co2_saved_kg} kg CO₂, +${eco.points_earned} Eco Points!)`
                : '';
            showToast('Pesanan selesai & masuk Digital Wardrobe!' + ecoMsg);
            setTimeout(() => { window.location.reload(); }, 1100);
        } else {
            showToast(data.message || 'Gagal menyelesaikan pesanan.', 'error');
            btn.disabled = false;
            btn.innerHTML = prevHtml;
        }
    } catch {
        showToast('Koneksi error.', 'error');
        btn.disabled = false;
        btn.innerHTML = prevHtml;
    }
});


/* Show / Hide Password toggle (login, register, change password) */
document.addEventListener('click', function (e) {
    const btn = e.target.closest('.password-toggle-btn');
    if (!btn) return;

    const wrap  = btn.closest('.password-field-wrap');
    const input = wrap ? wrap.querySelector('input') : null;
    if (!input) return;

    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    btn.setAttribute('aria-pressed', String(show));
    btn.setAttribute('aria-label', show ? 'Sembunyikan password' : 'Tampilkan password');
    btn.title = show ? 'Sembunyikan password' : 'Tampilkan password';

    const icon = btn.querySelector('i');
    if (icon) {
        icon.className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
    }
});

/* ── Tiered Commission Calculator (Single Source of Truth on Frontend) ──
 *   < Rp300.000              => 18% platform / 82% seller
 *   Rp300.000 - Rp1.500.000  => 13% platform / 87% seller
 *   > Rp1.500.000            =>  9% platform / 91% seller
 */
window.calculateTieredCommission = function (rawPrice) {
    const gross = Math.max(0, Number(rawPrice) || 0);
    let rate = 18;
    let tierKey = 'tier_1';
    let tierLabel = 'Tier 1 (< Rp300.000 · Komisi 18%)';

    if (gross > 1500000) {
        rate = 9;
        tierKey = 'tier_3';
        tierLabel = 'Tier 3 (> Rp1.500.000 · Komisi 9%)';
    } else if (gross >= 300000) {
        rate = 13;
        tierKey = 'tier_2';
        tierLabel = 'Tier 2 (Rp300.000 – Rp1.500.000 · Komisi 13%)';
    }

    const sellerRate = 100 - rate;
    const commission = Math.round(gross * (rate / 100));
    const sellerNet = Math.max(0, Math.round(gross - commission));

    return {
        gross,
        rate,
        sellerRate,
        commission,
        sellerNet,
        tierKey,
        tierLabel
    };
};

window.bindSellCommissionCalculator = function (priceInput) {
    if (!priceInput) return;

    const payoutHint = document.getElementById('payoutEstimateHint');
    const calcBox    = document.getElementById('commissionCalcBox');
    const tierBadge  = document.getElementById('calcTierBadge');
    const ratePill   = document.getElementById('calcRatePill');
    const grossVal   = document.getElementById('calcGrossVal');
    const feeLabel   = document.getElementById('calcFeeLabel');
    const feeVal     = document.getElementById('calcFeeVal');
    const netLabel   = document.getElementById('calcNetLabel');
    const netVal     = document.getElementById('calcNetVal');

    function render() {
        const val = parseInt(String(priceInput.value || '').replace(/\D/g, ''), 10) || 0;
        const res = window.calculateTieredCommission(val);

        if (payoutHint) {
            if (val > 0) {
                payoutHint.innerHTML = `Tarif aktif <strong>${res.rate}%</strong> &bull; Estimasi dana bersih (${res.sellerRate}%): `
                    + `<strong style="color:var(--color-teal);">Rp${res.sellerNet.toLocaleString('id-ID')}</strong>`;
            } else {
                payoutHint.textContent = 'Masukkan harga jual untuk melihat simulasi komisi bertingkat (18% / 13% / 9%).';
            }
        }

        if (calcBox) {
            if (tierBadge) tierBadge.textContent = val > 0 ? res.tierLabel : 'Tier otomatis menyesuaikan harga jual barang';
            if (ratePill) ratePill.textContent = `Komisi ${res.rate}%`;
            if (grossVal) grossVal.textContent = 'Rp' + res.gross.toLocaleString('id-ID');
            if (feeLabel) feeLabel.textContent = `Komisi QC & Platform (${res.rate}%)`;
            if (feeVal) feeVal.textContent = '-Rp' + res.commission.toLocaleString('id-ID');
            if (netLabel) netLabel.textContent = `Estimasi Masuk Wallet (${res.sellerRate}%)`;
            if (netVal) netVal.textContent = 'Rp' + res.sellerNet.toLocaleString('id-ID');

            calcBox.querySelectorAll('.commission-tier-chip').forEach(chip => {
                chip.classList.toggle('is-active', val > 0 && chip.dataset.tierKey === res.tierKey);
            });
        }
    }

    priceInput.addEventListener('input', render);
    render();
};

/* ── Copy Public Storefront Link Button (profile.php) ── */
document.addEventListener('click', async function (e) {
    const btn = e.target.closest('.copy-store-link-btn');
    if (!btn) return;

    const path = btn.dataset.copyPath || btn.dataset.copyUrl || '';
    if (!path) return;
    const fullUrl = /^https?:\/\//i.test(path)
        ? path
        : (window.location.origin + (path.startsWith('/') ? path : '/' + path));

    try {
        if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
            await navigator.clipboard.writeText(fullUrl);
        } else {
            const ta = document.createElement('textarea');
            ta.value = fullUrl;
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.select();
            document.execCommand('copy');
            ta.remove();
        }
        showToast('✓ Link etalase berhasil disalin!');
    } catch {
        showToast('Gagal menyalin link. Salin manual: ' + fullUrl, 'error');
    }
});
