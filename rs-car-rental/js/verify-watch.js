/* Keeps the verification status up to date. When an administrator approves or rejects an account,
   the page reloads itself so the status, the booking access and the messages change without a manual refresh.
   The server still checks every booking, so this only improves what the customer sees. */
(function () {
  const box = document.getElementById("verify-watch"); if (!box) return;
  const start = box.dataset.status;
  let busy = false;

  async function check() {
    if (busy || document.hidden) return;
    busy = true;
    try {
      const r = await fetch("api/verification-status.php", { cache: "no-store", credentials: "same-origin" });
      if (!r.ok) return;
      const d = await r.json();
      if (d.status && d.status !== start) { location.reload(); }
    } catch (e) { /* offline or a short hiccup: the next check will try again */ }
    finally { busy = false; }
  }

  setInterval(check, 15000);
  document.addEventListener("visibilitychange", () => { if (!document.hidden) check(); });
})();
