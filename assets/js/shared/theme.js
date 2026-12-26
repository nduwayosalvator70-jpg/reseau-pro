/* ==========================================================================
   THEME.JS — Gestion du mode clair / sombre
   Fonctionne sur TOUTES les pages (candidat + recruteur)
   ========================================================================== */

(function () {
    "use strict";

    const STORAGE_KEY = "rp_theme";
    const THEME_DARK = "dark";
    const THEME_LIGHT = "light";
    const HTML_CLASS_DARK = "dark-mode";

    /* ================================================================
       LECTURE DU THÈME
       ================================================================ */

    function getStoredTheme() {
        try {
            const stored = localStorage.getItem(STORAGE_KEY);
            if (stored === THEME_DARK || stored === THEME_LIGHT) {
                return stored;
            }
        } catch (e) {
            /* localStorage indisponible (mode privé, etc.) */
        }

        /* Fallback : préférence système */
        try {
            if (window.matchMedia && window.matchMedia("(prefers-color-scheme: dark)").matches) {
                return THEME_DARK;
            }
        } catch (e) {}

        return THEME_LIGHT;
    }

    function saveTheme(theme) {
        try {
            localStorage.setItem(STORAGE_KEY, theme);
        } catch (e) {}
    }

    /* ================================================================
       APPLICATION DU THÈME
       ================================================================ */

    function applyTheme(theme) {
        const root = document.documentElement;

        if (theme === THEME_DARK) {
            root.classList.add(HTML_CLASS_DARK);
            root.setAttribute("data-theme", "dark");
            root.style.colorScheme = "dark";
        } else {
            root.classList.remove(HTML_CLASS_DARK);
            root.setAttribute("data-theme", "light");
            root.style.colorScheme = "light";
        }

        /* Met à jour le bouton s'il existe */
        updateToggleButtons(theme);

        /* Émet un événement pour les modules qui écoutent */
        try {
            window.dispatchEvent(new CustomEvent("rp:themechange", {
                detail: { theme }
            }));
        } catch (e) {}
    }

    function getCurrentTheme() {
        return document.documentElement.classList.contains(HTML_CLASS_DARK)
            ? THEME_DARK
            : THEME_LIGHT;
    }

    function toggleTheme() {
        const next = getCurrentTheme() === THEME_DARK
            ? THEME_LIGHT
            : THEME_DARK;

        saveTheme(next);
        applyTheme(next);
    }

    /* ================================================================
       BOUTONS DE TOGGLE
       ================================================================ */

    function updateToggleButtons(theme) {
        document.querySelectorAll("[data-theme-toggle]").forEach(function (btn) {
            const icon = btn.querySelector("i");
            const label = btn.querySelector(".theme-label");

            if (theme === THEME_DARK) {
                btn.setAttribute("aria-label", "Activer le mode clair");
                btn.setAttribute("title", "Mode clair");
                if (icon) icon.className = "fa-solid fa-sun";
                if (label) label.textContent = "Mode clair";
            } else {
                btn.setAttribute("aria-label", "Activer le mode sombre");
                btn.setAttribute("title", "Mode sombre");
                if (icon) icon.className = "fa-solid fa-moon";
                if (label) label.textContent = "Mode sombre";
            }
        });
    }

    function bindToggleButtons() {
        document.querySelectorAll("[data-theme-toggle]").forEach(function (btn) {
            if (btn.dataset.themeBound === "1") return;
            btn.dataset.themeBound = "1";
            btn.addEventListener("click", function (e) {
                e.preventDefault();
                e.stopPropagation();
                toggleTheme();
            });
        });
    }

    /* ================================================================
       INITIALISATION
       ================================================================ */

    /* 1. Applique le thème AVANT le rendu (évite le flash blanc) */
    applyTheme(getStoredTheme());

    /* 2. Au DOMContentLoaded, on lie les boutons */
    function init() {
        bindToggleButtons();
        updateToggleButtons(getCurrentTheme());

        /* Re-scan pour les boutons ajoutés dynamiquement */
        const observer = new MutationObserver(function () {
            bindToggleButtons();
        });

        if (document.body) {
            observer.observe(document.body, {
                childList: true,
                subtree: true
            });
        }
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", init);
    } else {
        init();
    }

    /* ================================================================
       EXPOSITION PUBLIQUE
       ================================================================ */

    window.RpTheme = {
        get: getCurrentTheme,
        set: function (theme) {
            saveTheme(theme);
            applyTheme(theme);
        },
        toggle: toggleTheme
    };

})();