/* Shared UI: icons, mobile menu, reveal, parallax, page transitions, car images */
(function () {
  const S = (d) => `<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${d}"/></svg>`;
  const ICONS = {
    eye: S("M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12zM12 9a3 3 0 100 6 3 3 0 000-6z"),
    eyeoff: S("M3 3l18 18M10.6 6.1A9.5 9.5 0 0112 6c6 0 10 6 10 6a17 17 0 01-3.2 3.8M6.5 7.5C3.8 9.3 2 12 2 12s4 7 10 7c1.6 0 3-.4 4.3-1M9.9 10a3 3 0 004.1 4.1"),
    menu: S("M4 7h16M4 12h16M4 17h16"), x: S("M6 6l12 12M18 6L6 18"), left: S("M15 5l-7 7 7 7"), right: S("M9 5l7 7-7 7"),
    gem: S("M6 3h12l4 6-10 12L2 9zM2 9h20M9 3l3 18M15 3l-3 18"), tag: S("M3 12V3h9l9 9-9 9zM7.5 7.5h.01"),
    shield: S("M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"), key: S("M14 10a5 5 0 11-1.5-3.5L21 15v3h-3v-2h-2v-2h-2zM7.5 9.5h.01"),
    ig: S("M4 4h16v16H4zM12 8a4 4 0 100 8 4 4 0 000-8zM17 7h.01"), fb: S("M14 8h3V4h-3a4 4 0 00-4 4v3H7v4h3v6h4v-6h3l1-4h-4V8z"), tw: S("M4 4l16 16M20 4L4 20"),
    pin: S("M12 21s7-6 7-12a7 7 0 10-14 0c0 6 7 12 7 12zM12 11.5a2.5 2.5 0 100-5 2.5 2.5 0 000 5z"), ph: S("M5 4h4l2 5-2.5 1.5a11 11 0 005 5L15 13l5 2v4a2 2 0 01-2 2A16 16 0 013 6a2 2 0 012-2z"), ml: S("M3 5h18v14H3zM3 7l9 6 9-6"),
    cal: S("M4 5h16v15H4zM4 9h16M8 3v4M16 3v4M8 13h.01M12 13h.01M16 13h.01M8 17h.01M12 17h.01"),
    dash: S("M4 4h7v9H4zM13 4h7v5h-7zM13 11h7v9h-7zM4 15h7v5H4z"), car: S("M5 16l1.5-5a2 2 0 011.9-1.4h7.2a2 2 0 011.9 1.4L19 16M3 16h18v3h-2.5v-1.5h-13V19H3zM7.5 13h.01M16.5 13h.01"),
    users: S("M9 11a3 3 0 100-6 3 3 0 000 6zM3 20c0-3.3 2.7-6 6-6s6 2.7 6 6M17 10a2.5 2.5 0 100-5M21 19c0-2.4-1.6-4.4-3.8-5"), chart: S("M4 20V4M4 20h16M8 16v-4M12 16V8M16 16v-6"),
    list: S("M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"), gear: S("M12 8a4 4 0 100 8 4 4 0 000-8zM12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M5 19l2-2M17 7l2-2"),
    globe: S("M12 3a9 9 0 100 18 9 9 0 000-18zM3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18"),
    wrench: S("M14.7 6.3a4 4 0 00-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 005.4-5.4l-2.5 2.5-2.2-.6-.6-2.2z"),
    google: `<svg width="20" height="20" viewBox="0 0 48 48" aria-hidden="true"><path fill="#EA4335" d="M24 9.5c3.5 0 6.6 1.2 9.1 3.6l6.8-6.8C35.8 2.4 30.3 0 24 0 14.6 0 6.5 5.4 2.6 13.2l7.9 6.1C12.4 13.6 17.7 9.5 24 9.5z"/><path fill="#4285F4" d="M46.5 24.5c0-1.6-.1-3.1-.4-4.5H24v9h12.7c-.6 3-2.3 5.5-4.8 7.2l7.5 5.8c4.4-4.1 7.1-10.1 7.1-17.5z"/><path fill="#FBBC05" d="M10.5 28.7A14.5 14.5 0 019.5 24c0-1.6.3-3.2.8-4.7L2.6 13.2A24 24 0 000 24c0 3.9.9 7.5 2.6 10.8l7.9-6.1z"/><path fill="#34A853" d="M24 48c6.5 0 11.9-2.1 15.9-5.8l-7.5-5.8c-2.1 1.4-4.8 2.3-8.4 2.3-6.3 0-11.6-4.1-13.5-9.8l-7.9 6.1C6.5 42.6 14.6 48 24 48z"/></svg>`
  };
  const icon = n => ICONS[n] || "";
  function icons(root) { (root || document).querySelectorAll("[data-icon]").forEach(el => { el.innerHTML = icon(el.dataset.icon); }); }

  /* The navbar and footer are rendered by PHP (includes/navbar.php, includes/footer.php) so the links always
     match the logged-in state. This only wires up the mobile menu button. */
  function navToggle() {
    const t = document.getElementById("nav-toggle"), l = document.getElementById("nav-links"); if (!t || !l) return;
    t.onclick = () => { const o = l.classList.toggle("open"); t.setAttribute("aria-expanded", o); t.innerHTML = icon(o ? "x" : "menu"); };
  }
  /* Car photos: images/car1.jpg ... tries other extensions, then the placeholder */
  const EXT = ["jpg", "jpeg", "png", "webp", "avif"];
  function carImg(base, alt) {
    const i = new Image(); i.alt = alt || ""; i.loading = "lazy"; let k = 0;
    i.onerror = () => { k++; if (k < EXT.length) i.src = `images/${base}.${EXT[k]}`; else { i.onerror = null; i.src = "images/placeholder.svg"; } };
    i.src = `images/${base}.${EXT[0]}`; return i;
  }
  function carImages() { document.querySelectorAll("[data-car]").forEach(el => el.appendChild(carImg(el.dataset.car, el.dataset.alt))); }
  function reveal() {
    const io = new IntersectionObserver(es => es.forEach(e => { if (e.isIntersecting) { e.target.classList.add("in"); io.unobserve(e.target); } }), { threshold: .12 });
    document.querySelectorAll(".reveal").forEach(el => { el.style.transitionDelay = (el.dataset.delay || 0) + "ms"; io.observe(el); });
  }
  function parallax() {
    const els = [...document.querySelectorAll("[data-parallax]")]; if (!els.length) return;
    const f = () => els.forEach(e => { e.style.transform = `translateY(${Math.min(scrollY, 800) * parseFloat(e.dataset.parallax)}px)`; });
    addEventListener("scroll", f, { passive: true }); f();
  }
  function toggles() {
    document.querySelectorAll("[data-toggle]").forEach(b => {
      const input = document.getElementById(b.dataset.toggle); b.innerHTML = icon("eye");
      b.onclick = () => { const show = input.type === "password"; input.type = show ? "text" : "password"; b.innerHTML = icon(show ? "eyeoff" : "eye"); b.setAttribute("aria-label", show ? "Hide password" : "Show password"); };
    });
  }
  function transitions() {
    document.addEventListener("click", e => {
      const a = e.target.closest("a[href]"); if (!a || a.target || e.metaKey || e.ctrlKey) return;
      const u = new URL(a.href, location.href);
      if (u.origin !== location.origin || u.pathname === location.pathname || a.getAttribute("href") === "#") return;
      e.preventDefault(); document.body.classList.add("leaving"); setTimeout(() => { location.href = a.href; }, 260);
    });
    addEventListener("pageshow", () => document.body.classList.remove("leaving"));
  }

  /* ---- Confirmation dialogs -------------------------------------------------------------------
     <form data-confirm="Question?" data-confirm-title="Title" data-confirm-ok="Button text">           (logout etc.)
     <button data-confirm="..." [data-danger] [data-prompt="Reason"] [data-prompt-name="note"]>           (delete / cancel / reject)
     Without JavaScript the form simply submits, and the server still checks everything. */
  function openDialog(opts) {
    const box = document.createElement("div"); box.className = "mdl"; box.setAttribute("role", "dialog"); box.setAttribute("aria-modal", "true");
    const card = document.createElement("div"); card.className = "mdl-box";
    const h = document.createElement("h3"); h.textContent = opts.title || "Please confirm"; card.appendChild(h);
    const p = document.createElement("p"); p.textContent = opts.message || ""; card.appendChild(p);
    let ta = null;
    if (opts.prompt) { ta = document.createElement("textarea"); ta.rows = 3; ta.maxLength = 500; ta.placeholder = opts.prompt; ta.setAttribute("aria-label", opts.prompt); card.appendChild(ta); }
    const err = document.createElement("span"); err.className = "err"; card.appendChild(err);
    const row = document.createElement("div"); row.className = "mdl-actions";
    const cancel = document.createElement("button"); cancel.type = "button"; cancel.className = "btn btn-ghost"; cancel.textContent = opts.cancel || "Cancel";
    const ok = document.createElement("button"); ok.type = "button"; ok.className = "btn " + (opts.danger ? "btn-danger" : "btn-chrome"); ok.textContent = opts.ok || "Confirm";
    row.append(cancel, ok); card.appendChild(row); box.appendChild(card); document.body.appendChild(box); document.body.style.overflow = "hidden";
    const close = () => { box.remove(); document.body.style.overflow = ""; document.removeEventListener("keydown", key); };
    const key = e => { if (e.key === "Escape") close(); };
    document.addEventListener("keydown", key);
    cancel.onclick = close; box.onclick = e => { if (e.target === box) close(); };
    ok.onclick = () => {
      if (ta && !ta.value.trim()) { err.textContent = "Please enter a reason."; ta.focus(); return; }
      const v = ta ? ta.value.trim() : ""; close(); opts.onOk(v);
    };
    (ta || cancel).focus();
  }
  function confirms() {
    function ask(form, src, submitter) {
      const d = (src && src.dataset) || {};
      openDialog({
        title: d.confirmTitle || "Please confirm", message: d.confirm, ok: d.confirmOk || "Confirm", cancel: d.confirmCancel || "Cancel", danger: "danger" in d, prompt: d.prompt || "",
        onOk(value) {
          if (d.prompt) { const i = document.createElement("input"); i.type = "hidden"; i.name = d.promptName || "note"; i.value = value; form.appendChild(i); }
          if (submitter && submitter.name) { const i = document.createElement("input"); i.type = "hidden"; i.name = submitter.name; i.value = submitter.value; form.appendChild(i); }
          form.submit();
        }
      });
    }
    document.addEventListener("click", e => {
      const b = e.target.closest("button[data-confirm],input[type=submit][data-confirm]"); if (!b || !b.form) return;
      e.preventDefault(); ask(b.form, b, b);
    });
    document.addEventListener("submit", e => {
      const f = e.target; if (!(f instanceof HTMLFormElement) || !f.hasAttribute("data-confirm")) return;
      e.preventDefault(); ask(f, f, null);
    });
  }
  document.addEventListener("DOMContentLoaded", () => { confirms(); navToggle(); icons(); carImages(); reveal(); parallax(); toggles(); transitions(); });
  window.RSUI = { icon, carImg, openDialog };
})();
