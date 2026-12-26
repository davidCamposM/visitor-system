import './send-once';
import './edit-turn';

/*
 * Secciones que dependen de una opción: <input type="checkbox|radio" data-reveals="id-de-la-sección">.
 * La sección se muestra solo con la opción marcada. Mientras está oculta, sus campos quedan
 * desactivados, así que no se envían. Sin JavaScript la sección se ve siempre y el formulario
 * funciona.
 *
 * Usos: el programa aparece al marcar Postgrado (RF-08); el campo para escribir el cargo, al elegir
 * "Otro"; y con qué institución es el convenio, al responder "Sí".
 */
const toggles = [...document.querySelectorAll('input[data-reveals]')]
    .map((toggle) => ({ toggle, section: document.getElementById(toggle.dataset.reveals) }))
    .filter(({ section }) => section);

// Todas, en el orden de la página: una sección puede tener otra dentro, y primero se decide la de afuera.
// Una opción desactivada está en una sección oculta, así que la suya tampoco se muestra.
const syncSections = () => {
    for (const { toggle, section } of toggles) {
        const isShown = toggle.checked && !toggle.disabled;

        section.hidden = !isShown;

        for (const field of [section, ...section.querySelectorAll('fieldset, input, select, textarea')]) {
            field.disabled = !isShown;
        }
    }
};

// Un botón de opción no avisa cuando se desmarca: se escucha cualquier cambio de la página.
document.addEventListener('change', syncSections);

syncSections();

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
 * Si el formulario volvió con errores, o con lo que cambió otra persona, el foco va ahí para que se lea
 * primero; los enlaces del resumen llevan a cada campo.
 */
document.querySelector('[data-focus-on-load], [data-error-summary]')?.focus();

/*
 * Aviso antes de que venza la sesión (WCAG 2.2.1; diálogo <x-session-timeout>). La
 * sesión se cierra tras data-lifetime segundos sin pedir una página; data-warn-before segundos
 * antes se abre el aviso, cuyo "Seguir conectado" la renueva (POST a data-extend-url) sin salir de
 * la página. Si nadie responde, la sesión se cierra igual y el aviso pasa a decirlo.
 *
 * Las pestañas del sistema comparten la hora de la última página pedida (localStorage): usar el
 * sistema en otra pestaña también aleja el aviso en esta.
 */
const sessionTimeout = document.querySelector('dialog[data-session-timeout]');

if (sessionTimeout) {
    const lifetime = Number(sessionTimeout.dataset.lifetime) * 1000;
    const warnBefore = Number(sessionTimeout.dataset.warnBefore) * 1000;
    const warning = sessionTimeout.querySelector('[data-session-warning]');
    const expired = sessionTimeout.querySelector('[data-session-expired]');
    const error = sessionTimeout.querySelector('[data-session-error]');
    const storageKey = 'sistema-visitas:ultima-actividad';
    let lastActivity = Date.now();

    // Sin localStorage (navegación privada estricta), cada pestaña cuenta solo lo suyo.
    const remember = (time) => {
        lastActivity = time;
        try {
            localStorage.setItem(storageKey, String(time));
        } catch {
            // Solo esta pestaña.
        }
    };

    const latestActivity = () => {
        try {
            return Math.max(lastActivity, Number(localStorage.getItem(storageKey)) || 0);
        } catch {
            return lastActivity;
        }
    };

    const showExpired = () => {
        warning.hidden = true;
        expired.hidden = false;
        sessionTimeout.setAttribute('aria-labelledby', 'sesion-cerrada');
        sessionTimeout.setAttribute('aria-describedby', 'sesion-cerrada-explicacion');

        if (!sessionTimeout.open) {
            sessionTimeout.showModal();
        }

        expired.querySelector('a').focus();
    };

    const check = () => {
        // Ya dijo que la sesión se cerró: no hay nada más que avisar, aunque la persona lo cierre.
        if (!expired.hidden) {
            return;
        }

        const elapsed = Date.now() - latestActivity();

        if (elapsed >= lifetime) {
            showExpired();
        } else if (elapsed >= lifetime - warnBefore) {
            if (!sessionTimeout.open) {
                error.hidden = true;
                sessionTimeout.showModal();
            }
        } else if (sessionTimeout.open) {
            sessionTimeout.close(); // Otra pestaña renovó la sesión.
        }
    };

    const extend = async () => {
        error.hidden = true;

        try {
            const response = await fetch(sessionTimeout.dataset.extendUrl, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': sessionTimeout.dataset.csrf },
                credentials: 'same-origin',
            });

            // 204: renovada. Otra respuesta (401, o la entrada tras una redirección): ya se cerró.
            if (response.status === 204) {
                remember(Date.now());
                sessionTimeout.close();
            } else {
                showExpired();
            }
        } catch {
            // Sin conexión: el aviso sigue abierto y se puede volver a intentar.
            error.hidden = false;
        }
    };

    sessionTimeout.querySelector('[data-session-extend]').addEventListener('click', extend);
    sessionTimeout.querySelector('[data-session-dismiss]').addEventListener('click', () => sessionTimeout.close());

    // Escape cierra el diálogo; en el aviso, además, equivale a "Seguir conectado".
    sessionTimeout.addEventListener('cancel', () => {
        if (expired.hidden) {
            extend();
        }
    });

    // Escribir al editar una visita también usa el sistema (edit-turn.js).
    document.addEventListener('session:renewed', () => {
        remember(Date.now());
        check();
    });
    document.addEventListener('session:closed', showExpired);

    remember(Date.now());
    setInterval(check, 15_000);
    document.addEventListener('visibilitychange', check);
    window.addEventListener('storage', (event) => {
        if (event.key === storageKey) {
            check();
        }
    });
}
