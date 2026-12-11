document.querySelectorAll('.password-field').forEach(function (wrapper) {

    var input = wrapper.querySelector('input');
    var toggle = wrapper.querySelector('.input-icon-right');

    if (!input || !toggle) return;

    toggle.addEventListener('click', function () {

        var hidden = input.type === 'password';

        input.type = hidden ? 'text' : 'password';

        toggle.querySelector('i').className =
            hidden
                ? 'ti ti-eye'
                : 'ti ti-eye-off';
    });
});


// ========================================
// FIX FLOATING LABELS ON AUTOFILL
// ========================================

function initFloatingLabels() {

    document.querySelectorAll('.floating-input input').forEach(function (input) {

        function checkValue() {
            var wrapper = input.closest('.floating-input');
            if (!wrapper) return;

            if (input.value.trim()) {
                wrapper.classList.add('has-value');
            } else {
                wrapper.classList.remove('has-value');
            }
        }

        checkValue();
        input.addEventListener('input', checkValue);
        input.addEventListener('change', checkValue);
    });

}

document.addEventListener('DOMContentLoaded', function () {
    initFloatingLabels();
    setTimeout(initFloatingLabels, 200);
    setTimeout(initFloatingLabels, 500);

    ['email', 'password'].forEach(function (name) {
        var input = document.getElementById(name);
        var error = document.getElementById(name === 'email' ? 'username-error' : 'password-error');
        if (!input || !error) return;

        input.addEventListener('input', function () {
            input.classList.remove('is-invalid');
            input.setAttribute('aria-invalid', 'false');
            error.classList.remove('visible');
            error.querySelector('span').textContent = '';

            var emailError = document.querySelector('#username-error span');
            if (emailError && emailError.textContent.trim() === 'Invalid email or password.') {
                emailError.textContent = '';
                document.getElementById('username-error').classList.remove('visible');
                document.getElementById('email').classList.remove('is-invalid');
                document.getElementById('email').setAttribute('aria-invalid', 'false');
            }
        });
    });

    var password = document.getElementById('password');
    var toggle = document.getElementById('password-toggle');
    if (password && toggle) {
        function updateToggle() {
            toggle.hidden = password.value.length === 0;
            if (toggle.hidden) {
                password.type = 'password';
                toggle.setAttribute('aria-label', 'Show password');
                toggle.setAttribute('aria-pressed', 'false');
                toggle.querySelector('i').className = 'ti ti-eye text-base';
            }
        }

        password.addEventListener('input', updateToggle);
        password.addEventListener('change', updateToggle);
        toggle.addEventListener('click', function () {
            var showing = password.type === 'password';
            password.type = showing ? 'text' : 'password';
            toggle.setAttribute('aria-label', showing ? 'Hide password' : 'Show password');
            toggle.setAttribute('aria-pressed', String(showing));
            toggle.querySelector('i').className = showing ? 'ti ti-eye-off text-base' : 'ti ti-eye text-base';
        });
        updateToggle();
    }
});


// ========================================
// LOGIN VALIDATION
// ========================================

var loginForm = document.getElementById('login-form');

if (loginForm) {

    loginForm.addEventListener('submit', function (event) {

        var isValid = true;

        loginForm.querySelectorAll('.floating-input').forEach(function (wrapper) {

            var input = wrapper.querySelector('input');
            var errorText = wrapper.querySelector('.error-text');

            if (!input) return;

            var empty = !input.value.trim();

            // Add red error state when empty
            wrapper.classList.toggle('input-error', empty);

            if (empty) {

                isValid = false;

                if (errorText) {
                    errorText.textContent = 'Must not be empty.';
                }

            } else {

                if (errorText) {
                    errorText.textContent = '';
                }
            }
        });


        // Block submission if any input is empty
        if (!isValid || loginForm.dataset.submitting === 'true') {
            event.preventDefault();
        } else {
            loginForm.dataset.submitting = 'true';
        }
    });

    window.addEventListener('pageshow', function () {
        delete loginForm.dataset.submitting;
    });


    // ========================================
    // CLEAR ERROR WHEN USER TYPES
    // ========================================

    loginForm.querySelectorAll('.floating-input input').forEach(function (input) {

        input.addEventListener('input', function () {

            var wrapper = input.closest('.floating-input');

            if (!wrapper) return;

            var errorText = wrapper.querySelector('.error-text');

            if (input.value.trim()) {

                // Remove red border and icon
                wrapper.classList.remove('input-error');

                // Remove error message
                if (errorText) {
                    errorText.textContent = '';
                }
            }
        });
    });
}

function openModal(modalId) {

    var modal = document.getElementById(modalId);

    if (modal) {
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        document.body.classList.add('overflow-hidden');
    }

}

function closeModal(modalId) {

    var modal = document.getElementById(modalId);

    if (modal) {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        document.body.classList.remove('overflow-hidden');
    }

}

document.addEventListener('click', function (e) {

    var openBtn = e.target.closest('[data-modal-open]');
    if (openBtn) {
        openModal(openBtn.dataset.modalOpen);
    }

    var closeBtn = e.target.closest('[data-modal-close]');
    if (closeBtn) {
        closeModal(closeBtn.dataset.modalClose);
    }

    if (e.target.hasAttribute('data-modal')) {
        closeModal(e.target.id);
    }

});
