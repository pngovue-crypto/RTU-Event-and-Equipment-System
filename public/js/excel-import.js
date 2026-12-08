(() => {
    document.querySelectorAll('[data-import-form]').forEach((form) => {
        const dropzone = form.querySelector('[data-import-dropzone]');
        const input = form.querySelector('[data-import-file-input]');
        const fileName = form.querySelector('[data-import-file-name]');
        const progress = form.querySelector('[data-import-progress]');
        const progressText = form.querySelector('[data-import-progress-text]');
        const submitButton = form.querySelector('[data-import-submit]');

        if (!dropzone || !input || !fileName || !progress || !progressText || !submitButton) {
            return;
        }

        function showFile(file) {
            fileName.textContent = file
                ? `${file.name} · ${(file.size / (1024 * 1024)).toFixed(2)} MB`
                : 'No file selected';
        }

        input.addEventListener('change', () => showFile(input.files[0]));

        dropzone.addEventListener('dragover', (event) => {
            event.preventDefault();
            dropzone.classList.add('is-dragging');
        });

        dropzone.addEventListener('dragleave', (event) => {
            if (!dropzone.contains(event.relatedTarget)) {
                dropzone.classList.remove('is-dragging');
            }
        });

        dropzone.addEventListener('drop', (event) => {
            event.preventDefault();
            dropzone.classList.remove('is-dragging');
            const [file] = event.dataTransfer.files;

            if (!file) {
                return;
            }

            const transfer = new DataTransfer();
            transfer.items.add(file);
            input.files = transfer.files;
            input.dispatchEvent(new Event('change', { bubbles: true }));
        });

        form.addEventListener('submit', () => {
            form.setAttribute('aria-busy', 'true');
            progress.hidden = false;
            progressText.textContent = progress.dataset.progressMessage;
            submitButton.disabled = true;
            submitButton.querySelector('span').textContent = 'Preparing preview…';
            submitButton.querySelector('.button-spinner').hidden = false;
        });
    });
})();
