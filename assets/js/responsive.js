// =============================
// DÉTECTION ÉCRAN
// =============================
const BREAKPOINTS = {
    mobile:  576,
    tablet:  992,
    desktop: Infinity
};

function getDevice() {
    const w = window.innerWidth;
    if (w < BREAKPOINTS.mobile)  return "mobile";
    if (w < BREAKPOINTS.tablet)  return "tablet";
    return "desktop";
}

// Applique la classe sur <body>
function applyDevice() {
    const device = getDevice();
    document.body.classList.remove("device-mobile", "device-tablet", "device-desktop");
    document.body.classList.add(`device-${device}`);
    applyDynamicSizes(device);
}

// =============================
// TAILLES DYNAMIQUES PAR DEVICE
// =============================
const SIZES = {
    desktop: {
        "--btn-size":         "46px",
        "--btn-radius":       "14px",
        "--icon-size":        "18px",
        "--brand-logo-size":  "52px",
        "--search-height":    "48px",
        "--badge-size":       "20px",
        "--badge-font":       "11px",
        "--header-height":    "78px",
        "--app-card-height":  "102px",
        "--app-card-icon":    "24px",
        "--app-card-font":    "13px",
        "--app-card-radius":  "20px",
        "--panel-avatar":     "42px",
        "--profile-img":      "52px",
        "--font-brand":       "17px",
        "--font-panel-name":  "14px",
        "--font-panel-msg":   "13px",
        "--font-menu-btn":    "14px",
        "--topbar-padding":   "0 22px",
        "--topbar-gap":       "20px",
    },
    tablet: {
        "--btn-size":         "40px",
        "--btn-radius":       "12px",
        "--icon-size":        "16px",
        "--brand-logo-size":  "42px",
        "--search-height":    "42px",
        "--badge-size":       "18px",
        "--badge-font":       "10px",
        "--header-height":    "68px",
        "--app-card-height":  "88px",
        "--app-card-icon":    "20px",
        "--app-card-font":    "12px",
        "--app-card-radius":  "16px",
        "--panel-avatar":     "38px",
        "--profile-img":      "44px",
        "--font-brand":       "15px",
        "--font-panel-name":  "13px",
        "--font-panel-msg":   "12px",
        "--font-menu-btn":    "13px",
        "--topbar-padding":   "0 14px",
        "--topbar-gap":       "12px",
    },
    mobile: {
        "--btn-size":         "34px",
        "--btn-radius":       "10px",
        "--icon-size":        "14px",
        "--brand-logo-size":  "34px",
        "--search-height":    "36px",
        "--badge-size":       "15px",
        "--badge-font":       "9px",
        "--header-height":    "auto",
        "--app-card-height":  "72px",
        "--app-card-icon":    "16px",
        "--app-card-font":    "11px",
        "--app-card-radius":  "12px",
        "--panel-avatar":     "32px",
        "--profile-img":      "38px",
        "--font-brand":       "14px",
        "--font-panel-name":  "12px",
        "--font-panel-msg":   "11px",
        "--font-menu-btn":    "12px",
        "--topbar-padding":   "10px 12px",
        "--topbar-gap":       "8px",
    }
};

function applyDynamicSizes(device) {
    const sizes = SIZES[device];
    const root  = document.documentElement;
    Object.entries(sizes).forEach(([prop, val]) => {
        root.style.setProperty(prop, val);
    });
}

// =============================
// LAYOUT MOBILE TOPBAR
// =============================
function applyMobileLayout() {
    const device   = getDevice();
    const topbar   = document.querySelector(".topbar");
    const brandTxt = document.querySelector(".brand__text");
    const appsMenu = document.querySelector(".apps-menu");
    const hoverPanel = document.querySelector(".hover-panel");
    const profileMenu = document.querySelector(".profile-menu");

    if (device === "mobile") {

        // topbar en 2 lignes
        topbar.style.gridTemplateColumns = "auto auto";
        topbar.style.gridTemplateAreas  = '"left right" "search search"';
        topbar.style.height             = "auto";
        topbar.style.padding            = "10px 12px";
        topbar.style.rowGap             = "10px";

        // cacher texte brand
        if (brandTxt) brandTxt.style.display = "none";

        // panneaux pleine largeur
        const vw = `${window.innerWidth - 24}px`;
        if (appsMenu) {
            appsMenu.style.width     = vw;
            appsMenu.style.right     = "auto";
            appsMenu.style.left      = "50%";
            appsMenu.style.transform = "translateX(-50%) translateY(12px) scale(.98)";
        }
        if (hoverPanel) {
            hoverPanel.style.width = vw;
            hoverPanel.style.right = "auto";
            hoverPanel.style.left  = "50%";
        }
        if (profileMenu) {
            profileMenu.style.width = vw;
            profileMenu.style.right = "auto";
            profileMenu.style.left  = "50%";
        }

        // tooltips inutiles sur tactile
        document.querySelectorAll(".header-tooltip").forEach(t => {
            t.style.display = "none";
        });

        // grille apps 2 colonnes
        const grid = document.querySelector(".apps-menu__grid");
        if (grid) grid.style.gridTemplateColumns = "repeat(2, 1fr)";

    } else if (device === "tablet") {

        topbar.style.gridTemplateColumns = "auto 1fr auto";
        topbar.style.gridTemplateAreas  = "";
        topbar.style.height             = "var(--header-height)";
        topbar.style.padding            = "var(--topbar-padding)";
        topbar.style.rowGap             = "";

        if (brandTxt) brandTxt.style.display = "none";

        document.querySelectorAll(".header-tooltip").forEach(t => {
            t.style.display = "";
        });

        if (appsMenu) {
            appsMenu.style.width     = "320px";
            appsMenu.style.right     = "0";
            appsMenu.style.left      = "";
            appsMenu.style.transform = "";
        }
        if (hoverPanel) {
            hoverPanel.style.width = "320px";
            hoverPanel.style.right = "0";
            hoverPanel.style.left  = "";
        }
        if (profileMenu) {
            profileMenu.style.width = "280px";
            profileMenu.style.right = "0";
            profileMenu.style.left  = "";
        }

        const grid = document.querySelector(".apps-menu__grid");
        if (grid) grid.style.gridTemplateColumns = "repeat(2, 1fr)";

    } else {

        // desktop — reset tout
        topbar.style.gridTemplateColumns = "260px 1fr auto";
        topbar.style.gridTemplateAreas  = "";
        topbar.style.height             = "var(--header-height)";
        topbar.style.padding            = "var(--topbar-padding)";
        topbar.style.rowGap             = "";

        if (brandTxt) brandTxt.style.display = "";

        document.querySelectorAll(".header-tooltip").forEach(t => {
            t.style.display = "";
        });

        if (appsMenu) {
            appsMenu.style.width     = "380px";
            appsMenu.style.right     = "-20px";
            appsMenu.style.left      = "";
            appsMenu.style.transform = "";
        }
        if (hoverPanel) {
            hoverPanel.style.width = "360px";
            hoverPanel.style.right = "0";
            hoverPanel.style.left  = "";
        }
        if (profileMenu) {
            profileMenu.style.width = "300px";
            profileMenu.style.right = "0";
            profileMenu.style.left  = "";
        }

        const grid = document.querySelector(".apps-menu__grid");
        if (grid) grid.style.gridTemplateColumns = "repeat(3, 1fr)";
    }
}

// =============================
// INIT + RESIZE
// =============================
function init() {
    applyDevice();
    applyMobileLayout();
}

window.addEventListener("DOMContentLoaded", init);

window.addEventListener("resize", () => {
    clearTimeout(window._resizeTimer);
    window._resizeTimer = setTimeout(() => {
        applyDevice();
        applyMobileLayout();
    }, 120);
});