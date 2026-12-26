const mainContent = document.getElementById("mainContent");

const routes = {
    accueil: `${window.BASE_URL}pages/recruteur/views/accueil.php`,
    entreprise: `${window.BASE_URL}pages/recruteur/views/entreprise.php`,
    publier_offre: `${window.BASE_URL}pages/recruteur/views/publier_offre.php`,
    offres: `${window.BASE_URL}pages/recruteur/views/mes_offres.php`,
    candidatures: `${window.BASE_URL}pages/recruteur/views/candidatures.php`,
    candidature_detail: `${window.BASE_URL}pages/recruteur/views/candidature_detail.php`,
    preselectionnes: `${window.BASE_URL}pages/recruteur/views/preselectionnes.php`,
    messages: `${window.BASE_URL}pages/recruteur/views/messages.php`,
    notifications: `${window.BASE_URL}pages/recruteur/views/notifications.php`,
    profil: `${window.BASE_URL}pages/recruteur/views/profil.php`,
    videos: `${window.BASE_URL}pages/recruteur/views/videos.php`,
    offre_detail: `${window.BASE_URL}pages/recruteur/views/offre_detail.php`,
    parametres: `${window.BASE_URL}pages/recruteur/views/parametres.php`,
    recherche: `${window.BASE_URL}pages/recruteur/views/recherche.php`
};

// Garde le fetch en cours pour pouvoir l'annuler si l'utilisateur navigue ailleurs
let currentController = null;

/* =========================================
   LOADING / ERROR
========================================= */
function showLoading() {
    mainContent.innerHTML = `
        <div class="loading-box">
            <div class="spinner"></div>
            <p>Chargement...</p>
        </div>
    `;
}

function showError(message) {
    mainContent.innerHTML = `
        <div class="loading-box">
            <h3 style="margin-bottom:10px;">Erreur</h3>
            <p>${message}</p>
        </div>
    `;
}

/* =========================================
   MENUS DROPDOWN (Applications & Profil)
========================================= */
const appsToggle = document.getElementById("appsToggle");
const appsMenu = document.getElementById("appsMenu");
const profileToggle = document.getElementById("profileToggle");
const profileMenu = document.getElementById("profileMenu");

function closeMenus() {
    if (appsMenu) appsMenu.classList.remove("show");
    if (profileMenu) profileMenu.classList.remove("show");
    if (appsToggle) appsToggle.setAttribute("aria-expanded", "false");
    if (profileToggle) profileToggle.setAttribute("aria-expanded", "false");
}

if (appsToggle) {
    appsToggle.addEventListener("click", function (e) {
        e.stopPropagation();
        if (profileMenu) profileMenu.classList.remove("show");
        const isOpen = appsMenu.classList.toggle("show");
        appsToggle.setAttribute("aria-expanded", String(isOpen));
        if (profileToggle) profileToggle.setAttribute("aria-expanded", "false");
    });
}

if (profileToggle) {
    profileToggle.addEventListener("click", function (e) {
        e.stopPropagation();
        if (appsMenu) appsMenu.classList.remove("show");
        const isOpen = profileMenu.classList.toggle("show");
        profileToggle.setAttribute("aria-expanded", String(isOpen));
        if (appsToggle) appsToggle.setAttribute("aria-expanded", "false");
    });
}

document.addEventListener("click", function (e) {
    if (appsMenu && appsToggle && !appsMenu.contains(e.target) && !appsToggle.contains(e.target)) {
        appsMenu.classList.remove("show");
        appsToggle.setAttribute("aria-expanded", "false");
    }

    if (profileMenu && profileToggle && !profileMenu.contains(e.target) && !profileToggle.contains(e.target)) {
        profileMenu.classList.remove("show");
        profileToggle.setAttribute("aria-expanded", "false");
    }
});

// Fermeture au clavier (accessibilité)
document.addEventListener("keydown", function (e) {
    if (e.key === "Escape") {
        closeMenus();

        const header = document.querySelector(".candidate-header");
        const globalSearchInput = document.getElementById("globalSearch");
        if (header && header.classList.contains("search-mobile-active")) {
            header.classList.remove("search-mobile-active");
            if (globalSearchInput) globalSearchInput.value = "";
        }
    }
});

/* =========================================
   LIENS ACTIFS
========================================= */
function setActiveLink(route) {
    document.querySelectorAll(".header-link").forEach(btn => {
        const isActive = btn.dataset.route === route;
        btn.classList.toggle("active", isActive);
        if (isActive) {
            btn.setAttribute("aria-current", "page");
        } else {
            btn.removeAttribute("aria-current");
        }
    });
}

/* =========================================
   CHARGEMENT DYNAMIQUE VIA FETCH
========================================= */
async function loadPage(
    route,
    updateHash = true,
    params = {}
) {
    if (!routes[route]) {
        console.error("Route inconnue :", route);
        return;
    }

    if (currentController) {
        currentController.abort();
    }

    currentController = new AbortController();

    showLoading();

    try {
        let url = routes[route];

        /*
        |--------------------------------------------------------------------------
        | Paramètres GET
        |--------------------------------------------------------------------------
        */

        const searchParams = new URLSearchParams();

        Object.entries(params || {}).forEach(
            ([key, value]) => {

                if (
                    value !== undefined &&
                    value !== null &&
                    value !== ""
                ) {
                    searchParams.append(
                        key,
                        String(value)
                    );
                }
            }
        );

        const queryString = searchParams.toString();

        if (queryString) {
            url += `?${queryString}`;
        }

        /*
        |--------------------------------------------------------------------------
        | Chargement de la vue
        |--------------------------------------------------------------------------
        */

        const response = await fetch(url, {
            method: "GET",
            headers: {
                "X-Requested-With": "XMLHttpRequest"
            },
            signal: currentController.signal,
            credentials: "same-origin"
        });

        if (!response.ok) {
            throw new Error(
                `Erreur HTTP ${response.status}`
            );
        }

        const html = await response.text();

        /*
        |--------------------------------------------------------------------------
        | Injection dans mainContent
        |--------------------------------------------------------------------------
        */

        mainContent.innerHTML = "";

        const fragment =
            document
                .createRange()
                .createContextualFragment(html);

        mainContent.appendChild(fragment);

        /*
        |--------------------------------------------------------------------------
        | Navigation
        |--------------------------------------------------------------------------
        */

        setActiveLink(route);
        closeMenus();

        if (updateHash) {

            let hash = `#${route}`;

            if (queryString) {
                hash += `?${queryString}`;
            }

            history.pushState(
                {
                    route: route,
                    params: params
                },
                "",
                hash
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Initialisation des modules
        |--------------------------------------------------------------------------
        */

        setTimeout(() => {

            if (
                route === "accueil" &&
                typeof window.initAccueilRecruteurPage === "function"
            ) {
                window.initAccueilRecruteurPage();
            }
            if (
               route === "messages" &&
                typeof window.initMessagesFullView === "function"
            ) {
                window.initMessagesFullView();
            }

            if (
                route === "entreprise" &&
                typeof window.initEntreprisePage === "function"
            ) {
                window.initEntreprisePage();
            }

            if (
                route === "publier_offre" &&
                typeof window.initPublierOffrePage === "function"
            ) {
                window.initPublierOffrePage();
            }

            if (
                route === "offres" &&
                typeof window.initMesOffresPage === "function"
            ) {
                window.initMesOffresPage();
            }
            if (route === "offre_detail" && typeof window.initOffreDetailPage === "function") {
               window.initOffreDetailPage();
              }

            if (
                route === "candidatures" &&
                typeof window.initCandidaturesRecruteurPage === "function"
            ) {
                window.initCandidaturesRecruteurPage();
            }

            if (
                route === "candidature_detail" &&
                typeof window.initCandidatureDetailPage === "function"
            ) {
                window.initCandidatureDetailPage();
            }

            if (
                route === "profil" &&
                typeof window.initProfilPage === "function"
            ) {
                window.initProfilPage();
            }

            if (
                route === "preselectionnes" &&
                typeof window.initPreselectionnesPage === "function"
            ) {
                window.initPreselectionnesPage();
            }
                      
          if (route === "videos" && typeof window.initVideosPage === "function") {
            window.initVideosPage();
              }
        }, 50);

    } catch (error) {

        if (error.name === "AbortError") {
            return;
        }

        console.error(
            "Erreur lors du chargement de la page :",
            error
        );

        showError(
            "Impossible de charger cette page."
        );
    }
}
window.loadPage = loadPage;

/* =========================================
   INTERACTION RECHERCHE UNIQUE (Desktop / Mobile étiré)
========================================= */
document.addEventListener("DOMContentLoaded", function () {
    const header = document.querySelector(".candidate-header");
    const searchContainer = document.getElementById("searchContainer");
    const closeSearchMobile = document.getElementById("closeSearchMobile");
    const globalSearchInput = document.getElementById("globalSearch");

    if (searchContainer) {
        searchContainer.addEventListener("click", function (e) {
            if (window.innerWidth <= 768 && header && !header.classList.contains("search-mobile-active")) {
                e.preventDefault();
                header.classList.add("search-mobile-active");

                setTimeout(() => {
                    if (globalSearchInput) globalSearchInput.focus();
                }, 150);
            }
        });
    }

    if (closeSearchMobile) {
        closeSearchMobile.addEventListener("click", function (e) {
            e.stopPropagation();
            if (header) {
                header.classList.remove("search-mobile-active");
                if (globalSearchInput) globalSearchInput.value = "";
            }
        });
    }
});

/* =========================================
   CLICS SUR LES LIENS DU HEADER
========================================= */
document.addEventListener("click", function (e) {
    const el = e.target.closest("[data-route]");
    if (!el) return;

    const route = el.dataset.route;
    if (!route) return;

    if (route === "messages") {
        e.stopPropagation();
        if (typeof window.openMessagesModule === "function") {
            window.openMessagesModule();
        }
        return;
    }

    if (route === "notifications") {
        e.stopPropagation();
        if (typeof window.openNotificationsModule === "function") {
            window.openNotificationsModule();
        }
        return;
    }

    loadPage(route);
});

/* =========================================
   NAVIGATION PAR L'HISTORIQUE (retour/avance navigateur)
   ✅ CORRIGÉ — récupère route + params
========================================= */
window.addEventListener("popstate", function (e) {

    let route, params;

    if (e.state && e.state.route) {
        route = e.state.route;
        params = e.state.params || {};
    } else {
        const fromHash = routeFromHash();
        route = fromHash.route;
        params = fromHash.params;
    }

    loadPage(route, false, params);
});

/* =========================================
   ROUTE DEPUIS LE HASH
   ✅ CORRIGÉ — retourne { route, params }
========================================= */
function routeFromHash() {

    const hash = window.location.hash.replace("#", "");

    const [route, queryString] = hash.split("?");

    return {
        route: routes[route] ? route : "accueil",
        params: Object.fromEntries(
            new URLSearchParams(queryString || "")
        )
    };
}

/* =========================================
   RECHERCHE GLOBALE — Dropdown Debounce
========================================= */
function initGlobalSearch() {

    const input = document.getElementById("globalSearch");
    const searchContainer = document.getElementById("searchContainer");

    if (!input || !searchContainer) return;

    let dropdown = document.getElementById("searchDropdown");
    if (!dropdown) {
        dropdown = document.createElement("div");
        dropdown.id = "searchDropdown";
        dropdown.className = "search-dropdown";
        dropdown.style.display = "none";
        searchContainer.appendChild(dropdown);
    }

    const SEARCH_URL = window.BASE_URL + "pages/recruteur/views/recherche.php";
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

        dropdown.querySelectorAll("[data-search-link]").forEach(el => {
            el.addEventListener("click", function (e) {
                e.preventDefault();

                const route = this.dataset.searchRoute;
                const id = this.dataset.searchId;

                hideDropdown();
                input.value = "";

                if (route === "profil" && id) {
                    if (typeof window.openProfilePage === "function") {
                        window.openProfilePage(id);
                    } else {
                        loadPage("profil", true, { id: id });
                    }
                } else if (route === "offres" && id) {
                    loadPage("offres", true, { id_offre: id });
                } else if (route === "entreprise") {
                    loadPage("entreprise", true);
                } else if (route) {
                    loadPage(route, true);
                }
            });
        });

        const seeAll = dropdown.querySelector("[data-see-all]");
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

        searchTimer = setTimeout(() => doSearch(term), 300);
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

/* =========================================
   CHARGEMENT INITIAL
   ✅ CORRIGÉ — passe aussi les params du hash
========================================= */
document.addEventListener("DOMContentLoaded", function () {
    initGlobalSearch();

    const fromHash = routeFromHash();

    loadPage(fromHash.route, false, fromHash.params);
});