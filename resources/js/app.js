import './gallery';
import './protect-images';

let turnstileScriptPromise;

function dispatchTurnstileToken(widget, token) {
    widget.dispatchEvent(new CustomEvent('turnstile-token', { bubbles: true, detail: token }));
}

function turnstileOptions(widget) {
    return {
        sitekey: widget.dataset.turnstileSitekey,
        callback: (token) => dispatchTurnstileToken(widget, token),
        'expired-callback': () => dispatchTurnstileToken(widget, ''),
        'error-callback': () => dispatchTurnstileToken(widget, ''),
    };
}

function renderTurnstileWidget() {
    const widget = document.querySelector('[data-turnstile-sitekey]');

    if (!widget || widget.dataset.turnstileWidgetId) {
        return;
    }

    if (window.turnstile) {
        widget.dataset.turnstileWidgetId = window.turnstile.render(widget, turnstileOptions(widget));

        return;
    }

    if (!turnstileScriptPromise) {
        turnstileScriptPromise = new Promise((resolve, reject) => {
            const script = document.createElement('script');

            script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
            script.async = true;
            script.defer = true;
            script.onload = () => resolve(window.turnstile);
            script.onerror = reject;

            document.head.append(script);
        });
    }

    turnstileScriptPromise
        .then((turnstile) => {
            if (!widget.isConnected || widget.dataset.turnstileWidgetId) {
                return;
            }

            widget.dataset.turnstileWidgetId = turnstile.render(widget, turnstileOptions(widget));
        })
        .catch(() => {
            turnstileScriptPromise = undefined;
        });
}

document.addEventListener('livewire:navigating', () => {
    const widget = document.querySelector('[data-turnstile-widget-id]');

    if (widget && window.turnstile) {
        window.turnstile.remove(widget.dataset.turnstileWidgetId);
        delete widget.dataset.turnstileWidgetId;
    }
});

document.addEventListener('livewire:navigated', renderTurnstileWidget);
renderTurnstileWidget();
