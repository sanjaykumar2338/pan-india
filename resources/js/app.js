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

window.Alpine = Alpine;
Alpine.start();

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
