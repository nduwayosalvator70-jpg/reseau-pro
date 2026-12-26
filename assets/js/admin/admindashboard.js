/* =========================================================
   ADMIN DASHBOARD - NAVIGATION PRINCIPALE
   RéseauPro
   ========================================================= */

"use strict";

const mainContent = document.getElementById("mainContent");


/* =========================================================
   ROUTES
   ========================================================= */

const routes = {
    accueil: `${window.BASE_URL}pages/admin/views/accueil.php`,

    utilisateurs:
        `${window.BASE_URL}pages/admin/views/utilisateurs.php`,

    demandes_recruteur:
        `${window.BASE_URL}pages/admin/views/demandes_recruteur.php`,

    entreprises:
        `${window.BASE_URL}pages/admin/views/entreprises.php`,

    offres:
        `${window.BASE_URL}pages/admin/views/offres.php`,

    candidatures:
        `${window.BASE_URL}pages/admin/views/candidatures.php`,

    notifications:
        `${window.BASE_URL}pages/admin/views/notifications.php`,

    profil:
        `${window.BASE_URL}pages/admin/views/profil.php`,

    parametres:
        `${window.BASE_URL}pages/admin/views/parametres.php`,

    /* ➕ AJOUT — route de la page de recherche */
    recherche:
        `${window.BASE_URL}pages/admin/views/recherche.php`
};


/* =========================================================
   CONTROLLER DU FETCH
   ========================================================= */

let currentController = null;


/* =========================================================
   LOADING
   ========================================================= */

function showLoading() {

    if (!mainContent) return;

    mainContent.innerHTML = `
        <div class="loading-box">

            <div class="spinner"></div>

            <p>
                Chargement...
            </p>

        </div>
    `;
}


/* =========================================================
   ERREUR
   ========================================================= */

function showError(message) {

    if (!mainContent) return;

    mainContent.innerHTML = `
        <div class="loading-box">

            <h3 style="margin-bottom:10px;">
                Une erreur est survenue
            </h3>

            <p>
                ${escapeHtml(message)}
            </p>

            <button
                type="button"
                onclick="location.reload()"
                style="
                    margin-top:18px;
                    padding:10px 18px;
                    border:none;
                    border-radius:8px;
                    background:#10233B;
                    color:#fff;
                    cursor:pointer;
                "
            >
                Réessayer
            </button>

        </div>
    `;
}


/* =========================================================
   PROTECTION CONTRE L'INJECTION HTML
   ========================================================= */

function escapeHtml(value) {

    const div = document.createElement("div");

    div.textContent = value ?? "";

    return div.innerHTML;
}


/* =========================================================
   DROPDOWNS
   ========================================================= */

const appsToggle =
    document.getElementById("appsToggle");

const appsMenu =
    document.getElementById("appsMenu");

const profileToggle =
    document.getElementById("profileToggle");

const profileMenu =
    document.getElementById("profileMenu");


/* =========================================================
   FERMER TOUS LES MENUS
   ========================================================= */

function closeMenus() {

    if (appsMenu) {
        appsMenu.classList.remove("show");
    }

    if (profileMenu) {
        profileMenu.classList.remove("show");
    }

    if (appsToggle) {
        appsToggle.setAttribute(
            "aria-expanded",
            "false"
        );
    }

    if (profileToggle) {
        profileToggle.setAttribute(
            "aria-expanded",
            "false"
        );
    }
}


/* =========================================================
   MENU APPLICATIONS
   ========================================================= */

if (appsToggle && appsMenu) {

    appsToggle.addEventListener(
        "click",
        function (event) {

            event.stopPropagation();

            if (profileMenu) {
                profileMenu.classList.remove("show");
            }

            if (profileToggle) {
                profileToggle.setAttribute(
                    "aria-expanded",
                    "false"
                );
            }

            const isOpen =
                appsMenu.classList.toggle("show");

            appsToggle.setAttribute(
                "aria-expanded",
                String(isOpen)
            );
        }
    );
}


/* =========================================================
   MENU PROFIL
   ========================================================= */

if (profileToggle && profileMenu) {

    profileToggle.addEventListener(
        "click",
        function (event) {

            event.stopPropagation();

            if (appsMenu) {
                appsMenu.classList.remove("show");
            }

            if (appsToggle) {
                appsToggle.setAttribute(
                    "aria-expanded",
                    "false"
                );
            }

            const isOpen =
                profileMenu.classList.toggle("show");

            profileToggle.setAttribute(
                "aria-expanded",
                String(isOpen)
            );
        }
    );
}


/* =========================================================
   CLIC AILLEURS = FERMETURE DES MENUS
   ========================================================= */

document.addEventListener(
    "click",
    function (event) {

        if (
            appsMenu &&
            appsToggle &&
            !appsMenu.contains(event.target) &&
            !appsToggle.contains(event.target)
        ) {

            appsMenu.classList.remove("show");

            appsToggle.setAttribute(
                "aria-expanded",
                "false"
            );
        }


        if (
            profileMenu &&
            profileToggle &&
            !profileMenu.contains(event.target) &&
            !profileToggle.contains(event.target)
        ) {

            profileMenu.classList.remove("show");

            profileToggle.setAttribute(
                "aria-expanded",
                "false"
            );
        }
    }
);


/* =========================================================
   TOUCHE ESCAPE
   ========================================================= */

document.addEventListener(
    "keydown",
    function (event) {

        if (event.key !== "Escape") {
            return;
        }

        closeMenus();

        const header =
            document.querySelector(".admin-header");

        const searchInput =
            document.getElementById("globalSearch");

        if (
            header &&
            header.classList.contains(
                "search-mobile-active"
            )
        ) {

            header.classList.remove(
                "search-mobile-active"
            );

            if (searchInput) {
                searchInput.value = "";
            }
        }
    }
);


/* =========================================================
   LIEN ACTIF
   ========================================================= */

function setActiveLink(route) {

    document
        .querySelectorAll(".header-link")
        .forEach(button => {

            const isActive =
                button.dataset.route === route;

            button.classList.toggle(
                "active",
                isActive
            );

            if (isActive) {

                button.setAttribute(
                    "aria-current",
                    "page"
                );

            } else {

                button.removeAttribute(
                    "aria-current"
                );
            }
        });
}


/* =========================================================
   INITIALISATION DU MODULE
   ========================================================= */

function initializePage(route) {

    setTimeout(() => {

        switch (route) {

            case "accueil":

                if (
                    typeof window.initAccueilAdminPage ===
                    "function"
                ) {
                    window.initAccueilAdminPage();
                }

                break;


            case "utilisateurs":

                if (
                    typeof window.initUtilisateursAdminPage ===
                    "function"
                ) {
                    window.initUtilisateursAdminPage();
                }

                break;


            case "demandes_recruteur":

                if (
                    typeof window.initDemandesRecruteurAdminPage ===
                    "function"
                ) {
                    window.initDemandesRecruteurAdminPage();
                }

                break;


            case "entreprises":

                if (
                    typeof window.initEntreprisesAdminPage ===
                    "function"
                ) {
                    window.initEntreprisesAdminPage();
                }

                break;


            case "offres":

                if (
                    typeof window.initOffresAdminPage ===
                    "function"
                ) {
                    window.initOffresAdminPage();
                }

                break;


            case "candidatures":

                if (
                    typeof window.initCandidaturesAdminPage ===
                    "function"
                ) {
                    window.initCandidaturesAdminPage();
                }

                break;


            case "notifications":

                if (
                    typeof window.initNotificationsAdminPage ===
                    "function"
                ) {
                    window.initNotificationsAdminPage();
                }

                break;


            case "profil":

                if (
                    typeof window.initProfilAdminPage ===
                    "function"
                ) {
                    window.initProfilAdminPage();
                }

                break;


            case "parametres":

                if (
                    typeof window.initParametresAdminPage ===
                    "function"
                ) {
                    window.initParametresAdminPage();
                }

                break;
        }

    }, 50);
}


/* =========================================================
   CHARGEMENT DYNAMIQUE D'UNE PAGE
   ➕ AJOUT — support du paramètre `params` (query string)
   ========================================================= */

async function loadPage(
    route,
    updateHash = true,
    params = {}
) {

    if (!routes[route]) {

        showError(
            "La page demandée n'existe pas."
        );

        return;
    }

    /* Annuler le précédent fetch */

    if (currentController) {
        currentController.abort();
    }


    currentController =
        new AbortController();


    const { signal } =
        currentController;


    showLoading();


    /* ➕ Construction de l'URL avec query string */

    const queryString =
        new URLSearchParams(params).toString();

    const requestUrl = queryString
        ? `${routes[route]}?${queryString}`
        : routes[route];


    try {

        const response =
            await fetch(
                requestUrl,
                {
                    method: "GET",

                    credentials:
                        "same-origin",

                    signal,

                    headers: {
                        "X-Requested-With":
                            "XMLHttpRequest"
                    }
                }
            );


        if (!response.ok) {

            throw new Error(
                `Impossible de charger la vue (${response.status})`
            );
        }


        const html =
            await response.text();


        if (!mainContent) {
            return;
        }


        mainContent.innerHTML = "";


        const fragment =
            document
                .createRange()
                .createContextualFragment(
                    html
                );


        mainContent.appendChild(
            fragment
        );


        setActiveLink(route);

        closeMenus();


        /* ➕ Mettre à jour l'URL avec query string */

        if (updateHash) {

            const hash = queryString
                ? `#${route}?${queryString}`
                : `#${route}`;

            history.pushState(
                {
                    route: route,
                    params: params
                },
                "",
                hash
            );
        }


        initializePage(route);

    }

    catch (error) {

        if (
            error.name ===
            "AbortError"
        ) {
            return;
        }


        console.error(
            "Erreur loadPage :",
            error
        );


        showError(
            error.message ||
            "Impossible de charger cette page."
        );
    }
}


/* =========================================================
   RENDRE loadPage DISPONIBLE
   ========================================================= */

window.loadPage = loadPage;


/* =========================================================
   RECHERCHE MOBILE
   ========================================================= */

document.addEventListener(
    "DOMContentLoaded",
    function () {

        const header =
            document.querySelector(
                ".admin-header"
            );

        const searchContainer =
            document.getElementById(
                "searchContainer"
            );

        const closeSearchMobile =
            document.getElementById(
                "closeSearchMobile"
            );

        const globalSearchInput =
            document.getElementById(
                "globalSearch"
            );


        if (searchContainer) {

            searchContainer.addEventListener(
                "click",
                function (event) {

                    if (
                        window.innerWidth <= 768 &&
                        header &&
                        !header.classList.contains(
                            "search-mobile-active"
                        )
                    ) {

                        event.preventDefault();

                        header.classList.add(
                            "search-mobile-active"
                        );


                        setTimeout(
                            () => {

                                if (
                                    globalSearchInput
                                ) {

                                    globalSearchInput.focus();
                                }

                            },
                            150
                        );
                    }
                }
            );
        }


        if (closeSearchMobile) {

            closeSearchMobile.addEventListener(
                "click",
                function (event) {

                    event.stopPropagation();

                    if (header) {

                        header.classList.remove(
                            "search-mobile-active"
                        );
                    }

                    if (globalSearchInput) {

                        globalSearchInput.value = "";
                    }
                }
            );
        }
    }
);


/* =========================================================
   ➕ RECHERCHE GLOBALE — Dropdown Debounce
   ========================================================= */

function initGlobalSearch() {

    const input =
        document.getElementById("globalSearch");

    const searchContainer =
        document.getElementById("searchContainer");

    if (!input || !searchContainer) return;


    let dropdown =
        document.getElementById("searchDropdown");

    if (!dropdown) {

        dropdown = document.createElement("div");
        dropdown.id = "searchDropdown";
        dropdown.className = "search-dropdown";
        dropdown.style.display = "none";

        searchContainer.appendChild(dropdown);
    }


    const SEARCH_URL =
        window.BASE_URL + "pages/admin/views/recherche.php";

    let searchTimer = null;


    function hideDropdown() {

        dropdown.style.display = "none";
        dropdown.innerHTML = "";
    }


    function showDropdown(html) {

        dropdown.innerHTML = html;
        dropdown.style.display = "block";
    }


    function wireDropdownLinks(query) {

        dropdown
            .querySelectorAll("[data-search-link]")
            .forEach(el => {

                el.addEventListener("click", function (e) {

                    e.preventDefault();

                    const route = this.dataset.searchRoute;

                    hideDropdown();
                    input.value = "";

                    if (route) {
                        loadPage(route, true);
                    }
                });
            });


        const seeAll =
            dropdown.querySelector("[data-see-all]");

        if (seeAll) {

            seeAll.addEventListener("click", function (e) {

                e.preventDefault();

                hideDropdown();
                input.value = "";

                loadPage("recherche", true, { q: query });
            });
        }
    }


    function doSearch(term) {

        const q = term.trim();

        if (q.length < 2) {
            hideDropdown();
            return;
        }


        const formData = new FormData();

        formData.append("action", "global_search");
        formData.append("q", q);


        fetch(SEARCH_URL, {
            method: "POST",
            credentials: "same-origin",
            headers: { "X-Requested-With": "XMLHttpRequest" },
            body: formData
        })
            .then(r => r.text())
            .then(html => {

                if (!html || html.trim() === "") {
                    hideDropdown();
                    return;
                }

                showDropdown(html);
                wireDropdownLinks(q);
            })
            .catch(err => {

                console.error("[search] erreur :", err);
                hideDropdown();
            });
    }


    input.addEventListener("input", function () {

        const term = this.value;

        clearTimeout(searchTimer);

        if (term.trim() === "") {
            hideDropdown();
            return;
        }

        searchTimer =
            setTimeout(() => doSearch(term), 300);
    });


    input.addEventListener("keydown", function (e) {

        if (e.key === "Escape") {
            hideDropdown();
            this.blur();
        }
    });


    document.addEventListener("click", function (e) {

        if (!searchContainer.contains(e.target)) {
            hideDropdown();
        }
    });
}


/* =========================================================
   CLICS SUR LES ROUTES
   ========================================================= */

document.addEventListener(
    "click",
    function (event) {

        const element =
            event.target.closest(
                "[data-route]"
            );


        if (!element) {
            return;
        }


        const route =
            element.dataset.route;


        if (!route) {
            return;
        }


        if (
            element.tagName === "A"
        ) {
            event.preventDefault();
        }


        loadPage(route);
    }
);


/* =========================================================
   ROUTE DEPUIS LE HASH
   ➕ AJOUT — parsing du query string
   ========================================================= */

function routeFromHash() {

    const hash =
        window.location.hash
            .replace(/^#/, "");

    const [route, queryString] =
        hash.split("?");

    if (route && routes[route]) {
        return {
            route: route,
            params: Object.fromEntries(
                new URLSearchParams(queryString || "")
            )
        };
    }

    return { route: "accueil", params: {} };
}


/* =========================================================
   HISTORIQUE NAVIGATEUR
   ➕ AJOUT — support des params
   ========================================================= */

window.addEventListener(
    "popstate",
    function (event) {

        let route, params;

        if (event.state && event.state.route) {

            route = event.state.route;
            params = event.state.params || {};

        } else {

            const fromHash = routeFromHash();
            route = fromHash.route;
            params = fromHash.params;
        }


        loadPage(
            route,
            false,
            params
        );
    }
);


/* =========================================================
   CHARGEMENT INITIAL
   ➕ AJOUT — initGlobalSearch()
   ========================================================= */

document.addEventListener(
    "DOMContentLoaded",
    function () {

        /* ➕ Init de la recherche globale */
        initGlobalSearch();


        const fromHash = routeFromHash();


        loadPage(
            fromHash.route,
            false,
            fromHash.params
        );
    }
);