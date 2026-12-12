// 19IO Panel — sidebar toggle + tool search + modal helpers.
document.addEventListener('DOMContentLoaded', () => {
  const hamb = document.getElementById('hamb');
  const side = document.getElementById('sidebar');
  if (hamb && side) hamb.addEventListener('click', () => side.classList.toggle('open'));
  const q = document.getElementById('tool-search');
  if (q) q.addEventListener('input', () => {
    const needle = q.value.toLowerCase();
    document.querySelectorAll('.tool').forEach(t => {
      t.style.display = t.dataset.name.toLowerCase().includes(needle) ? '' : 'none';
    });
    document.querySelectorAll('.tool-section').forEach(s => {
      s.style.display = [...s.querySelectorAll('.tool')].some(t => t.style.display !== 'none') ? '' : 'none';
    });
  });
});
function openModal(id) { document.getElementById(id).classList.add('open'); }
function closeModal(id) { document.getElementById(id).classList.remove('open'); }
function confirmDelete(formId) { return confirm('Are you sure you want to delete this?'); }
