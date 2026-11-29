(() => {
  const shell = document.querySelector('.studio-shell');
  const button = document.querySelector('.sidebar-toggle');
  if (!shell || !button) return;
  const mobile = window.matchMedia('(max-width: 720px)');
  const compact = window.matchMedia('(max-width: 1000px)');
  const key = 'studiovault-sidebar-collapsed';
  let saved = null;
  let mobileCollapsed = true;
  try {
    const value = localStorage.getItem(key);
    if (value === 'true' || value === 'false') saved = value === 'true';
  } catch (_) { /* Navigation works even if storage is unavailable. */ }
  const render = () => {
    const collapsed = mobile.matches ? mobileCollapsed : (saved ?? compact.matches);
    shell.dataset.navCollapsed = String(collapsed);
    const label = mobile.matches
      ? (collapsed ? 'Show navigation' : 'Hide navigation')
      : (collapsed ? 'Expand sidebar' : 'Collapse sidebar');
    button.setAttribute('aria-expanded', String(!collapsed));
    button.setAttribute('aria-label', label);
    button.title = label;
    button.querySelector('.toggle-label').textContent = label;
  };
  button.hidden = false;
  button.addEventListener('click', () => {
    const next = shell.dataset.navCollapsed !== 'true';
    if (mobile.matches) mobileCollapsed = next;
    else {
      saved = next;
      try { localStorage.setItem(key, String(next)); } catch (_) {}
    }
    render();
  });
  mobile.addEventListener('change', render);
  compact.addEventListener('change', render);
  render();
})();
