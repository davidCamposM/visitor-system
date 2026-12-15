/*
 * Secciones que dependen de una casilla: <input type="checkbox" data-reveals="id-de-la-sección">.
 * La sección se muestra solo con la casilla marcada. Mientras está oculta queda desactivada, así
 * que sus opciones no se envían. Sin JavaScript la sección se ve siempre y el formulario funciona.
 *
 * Uso: la elección de programa aparece al marcar Postgrado (RF-08).
 */
for (const toggle of document.querySelectorAll('input[type="checkbox"][data-reveals]')) {
    const section = document.getElementById(toggle.dataset.reveals);

    if (!section) {
        continue;
    }

    const sync = () => {
        section.hidden = !toggle.checked;

        if (section instanceof HTMLFieldSetElement) {
            section.disabled = !toggle.checked;
        }
    };

    toggle.addEventListener('change', sync);
    sync();
}

/*
 * Estado de la visita según las fechas elegidas en el formulario (RF-07). Es la misma regla que
 * App\Enums\VisitStatus::forDates: si una cambia, hay que cambiar la otra. "Hoy" lo entrega el
 * servidor (día en Chile), para no depender del reloj del computador.
 * Las fechas llegan como AAAA-MM-DD, así que se pueden comparar como texto.
 */
for (const preview of document.querySelectorAll('[data-visit-status]')) {
    const startsOn = document.getElementById(preview.dataset.startsOn);
    const endsOn = document.getElementById(preview.dataset.endsOn);
    const today = preview.dataset.today;

    if (!startsOn || !endsOn || !today) {
        continue;
    }

    const statusFor = (start, end) => {
        if (!start || (end && end < start)) {
            return null; // Sin Desde, o con Hasta anterior a Desde: no hay estado que mostrar.
        }

        if (start > today) {
            return 'upcoming';
        }

        if (!end) {
            return null; // Empezó o empieza hoy: falta Hasta para saber si sigue en curso.
        }

        return end < today ? 'finished' : 'in_progress';
    };

    const update = () => {
        const status = statusFor(startsOn.value, endsOn.value);

        for (const label of preview.querySelectorAll('[data-status]')) {
            label.hidden = label.dataset.status !== status;
        }
    };

    startsOn.addEventListener('input', update);
    endsOn.addEventListener('input', update);
    update();
}

/*
 * Si el formulario volvió con errores, el foco va al resumen para que se lea primero; sus
 * enlaces llevan a cada campo.
 */
document.querySelector('[data-error-summary]')?.focus();
