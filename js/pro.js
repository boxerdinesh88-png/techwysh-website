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
