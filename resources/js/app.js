import './gallery';
import './protect-images';

let turnstileScriptPromise;

function renderTurnstileWidget() {
    const widget = document.querySelector('[data-turnstile-sitekey]');

    if (!widget || widget.dataset.turnstileWidgetId) {
        return;
    }

    if (window.turnstile) {
        widget.dataset.turnstileWidgetId = window.turnstile.render(widget, {
            sitekey: widget.dataset.turnstileSitekey,
        });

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

            widget.dataset.turnstileWidgetId = turnstile.render(widget, {
                sitekey: widget.dataset.turnstileSitekey,
            });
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
