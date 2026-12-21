(function () {
    "use strict";
    var toggle = document.querySelector(".scfwc-password-toggle");
    var input = document.getElementById("scfwc-login-password");
    if (!toggle || !input) return;
    toggle.addEventListener("click", function () {
        var showing = input.type === "text";
        input.type = showing ? "password" : "text";
        toggle.setAttribute("aria-label", showing ? "Show password" : "Hide password");
        input.focus();
    });
})();
