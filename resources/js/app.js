import './bootstrap';
import './photobooth';
import './strip-designer';
import './template-frame-detection';

const sidebar = document.querySelector('[data-sidebar]');
const sidebarToggle = document.querySelector('[data-sidebar-toggle]');
const sidebarOverlay = document.querySelector('[data-sidebar-overlay]');

function setSidebarOpen(isOpen) {
    if (!sidebar || !sidebarToggle || !sidebarOverlay) {
        return;
    }

    sidebar.classList.toggle('-translate-x-full', !isOpen);
    sidebar.classList.toggle('translate-x-0', isOpen);
    sidebarOverlay.classList.toggle('hidden', !isOpen);
    sidebarToggle.setAttribute('aria-expanded', String(isOpen));
    document.body.classList.toggle('overflow-hidden', isOpen);
}

sidebarToggle?.addEventListener('click', () => {
    setSidebarOpen(sidebarToggle.getAttribute('aria-expanded') !== 'true');
});

sidebarOverlay?.addEventListener('click', () => setSidebarOpen(false));

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
        setSidebarOpen(false);
    }
});

const previewDialog = document.querySelector('[data-template-preview]');
const previewImage = previewDialog?.querySelector('[data-preview-image]');
const previewHeading = previewDialog?.querySelector('[data-preview-heading]');

document.querySelectorAll('[data-preview-open]').forEach((button) => {
    button.addEventListener('click', () => {
        if (!previewDialog || !previewImage || !previewHeading) {
            return;
        }

        previewImage.src = button.dataset.previewUrl;
        previewImage.alt = `Pratinjau ${button.dataset.previewTitle}`;
        previewHeading.textContent = button.dataset.previewTitle;
        previewDialog.showModal();
    });
});

previewDialog?.querySelector('[data-preview-close]')?.addEventListener('click', () => {
    previewDialog.close();
});

document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (!window.confirm(form.dataset.confirm)) {
            event.preventDefault();
        }
    });
});

document.querySelector('[data-png-input]')?.addEventListener('change', (event) => {
    const fileName = event.currentTarget.files?.[0]?.name;
    const label = document.querySelector('[data-file-name]');

    if (fileName && label) {
        label.textContent = fileName;
    }
});

const passwordToggle = document.querySelector('[data-password-toggle]');
const passwordInput = document.querySelector('#password');

passwordToggle?.addEventListener('click', () => {
    if (!passwordInput) {
        return;
    }

    const showPassword = passwordInput.type === 'password';
    passwordInput.type = showPassword ? 'text' : 'password';
    passwordToggle.textContent = showPassword ? 'Sembunyikan' : 'Tampilkan';
    passwordToggle.setAttribute('aria-label', `${showPassword ? 'Sembunyikan' : 'Tampilkan'} password`);
    passwordToggle.setAttribute('aria-pressed', String(showPassword));
});

document.querySelector('[data-login-form]')?.addEventListener('submit', () => {
    const submitButton = document.querySelector('[data-login-submit]');
    const spinner = document.querySelector('[data-login-spinner]');
    const label = document.querySelector('[data-login-label]');

    if (!submitButton || !spinner || !label) {
        return;
    }

    submitButton.disabled = true;
    spinner.hidden = false;
    label.textContent = 'Memeriksa akun...';
});
