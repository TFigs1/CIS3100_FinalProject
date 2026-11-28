(() => {
  const mode = document.getElementById('mode');
  const text = document.getElementById('q');
  const reference = document.getElementById('query_image');
  const note = document.getElementById('query-help');
  if (!mode || !text || !reference || !note || mode.closest('fieldset')?.disabled) return;
  function sync() {
    const imageMode = mode.value === 'image';
    text.disabled = imageMode;
    text.required = !imageMode;
    reference.required = imageMode;
    note.textContent = imageMode ? 'Image similarity uses the selected reference image. JPEG, PNG or WebP, up to 20 MB.' : 'Enter text, or choose a reference image to switch to image similarity.';
  }
  reference.addEventListener('change', () => { if (reference.files.length) mode.value = 'image'; sync(); });
  mode.addEventListener('change', () => { if (mode.value !== 'image') reference.value = ''; sync(); });
  sync();
})();
