document.addEventListener('DOMContentLoaded', () => {
    // Mobile nav toggle
    const navToggle = document.getElementById('navToggle');
    const navMenu = document.getElementById('navMenu');
    if (navToggle && navMenu) {
        navToggle.addEventListener('click', () => navMenu.classList.toggle('open'));
    }

    // Hero search tabs (Mobil / Motor / HP / One Way / Jangka Panjang)
    const searchTabs = document.querySelectorAll('.search-tab');
    const searchTypeInput = document.getElementById('searchType');
    const searchModeInput = document.getElementById('searchMode');
    const searchSubmitBtn = document.getElementById('searchSubmitBtn');

    searchTabs.forEach((tab) => {
        tab.addEventListener('click', () => {
            searchTabs.forEach((t) => t.classList.remove('active'));
            tab.classList.add('active');

            const type = tab.dataset.type || '';
            const mode = tab.dataset.mode || 'harian';
            if (searchTypeInput) searchTypeInput.value = type;
            if (searchModeInput) searchModeInput.value = mode;
            if (searchSubmitBtn) {
                const labelMap = {
                    mobil: 'Cari Mobil',
                    motor: 'Cari Motor',
                    hp: 'Cari HP',
                };
                searchSubmitBtn.textContent = labelMap[type] || 'Cari Unit';
            }
        });
    });

    // Category filter pills on home page
    const catTabs = document.querySelectorAll('[data-cat-filter]');
    const catCards = document.querySelectorAll('[data-cat-type]');
    catTabs.forEach((btn) => {
        btn.addEventListener('click', () => {
            catTabs.forEach((b) => b.classList.remove('active'));
            btn.classList.add('active');
            const filter = btn.dataset.catFilter;
            catCards.forEach((card) => {
                if (filter === 'all' || card.dataset.catType === filter) {
                    card.style.display = 'flex';
                } else {
                    card.style.display = 'none';
                }
            });
        });
    });
});

// Detail page booking calculator + live promo & availability checker
function initBookingCalculator(config) {
    const pickupInput = document.getElementById('pickup_date');
    const dropoffInput = document.getElementById('dropoff_date');
    const promoInput = document.getElementById('promo_code');
    const applyPromoBtn = document.getElementById('applyPromoBtn');
    const promoMsg = document.getElementById('promoMsg');
    const availMsg = document.getElementById('availMsg');
    const daysEl = document.getElementById('calcDays');
    const baseEl = document.getElementById('calcBase');
    const discEl = document.getElementById('calcDiscount');
    const depEl = document.getElementById('calcDeposit');
    const totalEl = document.getElementById('calcTotal');
    const grandEl = document.getElementById('calcGrand');

    const addonSelect = document.getElementById('addon_choice');
    const currencySelect = document.getElementById('currency_code');
    const addonPrices = { none: 0, kit: 25000, insurance: 50000, driver: 150000 };

    let promoDiscount = 0;

    const formatMoney = (numIdr) => {
        if (currencySelect && currencySelect.selectedOptions[0]) {
            const code = currencySelect.value;
            const rate = parseFloat(currencySelect.selectedOptions[0].dataset.rate || '1') || 1;
            if (code !== 'IDR' && rate > 0) {
                const conv = numIdr / rate;
                return code + ' ' + conv.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            }
        }
        return 'Rp ' + Math.round(numIdr).toLocaleString('id-ID');
    };

    function calcDays() {
        if (!pickupInput || !dropoffInput || !pickupInput.value || !dropoffInput.value) return 1;
        const d1 = new Date(pickupInput.value);
        const d2 = new Date(dropoffInput.value);
        const diff = Math.round((d2 - d1) / (1000 * 60 * 60 * 24));
        return diff >= 1 ? diff : 1;
    }

    function updateSummary() {
        const days = calcDays();
        const addonRate = addonSelect ? (addonPrices[addonSelect.value] || 0) : 0;
        const base = (config.dailyPrice + addonRate) * days;
        const netRent = Math.max(0, base - promoDiscount);
        const grand = netRent + config.deposit;

        if (daysEl) daysEl.textContent = days + ' hari';
        if (baseEl) baseEl.textContent = formatMoney(base);
        if (discEl) discEl.textContent = '-' + formatMoney(promoDiscount);
        if (depEl) depEl.textContent = formatMoney(config.deposit);
        if (totalEl) totalEl.textContent = formatMoney(netRent);
        if (grandEl) grandEl.textContent = formatMoney(grand);
    }

    async function checkAvailability() {
        if (!pickupInput || !dropoffInput || !availMsg) return;
        const url = `${config.baseUrl}backend/api/check_availability.php?item_id=${config.itemId}&pickup_date=${encodeURIComponent(pickupInput.value)}&dropoff_date=${encodeURIComponent(dropoffInput.value)}`;
        try {
            const res = await fetch(url);
            const data = await res.json();
            availMsg.textContent = data.message;
            availMsg.className = data.available ? 'alert alert-success' : 'alert alert-error';
            availMsg.style.display = 'block';
        } catch (err) {
            // ignore transient error
        }
    }

    async function checkPromo() {
        if (!promoInput || !promoMsg) return;
        const code = promoInput.value.trim();
        if (!code) {
            promoDiscount = 0;
            promoMsg.textContent = '';
            updateSummary();
            return;
        }
        const days = calcDays();
        const url = `${config.baseUrl}backend/api/check_promo.php?code=${encodeURIComponent(code)}&item_id=${config.itemId}&days=${days}`;
        try {
            const res = await fetch(url);
            const data = await res.json();
            if (data.valid) {
                promoDiscount = data.discount_amount || 0;
                promoMsg.style.color = '#166534';
                promoMsg.textContent = data.message;
            } else {
                promoDiscount = 0;
                promoMsg.style.color = '#991B1B';
                promoMsg.textContent = data.message;
            }
            updateSummary();
        } catch (err) {
            promoMsg.textContent = 'Gagal memeriksa kode promo.';
        }
    }

    if (pickupInput) {
        pickupInput.addEventListener('change', () => {
            if (dropoffInput && dropoffInput.value < pickupInput.value) {
                dropoffInput.value = pickupInput.value;
            }
            updateSummary();
            checkAvailability();
            if (promoInput && promoInput.value.trim()) checkPromo();
        });
    }
    if (dropoffInput) {
        dropoffInput.addEventListener('change', () => {
            updateSummary();
            checkAvailability();
            if (promoInput && promoInput.value.trim()) checkPromo();
        });
    }
    if (applyPromoBtn) {
        applyPromoBtn.addEventListener('click', checkPromo);
    }
    if (addonSelect) {
        addonSelect.addEventListener('change', updateSummary);
    }
    if (currencySelect) {
        currencySelect.addEventListener('change', updateSummary);
    }

    updateSummary();
    if (promoInput && promoInput.value.trim()) {
        checkPromo();
    }
}
