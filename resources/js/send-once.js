/*
 * Un envío a la vez (RF-04): al enviar un formulario, su botón dice "Guardando…" (o lo que diga su
 * data-sending) y los clics siguientes no lo envían de nuevo. Los filtros quedan fuera: repetirlos no cambia
 * nada.
 *
 * El botón no usa "disabled", que le quitaría el foco y dejaría fuera su valor. Si el envío llega repetido
 * igual (sin JavaScript, o con la conexión cortada a la mitad), lo resuelve el servidor.
 */
const RETRY_AFTER = 20_000;

const sending = new Map();

// Para el lector de pantalla, que no anuncia el texto nuevo de un botón.
const announcement = document.createElement('p');
announcement.className = 'sr-only';
announcement.setAttribute('role', 'status');
document.body.append(announcement);

const start = (form, button) => {
    const label = [...(button?.childNodes ?? [])];
    // Si no hubo respuesta (la persona detuvo la página, o se cortó la conexión), se puede intentar de nuevo.
    const timer = setTimeout(() => allowSending(form), RETRY_AFTER);

    if (button) {
        // Con el mismo ancho no se mueve lo que está al lado: el segundo clic caería en "Cancelar".
        button.style.minWidth = `${button.offsetWidth}px`;
        button.setAttribute('aria-disabled', 'true');
        button.textContent = button.dataset.sending ?? 'Guardando…';
        announcement.textContent = button.textContent;
    }

    sending.set(form, () => {
        clearTimeout(timer);
        announcement.textContent = '';

        if (button) {
            button.style.minWidth = '';
            button.removeAttribute('aria-disabled');
            button.replaceChildren(...label);
        }
    });
};

/*
 * El envío no llegó a salir, o no tuvo respuesta: el formulario se puede enviar de nuevo.
 */
export const allowSending = (form) => {
    sending.get(form)?.();
    sending.delete(form);
    form.dispatchEvent(new Event('sending:stopped', { bubbles: true }));
};

document.addEventListener('submit', (event) => {
    const form = event.target;

    if (form.method !== 'post') {
        return;
    }

    if (sending.has(form)) {
        event.preventDefault();
        event.stopImmediatePropagation();
    } else {
        start(form, event.submitter);
    }
});

// Al volver con "Atrás", algunos navegadores muestran la página tal como quedó al enviarla.
window.addEventListener('pageshow', (event) => {
    if (event.persisted) {
        [...sending.keys()].forEach(allowSending);
    }
});
