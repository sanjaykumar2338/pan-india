import './bootstrap';
import Alpine from 'alpinejs';
window.Alpine = Alpine;
Alpine.start();

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.checkValidity()) return;
    const button = event.submitter;
    if (!(button instanceof HTMLButtonElement)) return;
    queueMicrotask(() => {
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        button.classList.add('opacity-60', 'cursor-wait');
        button.textContent = button.dataset.loadingText || 'Working…';
    });
});
