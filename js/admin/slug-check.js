/* Real-time slug feedback. The server revalidates the slug on save. */
(function () {
  'use strict';

  const REASONS = {
    system_route: "La URL '/%s' está reservada por el sistema o una App.",
    taken: "Ya existe contenido con la URL '/%s'.",
    redirect: "La URL '/%s' está ocupada por una redirección activa.",
    empty: 'Introduce un slug válido.',
    error: 'No se pudo verificar el slug.'
  };

  const live = document.createElement('div');
  live.className = 'admin-live-region';
  live.setAttribute('aria-live', 'polite');
  live.setAttribute('aria-atomic', 'true');

  function init(input, index) {
    const endpoint = input.dataset.slugEndpoint;
    if (!endpoint) return;

    const form = input.form;
    const box = document.createElement('div');
    box.id = 'slug-check-feedback-' + index;
    box.className = 'slug-check-feedback';
    box.hidden = true;
    input.insertAdjacentElement('afterend', box);

    let timer;
    let request;
    let generation = 0;
    let remoteInvalid = false;
    let showLocalError = false;

    function feedback(message, tone) {
      box.replaceChildren();
      box.hidden = !message;
      box.dataset.tone = tone;
      if (message) {
        const status = document.createElement('div');
        status.textContent = message;
        box.append(status);
      }

      const descriptions = (input.getAttribute('aria-describedby') || '').split(/\s+/)
        .filter(id => id && id !== box.id);
      if (message) descriptions.push(box.id);
      if (descriptions.length) input.setAttribute('aria-describedby', descriptions.join(' '));
      else input.removeAttribute('aria-describedby');

      if (remoteInvalid || (showLocalError && !input.validity.valid)) input.setAttribute('aria-invalid', 'true');
      else input.removeAttribute('aria-invalid');
      if (live.textContent !== message) live.textContent = message;
    }

    function render(data, slug) {
      remoteInvalid = !data.available && ['system_route', 'taken', 'redirect', 'empty'].includes(data.reason);
      if (data.available) {
        feedback('✓ Disponible: /' + slug, 'success');
        return;
      }
      const reason = Object.hasOwn(REASONS, data.reason) ? REASONS[data.reason] : REASONS.error;
      feedback(reason.replace('%s', () => slug) + (remoteInvalid ? ' Usa otro slug para guardar.' : ''), 'error');
      if (!Array.isArray(data.suggested) || !data.suggested.length) return;

      const suggestions = document.createElement('div');
      suggestions.textContent = 'Sugerencias: ';
      for (const suggestion of data.suggested) {
        if (typeof suggestion !== 'string') continue;
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'slug-suggest';
        button.textContent = '/' + suggestion;
        button.addEventListener('click', () => {
          input.value = suggestion;
          input.focus();
          input.dispatchEvent(new Event('input', {bubbles: true}));
        });
        suggestions.append(button);
      }
      box.append(suggestions);
    }

    async function check(slug, version) {
      request = new AbortController();
      const params = new URLSearchParams({slug, type: input.dataset.slugType || 'page'});
      if (input.dataset.slugId) params.set('id', input.dataset.slugId);
      try {
        const response = await fetch(endpoint + '?' + params, {credentials: 'same-origin', signal: request.signal});
        if (!response.ok) throw new Error(REASONS.error);
        const data = await response.json();
        if (version === generation && slug === input.value.trim()) render(data, data.slug || slug);
      } catch (error) {
        if (error.name !== 'AbortError' && version === generation && slug === input.value.trim()) {
          feedback(REASONS.error + ' El servidor comprobará la URL al guardar.', 'error');
        }
      }
    }

    function schedule(delay) {
      clearTimeout(timer);
      request?.abort();
      const version = ++generation;
      const slug = input.value.trim();
      remoteInvalid = false;
      if (!input.validity.valid) {
        feedback(showLocalError ? input.validationMessage : '', 'error');
      } else if (!slug) {
        feedback('', '');
      } else {
        feedback('Verificando…', 'pending');
        timer = setTimeout(() => check(slug, version), delay);
      }
    }

    let lastValue;
    function validate(event) {
      const value = input.value;
      if (event.type === 'blur') showLocalError = true;
      if (value === lastValue && event.type !== 'input') {
        if (showLocalError && !input.validity.valid) feedback(input.validationMessage, 'error');
        return;
      }
      lastValue = value;
      schedule(event.type === 'input' ? 300 : 0);
    }

    ['input', 'change', 'blur'].forEach(type => input.addEventListener(type, validate));
    input.addEventListener('invalid', () => {
      showLocalError = true;
      schedule(0);
    });
    form?.addEventListener('submit', event => {
      if (!remoteInvalid || lastValue !== input.value) return;
      event.preventDefault();
      event.stopImmediatePropagation();
      input.focus();
    }, true);
  }

  document.addEventListener('DOMContentLoaded', () => {
    const inputs = document.querySelectorAll('[data-slug-check]');
    if (!inputs.length) return;
    document.body.append(live);
    inputs.forEach(init);
  });
})();
