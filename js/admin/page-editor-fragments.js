(function (editor) {
    'use strict';

    const allowedTags = 'a br button code details div em fieldset form h4 h5 h6 i img input label legend li ol optgroup option p section select small span strong summary template textarea ul video'.split(' ');
    const allowedAttributes = 'accept action alt aria-controls aria-describedby aria-expanded aria-hidden aria-label aria-live aria-pressed aria-required aria-selected aria-labelledby aria-invalid autocomplete autoplay checked class cols controls disabled for height hidden href id inputmode label loop max maxlength method min minlength muted multiple name open pattern placeholder playsinline poster readonly required role rows selected size src step style tabindex title type value width'.split(' ');

    editor.parseFragment = function (html) {
        if (!window.DOMPurify?.isSupported || typeof html !== 'string') {
            throw new Error('No se pudo cargar el contenido del editor de forma segura. Recarga la página.');
        }

        const fragment = window.DOMPurify.sanitize(html, {
            ALLOWED_TAGS: allowedTags,
            ALLOWED_ATTR: allowedAttributes,
            ALLOW_ARIA_ATTR: true,
            ALLOW_DATA_ATTR: true,
            RETURN_DOM_FRAGMENT: true,
        });
        if (!fragment.firstElementChild) {
            throw new Error('El servidor no devolvió contenido válido para el editor.');
        }
        return fragment;
    };
})(window.EoloPageEditor ||= {});
