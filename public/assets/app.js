// Kanban drag & drop (progressive enhancement; Move form works without JS)
document.addEventListener('DOMContentLoaded', () => {
  let dragged = null;
  document.querySelectorAll('.tcard[draggable="true"]').forEach(card => {
    card.addEventListener('dragstart', () => { dragged = card; });
  });
  document.querySelectorAll('.col').forEach(col => {
    col.addEventListener('dragover', e => { e.preventDefault(); col.classList.add('dragover'); });
    col.addEventListener('dragleave', () => col.classList.remove('dragover'));
    col.addEventListener('drop', async e => {
      e.preventDefault(); col.classList.remove('dragover');
      if (!dragged) return;
      const status = col.dataset.status;
      const res = await fetch('?r=api_task_move', {
        method: 'POST',
        headers: {'Content-Type': 'application/json', 'X-CSRF': window.CSRF || ''},
        body: JSON.stringify({id: +dragged.dataset.id, status, version: +dragged.dataset.version})
      });
      const data = await res.json().catch(() => ({}));
      if (res.ok && data.ok) { col.querySelector('.cards').appendChild(dragged); dragged.dataset.version = +dragged.dataset.version + 1; }
      else alert((data.error && data.error.message) || 'Move failed. Refresh and retry.');
      dragged = null;
    });
  });
});
