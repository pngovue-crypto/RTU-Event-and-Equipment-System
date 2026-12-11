(() => {
    document.querySelectorAll('[data-loading-feedback-form]').forEach((form) => {
        form.addEventListener('submit', () => {
            const submitButton = form.querySelector('button[type="submit"]');
            if (!submitButton) {
                return;
            }

            submitButton.disabled = true;
            submitButton.classList.add('is-loading');
            submitButton.dataset.originalLabel = submitButton.textContent.trim();
            submitButton.textContent = submitButton.dataset.loadingLabel || 'Submitting…';
        });
    });

    const modal = document.querySelector('[data-equipment-success-modal]');
    const toast = document.querySelector('[data-equipment-toast]');

    if (toast) {
        requestAnimationFrame(() => toast.classList.add('is-visible'));
        const closeToast = () => {
            toast.classList.remove('is-visible');
            window.setTimeout(() => toast.remove(), 180);
        };
        toast.querySelector('[data-equipment-toast-close]')?.addEventListener('click', closeToast);
        window.setTimeout(closeToast, 6000);
    }

    if (modal) {
        const closeModal = () => {
            modal.classList.remove('is-open');
            modal.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('management-modal-open');
            window.setTimeout(() => {
                modal.hidden = true;
            }, 180);
        };

        modal.hidden = false;
        modal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('management-modal-open');
        requestAnimationFrame(() => modal.classList.add('is-open'));
        modal.querySelectorAll('[data-equipment-success-close]').forEach((button) => {
            button.addEventListener('click', closeModal);
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !modal.hidden) {
                closeModal();
            }
        });
    }
})();
