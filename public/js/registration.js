(() => {
    const form = document.querySelector('[data-registration-form]');

    if (!form) {
        return;
    }

    const idStep = form.querySelector('[data-registration-id-step]');
    const passwordSteps = [...form.querySelectorAll('[data-registration-password-step]')];
    const accountId = form.elements.namedItem('employee_id');
    const password = form.elements.namedItem('password');
    const passwordConfirmation = form.elements.namedItem('password_confirmation');
    const verifiedId = form.querySelector('[data-registration-verified-id]');
    const errorPanel = form.querySelector('[data-registration-error]');
    const checkButton = form.querySelector('[data-registration-check]');
    const submitButton = form.querySelector('[data-registration-submit]');
    const changeIdButton = form.querySelector('[data-registration-change-id]');

    function showError(message) {
        errorPanel.textContent = message;
        errorPanel.hidden = false;
        accountId.setAttribute('aria-invalid', 'true');
    }

    function clearError() {
        errorPanel.textContent = '';
        errorPanel.hidden = true;
        accountId.removeAttribute('aria-invalid');
    }

    function setPasswordStepVisible(visible) {
        idStep.hidden = visible;
        for (const step of passwordSteps) {
            step.hidden = !visible;
        }
        password.disabled = !visible;
        passwordConfirmation.disabled = !visible;
        checkButton.hidden = visible;
        submitButton.hidden = !visible;
        changeIdButton.hidden = !visible;
    }

    checkButton.addEventListener('click', async () => {
        clearError();
        if (!accountId.reportValidity()) {
            return;
        }

        checkButton.disabled = true;
        checkButton.textContent = 'Checking ID…';

        try {
            const response = await fetch(form.dataset.checkUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
                body: new FormData(form),
            });
            const payload = await response.json();

            if (!response.ok) {
                showError(payload.message || 'This ID could not be verified. Check it or contact the administrator.');
                return;
            }

            verifiedId.textContent = `ID verified: ${accountId.value.trim()}`;
            verifiedId.hidden = false;
            setPasswordStepVisible(true);
            password.focus();
        } catch {
            showError('The ID could not be checked right now. Please try again.');
        } finally {
            checkButton.disabled = false;
            checkButton.textContent = 'Verify ID and Continue';
        }
    });

    accountId.addEventListener('input', clearError);
    accountId.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && !checkButton.hidden) {
            event.preventDefault();
            checkButton.click();
        }
    });

    changeIdButton.addEventListener('click', () => {
        clearError();
        password.value = '';
        passwordConfirmation.value = '';
        verifiedId.hidden = true;
        setPasswordStepVisible(false);
        accountId.focus();
    });
})();
