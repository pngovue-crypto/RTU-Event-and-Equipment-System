(() => {
    const modal = document.querySelector('[data-equipment-modal]');
    const form = document.querySelector('[data-equipment-form]');

    if (!modal || !form) {
        return;
    }

    const preview = modal.querySelector('[data-equipment-preview]');
    const previewImage = modal.querySelector('[data-equipment-preview-image]');
    const imageInput = modal.querySelector('[data-equipment-image]');
    let previousFocus = null;
    let previewUrl = null;

    function openModal() {
        previousFocus = document.activeElement;
        modal.hidden = false;
        modal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('management-modal-open');
        requestAnimationFrame(() => modal.classList.add('is-open'));
        form.querySelector('input:not([type="hidden"])')?.focus();
    }

    function closeModal() {
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('management-modal-open');
        window.setTimeout(() => {
            modal.hidden = true;
            previousFocus?.focus();
        }, 180);
    }

    function showPreview(file) {
        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
            previewUrl = null;
        }

        if (!file) {
            preview.hidden = true;
            previewImage.removeAttribute('src');
            return;
        }

        previewUrl = URL.createObjectURL(file);
        previewImage.src = previewUrl;
        preview.hidden = false;
    }

    document.querySelectorAll('[data-open-equipment-modal]').forEach((button) => {
        button.addEventListener('click', openModal);
    });
    modal.querySelectorAll('[data-equipment-close]').forEach((button) => {
        button.addEventListener('click', closeModal);
    });
    imageInput.addEventListener('change', () => showPreview(imageInput.files[0]));

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !modal.hidden) {
            closeModal();
        }
    });

    if (document.querySelector('.equipment-page-heading') && document.querySelector('.alert-danger')) {
        openModal();
    }
})();
