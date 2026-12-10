/* Notification bell: opens the list of the latest notifications. Opening it marks them as read on the server. */
(function () {
  const bell = document.getElementById("bell"), menu = document.getElementById("bell-menu");
  if (!bell || !menu) return;
  const form = document.getElementById("bell-read");
  // The header is fixed and has its own stacking context, so the menu is moved to <body> and placed from the bell's position.
  document.body.appendChild(menu);

  const place = () => {
    const r = bell.getBoundingClientRect();
    const width = Math.min(340, window.innerWidth - 16);
    menu.style.width = width + "px";
    menu.style.top = (r.bottom + 10) + "px";
    menu.style.left = Math.max(8, Math.min(r.right - width, window.innerWidth - width - 8)) + "px";
  };
  const close = () => { menu.hidden = true; bell.setAttribute("aria-expanded", "false"); };
  const open = () => { place(); menu.hidden = false; bell.setAttribute("aria-expanded", "true"); };

  async function markRead() {
    try {
      const r = await fetch("api/notifications.php", { method: "POST", body: new FormData(form), credentials: "same-origin" });
      if (!r.ok) return;
      const c = document.getElementById("bell-count"); if (c) c.remove();
      menu.querySelectorAll("li.new").forEach(li => li.classList.remove("new"));
      bell.setAttribute("aria-label", "Notifications");
    } catch (e) { /* offline: the badge stays until the next visit */ }
  }

  bell.addEventListener("click", e => {
    e.stopPropagation();
    if (menu.hidden) { open(); if (form) markRead(); } else { close(); }
  });
  menu.addEventListener("click", e => e.stopPropagation());
  document.addEventListener("click", close);
  document.addEventListener("keydown", e => { if (e.key === "Escape") close(); });
  window.addEventListener("resize", () => { if (!menu.hidden) place(); });
  window.addEventListener("scroll", () => { if (!menu.hidden) place(); }, { passive: true });
})();
