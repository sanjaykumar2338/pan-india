import './bootstrap';
import Alpine from 'alpinejs';

Alpine.data('workspaceShell', () => ({
    compact: localStorage.getItem('portal.compact') === 'true',
    menu: false,
    wide: matchMedia('(min-width: 1024px)').matches,
    init() {
        matchMedia('(min-width: 1024px)').addEventListener('change', event => {
            this.wide = event.matches;
            this.menu = false;
        });
    },
    toggleNav() {
        if (this.wide) {
            this.compact = !this.compact;
            localStorage.setItem('portal.compact', this.compact);
        } else {
            this.menu = !this.menu;
            if (this.menu) this.$nextTick(() => this.$root.querySelector('.mobile-close').focus());
        }
    },
    closeMenu() {
        this.menu = false;
        this.$nextTick(() => this.$refs.toggle.focus());
    },
}));

Alpine.data('registration', initial => ({
    step: initial,
    go(step) {
        this.step = step;
        this.$nextTick(() => this.$root.querySelector(`[data-step="${step}"] h2`).focus());
    },
    next() {
        const fields = this.$root.querySelectorAll(`[data-step="${this.step}"] :is(input,textarea)`);
        if ([...fields].every(field => field.reportValidity())) this.go(this.step + 1);
    },
    enter(event) {
        if (this.step < 3 && event.target.matches('input:not([type=file])')) {
            event.preventDefault();
            this.next();
        }
    },
    reveal(event) {
        const section = event.target.closest('[data-step]');
        if (section) this.step = Number(section.dataset.step);
    },
    finish(event) {
        if (this.step < 3) {
            event.preventDefault();
            this.next();
            return;
        }
        const {password, password_confirmation: confirmation} = event.target.elements;
        if (password.value !== confirmation.value) {
            event.preventDefault();
            confirmation.setCustomValidity('Enter the same password in both fields.');
            confirmation.reportValidity();
            confirmation.setCustomValidity('');
        }
    },
}));

Alpine.data('filePreview', () => ({
    url: '', image: false,
    select(event) {
        this.destroy();
        const field = event.target;
        const file = field.files[0];
        const permitted = field.accept.split(',');
        field.setCustomValidity('');
        if (!file) return;
        if (!permitted.includes(file.type) || file.size > 5 * 1024 * 1024) {
            field.setCustomValidity('Choose a supported file of 5 MB or less.');
            field.reportValidity();
            return;
        }
        this.image = file.type.startsWith('image/');
        this.url = URL.createObjectURL(file);
    },
    destroy() {
        if (this.url) URL.revokeObjectURL(this.url);
        this.url = '';
    },
}));

Alpine.data('weightCalculator', (weight = '', unit = 'gm', length_cm = '', width_cm = '', height_cm = '') => ({
    weight, unit, length_cm, width_cm, height_cm,
    get actual() { return Math.ceil(Number(this.weight || 0) * (this.unit === 'kg' ? 1000 : 1)); },
    get volumetric() { return Math.ceil(Number(this.length_cm || 0) * Number(this.width_cm || 0) * Number(this.height_cm || 0) / 5); },
    get chargeable() { return Math.max(this.actual, this.volumetric); },
}));

Alpine.data('rateQuote', () => ({
    loading: false,
    error: '',
    modes: null,
    money(paise) { return (paise / 100).toFixed(2); },
    async calculate(event) {
        this.error = '';
        this.loading = true;
        try {
            const form = event.target;
            const response = await fetch(form.action, {
                method: 'POST',
                headers: {Accept: 'application/json'},
                body: new FormData(form),
                credentials: 'same-origin',
            });
            const result = await response.json();
            if (!response.ok) {
                this.error = Object.values(result.errors || {}).flat().join(' ') || result.message || 'Could not calculate this rate.';
                return;
            }
            this.modes = result.modes;
            window.dispatchEvent(new CustomEvent('wallet-quote', {detail: result}));
        } catch {
            this.error = 'Could not calculate this rate. Please try again.';
        } finally {
            this.loading = false;
        }
    },
}));

Alpine.data('bookingPrice', (initialWallet, fixedPaise, basisPoints, initialOverride, initialMargin) => ({
    wallet: initialWallet,
    modes: null,
    mode: 'surface',
    fixedPaise,
    basisPoints,
    override: initialOverride,
    margin: initialMargin,
    init() {
        if (!this.override) this.margin = (this.defaultMarginPaise / 100).toFixed(2);
    },
    get defaultMarginPaise() {
        if (this.wallet === null) return this.basisPoints ? 0 : this.fixedPaise;
        return this.basisPoints ? Math.floor((this.wallet * this.basisPoints + 5000) / 10000) : this.fixedPaise;
    },
    get marginPaise() {
        return /^\d{1,7}(\.\d{0,2})?$/.test(this.margin) ? Math.round(Number(this.margin) * 100) : null;
    },
    get total() {
        return this.wallet === null || this.marginPaise === null ? '—' : ((this.wallet + this.marginPaise) / 100).toFixed(2);
    },
    get walletDisplay() {
        return this.wallet === null ? '—' : (this.wallet / 100).toFixed(2);
    },
    setWallet(paise) {
        this.wallet = paise;
        if (!this.override) this.margin = (this.defaultMarginPaise / 100).toFixed(2);
    },
    setModes(modes) {
        this.modes = modes;
        if (!modes[this.mode]?.available) this.mode = modes.surface?.available ? 'surface' : 'express';
        this.selectMode();
    },
    selectMode() {
        this.setWallet(this.modes?.[this.mode]?.wallet_charge_paise ?? null);
    },
}));

window.Alpine = Alpine;
Alpine.start();

document.addEventListener('input', event => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || !input.dataset.digitLimit) return;
    const limit = Number(input.dataset.digitLimit);
    const digits = input.value.replace(/\D/g, '').slice(0, limit);
    if (input.value === digits) return;
    const cursor = input.selectionStart ?? input.value.length;
    const nextCursor = input.value.slice(0, cursor).replace(/\D/g, '').slice(0, limit).length;
    input.value = digits;
    input.setSelectionRange(nextCursor, nextCursor);
});

const dialog = document.querySelector('#action-confirm');
document.addEventListener('submit', event => {
    const form = event.target;
    const button = event.submitter;
    if (event.defaultPrevented || form.method === 'dialog' || !button) return;
    if (form.dataset.confirm && !form.dataset.confirmed) {
        event.preventDefault();
        dialog.querySelector('[data-message]').textContent = form.dataset.confirm;
        dialog.returnValue = 'cancel';
        dialog.addEventListener('close', () => {
            if (dialog.returnValue === 'confirm') {
                form.dataset.confirmed = 'true';
                form.requestSubmit(button);
                delete form.dataset.confirmed;
            }
        }, {once: true});
        dialog.showModal();
        return;
    }
    // Downloads leave the form on screen and can be requested again.
    if (form.hasAttribute('data-download')) return;
    if (button.getAttribute('aria-busy') === 'true') {
        event.preventDefault();
        return;
    }
    button.setAttribute('aria-busy', 'true');
});
window.addEventListener('pageshow', () => {
    document.querySelectorAll('button[aria-busy]').forEach(button => button.removeAttribute('aria-busy'));
});
