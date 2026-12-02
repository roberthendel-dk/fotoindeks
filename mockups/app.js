// Fotoindeks mockups – fælles sidemenu og lys/mørk tilstand. Kun til mockups.
(function () {
  var root = document.documentElement;
  var saved = null;
  try { saved = localStorage.getItem("fi-theme"); } catch (e) {}
  var theme = saved || (window.matchMedia && matchMedia("(prefers-color-scheme: dark)").matches ? "dark" : "light");
  root.setAttribute("data-theme", theme);

  var I = {
    overblik: '<path d="M3 3h7v7H3zM14 3h7v4h-7zM14 11h7v10h-7zM3 14h7v7H3z"/>',
    personer: '<circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/>',
    bands: '<circle cx="8" cy="9" r="3"/><circle cx="16" cy="9" r="3"/><path d="M2 20c1-3 3.2-5 6-5s5 2 6 5M12 20c.8-2.6 2.4-5 4-5 2.8 0 5 2 6 5"/>',
    organisationer: '<path d="M4 21V5l8-3 8 3v16M9 21v-5h6v5M8 9h1M15 9h1M8 13h1M15 13h1"/>',
    begivenheder: '<rect x="3" y="5" width="18" height="16" rx="1"/><path d="M3 10h18M8 3v4M16 3v4"/>',
    billeder: '<rect x="3" y="4" width="18" height="16" rx="1"/><circle cx="9" cy="10" r="2"/><path d="M3 18l6-5 4 3 3-2 5 4"/>',
    fotograferinger: '<rect x="3" y="6" width="18" height="14" rx="1"/><circle cx="12" cy="13" r="4"/><path d="M8 6l2-3h4l2 3"/>',
    arkivlinks: '<path d="M10 14a4 4 0 0 0 6 0l3-3a4 4 0 0 0-6-6l-1 1M14 10a4 4 0 0 0-6 0l-3 3a4 4 0 0 0 6 6l1-1"/>',
    kategorier: '<path d="M4 6h16M4 12h10M4 18h6"/>',
    tags: '<path d="M3 12V4h8l10 10-8 8z"/><circle cx="7.5" cy="8.5" r="1.2"/>',
    statistik: '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
    import: '<path d="M12 3v12M7 10l5 5 5-5M4 21h16"/>',
    adgang: '<rect x="5" y="11" width="14" height="10" rx="1"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
    preview: '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
    indstillinger: '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9l2.1 2.1M17 17l2.1 2.1M4.9 19.1L7 17M17 7l2.1-2.1"/>'
  };
  var items = [
    ["overblik", "Overblik", "dashboard.html"],
    ["personer", "Personer", "personer.html", "1.284"],
    ["bands", "Bands", "band.html", "212"],
    ["organisationer", "Organisationer", "#", "96"],
    ["begivenheder", "Begivenheder", "begivenhed.html", "1.731"],
    ["fotograferinger", "Fotograferinger", "#", "2.418"],
    ["billeder", "Billeder", "oversigt.html", "5.240"],
    ["arkivlinks", "Arkivlinks", "arkivlinks.html", "903"],
    "sep",
    ["kategorier", "Kategorier", "#"],
    ["tags", "Tags", "#"],
    ["statistik", "Statistik", "statistik.html"],
    ["import", "Import og eksport", "import.html"],
    ["adgang", "Brugere og adgang", "adgang.html"],
    ["preview", "Preview", "preview-liste.html"],
    ["indstillinger", "Indstillinger", "#"]
  ];
  var side = document.querySelector("aside.side[data-active]");
  if (side) {
    var active = side.getAttribute("data-active");
    var h = '<div class="brand"><b>Fotoindeks</b><span>Admin</span></div><nav class="nav" aria-label="Hovedmenu">';
    items.forEach(function (it) {
      if (it === "sep") { h += '<div class="sep"></div>'; return; }
      h += '<a href="' + it[2] + '"' + (it[0] === active ? ' class="on" aria-current="page"' : "") + '><svg viewBox="0 0 24 24">' + I[it[0]] + '</svg><span class="l">' + it[1] + "</span>" + (it[3] ? '<span class="n">' + it[3] + "</span>" : "") + "</a>";
    });
    h += '</nav><div class="side-foot"><span><a href="index.html">← Alle mockups</a></span><button type="button" data-theme-toggle>Lys/mørk</button></div>';
    side.innerHTML = h;
  }
  document.addEventListener("click", function (e) {
    var b = e.target.closest("[data-theme-toggle]");
    if (!b) return;
    theme = root.getAttribute("data-theme") === "dark" ? "light" : "dark";
    root.setAttribute("data-theme", theme);
    try { localStorage.setItem("fi-theme", theme); } catch (e2) {}
  });
})();
