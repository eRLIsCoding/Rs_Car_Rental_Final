/* Sign-up form checks. The server repeats every check in signup.php - this only gives instant feedback. */
(function () {
  const form = document.getElementById("signup-form"); if (!form) return;
  const $ = id => document.getElementById(id);
  const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
  const rules = { len: v => v.length >= 8, up: v => /[A-Z]/.test(v), num: v => /[0-9]/.test(v) };
  const submit = $("submit");

  const setErr = (key, text) => {
    const s = form.querySelector('[data-err="' + key + '"]'); if (!s) return;
    s.textContent = text || ""; const f = s.closest(".field"); if (f) f.classList.toggle("bad", !!text);
  };
  const msg = t => { const m = $("msg"); m.textContent = t || ""; m.className = "form-msg" + (t ? " bad" : ""); };

  /* password rules */
  const paint = () => { const v = $("password").value; document.querySelectorAll("[data-rule]").forEach(s => s.classList.toggle("ok", rules[s.dataset.rule](v))); };
  $("password").addEventListener("input", paint); paint();

  function check() {
    const em = $("email").value.trim(), pw = $("password").value, cf = $("confirm").value;
    setErr("email", EMAIL.test(em) ? "" : "Enter a valid email address.");
    setErr("password", Object.values(rules).every(f => f(pw)) ? "" : "Password needs 8+ characters, an uppercase letter and a number.");
    setErr("confirm", cf && cf === pw ? "" : "Passwords do not match.");
    setErr("terms", $("terms").checked ? "" : "Please accept the Terms and Conditions.");
    return !form.querySelector(".field.bad") && $("terms").checked;
  }

  form.addEventListener("submit", e => {
    if (!check()) { e.preventDefault(); msg("Please fix the highlighted fields."); return; }
    submit.disabled = true; submit.textContent = "Creating your account…";
  });
  addEventListener("pageshow", () => { submit.disabled = false; submit.textContent = "Create Account"; });
})();
