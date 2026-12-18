// Theme
(function(){
  const saved = localStorage.getItem('theme');
  if(saved === 'dark' || (!saved && window.matchMedia('(prefers-color-scheme: dark)').matches)){
    document.documentElement.classList.add('dark');
  }
})();
function toggleTheme(){
  const isDark = document.documentElement.classList.toggle('dark');
  localStorage.setItem('theme', isDark ? 'dark' : 'light');
  if(window.lucide) lucide.createIcons();
}
window.toggleTheme = toggleTheme;

// Sidebar drawer
function toggleSidebar(){
  document.querySelector('.sidebar')?.classList.toggle('open');
  document.querySelector('.sidebar-overlay')?.classList.toggle('open');
}
window.toggleSidebar = toggleSidebar;

// Modal
function openModal(id){ document.getElementById(id)?.classList.add('open'); }
function closeModal(id){ document.getElementById(id)?.classList.remove('open'); }
window.openModal = openModal; window.closeModal = closeModal;

// Switches
document.addEventListener('click', e=>{
  const sw = e.target.closest('.switch');
  if(sw){ sw.classList.toggle('on'); }
});

// init lucide on load
window.addEventListener('DOMContentLoaded', ()=>{ if(window.lucide) lucide.createIcons(); });
