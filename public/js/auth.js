document.querySelectorAll('[data-password-toggle]').forEach((toggle) => {
    toggle.addEventListener('click', () => {
        const input = document.getElementById(toggle.dataset.passwordToggle);

        if (!input) {
            return;
        }

        const showPassword = input.type === 'password';
        input.type = showPassword ? 'text' : 'password';
        toggle.setAttribute('aria-pressed', String(showPassword));
        toggle.setAttribute('aria-label', showPassword ? 'Hide password' : 'Show password');
    });
});

document.querySelectorAll('[data-password-strength-input]').forEach((input) => {
    const indicator = document.getElementById(input.dataset.passwordStrengthInput);

    if (!indicator) {
        return;
    }

    const label = indicator.querySelector('[data-password-strength-label]');
    const meter = indicator.querySelector('[data-password-strength-meter]');

    const updateStrength = () => {
        const password = input.value;
        const score = [
            password.length >= 8,
            /[a-z]/.test(password) && /[A-Z]/.test(password),
            /\d/.test(password),
            /[^A-Za-z0-9]/.test(password),
        ].filter(Boolean).length;
        const strength = password.length === 0 ? 'empty' : score <= 1 ? 'simple' : score < 4 ? 'good' : 'strong';

        indicator.dataset.strength = strength;
        label.textContent = strength === 'empty'
            ? 'Password strength: —'
            : `Password strength: ${strength[0].toUpperCase()}${strength.slice(1)}`;
        meter.style.width = `${score * 25}%`;
    };

    input.addEventListener('input', updateStrength);
    updateStrength();
});

document.querySelectorAll('[data-middle-initial]').forEach((input) => {
    input.addEventListener('blur', () => {
        const initial = input.value.trim();

        if (/^[A-Za-z]$/.test(initial)) {
            input.value = `${initial.toUpperCase()}.`;
        } else if (/^[A-Za-z]\.$/.test(initial)) {
            input.value = `${initial[0].toUpperCase()}.`;
        }
    });
});

document.querySelectorAll('[data-code-form]').forEach((codeForm) => {
    const form = codeForm.closest('form');
    const digits = [...codeForm.querySelectorAll('[data-code-digit]')];
    const codeValue = codeForm.querySelector('[data-code-value]');
    const codeBoxes = codeForm.querySelector('[data-code-boxes]');
    const codeError = codeForm.querySelector('[data-code-error]');

    if (!form || digits.length !== 4 || !codeValue || !codeBoxes || !codeError) {
        return;
    }

    function updateCodeValue() {
        codeValue.value = digits.map((digit) => digit.value).join('');
        digits.forEach((digit) => {
            digit.classList.toggle('is-filled', digit.value !== '');
        });
    }

    function setDigits(value, startIndex = 0) {
        const numericCode = value.replace(/\D/g, '').slice(0, digits.length - startIndex);

        for (let index = startIndex; index < digits.length; index += 1) {
            digits[index].value = numericCode[index - startIndex] || '';
        }

        updateCodeValue();
        codeError.hidden = true;
        codeBoxes.classList.remove('has-error');
        const nextIndex = Math.min(startIndex + numericCode.length, digits.length - 1);
        digits[nextIndex].focus();
    }

    digits.forEach((digit, index) => {
        digit.addEventListener('input', () => {
            const value = digit.value.replace(/\D/g, '');

            if (value.length > 1) {
                setDigits(value, value.length >= digits.length ? 0 : index);
                return;
            }

            digit.value = value.slice(-1);
            updateCodeValue();
            codeError.hidden = true;
            codeBoxes.classList.remove('has-error');

            if (digit.value !== '' && index < digits.length - 1) {
                digits[index + 1].focus();
            }
        });

        digit.addEventListener('keydown', (event) => {
            if (event.key === 'Backspace' && digit.value === '' && index > 0) {
                digits[index - 1].focus();
            } else if (event.key === 'ArrowLeft' && index > 0) {
                event.preventDefault();
                digits[index - 1].focus();
            } else if (event.key === 'ArrowRight' && index < digits.length - 1) {
                event.preventDefault();
                digits[index + 1].focus();
            }
        });

        digit.addEventListener('paste', (event) => {
            const pastedCode = event.clipboardData?.getData('text') || '';
            const numericCode = pastedCode.replace(/\D/g, '');

            if (numericCode === '') {
                return;
            }

            event.preventDefault();
            setDigits(numericCode, numericCode.length >= digits.length ? 0 : index);
        });
    });

    form.addEventListener('submit', (event) => {
        updateCodeValue();

        if (!/^\d{4}$/.test(codeValue.value)) {
            event.preventDefault();
            codeError.textContent = 'Enter all 4 digits of the verification code.';
            codeError.hidden = false;
            codeBoxes.classList.add('has-error');
            digits.find((digit) => digit.value === '')?.focus();
        }
    });

    updateCodeValue();
});

const loginIllustration = document.querySelector('[data-login-illustration]');

if (loginIllustration) {
    const pupils = [...loginIllustration.querySelectorAll('[data-login-pupil]')];
    const authPage = loginIllustration.closest('.auth-page');

    const resetPupils = () => {
        pupils.forEach((pupil) => {
            pupil.style.transform = '';
            pupil.dataset.offsetX = '0';
            pupil.dataset.offsetY = '0';
        });
    };

    authPage?.addEventListener('pointermove', (event) => {
        if (loginIllustration.classList.contains('is-password-focused')) {
            return;
        }

        pupils.forEach((pupil) => {
            const bounds = pupil.getBoundingClientRect();
            const centerX = bounds.left + bounds.width / 2 - Number(pupil.dataset.offsetX || 0);
            const centerY = bounds.top + bounds.height / 2 - Number(pupil.dataset.offsetY || 0);
            const deltaX = event.clientX - centerX;
            const deltaY = event.clientY - centerY;
            const offsetX = Math.max(-4, Math.min(4, deltaX / 45));
            const offsetY = Math.max(-4, Math.min(4, deltaY / 45));

            pupil.dataset.offsetX = String(offsetX);
            pupil.dataset.offsetY = String(offsetY);
            pupil.style.transform = `translate(${offsetX}px, ${offsetY}px)`;
        });
    });

    authPage?.addEventListener('pointerleave', resetPupils);

    const isPasswordControl = (element) => element instanceof Element
        && (element.matches('input[type="password"]') || element.matches('[data-password-toggle]'));

    document.addEventListener('focusin', (event) => {
        if (isPasswordControl(event.target)) {
            loginIllustration.classList.add('is-password-focused');
            resetPupils();
        }
    });

    document.addEventListener('focusout', () => {
        window.setTimeout(() => {
            if (!isPasswordControl(document.activeElement)) {
                loginIllustration.classList.remove('is-password-focused');
            }
        }, 0);
    });
}
