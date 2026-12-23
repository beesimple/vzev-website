// Screenshots: Grossansicht im Dialog mit Vor/Zurück (ohne JS bleibt der Link aufs Bild)
(function () {
  var box = document.getElementById("lightbox");
  if (!box || !box.showModal) return;
  var img = box.querySelector("img");
  var count = box.querySelector(".lightbox-count");
  var links = Array.prototype.slice.call(document.querySelectorAll("a.zoom"));
  var current = 0;
  function show(i) {
    current = (i + links.length) % links.length;
    var a = links[current], thumb = a.querySelector("img");
    img.src = a.getAttribute("href");
    img.alt = thumb ? thumb.alt : "";
    count.textContent = (current + 1) + " / " + links.length;
  }
  links.forEach(function (a, i) {
    a.addEventListener("click", function (e) {
      e.preventDefault();
      show(i);
      box.showModal();
    });
  });
  box.querySelector(".lightbox-prev").addEventListener("click", function (e) { e.stopPropagation(); show(current - 1); });
  box.querySelector(".lightbox-next").addEventListener("click", function (e) { e.stopPropagation(); show(current + 1); });
  box.addEventListener("keydown", function (e) {
    if (e.key === "ArrowLeft") show(current - 1);
    if (e.key === "ArrowRight") show(current + 1);
  });
  // Wischen auf dem Handy
  var startX = null;
  box.addEventListener("touchstart", function (e) { startX = e.touches[0].clientX; }, { passive: true });
  box.addEventListener("touchend", function (e) {
    if (startX === null) return;
    var dx = e.changedTouches[0].clientX - startX;
    if (Math.abs(dx) > 50) { show(current + (dx < 0 ? 1 : -1)); swiped = true; }
    startX = null;
  });
  // Nach einem Wischen folgt ein Klick-Ereignis, das den Dialog nicht schliessen soll
  var swiped = false;
  box.addEventListener("click", function () {
    if (swiped) { swiped = false; return; }
    box.close();
  });
})();

// Kontaktformular: Ladezeit für den Spamschutz setzen, Doppelklick verhindern, Bestätigung oder Fehler nach Rückkehr anzeigen
(function () {
  var form = document.getElementById("kontakt-form");
  if (!form) return;
  form.querySelector("input[name=t]").value = String(Date.now());
  form.addEventListener("submit", function () {
    var btn = form.querySelector("button[type=submit]");
    btn.disabled = true;
    btn.textContent = "Wird gesendet …";
  });
  // Zurück-Taste: Seite aus dem Browser-Cache -> Knopf wieder freigeben
  window.addEventListener("pageshow", function () {
    var btn = form.querySelector("button[type=submit]");
    btn.disabled = false;
    btn.textContent = "Anfrage absenden";
  });
  var fehler = {
    eingabe: "Bitte Vorname, Nachname und eine gültige E-Mail-Adresse angeben.",
    limit: "Es wurden in kurzer Zeit zu viele Anfragen gesendet. Bitte versuche es später nochmals oder schreib direkt an contact@vzev.be.",
    versand: "Die Anfrage konnte leider nicht gesendet werden. Bitte schreib direkt an contact@vzev.be."
  }[new URLSearchParams(location.search).get("fehler")];
  if (fehler) {
    var box = document.getElementById("form-fehler");
    box.textContent = fehler;
    box.hidden = false;
    document.getElementById("kontakt").scrollIntoView();
  }
  if (new URLSearchParams(location.search).get("danke") === "1") {
    document.getElementById("form-danke").hidden = false;
    form.hidden = true;
    var toKontakt = function () { document.getElementById("kontakt").scrollIntoView(); };
    toKontakt();
    window.addEventListener("load", toKontakt);
  }
})();

// Menü auf dem Handy
(function(){
  var nav=document.querySelector('.topnav');
  var btn=nav.querySelector('.topnav-toggle');
  function setOpen(open){
    nav.classList.toggle('open',open);
    btn.setAttribute('aria-expanded',open?'true':'false');
    btn.setAttribute('aria-label',open?'Menü schliessen':'Menü öffnen');
  }
  btn.addEventListener('click',function(){setOpen(!nav.classList.contains('open'))});
  nav.querySelectorAll('.topnav-links a').forEach(function(a){a.addEventListener('click',function(){setOpen(false)})});
  document.addEventListener('keydown',function(e){if(e.key==='Escape'&&nav.classList.contains('open')){setOpen(false);btn.focus()}});
  document.addEventListener('click',function(e){if(!nav.contains(e.target))setOpen(false)});
})();
