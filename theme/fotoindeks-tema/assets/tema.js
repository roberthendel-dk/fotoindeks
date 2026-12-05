// Fotoindeks-tema: lys/mørk og selvindsendende filtre. Indlæses i <head>, så temaet sættes før visning.
(function () {
  var root = document.documentElement;
  try {
    var saved = localStorage.getItem('fi-tema');
    if (saved === 'dark' || saved === 'light') root.setAttribute('data-theme', saved);
    else if (window.matchMedia && matchMedia('(prefers-color-scheme: dark)').matches) root.setAttribute('data-theme', 'dark');
  } catch (e) { /* lagring ikke tilgængelig */ }

  document.addEventListener('DOMContentLoaded', function () {
    var t = document.querySelector('[data-theme-toggle]');
    if (t) t.addEventListener('click', function () {
      var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
      root.setAttribute('data-theme', next);
      try { localStorage.setItem('fi-tema', next); } catch (e) { /* ignorér */ }
    });
    document.querySelectorAll('select[data-autosubmit]').forEach(function (s) {
      s.addEventListener('change', function () { s.form.submit(); });
    });
  });
})();
