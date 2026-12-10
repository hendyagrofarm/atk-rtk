/**
 * Halaman "Scan Barcode" pengajuan dari stok.
 *
 * Kamera membaca barcode/QR berisi kode barang (items.code). Setiap kode dicari
 * lewat endpoint lookup lalu dimasukkan ke keranjang; scan ulang barang yang
 * sama menambah jumlahnya. Keranjang dikirim sebagai form biasa ke
 * staff.requests.store.
 */
import { Html5Qrcode, Html5QrcodeSupportedFormats } from 'html5-qrcode';

const root = document.getElementById('scan-request');

if (root) {
    const config = JSON.parse(document.getElementById('scan-config').textContent);

    const els = {
        entity: document.getElementById('entity_id'),
        warehouse: document.getElementById('warehouse_id'),
        startBtn: document.getElementById('scan-start'),
        stopBtn: document.getElementById('scan-stop'),
        reader: document.getElementById('scan-reader'),
        insecure: document.getElementById('scan-insecure'),
        status: document.getElementById('scan-status'),
        manualInput: document.getElementById('scan-manual-code'),
        manualBtn: document.getElementById('scan-manual-add'),
        cartBody: document.getElementById('scan-cart'),
        cartEmpty: document.getElementById('scan-cart-empty'),
        cartCount: document.getElementById('scan-cart-count'),
        submitBtn: document.getElementById('scan-submit'),
    };

    /** @type {{id:number, code:string, name:string, unit:string|null, stock:number|null, quantity:number, note:string}[]} */
    const cart = config.cart || [];

    let scanner = null;
    let lastCode = null;
    let lastCodeAt = 0;
    let busy = false;

    const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    }[c]));

    const setStatus = (message, tone = 'info') => {
        const tones = {
            info: 'border-sky-200 bg-sky-50 text-sky-700',
            success: 'border-emerald-200 bg-emerald-50 text-emerald-700',
            error: 'border-red-200 bg-red-50 text-red-700',
        };
        els.status.className = 'rounded-md border px-3 py-2 text-[11px] ' + tones[tone];
        els.status.textContent = message;
        els.status.classList.remove('hidden');
    };

    const feedback = (ok) => {
        try {
            const AudioCtx = window.AudioContext || window.webkitAudioContext;
            const ctx = new AudioCtx();
            const osc = ctx.createOscillator();
            osc.frequency.value = ok ? 1200 : 300;
            osc.connect(ctx.destination);
            osc.start();
            osc.stop(ctx.currentTime + (ok ? 0.08 : 0.25));
        } catch (e) {
            // Audio tidak wajib.
        }
        if (navigator.vibrate) {
            navigator.vibrate(ok ? 60 : [80, 60, 80]);
        }
    };

    const locationSelected = () => els.entity.value && els.warehouse.value;

    const lookup = async (code) => {
        const params = new URLSearchParams({
            code,
            entity_id: els.entity.value,
            warehouse_id: els.warehouse.value,
        });

        const response = await fetch(config.lookupUrl + '?' + params.toString(), {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        });

        const data = await response.json().catch(() => ({}));

        if (!response.ok) {
            const firstError = data.errors ? Object.values(data.errors)[0]?.[0] : null;
            throw new Error(firstError || data.message || 'Barang tidak dapat dicari.');
        }

        return data;
    };

    const render = () => {
        els.cartEmpty.classList.toggle('hidden', cart.length > 0);
        els.cartCount.textContent = cart.length;
        els.submitBtn.disabled = cart.length === 0;

        els.cartBody.innerHTML = cart.map((row, index) => {
            const stockKnown = row.stock !== null && row.stock !== undefined;
            const over = stockKnown && row.quantity > row.stock;
            let stockBadge = '<span class="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] text-slate-500">Stok: -</span>';

            if (stockKnown) {
                stockBadge = `<span class="rounded px-1.5 py-0.5 text-[10px] font-semibold ${row.stock > 0 ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-700'}">Stok: ${row.stock} ${escapeHtml(row.unit)}</span>`;
            } else if (typeof row.available === 'boolean') {
                // Halaman tanpa login hanya menampilkan tersedia/kosong, bukan jumlah stok.
                stockBadge = row.available
                    ? '<span class="rounded bg-emerald-50 px-1.5 py-0.5 text-[10px] font-semibold text-emerald-700">Tersedia</span>'
                    : '<span class="rounded bg-red-50 px-1.5 py-0.5 text-[10px] font-semibold text-red-700">Stok kosong</span>';
            }

            return `
                <div class="space-y-2 border-b border-slate-100 px-3 py-3 last:border-b-0" data-index="${index}">
                    <input type="hidden" name="items[${index}][item_id]" value="${row.id}">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="truncate text-xs font-semibold text-slate-800">${escapeHtml(row.name)}</p>
                            <p class="text-[10px] text-slate-500">${escapeHtml(row.code)}</p>
                            <div class="mt-1">${stockBadge}</div>
                        </div>
                        <button type="button" data-action="remove"
                                class="shrink-0 rounded-md border border-red-200 px-2 py-1 text-[10px] font-semibold text-red-600 hover:bg-red-50">
                            Hapus
                        </button>
                    </div>
                    <div class="flex items-center gap-2">
                        <button type="button" data-action="dec"
                                class="h-8 w-8 rounded-md border border-slate-300 text-sm font-bold text-slate-700">&minus;</button>
                        <input type="number" min="1" name="items[${index}][quantity]" value="${row.quantity}" data-action="qty"
                               class="w-20 rounded-md border-slate-300 px-2 py-1 text-center text-xs" required>
                        <button type="button" data-action="inc"
                                class="h-8 w-8 rounded-md border border-slate-300 text-sm font-bold text-slate-700">+</button>
                        <span class="text-[11px] text-slate-500">${escapeHtml(row.unit)}</span>
                    </div>
                    ${over ? '<p class="text-[10px] text-amber-700">Jumlah melebihi stok. Pengajuan tetap bisa dikirim; approver menyetujui sesuai stok tersedia.</p>' : ''}
                    <input type="text" maxlength="255" name="items[${index}][note]" value="${escapeHtml(row.note)}" data-action="note"
                           placeholder="Catatan barang (opsional)"
                           class="block w-full rounded-md border-slate-300 px-2 py-1 text-[11px]">
                </div>`;
        }).join('');
    };

    /** Masukkan barang ke keranjang; barang yang sudah ada ditambah jumlahnya. */
    const addItem = (item) => {
        const existing = cart.find((row) => row.id === item.id);

        if (existing) {
            existing.quantity += 1;
            existing.stock = item.stock ?? null;
            existing.available = item.available;
        } else {
            cart.push({
                id: item.id,
                code: item.code,
                name: item.name,
                unit: item.unit,
                stock: item.stock ?? null,
                available: item.available,
                quantity: 1,
                note: '',
            });
        }

        render();
        setStatus(`${item.name} ditambahkan${existing ? ` (jumlah: ${existing.quantity})` : ''}.`, 'success');
    };

    const addCode = async (rawCode) => {
        const code = String(rawCode || '').trim();

        if (!code || busy) {
            return;
        }

        if (!locationSelected()) {
            setStatus('Pilih entitas dan gudang terlebih dahulu.', 'error');
            feedback(false);
            return;
        }

        busy = true;

        try {
            addItem(await lookup(code));
            feedback(true);
        } catch (error) {
            setStatus(error.message, 'error');
            feedback(false);
        } finally {
            busy = false;
        }
    };

    const refreshStocks = async () => {
        if (!locationSelected() || cart.length === 0) {
            cart.forEach((row) => { row.stock = null; row.available = undefined; });
            render();
            return;
        }

        await Promise.all(cart.map(async (row) => {
            try {
                const found = await lookup(row.code);
                row.stock = found.stock;
                row.available = found.available;
            } catch (e) {
                row.stock = null;
                row.available = undefined;
            }
        }));

        render();
    };

    const onScan = (decodedText) => {
        const now = Date.now();

        // Kamera membaca kode yang sama berkali-kali per detik; beri jeda.
        if (decodedText === lastCode && now - lastCodeAt < 2000) {
            return;
        }

        lastCode = decodedText;
        lastCodeAt = now;
        addCode(decodedText);
    };

    const startCamera = async () => {
        if (!locationSelected()) {
            setStatus('Pilih entitas dan gudang terlebih dahulu.', 'error');
            return;
        }

        scanner = scanner || new Html5Qrcode('scan-reader', {
            verbose: false,
            formatsToSupport: [
                Html5QrcodeSupportedFormats.QR_CODE,
                Html5QrcodeSupportedFormats.CODE_128,
                Html5QrcodeSupportedFormats.CODE_39,
                Html5QrcodeSupportedFormats.EAN_13,
                Html5QrcodeSupportedFormats.EAN_8,
                Html5QrcodeSupportedFormats.UPC_A,
                Html5QrcodeSupportedFormats.UPC_E,
            ],
        });

        try {
            els.reader.classList.remove('hidden');
            await scanner.start(
                { facingMode: 'environment' },
                { fps: 10, qrbox: (w, h) => ({ width: Math.min(w * 0.85, 320), height: Math.min(h * 0.6, 180) }) },
                onScan,
                () => {},
            );
            els.startBtn.classList.add('hidden');
            els.stopBtn.classList.remove('hidden');
            setStatus('Arahkan kamera ke barcode barang.', 'info');
        } catch (error) {
            els.reader.classList.add('hidden');
            setStatus('Kamera tidak dapat dibuka. Pastikan izin kamera diberikan. (' + (error?.message || error) + ')', 'error');
        }
    };

    const stopCamera = async () => {
        if (scanner && scanner.isScanning) {
            await scanner.stop().catch(() => {});
        }
        els.reader.classList.add('hidden');
        els.stopBtn.classList.add('hidden');
        els.startBtn.classList.remove('hidden');
    };

    // Kamera browser hanya bisa diakses lewat HTTPS atau localhost.
    if (!window.isSecureContext || !navigator.mediaDevices) {
        els.insecure.classList.remove('hidden');
        els.startBtn.disabled = true;
    }

    els.startBtn.addEventListener('click', startCamera);
    els.stopBtn.addEventListener('click', stopCamera);

    els.manualBtn.addEventListener('click', () => {
        addCode(els.manualInput.value);
        els.manualInput.value = '';
        els.manualInput.focus();
    });

    els.manualInput.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            els.manualBtn.click();
        }
    });

    els.entity.addEventListener('change', refreshStocks);
    els.warehouse.addEventListener('change', refreshStocks);

    els.cartBody.addEventListener('click', (event) => {
        const action = event.target.dataset.action;
        const rowEl = event.target.closest('[data-index]');

        if (!action || !rowEl) {
            return;
        }

        const row = cart[Number(rowEl.dataset.index)];

        if (action === 'remove') {
            cart.splice(Number(rowEl.dataset.index), 1);
        } else if (action === 'inc') {
            row.quantity += 1;
        } else if (action === 'dec') {
            row.quantity = Math.max(1, row.quantity - 1);
        } else {
            return;
        }

        render();
    });

    els.cartBody.addEventListener('change', (event) => {
        const rowEl = event.target.closest('[data-index]');

        if (!rowEl) {
            return;
        }

        const row = cart[Number(rowEl.dataset.index)];

        if (event.target.dataset.action === 'qty') {
            row.quantity = Math.max(1, parseInt(event.target.value, 10) || 1);
            render();
        } else if (event.target.dataset.action === 'note') {
            row.note = event.target.value;
        }
    });

    root.querySelector('form').addEventListener('submit', (event) => {
        if (cart.length === 0) {
            event.preventDefault();
            setStatus('Keranjang masih kosong. Pilih atau scan minimal satu barang.', 'error');
            return;
        }
        stopCamera();
    });

    window.addEventListener('pagehide', stopCamera);

    /*
     * Daftar barang tersedia (halaman Ambil Barang). Muncul bila config.itemsUrl
     * ada: barang dengan stok di lokasi terpilih, bisa dicari dan difilter kategori.
     */
    const picker = {
        list: document.getElementById('item-list'),
        search: document.getElementById('item-search'),
        category: document.getElementById('item-category'),
        status: document.getElementById('item-list-status'),
    };

    if (config.itemsUrl && picker.list) {
        let available = [];

        const showPickerStatus = (message) => {
            picker.status.textContent = message;
            picker.status.classList.toggle('hidden', !message);
        };

        const renderPicker = () => {
            const term = picker.search.value.trim().toLowerCase();
            const category = picker.category.value;

            const shown = available.filter((item) => (!category || item.category === category)
                && (!term || item.name.toLowerCase().includes(term) || item.code.toLowerCase().includes(term)));

            picker.list.innerHTML = shown.map((item) => {
                const inCart = cart.find((row) => row.id === item.id);

                return `
                    <li class="flex items-center justify-between gap-2 px-3 py-2">
                        <div class="min-w-0">
                            <p class="truncate text-xs font-semibold text-slate-800">${escapeHtml(item.name)}</p>
                            <p class="text-[10px] text-slate-500">${escapeHtml(item.category || 'Tanpa kategori')} &middot; ${escapeHtml(item.unit)}</p>
                        </div>
                        <button type="button" data-item-id="${item.id}"
                                class="shrink-0 rounded-md px-3 py-1.5 text-[11px] font-semibold ${inCart ? 'border border-emerald-300 bg-emerald-50 text-emerald-700' : 'bg-emerald-600 text-white hover:bg-emerald-700'}">
                            ${inCart ? `+1 (${inCart.quantity})` : 'Ambil'}
                        </button>
                    </li>`;
            }).join('');

            if (!locationSelected()) {
                showPickerStatus('Pilih perusahaan dan gudang untuk melihat barang yang tersedia.');
            } else if (available.length === 0) {
                showPickerStatus('Belum ada barang yang tersedia di gudang ini.');
            } else if (shown.length === 0) {
                showPickerStatus('Tidak ada barang yang cocok dengan pencarian.');
            } else {
                showPickerStatus('');
            }
        };

        const loadAvailable = async () => {
            available = [];
            picker.category.innerHTML = '<option value="">Semua kategori</option>';

            if (!locationSelected()) {
                renderPicker();
                return;
            }

            showPickerStatus('Memuat daftar barang...');

            try {
                const params = new URLSearchParams({ entity_id: els.entity.value, warehouse_id: els.warehouse.value });
                const response = await fetch(config.itemsUrl + '?' + params.toString(), {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });

                if (!response.ok) {
                    throw new Error();
                }

                available = (await response.json()).items || [];
            } catch (e) {
                showPickerStatus('Daftar barang gagal dimuat. Muat ulang halaman.');
                return;
            }

            [...new Set(available.map((item) => item.category).filter(Boolean))].sort().forEach((name) => {
                const option = document.createElement('option');
                option.value = name;
                option.textContent = name;
                picker.category.appendChild(option);
            });

            renderPicker();
        };

        picker.list.addEventListener('click', (event) => {
            const button = event.target.closest('[data-item-id]');

            if (!button) {
                return;
            }

            const item = available.find((row) => row.id === Number(button.dataset.itemId));

            if (item) {
                addItem({ ...item, stock: null, available: true });
                renderPicker();
            }
        });

        picker.search.addEventListener('input', renderPicker);
        picker.category.addEventListener('change', renderPicker);
        els.entity.addEventListener('change', loadAvailable);
        els.warehouse.addEventListener('change', loadAvailable);
        // Tombol pada daftar menampilkan jumlah di keranjang; segarkan saat keranjang berubah.
        els.cartBody.addEventListener('click', () => setTimeout(renderPicker));
        els.cartBody.addEventListener('change', () => setTimeout(renderPicker));

        loadAvailable();
    }

    render();
    refreshStocks();
}
