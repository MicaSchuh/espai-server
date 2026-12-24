(() => {
  'use strict';

  // Keep the native GET, its filter values and the browser's history intact.
  const pending = new Map();
  const message = 'Filme werden gesucht …';

  function restore(form) {
    const state = pending.get(form);
    if (!state) return;
    clearTimeout(state.timer);
    state.button.replaceChildren(...state.label);
    state.button.removeAttribute('aria-disabled');
    state.status.textContent = '';
    pending.delete(form);
  }

  document.addEventListener('submit', event => {
    const form = event.target;
    if (event.defaultPrevented || !(form instanceof HTMLFormElement) ||
        !form.matches('.espai-initial-production-filter, .espai-production-search-filters')) return;
    if (pending.has(form)) {
      event.preventDefault();
      return;
    }

    const button = form.querySelector('button[type="submit"]');
    const status = form.querySelector('.espai-search-status');
    if (!button || !status || button.disabled || button.hasAttribute('aria-disabled')) return;

    // A cancelled or stalled navigation may leave the original page open.
    // Re-enable manual submission without ever sending a request on a timer.
    const state = {button, status, label: Array.from(button.childNodes)};
    pending.set(form, state);
    button.setAttribute('aria-disabled', 'true');
    button.textContent = message;
    status.textContent = message;
    state.timer = setTimeout(() => restore(form), 15000);
    setTimeout(() => {
      if (event.defaultPrevented && pending.get(form) === state) restore(form);
    }, 0);
  });

  document.addEventListener('reset', event => restore(event.target));
  window.addEventListener('pageshow', () => {
    for (const form of pending.keys()) restore(form);
  });
})();

