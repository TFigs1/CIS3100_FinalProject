(() => {
  const MAX_FILES = 10;
  const MAX_BYTES = 20 * 1024 * 1024;
  for (const form of document.querySelectorAll('[data-batch-upload]')) {
    const picker = form.querySelector('input[type=file]');
    const button = form.querySelector('button[type=submit]');
    const results = form.querySelector('[data-upload-results]');
    const summary = form.querySelector('[data-upload-summary]');
    const refresh = form.querySelector('[data-upload-refresh]');
    picker.multiple = true;
    picker.addEventListener('change', () => {
      const files = [...picker.files];
      summary.textContent = `${files.length} file${files.length === 1 ? '' : 's'} selected (${(files.reduce((n, f) => n + f.size, 0) / 1048576).toFixed(1)} MB). Up to ${MAX_FILES} files per batch.`;
      button.disabled = files.length > MAX_FILES;
    });
    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      const files = [...picker.files];
      if (!files.length || files.length > MAX_FILES) {
        summary.textContent = `Select 1–${MAX_FILES} files.`;
        return;
      }
      results.replaceChildren(); refresh.hidden = true;
      const base = new FormData(form); base.delete(picker.name);
      const rows = files.map((file) => {
        const row = document.createElement('li');
        const filename = document.createElement('strong'); filename.textContent = file.name;
        const state = document.createElement('span'); state.textContent = 'Waiting';
        row.append(filename, state); results.append(row); return state;
      });
      let succeeded = 0;
      button.disabled = true; picker.disabled = true;
      try {
        for (const [index, file] of files.entries()) {
          const state = rows[index];
          summary.textContent = `Uploading ${index + 1} of ${files.length}…`;
          if (!file.size || file.size > MAX_BYTES) {
            state.textContent = 'Failed: file must be between 1 byte and 20 MB.'; state.className = 'batch-failed'; continue;
          }
          const data = new FormData();
          for (const [key, value] of base) data.append(key, value);
          data.append(picker.name, file, file.name);
          state.textContent = 'Uploading…';
          try {
            const response = await fetch(form.action, {method: 'POST', body: data, headers: {'Accept': 'application/json'}, credentials: 'same-origin'});
            if (response.redirected) throw new Error('Session expired; sign in again.');
            const result = await response.json();
            if (!response.ok || !result.ok) throw new Error(result.message || 'Upload rejected.');
            succeeded++; state.textContent = 'Queued for processing'; state.className = 'batch-pending';
            state.dataset.liveId = result.id; state.dataset.liveState = 'queued'; state.setAttribute('data-batch-state','');
            if (result.showcase_url) {
              const link = document.createElement('a');
              link.className = 'work-link';
              link.href = result.showcase_url;
              link.textContent = 'Prepare Showcase listing';
              link.setAttribute('aria-label', `Prepare Showcase listing for ${file.name}`);
              state.after(link);
            }
          } catch (error) { state.textContent = `Failed: ${error.message || 'Upload failed.'}`; state.className = 'batch-failed'; }
        }
      } finally {
        button.disabled = false; picker.disabled = false; picker.value = '';
        summary.textContent = `${succeeded}/${files.length} uploaded successfully. ${files.length - succeeded} failed. Background processing continues independently.`;
        refresh.hidden = succeeded === 0;
        if(succeeded) document.dispatchEvent(new CustomEvent('studiovault:uploads-complete'));
      }
    });
  }
})();
