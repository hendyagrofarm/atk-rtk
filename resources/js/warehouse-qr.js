/**
 * Halaman cetak QR "Ambil Barang": ubah setiap [data-qr-url] menjadi gambar QR (SVG).
 * QR dibuat di browser, jadi link tidak dikirim ke layanan luar.
 */
import QRCode from 'qrcode';

document.querySelectorAll('[data-qr-url]').forEach(async (el) => {
    try {
        el.innerHTML = await QRCode.toString(el.dataset.qrUrl, {
            type: 'svg',
            errorCorrectionLevel: 'M',
            margin: 1,
            color: { dark: '#0f172a', light: '#ffffff' },
        });
        el.querySelector('svg')?.setAttribute('role', 'img');
        el.querySelector('svg')?.setAttribute('aria-label', 'QR code: ' + el.dataset.qrUrl);
    } catch (e) {
        el.textContent = 'QR gagal dibuat.';
    }
});

document.getElementById('qr-print')?.addEventListener('click', () => window.print());
