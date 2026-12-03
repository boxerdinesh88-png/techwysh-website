/* Sticky-header shadow + scroll-reveal animations (styles in css/pro.css). */
(function () {
    "use strict";

    var header = document.querySelector("header");
    if (header) {
        var onScroll = function () { header.classList.toggle("is-scrolled", window.scrollY > 10); };
        window.addEventListener("scroll", onScroll, { passive: true });
        onScroll();
    }

    // Highlight the menu item for the current page (the HTML hardcodes Home on every page).
    var page = location.pathname.split("/").pop() || "index.html";
    var menu = document.querySelector("ul.main-menu");
    if (menu) {
        var link = menu.querySelector('a[href="' + page + '"]');
        if (link) {
            Array.prototype.forEach.call(menu.querySelectorAll("li.active"), function (li) { li.classList.remove("active"); });
            // a service page lights up its parent "Services" item
            (link.closest("ul.main-menu > li") || link.parentElement).classList.add("active");
        }
    }

    // Clients marquee: copy the logo set until the row is always full, then slide by exactly
    // one set width, so a logo leaving one edge is already coming back in on the other.
    Array.prototype.forEach.call(document.querySelectorAll(".client-track"), function (track) {
        var originals = Array.prototype.slice.call(track.children);
        var setWidth = track.scrollWidth;
        if (!setWidth) return;
        var needed = Math.max(screen.width, track.parentElement.offsetWidth) + setWidth;
        while (track.scrollWidth < needed) {
            originals.forEach(function (logo) {
                var copy = logo.cloneNode(true);
                copy.setAttribute("aria-hidden", "true");
                copy.querySelector("img").alt = "";
                track.appendChild(copy);
            });
        }
        track.style.setProperty("--set", setWidth + "px");
        track.style.animationDuration = setWidth / 45 + "s"; // ~45px per second
    });

    // Home figures: count up once when the panel scrolls into view.
    var counters = document.querySelectorAll("[data-count]");
    var calm = window.matchMedia && matchMedia("(prefers-reduced-motion: reduce)").matches;
    if (counters.length && "IntersectionObserver" in window && !calm) {
        var runCount = function (el) {
            var end = +el.getAttribute("data-count"), plain = el.hasAttribute("data-plain");
            var start = plain ? end - 13 : 0, t0 = null;
            var fmt = function (n) { return plain ? String(n) : n.toLocaleString("en-US"); };
            var step = function (t) {
                if (!t0) t0 = t;
                var p = Math.min((t - t0) / 1600, 1), eased = 1 - Math.pow(1 - p, 3);
                el.textContent = fmt(Math.round(start + (end - start) * eased));
                if (p < 1) requestAnimationFrame(step);
            };
            requestAnimationFrame(step);
        };
        var co = new IntersectionObserver(function (entries) {
            entries.forEach(function (e) { if (e.isIntersecting) { runCount(e.target); co.unobserve(e.target); } });
        }, { threshold: 0.6 });
        Array.prototype.forEach.call(counters, function (el) { co.observe(el); });
    }

    // Careers form: show the chosen CV's name in the upload box.
    Array.prototype.forEach.call(document.querySelectorAll(".file-drop input[type=file]"), function (input) {
        var box = input.parentElement, label = box.querySelector(".file-name"), empty = label.textContent;
        input.addEventListener("change", function () {
            var f = input.files && input.files[0];
            label.textContent = f ? f.name + " (" + Math.max(1, Math.round(f.size / 1024)) + " KB)" : empty;
            box.classList.toggle("has-file", !!f);
        });
    });

    // Home page: latest 3 blog posts. Without PHP (e.g. GitHub Pages) or posts, the section stays hidden.
    var homeBlog = document.querySelector(".home-blog");
    if (homeBlog && window.fetch) {
        fetch("php/latest-posts.php", { headers: { Accept: "application/json" } })
            .then(function (r) { return r.ok ? r.json() : []; })
            .then(function (posts) {
                if (!Array.isArray(posts) || !posts.length) return;
                var grid = homeBlog.querySelector(".blog-grid");
                var el = function (tag, cls, text) {
                    var n = document.createElement(tag);
                    if (cls) n.className = cls;
                    if (text) n.textContent = text; // text only: never inject HTML from data
                    return n;
                };
                posts.forEach(function (p) {
                    // same markup as the cards in blog.php
                    var card = el("article", "blog-card");
                    var media = el("a", "blog-media");
                    media.href = p.url;
                    media.tabIndex = -1;
                    media.setAttribute("aria-hidden", "true");
                    var img = el("img");
                    img.alt = "";
                    img.loading = "lazy";
                    if (p.image) { img.src = p.image; media.appendChild(img); }
                    else { img.src = "images/logo.png"; var ph = el("span", "blog-media-empty"); ph.appendChild(img); media.appendChild(ph); }
                    var date = el("span", "blog-date", p.month);
                    date.insertBefore(el("strong", "", p.day), date.firstChild);
                    media.appendChild(date);
                    var text = el("div", "blog-text");
                    var meta = el("div", "blog-meta"), by = el("span", "", " Techwysh Energy"), read = el("span", "", " " + p.read);
                    by.insertBefore(el("i", "fa fa-user"), by.firstChild);
                    read.insertBefore(el("i", "fa fa-clock-o"), read.firstChild);
                    meta.appendChild(by);
                    meta.appendChild(read);
                    var h3 = el("h3"), link = el("a", "", p.title);
                    link.href = p.url;
                    h3.appendChild(link);
                    text.appendChild(meta);
                    text.appendChild(h3);
                    if (p.excerpt) text.appendChild(el("p", "", p.excerpt));
                    var more = el("span", "blog-more", "Read article ");
                    more.appendChild(el("i", "fa fa-long-arrow-right"));
                    text.appendChild(more);
                    card.appendChild(media);
                    card.appendChild(text);
                    grid.appendChild(card);
                });
                homeBlog.hidden = false;
            })
            .catch(function () { /* no PHP here: keep the section hidden */ });
    }

    // Blog post: "copy link" share button.
    Array.prototype.forEach.call(document.querySelectorAll("[data-copy]"), function (btn) {
        btn.addEventListener("click", function () {
            var done = function () {
                btn.classList.add("is-copied");
                btn.title = "Link copied";
                setTimeout(function () { btn.classList.remove("is-copied"); btn.title = "Copy link"; }, 2000);
            };
            if (navigator.clipboard) navigator.clipboard.writeText(btn.getAttribute("data-copy")).then(done);
            else window.prompt("Copy this link:", btn.getAttribute("data-copy"));
        });
    });

    // Contact page: the big map switches between offices (Corporate / Ghaziabad).
    var mapFrame = document.querySelector("[data-map-frame]");
    Array.prototype.forEach.call(document.querySelectorAll("[data-map-src]"), function (btn, i, all) {
        btn.addEventListener("click", function () {
            Array.prototype.forEach.call(all, function (b) { b.classList.toggle("is-active", b === btn); b.setAttribute("aria-selected", b === btn ? "true" : "false"); });
            if (mapFrame) mapFrame.src = btn.getAttribute("data-map-src");
            document.querySelector("[data-map-title]").textContent = btn.getAttribute("data-map-name");
            var text = document.querySelector("[data-map-text]");
            text.textContent = "";
            btn.getAttribute("data-map-addr").split("<br>").forEach(function (line, n) { // our own address text, built without innerHTML
                if (n) text.appendChild(document.createElement("br"));
                text.appendChild(document.createTextNode(line));
            });
            document.querySelector("[data-map-link]").href = btn.getAttribute("data-map-dir");
        });
    });

    // Thank-you page: greet the visitor by first name (kept by js/contact.js for this tab only, then forgotten).
    var thanksName = document.querySelector("[data-thanks-name]");
    if (thanksName) {
        try {
            var first = sessionStorage.getItem("tw_contact_name");
            if (first) thanksName.textContent = ", " + first; // text only, never HTML
            sessionStorage.removeItem("tw_contact_name");
        } catch (e) { /* storage blocked: plain "Thank you!" */ }
    }

    // No observer (very old browser) = content just stays visible.
    if (!("IntersectionObserver" in window)) return;

    var targets = document.querySelectorAll(
        ".company-details, .company-image, .md-card, .section-title, " +
        ".row.services-other > div[class*='col-'], .contact-box, .widget, .strength-tile, " +
        "main .container > .row:not(.company):not(.ceo):not(.services-other), .vision li"
    );

    var io = new IntersectionObserver(function (entries) {
        entries.forEach(function (e) {
            if (!e.isIntersecting) return;
            var el = e.target;
            el.classList.add("in");
            io.unobserve(el);
            // once revealed, drop the classes so the element's own hover transitions work again
            setTimeout(function () { el.classList.remove("reveal", "in"); el.style.removeProperty("--d"); }, 1500);
        });
    }, { threshold: 0.12, rootMargin: "0px 0px -40px 0px" });

    Array.prototype.forEach.call(targets, function (el) {
        // skip elements nested in another reveal target, and the main header row
        if (el.parentElement.closest(".reveal") || el.closest("header")) return;
        var siblings = Array.prototype.filter.call(el.parentElement.children, function (s) { return s.matches && s.matches(el.tagName); });
        el.style.setProperty("--d", Math.min(siblings.indexOf(el), 6) * 90 + "ms"); // stagger cards/list items
        el.classList.add("reveal");
        io.observe(el);
    });
})();
