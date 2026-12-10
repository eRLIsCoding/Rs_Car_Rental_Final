/* Login + sign-up pages: instant client-side checks. The PHP page repeats every check on the server,
   so this is only for a nicer experience (password rules, show/hide handled in ui.js). */
(function () {
  const $ = id => document.getElementById(id);
  const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
  const login = $("login-form"), signup = $("signup-form"), form = login || signup;
  if (!form) return;

  const msg = (t, good) => { const m = $("msg"); m.textContent = t || ""; m.className = "form-msg " + (t ? (good ? "good" : "bad") : ""); };
  const showErrors = errs => {
    form.querySelectorAll("[data-err]").forEach(s => { const e = errs[s.dataset.err] || ""; s.textContent = e; const f = s.closest(".field"); if (f) f.classList.toggle("bad", !!e); });
    return Object.keys(errs).length === 0;
  };
  // Re-enable the button if the browser restores this page from its back/forward cache
  addEventListener("pageshow", () => { const s = $("submit"); if (s) s.disabled = false; });
  const lock = () => { const s = $("submit"); s.disabled = true; s.textContent = "Please wait…"; };

  if (login) {
    $("forgot").onclick = e => {
      e.preventDefault();
      msg("Password reset by email is not available yet. Please contact RS Car Rental to reset your password.");
    };
    login.addEventListener("submit", e => {
      const errs = {};
      if (!EMAIL.test($("email").value.trim())) errs.email = "Enter a valid email address.";
      if (!$("password").value) errs.password = "Enter your password.";
      if (!showErrors(errs)) { e.preventDefault(); return; }
      lock();
    });
  } else {
    const rules = { len: v => v.length >= 8, up: v => /[A-Z]/.test(v), num: v => /[0-9]/.test(v) };
    const paint = () => { const v = $("password").value; document.querySelectorAll("[data-rule]").forEach(s => s.classList.toggle("ok", rules[s.dataset.rule](v))); };
    $("password").addEventListener("input", paint); paint();
    signup.addEventListener("submit", e => {
      const n = $("name").value.trim(), em = $("email").value.trim(), p = $("password").value, c = $("confirm").value, errs = {};
      if (n.length < 2) errs.name = "Enter your full name.";
      if (!EMAIL.test(em)) errs.email = "Enter a valid email address.";
      if (!Object.values(rules).every(f => f(p))) errs.password = "Password does not meet all requirements.";
      if (!c || c !== p) errs.confirm = "Passwords do not match.";
      if (!$("terms").checked) errs.terms = "Please accept the Terms and Conditions.";
      if (!showErrors(errs)) { e.preventDefault(); return; }
      lock();
    });
  }
})();
