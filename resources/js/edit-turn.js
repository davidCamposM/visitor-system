/*
 * El turno para editar una visita (RF-06), en <form data-edit-turn="dirección" data-form-key="…">. El servidor
 * lo dio al abrir la página. Aquí se renueva mientras la persona escribe, y se suelta al salir sin guardar.
 *
 * Solo al escribir: cada petición renueva también la sesión, y un formulario olvidado no debe mantenerla
 * abierta en un computador compartido.
 */
import { allowSending } from './send-once';

const form = document.querySelector('form[data-edit-turn]');

if (form) {
    const RENEW_EVERY = 60_000;
    const TIMEOUT = 15_000;

    const notice = form.querySelector('[data-turn-notice]');
    const token = form.elements.namedItem('_token').value;
    const formKey = form.dataset.formKey;

    let lastRenewal = Date.now();
    let timer = null;
    let renewing = null;
    let leaving = null; // El formulario que se está enviando.

    // Sin estado, oculta el aviso.
    const show = (state = null, message = '') => {
        notice.hidden = state === null;
        notice.querySelector('[data-turn-message]').textContent = message;

        for (const text of notice.querySelectorAll('[data-turn-state]')) {
            text.hidden = text.dataset.turnState !== state;
        }

        // El aviso aparece sobre la página: que no tape el campo donde se está escribiendo.
        if (!notice.hidden && form.contains(document.activeElement)) {
            document.activeElement.scrollIntoView({ block: 'nearest' });
        }
    };

    const send = (method, data) => fetch(form.dataset.editTurn, {
        method,
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
        body: JSON.stringify(data),
        credentials: 'same-origin',
        signal: AbortSignal.timeout(TIMEOUT),
    });

    // Responde si vale la pena enviar el formulario: no, si al hacerlo se perdería lo escrito.
    const askForTurn = async () => {
        lastRenewal = Date.now();

        try {
            const response = await send('PUT', { form_key: formKey, version: form.elements.namedItem('version').value });

            if (response.redirected || [401, 419].includes(response.status)) {
                document.dispatchEvent(new Event('session:closed'));

                return false;
            }

            if ([403, 404].includes(response.status)) {
                show('gone');

                return false;
            }

            if (response.ok) {
                document.dispatchEvent(new Event('session:renewed'));
                const { state, message } = await response.json();
                show(state === 'yours' ? null : state, message ?? '');
            }

            // Con otra persona editando, o una falla del servidor, que responda el envío: conserva lo escrito.
            return true;
        } catch {
            show('offline');

            return false;
        }
    };

    const renew = () => {
        renewing ??= askForTurn().finally(() => {
            renewing = null;
        });

        return renewing;
    };

    // Lo primero que se escribe tras un rato renueva en el momento; lo siguiente, una vez por minuto.
    form.addEventListener('input', () => {
        timer ??= setTimeout(() => {
            timer = null;
            renew();
        }, Math.max(0, lastRenewal + RENEW_EVERY - Date.now()));
    });

    const release = async () => {
        await renewing;

        try {
            await send('DELETE', { form_key: formKey });
        } catch {
            // Sin conexión no se pudo soltar: vence solo.
        }

        return true;
    };

    // Antes de enviar cualquier formulario de la página se espera la renovación en curso: dos peticiones a la
    // vez guardan la misma sesión, y la última en terminar borraría lo que dejó la otra (un aviso, lo escrito
    // o el cierre de la sesión). Por lo mismo, mientras se guarda no se puede cerrar la sesión.
    document.addEventListener('submit', async (event) => {
        event.preventDefault();

        if (leaving) {
            allowSending(event.target);

            return;
        }

        leaving = event.target;
        clearTimeout(timer);
        timer = null;

        if (await (event.target === form ? renew() : release())) {
            event.target.submit();
        } else {
            allowSending(event.target);
        }
    });

    document.addEventListener('sending:stopped', (event) => {
        if (event.target === leaving) {
            leaving = null;
        }
    });

    // Al ir a otra página o cerrarla, el navegador solo garantiza este tipo de envío, que es siempre POST.
    window.addEventListener('pagehide', () => {
        if (!leaving) {
            const data = new FormData();
            data.set('_token', token);
            data.set('_method', 'DELETE');
            data.set('form_key', formKey);
            navigator.sendBeacon(form.dataset.editTurn, data);
        }
    });

    // Al volver con "Atrás" a la página como estaba, lo próximo que se escriba toma el turno de nuevo.
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            lastRenewal = 0;
        }
    });
}
