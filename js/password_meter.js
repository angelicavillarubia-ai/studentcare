(function () {
  "use strict";
  function classify(value, minimum, maximum) {
    if (value.length < minimum || value.length > maximum) return "Weak";
    if (["password", "password123", "qwerty123", "letmein123", "student123"].includes(value.toLowerCase())) return "Weak";
    const classes = [/[a-z]/.test(value),/[A-Z]/.test(value),/[0-9]/.test(value),/[^A-Za-z0-9]/.test(value)].filter(Boolean).length;
    if (classes < 2) return "Weak";
    if (value.length >= 14 && classes >= 3) return "Strong";
    return "Medium";
  }
  document.querySelectorAll("[data-password-meter]").forEach(function (meter) {
    const input = document.querySelector(meter.dataset.passwordMeter);
    if (!input) return;
    const min = Number(meter.dataset.minimum || 9), max = Number(meter.dataset.maximum || 64);
    function update() {
      const level = classify(input.value, min, max);
      meter.textContent = "Password strength: " + (input.value ? level : "—");
      meter.className = "password-meter strength-" + level.toLowerCase();
      input.dataset.strength = level.toLowerCase();
    }
    input.addEventListener("input", update); update();
  });
})();
