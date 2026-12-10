/* One-time pop-up after sign-up. The server adds data-verify-popup to <main> only on the first dashboard visit. */
(function () {
  if (!document.querySelector("[data-verify-popup]") || !window.RSUI) return;
  RSUI.openDialog({
    title: "Your account has been created",
    message: "Before you can book a car, your account must be verified. Submit your personal information and a valid ID and driver's license for administrator review. You can keep browsing in the meantime.",
    ok: "Complete Verification",
    cancel: "I'll Do This Later",
    onOk() { location.href = "profile.php#verification"; }
  });
})();
