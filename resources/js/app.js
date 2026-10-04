/**
 * Dukungan scanner HID/Bluetooth.
 *
 * Scanner jenis ini bertindak sebagai keyboard: mengetikkan digit dengan
 * jeda sangat singkat lalu menekan Enter. Kita kumpulkan ketikan yang
 * datang lebih cepat dari AMBANG_MS; bila diakhiri Enter, kirim sebagai
 * event Livewire `barcode-scanned`. Ketikan manusia biasa lebih lambat
 * dari ambang ini sehingga tidak ikut tertangkap.
 */
const AMBANG_MS = 35;
const PANJANG_MINIMAL = 4;

let buffer = '';
let terakhir = 0;

document.addEventListener('keydown', (event) => {
    const sekarang = Date.now();

    if (sekarang - terakhir > AMBANG_MS) {
        buffer = '';
    }

    terakhir = sekarang;

    if (event.key === 'Enter') {
        const kode = buffer.trim();
        buffer = '';

        if (kode.length >= PANJANG_MINIMAL && window.Livewire) {
            event.preventDefault();
            window.Livewire.dispatch('barcode-scanned', { code: kode });
        }

        return;
    }

    if (event.key.length === 1) {
        buffer += event.key;
    }
});
