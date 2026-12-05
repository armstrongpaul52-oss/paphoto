/**
 * Discourages saving images from the public pages. A page opts in with the
 * `data-protect-images` attribute on <body>, which carries the copyright
 * message in `data-copyright-message`. This only stops the usual browser
 * routes (right-click menu, dragging, long-press); it cannot stop a
 * screenshot.
 */
const PROTECTED = 'img, picture, a[data-photo-id], .pswp__img, .pswp__zoom-wrap, .pswp__item';

let notice = null;
let timer = null;

function protectedBody(event) {
    const body = document.body;

    if (! body || ! body.hasAttribute('data-protect-images')) {
        return null;
    }

    return event.target instanceof Element && event.target.closest(PROTECTED) ? body : null;
}

function showNotice(message) {
    notice?.remove();
    clearTimeout(timer);

    notice = document.createElement('div');
    notice.setAttribute('role', 'status');
    notice.dataset.test = 'copyright-notice';
    notice.textContent = message;
    notice.style.cssText = [
        'position:fixed',
        'left:50%',
        'bottom:1.5rem',
        'transform:translateX(-50%)',
        'z-index:2147483647',
        'max-width:min(32rem,calc(100vw - 2rem))',
        'padding:0.75rem 1rem',
        'border-radius:0.5rem',
        'background:rgba(24,24,27,0.95)',
        'color:#fff',
        'font-size:0.875rem',
        'line-height:1.4',
        'text-align:center',
        'box-shadow:0 10px 30px rgba(0,0,0,0.4)',
        'pointer-events:none',
    ].join(';');

    document.body.append(notice);

    timer = setTimeout(() => {
        notice?.remove();
        notice = null;
    }, 4000);
}

document.addEventListener('contextmenu', (event) => {
    const body = protectedBody(event);

    if (! body) {
        return;
    }

    event.preventDefault();
    showNotice(body.dataset.copyrightMessage || '');
});

document.addEventListener('dragstart', (event) => {
    if (protectedBody(event)) {
        event.preventDefault();
    }
});
