/* Verification form helpers: shows the age from the birthday and rejects unsuitable files before upload.
   The server checks every field and file again (includes/verification.php). */
(function () {
  const form = document.getElementById("verify-form"); if (!form) return;
  const $ = id => document.getElementById(id);
  const MAXMB = parseInt(form.dataset.maxMb, 10) || 5;

  const ageOf = v => {
    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(v || ""); if (!m) return null;
    const b = new Date(+m[1], +m[2] - 1, +m[3]); if (b.getMonth() !== +m[2] - 1) return null;
    const t = new Date(); let a = t.getFullYear() - b.getFullYear();
    if (t.getMonth() < b.getMonth() || (t.getMonth() === b.getMonth() && t.getDate() < b.getDate())) a--;
    return b > t ? null : a;
  };
  const showAge = () => { const a = ageOf($("v_birthday").value); $("v_age").value = a === null ? "" : a + " years old"; };
  $("v_birthday").addEventListener("input", showAge); showAge();

  form.querySelectorAll('input[type=file]').forEach(inp => inp.addEventListener("change", () => {
    const f = inp.files && inp.files[0]; const field = inp.closest(".field"); let problem = "";
    if (f) {
      if (!/\.(jpe?g|png|webp|pdf)$/i.test(f.name)) problem = "Use a JPG, PNG, WEBP or PDF file.";
      else if (f.size > MAXMB * 1048576) problem = "File is too large (maximum " + MAXMB + " MB).";
      else if (f.size === 0) problem = "That file is empty.";
    }
    if (problem) inp.value = "";
    const s = field.querySelector(".err"); if (s) s.textContent = problem;
    field.classList.toggle("bad", !!problem);
  }));
})();
