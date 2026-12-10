import Swal from 'sweetalert2';

/*
 * Confirm dialogs and toasts (SweetAlert2), in the app's look and the page's language.
 *
 * Confirm: any <form data-confirm="Question?"> asks before it submits. Optional attributes:
 *   data-confirm-text    a second line under the question
 *   data-confirm-button  the confirm button's label (default "Confirm")
 *   data-confirm-tone    "danger" (red button, warning icon) or "default"
 * Without JavaScript the form simply submits; the server still checks everything.
 *
 * Toasts: the layout renders the flash message as <div data-toast="success|error">text</div>
 * (kept in the page for screen readers and tests); this turns each one into a toast.
 *
 * Everything shown is set as plain text: SweetAlert2 renders `title`, `html` and the button
 * texts as HTML, so titleText / text are used, and the button labels are written with
 * textContent once the dialog is open.
 */

const text = window.BayyaraUi?.text ?? {};
const isRtl = () => document.documentElement.dir === 'rtl';

// The icon colours match the status tokens in resources/css/app.css (rose, citrus, leaf-bright).
const COLORS = { danger: '#b42318', question: '#e7862b', success: '#2f7d4f' };

function askToConfirm(form) {
    const tone = form.dataset.confirmTone ?? 'default';
    const confirmLabel = form.dataset.confirmButton || text.confirm || 'Confirm';
    const cancelLabel = text.cancel || 'Cancel';

    return Swal.fire({
        titleText: form.dataset.confirm,
        text: form.dataset.confirmText || undefined,
        icon: tone === 'danger' ? 'warning' : 'question',
        iconColor: tone === 'danger' ? COLORS.danger : COLORS.question,
        showCancelButton: true,
        focusCancel: tone === 'danger',
        confirmButtonText: '',
        cancelButtonText: '',
        buttonsStyling: false,
        reverseButtons: isRtl(),
        customClass: {
            popup: 'ui-swal',
            confirmButton: tone === 'danger' ? 'ui-button-danger-solid' : 'ui-button',
            cancelButton: 'ui-button-quiet',
        },
        didOpen: (popup) => {
            popup.setAttribute('dir', document.documentElement.dir || 'ltr');
            Swal.getConfirmButton().textContent = confirmLabel;
            Swal.getCancelButton().textContent = cancelLabel;
        },
    });
}

document.addEventListener('submit', (event) => {
    const form = event.target;

    if (!(form instanceof HTMLFormElement) || !form.dataset.confirm || form.dataset.confirmed === '1') {
        return;
    }

    event.preventDefault();

    askToConfirm(form).then((result) => {
        if (!result.isConfirmed) {
            return;
        }

        // The flag only lets this one submission through (the submit event fires synchronously);
        // removed right after, so a second click or a page restored with Back asks again.
        form.dataset.confirmed = '1';

        if (typeof form.requestSubmit === 'function') {
            form.requestSubmit(event.submitter ?? undefined);
        } else {
            form.submit();
        }

        delete form.dataset.confirmed;
    });
}, true);

const Toast = Swal.mixin({
    toast: true,
    position: isRtl() ? 'top-start' : 'top-end',
    showConfirmButton: false,
    timer: 4500,
    timerProgressBar: true,
    customClass: { popup: 'ui-toast' },
    didOpen: (toast) => {
        toast.setAttribute('dir', document.documentElement.dir || 'ltr');
        toast.addEventListener('mouseenter', Swal.stopTimer);
        toast.addEventListener('mouseleave', Swal.resumeTimer);
    },
});

function toast(type, message) {
    return Toast.fire({
        icon: type,
        iconColor: type === 'error' ? COLORS.danger : COLORS.success,
        titleText: message,
    });
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-toast]').forEach((element, index) => {
        const message = element.textContent.trim();

        if (message !== '') {
            setTimeout(() => toast(element.dataset.toast, message), index * 350);
        }
    });
});
