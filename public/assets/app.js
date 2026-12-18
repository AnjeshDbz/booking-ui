// Theme (light cream / dark ink)
(function () {
  const saved = localStorage.getItem('theme');
  if (saved === 'dark') document.documentElement.classList.add('dark');
})();
function toggleTheme() {
  const isDark = document.documentElement.classList.toggle('dark');
  localStorage.setItem('theme', isDark ? 'dark' : 'light');
  if (window.lucide) lucide.createIcons();
}
window.toggleTheme = toggleTheme;

// Sidebar drawer (mobile)
function toggleSidebar() {
  document.querySelector('.sidebar')?.classList.toggle('open');
  document.querySelector('.sidebar-overlay')?.classList.toggle('open');
}
window.toggleSidebar = toggleSidebar;

// Modals: <div class="modal-backdrop" id="x"><div class="modal">…</div></div>
function openModal(id) {
  const el = document.getElementById(id);
  if (!el) return;
  el.classList.add('open');
  if (window.lucide) lucide.createIcons();
  setTimeout(() => el.querySelector('[autofocus], input:not([type=hidden]), select, textarea, button')?.focus(), 30);
}
function closeModal(id) { document.getElementById(id)?.classList.remove('open'); }
window.openModal = openModal; window.closeModal = closeModal;

// Side drawer: <div class="drawer-backdrop" data-drawer="x"></div><aside class="drawer" id="x">
function openDrawer(id) {
  document.getElementById(id)?.classList.add('open');
  document.querySelector(`[data-drawer="${id}"]`)?.classList.add('open');
  if (window.lucide) lucide.createIcons();
}
function closeDrawer(id) {
  document.getElementById(id)?.classList.remove('open');
  document.querySelector(`[data-drawer="${id}"]`)?.classList.remove('open');
}
window.openDrawer = openDrawer; window.closeDrawer = closeDrawer;

// Styled confirmation for destructive forms: <form data-confirm="Delete this?">
let pendingConfirmForm = null;
document.addEventListener('submit', (e) => {
  const form = e.target;
  if (!form.matches('form[data-confirm]') || form.dataset.confirmed === '1') return;
  e.preventDefault();
  const dlg = document.getElementById('confirmModal');
  if (!dlg) { if (confirm(form.dataset.confirm)) { form.dataset.confirmed = '1'; form.submit(); } return; }
  pendingConfirmForm = form;
  dlg.querySelector('[data-confirm-text]').textContent = form.dataset.confirm;
  const ok = dlg.querySelector('[data-confirm-ok]');
  ok.textContent = form.dataset.confirmLabel || 'Delete';
  openModal('confirmModal');
  setTimeout(() => ok.focus(), 40);
});
function confirmAccept() {
  if (!pendingConfirmForm) return;
  pendingConfirmForm.dataset.confirmed = '1';
  pendingConfirmForm.submit();
}
window.confirmAccept = confirmAccept;

// Generic clicks
document.addEventListener('click', (e) => {
  // Legacy switches on the customer page
  const sw = e.target.closest('.switch');
  if (sw) sw.classList.toggle('on');

  // Close modal when clicking the backdrop itself
  if (e.target.classList?.contains('modal-backdrop')) e.target.classList.remove('open');
  if (e.target.classList?.contains('drawer-backdrop')) closeDrawer(e.target.dataset.drawer);

  // [data-close-modal] / [data-close-drawer]
  const cm = e.target.closest('[data-close-modal]');
  if (cm) closeModal(cm.dataset.closeModal || cm.closest('.modal-backdrop')?.id);
  const cd = e.target.closest('[data-close-drawer]');
  if (cd) closeDrawer(cd.dataset.closeDrawer);

  // Dropdowns
  const toggle = e.target.closest('[data-dropdown]');
  document.querySelectorAll('.dropdown.open').forEach((d) => {
    if (!toggle || d !== toggle.closest('.dropdown')) d.classList.remove('open');
  });
  if (toggle) {
    const dd = toggle.closest('.dropdown');
    dd.classList.toggle('open');
    toggle.setAttribute('aria-expanded', dd.classList.contains('open'));
  } else if (!e.target.closest('.dropdown-menu')) {
    document.querySelectorAll('[data-dropdown]').forEach((t) => t.setAttribute('aria-expanded', 'false'));
  }

  // Dismiss flash
  const x = e.target.closest('.alert .x');
  if (x) x.closest('.alert').remove();
});

// Esc closes the top-most overlay
document.addEventListener('keydown', (e) => {
  if (e.key !== 'Escape') return;
  document.querySelectorAll('.modal-backdrop.open').forEach((m) => m.classList.remove('open'));
  document.querySelectorAll('.drawer.open').forEach((d) => closeDrawer(d.id));
  document.querySelectorAll('.dropdown.open').forEach((d) => d.classList.remove('open'));
  if (document.querySelector('.sidebar.open')) toggleSidebar();
});

// Time pickers fed by the weekly schedule.
// <select data-slot-picker data-date-input="#id" data-current="10:00 AM">, slots in window.SLOT_OPTIONS
function fillSlotPicker(select) {
  const opts = window.SLOT_OPTIONS || { byDay: {}, all: [] };
  const dateInput = document.querySelector(select.dataset.dateInput);
  const current = select.dataset.current || select.value;
  let list = opts.all;
  let day = null;
  if (dateInput && dateInput.value) {
    const d = new Date(dateInput.value + 'T00:00:00');
    day = d.toLocaleDateString('en-US', { weekday: 'long' });
    if (opts.byDay[day]) list = opts.byDay[day];
  }
  list = [...list];
  if (current && !list.includes(current)) list.unshift(current);
  select.innerHTML = '';
  if (!list.length) {
    select.add(new Option('No active slots — add them in Time Slots', ''));
  }
  list.forEach((t) => select.add(new Option(t, t, false, t === current)));
  const hint = select.parentElement.querySelector('[data-slot-hint]');
  if (hint) hint.textContent = day ? `Active ${day} slots from your Time Slots settings.` : '';
}
window.fillSlotPicker = fillSlotPicker;
document.addEventListener('change', (e) => {
  if (!e.target.matches('input[type=date]')) return;
  document.querySelectorAll('select[data-slot-picker]').forEach((s) => {
    if (document.querySelector(s.dataset.dateInput) === e.target) { s.dataset.current = ''; fillSlotPicker(s); }
  });
});

window.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('select[data-slot-picker]').forEach(fillSlotPicker);
  if (window.lucide) lucide.createIcons();
});
