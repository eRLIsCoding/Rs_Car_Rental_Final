/* Gallery: category chips + lightbox. The cars themselves are rendered by PHP from MySQL (gallery.php);
   this file only filters the cards on screen and shows the photo viewer. */
(function () {
  const grid = document.getElementById("grid"),
        lb = document.getElementById("lb"), box = document.getElementById("lb-box");
  if (!grid) return;
  const cards = [...grid.querySelectorAll(".car-card")];
  let list = cards.slice(), idx = 0;
  // Filtering/searching/sorting is done by MySQL in gallery.php; this file only runs the photo viewer.

  function show() {
    const c = list[idx], d = c.dataset;
    box.innerHTML = "";
    const img = new Image(); img.alt = d.name; img.src = d.img;
    img.onerror = () => { img.onerror = null; img.src = "images/placeholder.svg"; };
    box.appendChild(img);
    const h = document.createElement("h3"); h.textContent = d.name; box.appendChild(h);
    const p = document.createElement("p"); p.className = "muted"; p.textContent = d.cat + " · " + d.desc; box.appendChild(p);
    const n = document.createElement("p"); n.className = "muted"; n.style.fontSize = ".75rem"; n.textContent = (idx + 1) + " / " + list.length; box.appendChild(n);
  }
  function open(i) { idx = i; show(); lb.classList.add("open"); document.body.style.overflow = "hidden"; }
  function close() { lb.classList.remove("open"); document.body.style.overflow = ""; }
  const step = d => { idx = (idx + d + list.length) % list.length; show(); };

  cards.forEach(c => {
    const tile = c.querySelector(".tile");
    const go = () => open(list.indexOf(c));
    tile.onclick = go;
    tile.onkeydown = e => { if (e.key === "Enter" || e.key === " ") { e.preventDefault(); go(); } };
  });
  document.getElementById("lb-close").onclick = close;
  document.getElementById("lb-prev").onclick = e => { e.stopPropagation(); step(-1); };
  document.getElementById("lb-next").onclick = e => { e.stopPropagation(); step(1); };
  lb.onclick = e => { if (e.target === lb) close(); };
  document.addEventListener("keydown", e => {
    if (!lb.classList.contains("open")) return;
    if (e.key === "Escape") close(); if (e.key === "ArrowRight") step(1); if (e.key === "ArrowLeft") step(-1);
  });
})();
