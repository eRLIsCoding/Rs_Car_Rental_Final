/* Booking form: calendar + live preview of days, total and GCash down payment.
   This is only a preview - the server recalculates the price from the database when you submit. */
(function () {
  const form = document.getElementById("booking-form"); if (!form) return;
  const price = parseFloat(form.dataset.price), max = parseInt(form.dataset.max, 10) || 30, dp = parseFloat(form.dataset.dp) || 30, maxMb = parseInt(form.dataset.maxmb, 10) || 5;
  const minCity = parseFloat(form.dataset.minCity) || 0, minOutside = parseFloat(form.dataset.minOutside) || 0;
  const $ = id => document.getElementById(id);
  const pu = $("pickup_date"), rt = $("return_date"), btn = $("btn-book"), startedDisabled = btn.disabled;

  const parse = v => { const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(v || ""); return m ? Date.UTC(+m[1], +m[2] - 1, +m[3]) : null; };
  const fmt = n => "₱" + n.toLocaleString("en-PH", { minimumFractionDigits: n % 1 ? 2 : 0, maximumFractionDigits: 2 });
  const iso = ms => new Date(ms).toISOString().slice(0, 10);
  const err = (input, text) => { const f = input.closest(".field"); f.classList.toggle("bad", !!text); const s = f.querySelector(".err"); if (s) s.textContent = text || ""; };

  /* trip area: the total is never less than the minimum charge for the chosen area (mirrors rental_total() on the server) */
  const area = () => { const c = form.querySelector('input[name=trip_area]:checked'); return c ? c.value : "Within city"; };
  const minimum = () => area() === "Outside city" ? minOutside : minCity;

  function update() {
    const a = parse(pu.value), b = parse(rt.value);
    if (a !== null) rt.min = iso(a + 86400000);
    const days = (a !== null && b !== null) ? Math.round((b - a) / 86400000) : 0;
    const ok = days >= 1 && days <= max, total = Math.max(price * days, minimum()), down = Math.round(total * dp) / 100;
    $("out-area").textContent = area(); $("out-min").textContent = minimum() > 0 ? fmt(minimum()) : "None";
    $("out-days").textContent = ok ? days : "—"; $("out-total").textContent = ok ? fmt(total) : "—";
    $("out-dp").textContent = ok ? fmt(down) : "—"; $("out-dp2").textContent = ok ? fmt(down) : "choose your dates first";
  }

  /* calendar <-> date inputs */
  const calEl = $("rs-cal");
  const cal = window.RSCalendar ? RSCalendar.mount(calEl, {
    carId: form.dataset.carId, from: calEl.dataset.from, to: calEl.dataset.to,
    onChange: r => { pu.value = r.from || ""; rt.value = r.to || ""; err(pu, ""); err(rt, ""); update(); }
  }) : null;
  function syncFromInputs() { update(); if (cal && pu.value && rt.value && parse(rt.value) > parse(pu.value)) cal.setRange(pu.value, rt.value); }
  pu.addEventListener("change", syncFromInputs); rt.addEventListener("change", syncFromInputs); update();

  form.querySelectorAll("input[name=trip_area]").forEach(r => r.addEventListener("change", update));

  /* payment method boxes */
  function method() { const c = form.querySelector('input[name=payment_method]:checked'); return c ? c.value : ""; }
  function boxes() { $("box-gcash").hidden = method() !== "GCash"; $("box-onsite").hidden = method() !== "Onsite"; $("row-dp").hidden = method() !== "GCash"; }
  form.querySelectorAll("input[name=payment_method]").forEach(r => r.addEventListener("change", boxes)); boxes();

  /* proof file check */
  const proof = $("payment_proof");
  proof.addEventListener("change", () => {
    const f = proof.files[0]; if (!f) { err(proof, ""); return; }
    let p = "";
    if (!/\.(jpe?g|png|webp|pdf)$/i.test(f.name)) p = "Use a JPG, PNG, WEBP or PDF file.";
    else if (f.size > maxMb * 1048576) p = "File is too large (maximum " + maxMb + " MB).";
    err(proof, p); if (p) proof.value = "";
  });

  form.addEventListener("submit", e => {
    const a = parse(pu.value), b = parse(rt.value); let bad = false;
    err(pu, ""); err(rt, "");
    if (a === null) { err(pu, "Choose a pick-up date."); bad = true; }
    else if (b === null) { err(rt, "Choose a return date."); bad = true; }
    else if (b <= a) { err(rt, "The return date must be after the pick-up date."); bad = true; }
    else if (Math.round((b - a) / 86400000) > max) { err(rt, "The longest rental is " + max + " days."); bad = true; }
    if (!method()) { $("form-msg").textContent = "Choose a payment method."; $("form-msg").className = "form-msg bad"; bad = true; }
    if (bad) { e.preventDefault(); return; }
    btn.disabled = true; btn.textContent = "Submitting…";
  });
  addEventListener("pageshow", e => { if (e.persisted) { btn.disabled = startedDisabled; btn.textContent = "Submit Booking"; } });
})();
