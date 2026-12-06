"use strict";

document.addEventListener("DOMContentLoaded", function () {

    const menuToggle = document.getElementById("menu-toggle");
    const mainNav = document.getElementById("main-nav");

    // Open and close the navigation on smaller screens.
    if (menuToggle && mainNav) {

        function closeMenu() {
            mainNav.classList.remove("open");
            menuToggle.setAttribute("aria-expanded", "false");
        }

        menuToggle.addEventListener("click", function () {

            const isOpen = mainNav.classList.toggle("open");

            menuToggle.setAttribute(
                "aria-expanded",
                String(isOpen)
            );

        });

        // Close the menu after selecting a page.
        mainNav.querySelectorAll("a").forEach(function (link) {

            link.addEventListener("click", closeMenu);

        });

        // Allow keyboard users to close the menu.
        document.addEventListener("keydown", function (event) {

            if (
                event.key === "Escape" &&
                mainNav.classList.contains("open")
            ) {
                closeMenu();
                menuToggle.focus();
            }

        });

        window.addEventListener("resize", function () {

            if (window.innerWidth > 800) {
                closeMenu();
            }

        });

    }

    // Apply the reduced motion preference.
    const motionToggle = document.getElementById("motion-toggle");

    if (motionToggle) {

        motionToggle.checked = window.matchMedia(
            "(prefers-reduced-motion: reduce)"
        ).matches;

        document.body.classList.toggle(
            "reduced-motion",
            motionToggle.checked
        );

        motionToggle.addEventListener("change", function () {

            document.body.classList.toggle(
                "reduced-motion",
                motionToggle.checked
            );

        });

    }

});