document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-password-toggle]').forEach(function (button) {
        button.addEventListener('click', function () {
            const input = document.getElementById(button.dataset.passwordToggle);

            if (!input) {
                return;
            }

            const showPassword = input.type === 'password';
            input.type = showPassword ? 'text' : 'password';
            const icon = button.querySelector('span');
            button.setAttribute('aria-label', showPassword ? 'Ẩn mật khẩu' : 'Hiện mật khẩu');
            button.setAttribute('title', showPassword ? 'Ẩn mật khẩu' : 'Hiện mật khẩu');
            if (icon) {
                icon.className = showPassword ? 'icon-eye-slash bi bi-eye-slash' : 'icon-eye bi bi-eye';
            }
            button.setAttribute('aria-pressed', String(showPassword));
        });
    });

    const configuration = document.querySelector('script[data-logout-url]');
    if (!configuration) {
        return;
    }

    document.addEventListener('submit', function (event) {
        if (!(event.target instanceof HTMLFormElement) || event.target.action !== configuration.dataset.logoutUrl) {
            return;
        }

        try {
            Object.keys(sessionStorage).forEach(function (key) {
                if (key.startsWith('viejob-recruiter-preview-') || key.startsWith('viejob-admin-preview-')) {
                    sessionStorage.removeItem(key);
                }
            });
        } catch (error) {
            // Storage restrictions must never prevent the server logout request.
        }
    });
});

window.addEventListener('pageshow', function (event) {
    if (event.persisted) {
        window.location.reload();
    }
});
