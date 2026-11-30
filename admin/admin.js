/* Admin dashboard behaviour (kept in a file: the admin CSP blocks inline scripts). */
(function () {
    "use strict";

    // Ask before destructive actions.
    document.addEventListener("submit", function (e) {
        var msg = e.target.getAttribute("data-confirm");
        if (msg && !window.confirm(msg)) e.preventDefault();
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

    // Fade out success notes.
    var note = document.querySelector(".content > .note-ok");
    if (note) setTimeout(function () { note.classList.add("is-hidden"); }, 4000);
})();
