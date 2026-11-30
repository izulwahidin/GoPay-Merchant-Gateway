/* Progressive enhancement only. The app remains fully usable without JS. */
window.gopay = {
    async copy(selector) {
        const el = document.querySelector(selector);
        if (!el) return false;
        const value = el.value || el.textContent;
        try {
            await navigator.clipboard.writeText(value);
            return true;
        } catch (_) {
            el.select?.();
            return false;
        }
    },

    secret(length = 32) {
        const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
        const bytes = new Uint8Array(length);
        crypto.getRandomValues(bytes);
        return Array.from(bytes, (b) => alphabet[b % alphabet.length]).join('');
    },

    // Accept 08..., 62..., +62..., or spaced/dashed variants and show a
    // consistent national number. The backend normalises it again before
    // sending GoBiz the national digits + separate country_code.
    phone(value) {
        let digits = String(value || '').replace(/\D/g, '');
        if (digits.startsWith('62')) digits = digits.slice(2);
        else if (digits.startsWith('0')) digits = digits.slice(1);
        return digits ? '0' + digits : '';
    },
};

document.addEventListener('alpine:init', () => {
    Alpine.data('qrPage', (cfg) => ({
        icons: cfg.icons || {},
        remaining: Math.max(0, cfg.expiresAt - Date.now()),
        checking: false,
        paid: !!cfg.paid,
        expired: !!cfg.expired,
        auto: false,
        transaction: cfg.transaction || null,
        statusText: cfg.paid ? 'Pembayaran Berhasil'
            : (cfg.expired ? 'QRIS Kedaluwarsa' : 'Menunggu Pembayaran'),
        timer: null,
        poll: null,

        init() {
            if (this.paid || this.expired) {
                this.stopAuto();
                return;
            }
            this.tick();
            this.timer = setInterval(() => this.tick(), 1000);
            if (cfg.autoStart) this.startAuto();
        },

        get clock() {
            const seconds = Math.floor(this.remaining / 1000);
            const minutes = Math.floor(seconds / 60);
            return String(minutes).padStart(2, '0') + ':' + String(seconds % 60).padStart(2, '0');
        },

        tick() {
            if (this.paid) return;
            this.remaining = Math.max(0, cfg.expiresAt - Date.now());
            if (this.remaining === 0) {
                this.expired = true;
                this.statusText = 'QRIS Kedaluwarsa';
                this.stopAuto();
                clearInterval(this.timer);
            }
        },

        async check() {
            if (this.checking || this.paid || this.expired) return;
            this.checking = true;
            this.statusText = 'Memeriksa...';
            try {
                const response = await fetch(cfg.statusUrl, { headers: { Accept: 'application/json' } });
                const data = await response.json();
                if (data.success && data.paid) {
                    this.paid = true;
                    this.stopAuto();
                    clearInterval(this.timer);
                    this.transaction = data.transaction || null;
                    this.statusText = 'Pembayaran Berhasil';
                } else if (data.status === 'EXPIRED') {
                    this.expired = true;
                    this.tick();
                } else {
                    this.statusText = 'Belum Dibayar — coba lagi';
                }
            } catch (_) {
                this.statusText = 'Gagal mengecek status';
            } finally {
                this.checking = false;
                if (!this.paid && !this.expired && !this.auto) {
                    this.statusText = 'Menunggu Pembayaran';
                }
            }
        },

        toggleAuto(enable) {
            if (enable) { this.startAuto(); } else { this.stopAuto(); }
        },

        startAuto() {
            if (this.auto) return;
            this.auto = true;
            this.check();
            this.poll = setInterval(() => this.check(), 8000);
        },

        stopAuto() {
            this.auto = false;
            if (this.poll) { clearInterval(this.poll); this.poll = null; }
        },

        destroy() {
            clearInterval(this.timer);
            this.stopAuto();
        },
    }));
});
