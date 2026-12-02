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

    // Year fields: type the year, or pick it from a calendar-style grid of 12 years.
    Array.prototype.forEach.call(document.querySelectorAll("[data-year-picker]"), function (input) {
        var min = +input.getAttribute("data-min"), max = +input.getAttribute("data-max");
        var pop = document.createElement("div");
        pop.className = "year-pop";
        pop.hidden = true;
        input.parentNode.appendChild(pop);
        var page; // last year shown on the current page
        var draw = function () {
            var first = page - 11, html = '<div class="year-pop-head"><button type="button" data-step="-12" aria-label="Earlier years"'
                + (first <= min ? " disabled" : "") + '>&lsaquo;</button><span>' + Math.max(first, min) + " &ndash; " + page
                + '</span><button type="button" data-step="12" aria-label="Later years"' + (page >= max ? " disabled" : "") + ">&rsaquo;</button></div><div class=\"year-grid\">";
            for (var y = first; y <= page; y++) {
                var off = y < min || y > max;
                html += '<button type="button" data-year="' + y + '"' + (off ? " disabled" : "")
                    + (String(y) === input.value ? ' class="is-picked"' : "") + ">" + y + "</button>";
            }
            pop.innerHTML = html + "</div>";
        };
        var open = function () {
            var v = +input.value;
            page = Math.min(max, v >= min && v <= max ? v + (max - v) % 12 : max); // keep the typed year on screen
            draw();
            pop.hidden = false;
        };
        input.addEventListener("focus", open);
        input.addEventListener("click", open);
        input.addEventListener("input", function () {
            input.value = input.value.replace(/\D/g, "").slice(0, 4); // typing: digits only
            if (input.value.length === 4 && !pop.hidden) open();
        });
        input.addEventListener("keydown", function (e) { if (e.key === "Escape" || e.key === "Tab") pop.hidden = true; });
        pop.addEventListener("mousedown", function (e) { e.preventDefault(); }); // keep focus in the input
        pop.addEventListener("click", function (e) {
            var b = e.target.closest("button");
            if (!b || b.disabled) return;
            if (b.hasAttribute("data-step")) { page = Math.min(max, Math.max(min + 11, page + +b.getAttribute("data-step"))); draw(); return; }
            input.value = b.getAttribute("data-year");
            pop.hidden = true;
        });
        document.addEventListener("click", function (e) { if (!input.parentNode.contains(e.target)) pop.hidden = true; });
    });

    // Employee: read the QR on the Aadhaar photo (browser's own BarcodeDetector, e.g. Chrome on Android), then upload.
    // The server compares the card's data with the form. Without a QR reader the file is uploaded and HR checks it.
    var encodeAadhaarQr = function (raw) {
        if (/^\d{100,}$/.test(raw) && window.BigInt) { // secure QR: a huge decimal number holding gzip bytes
            var hex = window.BigInt(raw).toString(16), bin = "";
            if (hex.length % 2) hex = "0" + hex;
            for (var i = 0; i < hex.length; i += 2) bin += String.fromCharCode(parseInt(hex.substr(i, 2), 16));
            return "B64:" + btoa(bin);
        }
        if (/uid=|name=/.test(raw)) return "XML:" + raw; // older cards
        return "";
    };
    // Reads the QR in an image. Resolves {payload, supported}: payload is "" when no Aadhaar QR was found,
    // supported is false when this browser has no QR reader (then HR compares by hand).
    var readAadhaarQr = function (blob) {
        if (!("BarcodeDetector" in window) || !window.createImageBitmap || !/^image\//.test(blob.type)) {
            return Promise.resolve({ payload: "", supported: false });
        }
        return window.BarcodeDetector.getSupportedFormats().then(function (formats) {
            if (formats.indexOf("qr_code") === -1) return { payload: "", supported: false };
            return createImageBitmap(blob)
                .then(function (img) { return new window.BarcodeDetector({ formats: ["qr_code"] }).detect(img); })
                .then(function (codes) {
                    var raw = "";
                    codes.forEach(function (c) { if (c.rawValue.length > raw.length) raw = c.rawValue; });
                    return { payload: encodeAadhaarQr(raw), supported: true };
                });
        }).catch(function () { return { payload: "", supported: true }; });
    };
    var fillScan = function (form, r) {
        form.querySelector("[name=aadhaar_qr]").value = r.payload;
        form.querySelector("[name=qr_support]").value = r.supported ? "1" : "";
    };

    // Employee: choosing the Aadhaar file reads its QR, then uploads.
    Array.prototype.forEach.call(document.querySelectorAll("[data-aadhaar-scan]"), function (input) {
        input.addEventListener("change", function () {
            var file = input.files && input.files[0], label = input.closest("label");
            if (!file) return;
            if (label) { label.classList.add("is-busy"); label.querySelector("span").textContent = "Checking..."; }
            readAadhaarQr(file).then(function (r) { fillScan(input.form, r); input.form.submit(); });
        });
    });

    // Admin: uploading a document of type Aadhaar reads its QR first.
    Array.prototype.forEach.call(document.querySelectorAll("form[data-aadhaar-upload]"), function (form) {
        form.addEventListener("submit", function (e) {
            var file = form.file.files[0];
            if (form.type.value !== "aadhaar" || !file || form.getAttribute("data-scanned")) return;
            e.preventDefault();
            readAadhaarQr(file).then(function (r) { fillScan(form, r); form.setAttribute("data-scanned", "1"); form.submit(); });
        });
    });

    // Admin: "Check again" reads the QR of an Aadhaar file already in the folder.
    Array.prototype.forEach.call(document.querySelectorAll("[data-rescan]"), function (btn) {
        btn.addEventListener("click", function () {
            btn.disabled = true;
            btn.textContent = "Checking...";
            fetch(btn.getAttribute("data-rescan"), { credentials: "same-origin" })
                .then(function (res) { return res.blob(); })
                .then(function (blob) { return readAadhaarQr(new Blob([blob], { type: btn.getAttribute("data-type") })); })
                .then(function (r) {
                    if (!r.supported) {
                        window.alert("This browser cannot read QR codes. Open the admin in Chrome on an Android phone (or a Mac), or compare the card by hand.");
                        btn.disabled = false; btn.textContent = "Check again";
                        return;
                    }
                    fillScan(btn.form, r);
                    btn.form.submit();
                });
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

    // Every password box gets an eye button to show or hide what was typed.
    Array.prototype.forEach.call(document.querySelectorAll("input[type=password]"), function (input) {
        var wrap = document.createElement("span"), btn = document.createElement("button");
        wrap.className = "pw-wrap";
        input.parentNode.insertBefore(wrap, input);
        wrap.appendChild(input);
        btn.type = "button";
        btn.className = "pw-toggle";
        var sync = function () {
            var shown = input.type === "text";
            btn.innerHTML = '<i class="fa ' + (shown ? "fa-eye-slash" : "fa-eye") + '" aria-hidden="true"></i>';
            btn.setAttribute("aria-label", shown ? "Hide password" : "Show password");
            btn.title = shown ? "Hide password" : "Show password";
        };
        btn.addEventListener("click", function () {
            input.type = input.type === "password" ? "text" : "password";
            sync();
            input.focus();
        });
        input.addEventListener("pw-shown", sync); // fired when "Generate" fills and shows a password
        sync();
        wrap.appendChild(btn);
    });

    // Admin: fill a strong random password for a new employee login.
    Array.prototype.forEach.call(document.querySelectorAll("[data-gen-password]"), function (btn) {
        btn.addEventListener("click", function () {
            var input = document.getElementById(btn.getAttribute("data-gen-password"));
            var chars = "ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789", out = "", rnd = new Uint32Array(12);
            window.crypto.getRandomValues(rnd);
            for (var i = 0; i < rnd.length; i++) out += chars[rnd[i] % chars.length];
            input.type = "text";
            input.dispatchEvent(new Event("pw-shown"));
            input.value = out;
            input.select();
        });
    });

    // A link like #new-employee opens that collapsed section.
    if (location.hash) {
        var target = document.getElementById(location.hash.slice(1));
        if (target && target.tagName === "DETAILS") { target.open = true; target.scrollIntoView({ block: "start" }); }
    }

    // Fade out success notes.
    var note = document.querySelector(".content > .note-ok");
    if (note) setTimeout(function () { note.classList.add("is-hidden"); }, 4000);
})();
