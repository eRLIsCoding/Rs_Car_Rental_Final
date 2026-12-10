/* Virtual booking calendar (customer side).
   RSCalendar.mount(el, { carId, from, to, onChange({from,to,days}) })  ->  { setRange(from,to), clear(), data }
   Unavailable days come from api/availability.php (Pending + Confirmed bookings in MySQL).
   A booking occupies start_date .. end_date-1; the return day itself can be the next customer's pick-up day.
   The server repeats every check - this is only the friendly layer. */
(function () {
  const MONTHS = ["January", "February", "March", "April", "May", "June", "July", "August", "September", "October", "November", "December"];
  const DOW = ["Su", "Mo", "Tu", "We", "Th", "Fr", "Sa"];
  const pad = n => String(n).padStart(2, "0");
  const iso = (y, m, d) => y + "-" + pad(m + 1) + "-" + pad(d);
  const toUTC = s => { const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(s || ""); return m ? Date.UTC(+m[1], +m[2] - 1, +m[3]) : null; };
  const fromUTC = ms => { const d = new Date(ms); return iso(d.getUTCFullYear(), d.getUTCMonth(), d.getUTCDate()); };
  const DAY = 86400000;

  function mount(el, opts) {
    const state = { data: null, from: "", to: "", view: null, onChange: opts.onChange || function () { } };
    el.classList.add("cal"); el.innerHTML = '<p class="muted small">Loading calendar…</p>';

    fetch("api/availability.php?car=" + encodeURIComponent(opts.carId), { credentials: "same-origin" })
      .then(r => r.json()).then(d => {
        if (d.error) { el.innerHTML = '<p class="cal-msg">' + d.error + "</p>"; return; }
        state.data = d; state.taken = new Set();
        d.booked.forEach(b => { for (let t = toUTC(b.start); t < toUTC(b.end); t += DAY) state.taken.add(fromUTC(t)); });
        const base = toUTC(opts.from) || toUTC(d.today); const bd = new Date(base);
        state.view = { y: bd.getUTCFullYear(), m: bd.getUTCMonth() };
        if (opts.from && opts.to) trySet(opts.from, opts.to, true);
        render();
      }).catch(() => { el.innerHTML = '<p class="cal-msg">Could not load availability. Please refresh the page.</p>'; });

    const canStart = s => !state.taken.has(s) && s >= state.data.today && state.data.bookable;
    function rangeFree(a, b) {                      // nights a .. b-1 must all be free
      for (let t = toUTC(a); t < toUTC(b); t += DAY) if (state.taken.has(fromUTC(t))) return false;
      return true;
    }
    function trySet(a, b, silent) {
      if (!a || !b || b <= a) return false;
      const days = Math.round((toUTC(b) - toUTC(a)) / DAY);
      if (!canStart(a)) { if (!silent) msg("That start date is not available."); return false; }
      if (days > state.data.maxDays) { if (!silent) msg("The longest rental is " + state.data.maxDays + " days."); return false; }
      if (!rangeFree(a, b)) { if (!silent) msg("Those dates include days that are already booked."); return false; }
      state.from = a; state.to = b; return true;
    }
    function msg(t) { const m = el.querySelector(".cal-msg"); if (m) m.textContent = t || ""; }
    function emit() {
      const days = state.from && state.to ? Math.round((toUTC(state.to) - toUTC(state.from)) / DAY) : 0;
      state.onChange({ from: state.from, to: state.to, days: days });
    }

    function pick(s) {
      msg("");
      if (!state.from || state.to) {                // start a new selection
        if (!canStart(s)) return;
        state.from = s; state.to = ""; render(); emit(); return;
      }
      if (s <= state.from) { if (canStart(s)) { state.from = s; render(); emit(); } return; }
      if (trySet(state.from, s, false)) { render(); emit(); } else { render(); }
    }

    function render() {
      const d = state.data, v = state.view, first = new Date(Date.UTC(v.y, v.m, 1)), startDow = first.getUTCDay(), len = new Date(Date.UTC(v.y, v.m + 1, 0)).getUTCDate();
      const todayD = new Date(toUTC(d.today)), minView = todayD.getUTCFullYear() * 12 + todayD.getUTCMonth(), cur = v.y * 12 + v.m;
      let h = '<div class="cal-head"><button type="button" class="cal-nav" data-nav="-1" aria-label="Previous month"' + (cur <= minView ? " disabled" : "") + '>' + (window.RSUI ? RSUI.icon("left") : "‹") + '</button><b>' + MONTHS[v.m] + " " + v.y + '</b><button type="button" class="cal-nav" data-nav="1" aria-label="Next month"' + (cur >= minView + 12 ? " disabled" : "") + '>' + (window.RSUI ? RSUI.icon("right") : "›") + '</button></div>';
      h += '<div class="cal-grid">' + DOW.map(x => '<div class="cal-dow">' + x + "</div>").join("");
      for (let i = 0; i < startDow; i++) h += '<span class="cal-d blank"></span>';
      for (let day = 1; day <= len; day++) {
        const s = iso(v.y, v.m, day), past = s < d.today, taken = state.taken.has(s) || !d.bookable;
        const sel = s === state.from || s === state.to, inr = state.from && state.to && s > state.from && s < state.to;
        const selecting = state.from && !state.to;
        const endOk = selecting && s > state.from && !past && rangeFree(state.from, s) && Math.round((toUTC(s) - toUTC(state.from)) / DAY) <= d.maxDays;
        let cls = "cal-d" + (past ? " past" : "") + (taken && !past ? " taken" : "") + (sel ? " sel" : "") + (inr ? " inr" : "") + (s === d.today ? " today" : "") + (endOk && taken ? " endok" : "");
        const disabled = past || (selecting ? !(endOk || canStart(s)) : !canStart(s));
        h += '<button type="button" class="' + cls + '" data-d="' + s + '"' + (disabled ? " disabled" : "") + ' aria-label="' + s + (taken ? " unavailable" : "") + '">' + day + "</button>";
      }
      h += "</div>";
      h += '<div class="cal-legend"><span><i class="l-av"></i>Available</span><span><i class="l-tk"></i>Unavailable</span><span><i class="l-sel"></i>Your dates</span></div>';
      h += '<p class="cal-msg" role="alert">' + (d.bookable ? "" : "This car is currently " + d.car.availability.toLowerCase() + " and cannot be booked.") + "</p>";
      el.innerHTML = h;
      el.querySelectorAll("[data-nav]").forEach(b => b.onclick = () => { const n = v.m + parseInt(b.dataset.nav, 10); state.view = { y: v.y + Math.floor(n / 12), m: ((n % 12) + 12) % 12 }; render(); });
      el.querySelectorAll(".cal-d[data-d]").forEach(b => b.onclick = () => pick(b.dataset.d));
    }

    return {
      get data() { return state.data; },
      setRange(a, b) { if (!state.data) return false; const ok = trySet(a, b, false); if (ok) { const bd = new Date(toUTC(a)); state.view = { y: bd.getUTCFullYear(), m: bd.getUTCMonth() }; } render(); emit(); return ok; },
      clear() { state.from = state.to = ""; if (state.data) render(); emit(); }
    };
  }
  window.RSCalendar = { mount };
})();
