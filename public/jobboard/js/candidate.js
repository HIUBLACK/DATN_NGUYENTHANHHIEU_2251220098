document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-notification-panel]').forEach(function (panel) {
        panel.addEventListener('click', function (event) {
            event.stopPropagation();
        });

        const filters = panel.querySelectorAll('[data-notification-filter]');
        const items = panel.querySelectorAll('[data-notification-state]');
        const emptyMessage = panel.querySelector('[data-notification-empty]');

        filters.forEach(function (button) {
            button.addEventListener('click', function () {
                let visibleCount = 0;

                filters.forEach(function (filter) {
                    filter.setAttribute('aria-pressed', String(filter === button));
                });

                items.forEach(function (item) {
                    const matches = button.dataset.notificationFilter === 'all'
                        || item.dataset.notificationState === button.dataset.notificationFilter;
                    item.hidden = !matches;

                    if (matches) {
                        visibleCount++;
                    }
                });

                if (emptyMessage) {
                    emptyMessage.hidden = visibleCount > 0;
                }
            });
        });
    });

    document.querySelectorAll('[data-account-panel]').forEach(function (panel) {
        panel.addEventListener('click', function (event) {
            // Keep Bootstrap from closing the menu while expanding a group.
            event.stopPropagation();
        });
    });

    let pendingForm = null;
    const confirmationButton = document.getElementById('confirmation-submit');
    const confirmationMessage = document.getElementById('confirmation-message');

    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (form.dataset.confirmed === 'true') {
                return;
            }

            event.preventDefault();
            pendingForm = form;

            if (confirmationMessage) {
                confirmationMessage.textContent = form.dataset.confirm;
                window.jQuery('#confirmation-modal').modal('show');
            }
        });
    });

    if (confirmationButton) {
        confirmationButton.addEventListener('click', function () {
            if (!pendingForm) {
                return;
            }

            pendingForm.dataset.confirmed = 'true';
            pendingForm.requestSubmit();
        });
    }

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
                icon.className = showPassword ? 'icon-eye-slash' : 'icon-eye';
            }
            button.setAttribute('aria-pressed', String(showPassword));
        });
    });

    const dropzone = document.getElementById('resume-dropzone');
    const fileInput = document.getElementById('resume-pdf');
    const fileLabel = document.getElementById('selected-file-name');

    if (dropzone && fileInput) {
        fileInput.addEventListener('change', function () {
            if (fileLabel && fileInput.files.length > 0) {
                fileLabel.textContent = fileInput.files[0].name;
            }
        });

        ['dragenter', 'dragover'].forEach(function (eventName) {
            dropzone.addEventListener(eventName, function (event) {
                event.preventDefault();
                dropzone.classList.add('is-dragging');
            });
        });

        ['dragleave', 'drop'].forEach(function (eventName) {
            dropzone.addEventListener(eventName, function (event) {
                event.preventDefault();
                dropzone.classList.remove('is-dragging');
            });
        });

        dropzone.addEventListener('drop', function (event) {
            fileInput.files = event.dataTransfer.files;
            fileInput.dispatchEvent(new Event('change'));
        });
    }

    document.querySelectorAll('form[data-loading]').forEach(function (form) {
        form.addEventListener('submit', function () {
            const indicator = document.getElementById(form.dataset.loading);

            if (indicator && form.checkValidity()) {
                indicator.hidden = false;
            }
        });
    });

    document.querySelectorAll('input, textarea, select').forEach(function (input) {
        input.addEventListener('invalid', function () {
            if (input.validity.valueMissing) {
                input.setCustomValidity('Vui lòng điền thông tin bắt buộc.');
            } else if (input.validity.typeMismatch) {
                input.setCustomValidity('Vui lòng nhập đúng định dạng.');
            }
        });

        input.addEventListener('input', function () {
            input.setCustomValidity('');
        });
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            document.body.classList.remove('offcanvas-menu');
        }
    });

});

window.addEventListener('pageshow', function (event) {
    // Back/forward cache must not restore an outdated saved-job button state.
    if (event.persisted && document.querySelector('[data-saved-job]')) {
        window.location.reload();
    }
});
