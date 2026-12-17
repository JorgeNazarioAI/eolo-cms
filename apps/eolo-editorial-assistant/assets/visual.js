document.addEventListener('DOMContentLoaded', () => {
  const preview = document.querySelector('[data-visual-preview]');
  document.querySelectorAll('[data-preview-size]').forEach((button) => {
    button.addEventListener('click', () => {
      if (!preview) return;
      document.querySelectorAll('[data-preview-size]').forEach((item) => item.setAttribute('aria-pressed', item === button ? 'true' : 'false'));
      preview.style.setProperty('--preview-width', button.dataset.previewSize + 'px');
    });
  });
  document.querySelectorAll('[data-preview-variant]').forEach((button) => {
    button.addEventListener('click', () => {
      if (!preview) return;
      preview.style.setProperty('--preview-primary', button.dataset.primary);
      preview.style.setProperty('--preview-bg', button.dataset.background);
      preview.style.setProperty('--preview-surface', button.dataset.surface);
      preview.style.setProperty('--preview-text', button.dataset.text);
    });
  });
  document.querySelectorAll('[data-preview-mode]').forEach((button) => {
    button.addEventListener('click', () => {
      document.querySelectorAll('[data-preview-mode]').forEach((item) => item.setAttribute('aria-pressed', item === button ? 'true' : 'false'));
      const label = document.querySelector('[data-preview-mode-label]');
      if (label) label.textContent = button.dataset.previewMode === 'internal' ? 'Página interna · Ejemplo' : 'Portada · Ejemplo';
    });
  });
  document.querySelectorAll('[data-operation-move]').forEach((button) => {
    button.addEventListener('click', () => {
      const card = button.closest('[data-operation-card]');
      if (!card) return;
      const direction = button.dataset.operationMove;
      if (direction === 'up') {
        const previous = card.previousElementSibling;
        if (previous?.matches('[data-operation-card]') && previous.dataset.pageId === card.dataset.pageId) {
          card.parentNode.insertBefore(card, previous);
        }
      } else {
        const next = card.nextElementSibling;
        if (next?.matches('[data-operation-card]') && next.dataset.pageId === card.dataset.pageId) {
          card.parentNode.insertBefore(next, card);
        }
      }
    });
  });

  const logo = document.querySelector('[data-logo-select]');
  if (logo) {
    logo.addEventListener('change', () => {
      const id = logo.value;
      document.querySelectorAll('[data-media-id]').forEach((checkbox) => {
        if (checkbox.value === id && id) checkbox.checked = true;
      });
    });
  }

  const request = document.querySelector('[data-visual-request]');
  if (request) {
    const submitButton = request.querySelector('[data-visual-generate]');
    const cancelButton = request.querySelector('[data-visual-cancel]');
    const status = request.querySelector('[data-visual-status]');
    let activeController = null;
    let cancellationRequested = false;
    let cancellationPromise = null;

    const setStatus = (message, kind = '') => {
      if (!status) return;
      status.textContent = message;
      status.dataset.state = kind;
    };

    const cancelOnServer = async () => {
      const form = new FormData();
      form.append('request_nonce', request.querySelector('[name="request_nonce"]')?.value || '');
      form.append('csrf_token', request.querySelector('[name="csrf_token"]')?.value || '');
      const response = await fetch(request.dataset.cancelUrl, {
        method: 'POST',
        body: form,
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      });
      const payload = await response.json().catch(() => ({}));
      if (!response.ok || payload.ok !== true) throw new Error(payload.message || 'No se pudo confirmar la cancelación.');
      return payload;
    };

    request.addEventListener('submit', async (event) => {
      event.preventDefault();
      const checked = request.querySelectorAll('input[name="page_ids[]"]:checked');
      if (checked.length < 1 || checked.length > 3) {
        setStatus('Selecciona entre una y tres páginas.', 'error');
        return;
      }
      const sectionTypes = request.querySelectorAll('input[name="section_types[]"]:checked');
      if (sectionTypes.length < 1 || sectionTypes.length > 3) {
        setStatus('Selecciona entre uno y tres tipos de sección.', 'error');
        return;
      }
      const media = request.querySelectorAll('input[name="media_ids[]"]:checked');
      if (media.length > 8) {
        setStatus('Selecciona como máximo ocho imágenes.', 'error');
        return;
      }

      activeController = new AbortController();
      cancellationRequested = false;
      cancellationPromise = null;
      request.setAttribute('aria-busy', 'true');
      if (submitButton) submitButton.disabled = true;
      if (cancelButton) cancelButton.hidden = false;
      setStatus('Preparando la propuesta local…');

      try {
        const response = await fetch(request.action, {
          method: 'POST',
          body: new FormData(request),
          credentials: 'same-origin',
          headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
          signal: activeController.signal,
        });
        const payload = await response.json().catch(() => ({}));

        if (cancellationRequested) {
          const outcome = await cancellationPromise;
          if (outcome.cancelled) {
            setStatus('Generación cancelada. No se guardó ninguna propuesta.', 'success');
            return;
          }
        }

        if (!response.ok || payload.ok !== true || typeof payload.url !== 'string') {
          setStatus(payload.message || 'No se pudo crear la propuesta. La edición manual sigue disponible.', 'error');
          return;
        }
        window.location.assign(payload.url);
      } catch (error) {
        if (error.name === 'AbortError' && cancellationRequested) {
          try {
            const outcome = await cancellationPromise;
            setStatus(outcome.cancelled
              ? 'Generación cancelada. No se guardó ninguna propuesta.'
              : 'La solicitud terminó antes de cancelarse. Espera la respuesta o recarga para revisar su estado.', outcome.cancelled ? 'success' : 'warning');
          } catch (cancelError) {
            setStatus(cancelError.message || 'No se pudo confirmar la cancelación. Recarga para revisar el estado.', 'error');
          }
        } else {
          setStatus('No se pudo completar la solicitud. La edición manual sigue disponible.', 'error');
        }
      } finally {
        activeController = null;
        request.removeAttribute('aria-busy');
        if (submitButton) submitButton.disabled = false;
        if (cancelButton) cancelButton.hidden = true;
        cancellationRequested = false;
        cancellationPromise = null;
      }
    });

    cancelButton?.addEventListener('click', async () => {
      if (!activeController || cancellationRequested) return;
      cancellationRequested = true;
      cancelButton.disabled = true;
      setStatus('Solicitando la cancelación…');
      cancellationPromise = cancelOnServer();
      try {
        const outcome = await cancellationPromise;
        if (outcome.cancelled) {
          activeController?.abort();
          setStatus('Cancelación confirmada. No se aplicó ningún cambio.', 'success');
        } else {
          setStatus('La propuesta ya terminó o no hay una generación activa. Se comprobará el resultado antes de continuar.', 'warning');
        }
      } catch (error) {
        cancellationRequested = false;
        cancellationPromise = null;
        setStatus(error.message || 'No se pudo cancelar. La generación continúa.', 'error');
      } finally {
        cancelButton.disabled = false;
      }
    });
  }
});
