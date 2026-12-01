/* Admin dashboard behaviour (kept in a file: the admin CSP blocks inline scripts). */
(function () {
    "use strict";

    // Ask before destructive actions.
    document.addEventListener("submit", function (e) {
        var msg = e.target.getAttribute("data-confirm");
        if (msg && !window.confirm(msg)) e.preventDefault();
    });

    // Ask before downloads that contain sensitive data.
    document.addEventListener("click", function (e) {
        var link = e.target.closest && e.target.closest("[data-confirm-link]");
        if (link && !window.confirm(link.getAttribute("data-confirm-link"))) e.preventDefault();
    });

    // Status dropdowns save as soon as they change.
    Array.prototype.forEach.call(document.querySelectorAll("[data-autosubmit]"), function (sel) {
        sel.addEventListener("change", function () { sel.form.submit(); });
    });

    // Live search: hide table rows that do not contain the typed text.
    Array.prototype.forEach.call(document.querySelectorAll("[data-filter]"), function (input) {
        var rows = document.querySelectorAll(input.getAttribute("data-filter") + " tbody tr");
        input.addEventListener("input", function () {
            var q = input.value.trim().toLowerCase();
            Array.prototype.forEach.call(rows, function (r) {
                r.hidden = q !== "" && r.textContent.toLowerCase().indexOf(q) === -1;
            });
        });
    });

    // Mobile: open/close the sidebar.
    var side = document.getElementById("side");
    Array.prototype.forEach.call(document.querySelectorAll("[data-toggle-side]"), function (btn) {
        btn.addEventListener("click", function (e) { e.stopPropagation(); side.classList.toggle("is-open"); });
    });
    document.addEventListener("click", function (e) {
        if (side && side.classList.contains("is-open") && !side.contains(e.target)) side.classList.remove("is-open");
    });

    // Employee form: copy the present address into the permanent address.
    var same = document.querySelector("[data-same-address]");
    if (same) same.addEventListener("change", function () {
        if (!same.checked) return;
        ["address", "city", "state", "pin"].forEach(function (k) {
            var from = document.getElementById("f-present_" + k), to = document.getElementById("f-perm_" + k);
            if (from && to) to.value = from.value;
        });
    });

    // Admin: username follows the name ("Aamir Ghazali" -> "aamir.ghazali") until HR types their own.
    // Same rule as emp_username_base() in inc/employees.php; the server adds a number if it is taken.
    Array.prototype.forEach.call(document.querySelectorAll("[data-username-from]"), function (user) {
        var name = document.getElementById(user.getAttribute("data-username-from"));
        var titles = ["mr", "mrs", "ms", "miss", "dr", "shri", "smt", "md", "mohd"];
        var auto = function (v) {
            var words = v.toLowerCase().split(/\s+/).map(function (w) { return w.replace(/[^a-z0-9]/g, ""); })
                .filter(function (w) { return w !== ""; });
            if (!words.length) return "";
            var main = words.filter(function (w) { return w.length > 1 && titles.indexOf(w) === -1; });
            if (!main.length) main = words;
            var b = (main[0] + (main.length > 1 ? "." + main[main.length - 1] : "")).slice(0, 26);
            return b.length < 3 ? b + ".emp" : b;
        };
        var manual = user.value !== "" && user.value !== auto(name.value);
        name.addEventListener("input", function () { if (!manual) user.value = auto(name.value); });
        user.addEventListener("input", function () { manual = user.value !== ""; });
    });

    // Admin: fill a strong random password for a new employee login.
    Array.prototype.forEach.call(document.querySelectorAll("[data-gen-password]"), function (btn) {
        btn.addEventListener("click", function () {
            var input = document.getElementById(btn.getAttribute("data-gen-password"));
            var chars = "ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789", out = "", rnd = new Uint32Array(12);
            window.crypto.getRandomValues(rnd);
            for (var i = 0; i < rnd.length; i++) out += chars[rnd[i] % chars.length];
            input.type = "text";
            input.value = out;
            input.select();
        });
    });

    // Fade out success notes.
    var note = document.querySelector(".content > .note-ok");
    if (note) setTimeout(function () { note.classList.add("is-hidden"); }, 4000);
})();
