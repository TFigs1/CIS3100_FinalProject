(() => {
  const INTERVAL = 5000;
  let timer = null;
  let busy = false;
  let refreshRequested = false;
  let halted = false;
  const pending = () => [...document.querySelectorAll('[data-live-id][data-live-state]')]
    .filter(el => ['queued', 'processing'].includes(el.dataset.liveState));
  const schedule = () => {
    clearTimeout(timer);
    if (!halted && !document.hidden && (pending().length || refreshRequested)) timer = setTimeout(tick, INTERVAL);
  };
  async function refreshFragments() {
    const response = await fetch(location.href, {cache:'no-store', credentials:'same-origin'});
    if (!response.ok || response.redirected) throw new Error('Workspace unavailable');
    const next = new DOMParser().parseFromString(await response.text(), 'text/html');
    // Only replace display fragments; do not reload or clear any upload or edit forms.
    for (const old of document.querySelectorAll('[data-live-fragment]')) {
      const key = old.dataset.liveFragment;
      const replacement = [...next.querySelectorAll('[data-live-fragment]')].find(el => el.dataset.liveFragment === key);
      if (replacement) {
        const scroll = old.querySelector('.asset-table-scroll');
        const position = scroll?.scrollLeft || 0;
        const focusedScroll = scroll === document.activeElement;
        const focusedResults = old.id === 'processing-results' && old === document.activeElement;
        const focusedCard = old.contains(document.activeElement) && document.activeElement.matches('.gallery-card')
          ? document.activeElement.getAttribute('href') : null;
        old.replaceWith(replacement);
        if (focusedResults) replacement.focus({preventScroll:true});
        if (focusedCard) {
          const nextCard = [...replacement.querySelectorAll('.gallery-card')].find(el => el.getAttribute('href') === focusedCard);
          nextCard?.focus({preventScroll:true});
        }
        const newScroll = replacement.querySelector('.asset-table-scroll');
        if (newScroll) {
          newScroll.scrollLeft = position;
          if (focusedScroll) newScroll.focus({preventScroll:true});
        }
      }
    }
  }
  async function tick() {
    if (busy || halted || document.hidden) return;
    busy = true;
    try {
      if (refreshRequested) {
        refreshRequested = false;
        try { await refreshFragments(); } catch (_) { refreshRequested = true; throw _; }
      }
      const rows = pending();
      const ids = [...new Set(rows.map(el => el.dataset.liveId))];
      if (!ids.length) return;
      const response = await fetch('asset_status.php?ids=' + encodeURIComponent(ids.join(',')), {credentials:'same-origin', cache:'no-store'});
      if (response.redirected || response.status === 401 || response.status === 403) { halted = true; clearTimeout(timer); return; }
      if (!response.ok) throw new Error('Status request failed');
      const body = await response.json();
      const states = new Map(body.assets.map(asset => [asset.id, asset.status]));
      const changed = rows.some(el => states.get(el.dataset.liveId) !== el.dataset.liveState);
      for (const el of rows.filter(el => el.hasAttribute('data-batch-state'))) {
        const state = states.get(el.dataset.liveId);
        if (!state) { el.dataset.liveState='unavailable'; el.textContent='Status unavailable'; continue; }
        el.dataset.liveState=state;
        el.textContent={queued:'Queued for processing',processing:'Processing…',ready:'Ready',failed:'Processing failed'}[state] || state;
        el.className=state==='failed'?'batch-failed':(state==='ready'?'batch-ready':'batch-pending');
      }
      if (changed) {
        try { await refreshFragments(); } catch (error) { refreshRequested = true; throw error; }
      }
    } catch (_) {
      // Transient network errors leave the visible state intact. Try again later.
    } finally {
      busy = false;
      schedule();
    }
  }
  document.addEventListener('visibilitychange', () => {
    if (document.hidden) clearTimeout(timer);
    else if (pending().length || refreshRequested) tick();
  });
  document.addEventListener('studiovault:uploads-complete', () => {
    refreshRequested = true;
    if (!busy && !document.hidden) tick();
  });
  document.addEventListener('submit', async event => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.matches('[data-analyze-form]')) return;
    event.preventDefault();
    const button = form.querySelector('button[type=submit]');
    const feedback = form.querySelector('[data-analyze-feedback]');
    if (button.disabled) return;
    button.disabled = true;
    feedback.textContent = 'Submitting analysis…';
    let accepted = false;
    try {
      // The hidden input named "action" shadows HTMLFormElement.action.
      // Read the actual HTML attribute instead of the named form control.
      const endpoint = form.getAttribute('action');
      if (!endpoint) throw new Error('Analysis destination is unavailable.');
      const response = await fetch(endpoint, {method:'POST', body:new FormData(form), headers:{'Accept':'application/json'}, credentials:'same-origin'});
      if (response.redirected) throw new Error('Your session expired. Sign in again.');
      const result = await response.json().catch(() => null);
      if (!response.ok || !result?.ok) throw new Error(result?.message || 'Unable to queue analysis.');
      accepted = true;
      feedback.textContent = 'Queued for analysis. Waiting for the worker…';
      refreshRequested = true;
      await tick();
      const results = document.getElementById('processing-results');
      if (results) {
        results.focus({preventScroll:true});
        results.scrollIntoView({block:'nearest', inline:'nearest'});
      }
    } catch (error) {
      feedback.textContent = error.message || 'Unable to queue analysis. Please try again.';
    } finally {
      if (!accepted) button.disabled = false;
    }
  });
  schedule();
})();
