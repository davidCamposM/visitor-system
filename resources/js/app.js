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
