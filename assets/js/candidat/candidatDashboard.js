const mainContent = document.getElementById("mainContent");

const routes = {
    accueil: `${window.BASE_URL}pages/candidat/views/accueilcandidat.php`,
    profil: `${window.BASE_URL}pages/candidat/views/me.php`,
    reseau: `${window.BASE_URL}pages/candidat/views/reseau.php`,
    videos: `${window.BASE_URL}pages/candidat/views/videos.php`,
    "devenir-recruteur": `${window.BASE_URL}pages/candidat/views/devenir_recruteur.php`,
    messages: `${window.BASE_URL}pages/candidat/views/messages.php`,
    notifications: `${window.BASE_URL}pages/candidat/views/notifications.php`,
    offres: `${window.BASE_URL}pages/candidat/views/offres.php`,
    candidatures: `${window.BASE_URL}pages/candidat/views/candidatures.php`,
    detail_candidature: `${window.BASE_URL}pages/candidat/views/detail_candidature.php`,
    "mes-documents": `${window.BASE_URL}pages/candidat/views/mes_documents.php`,
    entreprises: `${window.BASE_URL}pages/candidat/views/entreprises.php`,
    parametres: `${window.BASE_URL}pages/candidat/views/parametres.php`,
    projets: `${window.BASE_URL}pages/candidat/views/projets.php`,
    /* ➕ AJOUT — route pour la page de recherche */
    recherche: `${window.BASE_URL}pages/candidat/views/recherche.php`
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
        // Quitter aussi l'état de recherche mobile si la touche Échap est enfoncée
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
function loadPage(route, updateHash = true, params = {}) {
    if (!routes[route]) {
        showError("La page demandée n'existe pas.");
        return;
    }

    // Annule toute requête précédente encore en cours
    if (currentController) {
        currentController.abort();
    }
    currentController = new AbortController();
    const { signal } = currentController;

    showLoading();

    const query = new URLSearchParams(params).toString();

    const requestUrl = query
        ? `${routes[route]}?${query}`
        : routes[route];

    fetch(requestUrl, {
        method: "GET",
        credentials: "same-origin",
        signal,
        headers: {
            "X-Requested-With": "XMLHttpRequest"
        }
    })
        .then(response => {
            if (!response.ok) {
                throw new Error(`Impossible de charger la vue (${response.status})`);
            }
            return response.text();
        })
        .then(html => {
            mainContent.innerHTML = "";

            const fragment = document.createRange().createContextualFragment(html);
            mainContent.appendChild(fragment);

            setActiveLink(route);
            closeMenus();

            if (updateHash) {
                const queryString = new URLSearchParams(params).toString();

                const hash = queryString
                    ? `#${route}?${queryString}`
                    : `#${route}`;

                history.pushState(
                    { route, params },
                    "",
                    hash
                );
            }

            setTimeout(() => {
                if (route === "accueil" && typeof window.initAccueilCandidatPage === "function") {
                    window.initAccueilCandidatPage();
                }
                if (route === "messages" && typeof window.initMessagesFullView === "function") {
                    window.initMessagesFullView();
                }
                if (route === "reseau" && typeof window.initReseauPage === "function") {
                    window.initReseauPage();
                }
                if (route === "mes-documents" && typeof window.initMesDocumentsPage === "function") {
                    window.initMesDocumentsPage();
                }
                if (route === "offres" && typeof window.initOffresPage === "function") {
                    window.initOffresPage();
                }
                if (route === "candidatures" && typeof window.initCandidaturesPage === "function") {
                    window.initCandidaturesPage();
                }
                if (route === "detail_candidature" && typeof window.initDetailCandidaturePage === "function") {
                    window.initDetailCandidaturePage();
                }
                if (route === "devenir-recruteur" && typeof window.initDevenirRecruteurPage === "function") {
                    window.initDevenirRecruteurPage();
                }
                if (route === "videos" && typeof window.initVideosPage === "function") {
                window.initVideosPage();
                }
                /* ➕ AJOUT — init optionnel si tu crées un initRecherchePage plus tard */
                if (route === "recherche" && typeof window.initRecherchePage === "function") {
                    window.initRecherchePage();
                }
            }, 50);
        })
        .catch(error => {
            if (error.name === "AbortError") return;
            console.error("Erreur loadPage:", error);
            showError(error.message);
        });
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

    // Écoute le clic sur le bloc de recherche
    if (searchContainer) {
        searchContainer.addEventListener("click", function (e) {
            // S'active uniquement sur mobile si la classe n'est pas encore présente
            if (window.innerWidth <= 768 && header && !header.classList.contains("search-mobile-active")) {
                e.preventDefault();
                
                // Injecte la classe qui masque logo/menus et étire l'input
                header.classList.add("search-mobile-active");
                
                // Place directement le focus clavier dans le champ de texte
                setTimeout(() => {
                    if (globalSearchInput) globalSearchInput.focus();
                }, 150);
            }
        });
    }

    // Gestion du clic sur le bouton flèche retour "←" pour réinitialiser le header
    if (closeSearchMobile) {
        closeSearchMobile.addEventListener("click", function (e) {
            e.stopPropagation(); // Évite de relancer l'ouverture au clic
            if (header) {
                header.classList.remove("search-mobile-active");
                if (globalSearchInput) globalSearchInput.value = ""; // Réinitialise la valeur saisie
            }
        });
    }
});

/* =========================================
   RECHERCHE GLOBALE — Dropdown Debounce
   ➕ AJOUT — Fonction autonome, ne casse rien
========================================= */
function initGlobalSearch() {

    const input = document.getElementById("globalSearch");
    const searchContainer = document.getElementById("searchContainer");

    if (!input || !searchContainer) return;

    // Crée (ou récupère) le conteneur du dropdown
    let dropdown = document.getElementById("searchDropdown");
    if (!dropdown) {
        dropdown = document.createElement("div");
        dropdown.id = "searchDropdown";
        dropdown.className = "search-dropdown";
        dropdown.style.display = "none";
        searchContainer.appendChild(dropdown);
    }

    const SEARCH_URL = window.BASE_URL + "pages/candidat/views/recherche.php";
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

    // Debounce 300ms
    input.addEventListener("input", function () {
        const term = this.value;
        clearTimeout(searchTimer);

        if (term.trim() === "") {
            hideDropdown();
            return;
        }

        searchTimer = setTimeout(() => doSearch(term), 300);
    });

    // Échap → ferme le dropdown
    input.addEventListener("keydown", function (e) {
        if (e.key === "Escape") {
            hideDropdown();
            this.blur();
        }
    });

    // Clic en dehors → ferme le dropdown
    document.addEventListener("click", function (e) {
        if (!searchContainer.contains(e.target)) {
            hideDropdown();
        }
    });
}

/* =========================================
   CLICS SUR LES LIENS DU HEADER
========================================= */
document.querySelectorAll("[data-route]").forEach(el => {
    el.addEventListener("click", function () {
        const route = this.dataset.route;
        if (!route) return;
        if (route === "messages") return; // géré par messages.js (popover)
        if (route === "notifications") return;
        loadPage(route);
    });
});

/* =========================================
   NAVIGATION PAR L'HISTORIQUE (retour/avance navigateur)
========================================= */
window.addEventListener("popstate", function (e) {

    const hash = window.location.hash.replace("#", "");

    const [route, queryString] = hash.split("?");

    const params = Object.fromEntries(
        new URLSearchParams(queryString || "")
    );

    loadPage(
        routes[route] ? route : "accueil",
        false,
        params
    );

});

function routeFromHash() {

    const hash = window.location.hash.replace("#", "");

    const [route, queryString] = hash.split("?");

    return routes[route] ? route : "accueil";

}

/* =========================================
   CHARGEMENT INITIAL
   ➕ AJOUT — appel de initGlobalSearch()
========================================= */
document.addEventListener("DOMContentLoaded", function () {

    /* ➕ AJOUT — initialisation de la recherche globale */
    initGlobalSearch();

    const hash = window.location.hash.replace("#", "");

    const [route, queryString] = hash.split("?");

    const params = Object.fromEntries(
        new URLSearchParams(queryString || "")
    );

    loadPage(
        routes[route] ? route : "accueil",
        false,
        params
    );

});