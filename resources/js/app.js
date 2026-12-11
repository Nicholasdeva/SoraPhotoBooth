import './bootstrap';
import './photobooth';
import './strip-designer';
import './template-frame-detection';
import QRCode from 'qrcode';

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

const qrSection = document.querySelector('[data-session-qr]');
const qrDialog = document.querySelector('[data-qr-dialog]');
const qrPreview = qrSection?.querySelector('[data-qr-preview]');
const qrPreviewError = qrSection?.querySelector('[data-qr-preview-error]');
const qrCanvas = qrDialog?.querySelector('[data-qr-expanded]');
const qrError = qrDialog?.querySelector('[data-qr-error]');

if (qrSection && qrPreview && qrPreviewError) {
    QRCode.toCanvas(qrPreview, qrSection.dataset.qrUrl, {
        width: 200,
        margin: 2,
        errorCorrectionLevel: 'M',
    }).catch((error) => {
        qrPreviewError.textContent = 'QR Code gagal dibuat. Periksa URL unduhan dan coba lagi.';
        qrPreviewError.hidden = false;
        console.error('Session download QR preview generation failed.', error);
    });
}

qrSection?.querySelector('[data-qr-open]')?.addEventListener('click', async () => {
    if (!qrDialog || !qrCanvas || !qrError) return;

    try {
        await QRCode.toCanvas(qrCanvas, qrSection.dataset.qrUrl, {
            width: 440,
            margin: 2,
            errorCorrectionLevel: 'M',
        });
        qrError.hidden = true;
        qrDialog.showModal();
    } catch (error) {
        qrError.textContent = 'QR Code gagal dibuat. Periksa URL unduhan dan coba lagi.';
        qrError.hidden = false;
        console.error('Session download QR generation failed.', error);
    }
});

qrDialog?.querySelector('[data-qr-close]')?.addEventListener('click', () => qrDialog.close());
qrDialog?.querySelector('[data-qr-save]')?.addEventListener('click', () => {
    if (!qrCanvas) return;

    const link = document.createElement('a');
    link.download = 'sora-photobooth-qr.png';
    link.href = qrCanvas.toDataURL('image/png');
    link.click();
});

document.querySelector('[data-fullscreen-photobooth]')?.addEventListener('click', async (event) => {
    const target = document.querySelector('[data-photobooth]');
    if (!target) return;

    try {
        if (!document.fullscreenElement) {
            await target.requestFullscreen();
            event.currentTarget.textContent = 'Keluar fullscreen';
        } else {
            await document.exitFullscreen();
            event.currentTarget.textContent = 'Mode fullscreen';
        }
    } catch (error) {
        event.currentTarget.textContent = 'Fullscreen tidak tersedia';
    }
});
