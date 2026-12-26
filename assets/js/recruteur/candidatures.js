"use strict";

(function () {

    let initialized = false;

    let currentQuery = "";
    let currentStatut = "";
    let currentOffreId = 0;
    let currentPosteId = 0;
    let currentFilterFromUrl = false;

    let selectedCandidatureId = null;

    let searchTimer = null;

    const STATUTS = [
        "en_attente",
        "consultee",
        "en_etude",
        "preselection",
        "entretien",
        "test_technique",
        "negociation",
        "acceptee",
        "refusee",
        "retiree"
    ];

    const STATUT_LABELS = {
        en_attente: "En attente",
        consultee: "Consultée",
        en_etude: "En étude",
        preselection: "Présélection",
        entretien: "Entretien",
        test_technique: "Test technique",
        negociation: "Négociation",
        acceptee: "Acceptée",
        refusee: "Refusée",
        retiree: "Retirée"
    };

    const STATUTS_EN_COURS = [
        "consultee",
        "en_etude",
        "preselection",
        "entretien",
        "test_technique",
        "negociation"
    ];

    const STATUT_CLASSES = {
        en_attente: "pending",
        consultee: "info",
        en_etude: "info",
        preselection: "warning",
        entretien: "warning",
        test_technique: "warning",
        negociation: "warning",
        acceptee: "success",
        refusee: "danger",
        retiree: "danger"
    };


    /*
    |--------------------------------------------------------------------------
    | LECTURE DES PARAMÈTRES URL
    |--------------------------------------------------------------------------
    |
    | Le dashboard charge les pages avec des params passés en query string
    | (ex: #candidatures?id_offre=34) ou via loadPage(route, true, params).
    | On lit les deux sources pour compatibilité.
    |--------------------------------------------------------------------------
    */

    function getParamFromUrl(key) {

        /* 1. Query string classique : ?id_offre=34 */
        const search = new URLSearchParams(window.location.search);
        if (search.has(key)) {
            return search.get(key);
        }

        /* 2. Hash : #candidatures?id_offre=34 */
        const hash = window.location.hash || "";
        const qIndex = hash.indexOf("?");

        if (qIndex !== -1) {
            const hashParams = new URLSearchParams(hash.substring(qIndex + 1));
            if (hashParams.has(key)) {
                return hashParams.get(key);
            }
        }

        return null;
    }


    /*
    |--------------------------------------------------------------------------
    | HELPERS DOM
    |--------------------------------------------------------------------------
    */

    function getPage() {
        return document.getElementById("candidaturesRecruteurPage");
    }

    function $(selector, parent = document) {
        return parent.querySelector(selector);
    }

    function $all(selector, parent = document) {
        return Array.from(parent.querySelectorAll(selector));
    }


    /*
    |--------------------------------------------------------------------------
    | ÉCHAPPEMENT HTML
    |--------------------------------------------------------------------------
    */

    function escapeHtml(value) {

        if (value === null || value === undefined) {
            return "";
        }

        return String(value)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");
    }


    /*
    |--------------------------------------------------------------------------
    | TEXTE SÛR
    |--------------------------------------------------------------------------
    */

    function safeText(value, fallback = "") {

        if (
            value === null ||
            value === undefined ||
            String(value).trim() === ""
        ) {
            return fallback;
        }

        return String(value);
    }


    /*
    |--------------------------------------------------------------------------
    | POST ACTION
    |--------------------------------------------------------------------------
    */

    async function postAction(action, data = {}) {

        const page = getPage();

        if (!page) {
            throw new Error("Page Candidatures introuvable.");
        }

        const actionUrl = page.dataset.actionUrl;

        if (!actionUrl) {
            throw new Error(
                "URL des actions Candidatures introuvable."
            );
        }

        const formData = new FormData();

        formData.append("action", action);

        Object.keys(data).forEach(function (key) {

            const value = data[key];

            if (
                value !== undefined &&
                value !== null
            ) {
                formData.append(key, value);
            }

        });

        const response = await fetch(actionUrl, {
            method: "POST",
            body: formData,
            credentials: "same-origin",
            headers: {
                "X-Requested-With": "XMLHttpRequest"
            }
        });

        let result;

        try {
            result = await response.json();
        } catch (error) {
            throw new Error(
                "La réponse du serveur est invalide."
            );
        }

        if (!response.ok || !result.success) {

            throw new Error(
                result.message ||
                "Une erreur est survenue."
            );
        }

        return result;
    }


    /*
    |--------------------------------------------------------------------------
    | DEBOUNCE
    |--------------------------------------------------------------------------
    */

    function debounce(callback, delay = 350) {

        return function (...args) {

            clearTimeout(searchTimer);

            searchTimer = setTimeout(function () {
                callback(...args);
            }, delay);
        };
    }


    /*
    |--------------------------------------------------------------------------
    | TOAST
    |--------------------------------------------------------------------------
    */

    function showToast(message, type = "success") {

        const container = document.getElementById(
            "crToastContainer"
        );

        if (!container) {
            return;
        }

        const toast = document.createElement("div");

        toast.className =
            "cr-toast cr-toast-" + type;

        const icon = type === "success"
            ? "fa-circle-check"
            : type === "error"
                ? "fa-circle-exclamation"
                : "fa-circle-info";

        toast.innerHTML = `
            <i class="fa-solid ${icon}"></i>
            <span>${escapeHtml(message)}</span>
        `;

        container.appendChild(toast);

        requestAnimationFrame(function () {
            toast.classList.add("show");
        });

        setTimeout(function () {

            toast.classList.remove("show");

            setTimeout(function () {
                toast.remove();
            }, 250);

        }, 3500);
    }


    /*
    |--------------------------------------------------------------------------
    | COMPTEUR ANIMÉ
    |--------------------------------------------------------------------------
    */

    function animateCounter(element, target) {

        if (!element) {
            return;
        }

        const finalValue = Number(target) || 0;

        const startValue =
            Number(element.dataset.value || 0);

        if (startValue === finalValue) {
            element.textContent = finalValue;
            return;
        }

        const duration = 400;
        const startTime = performance.now();

        function update(currentTime) {

            const progress = Math.min(
                (currentTime - startTime) / duration,
                1
            );

            const eased =
                1 - Math.pow(1 - progress, 3);

            const value = Math.round(
                startValue +
                (finalValue - startValue) * eased
            );

            element.textContent = value;

            if (progress < 1) {
                requestAnimationFrame(update);
            }
        }

        element.dataset.value = finalValue;

        requestAnimationFrame(update);
    }


    /*
    |--------------------------------------------------------------------------
    | STATISTIQUES
    |--------------------------------------------------------------------------
    */

    async function loadStats() {

        try {

            const result = await postAction(
                "get_stats"
            );

            const stats = result.stats || {};

            animateCounter(
                document.getElementById("crStatToutes"),
                stats.total || 0
            );

            animateCounter(
                document.getElementById("crStatNouvelles"),
                stats.nouvelles || 0
            );

            animateCounter(
                document.getElementById("crStatEnCours"),
                stats.en_cours || 0
            );

            animateCounter(
                document.getElementById("crStatAcceptees"),
                stats.acceptees || 0
            );

            animateCounter(
                document.getElementById("crStatRejetees"),
                stats.refusees || 0
            );

        } catch (error) {

            console.error(
                "Erreur statistiques :",
                error
            );
        }
    }


    /*
    |--------------------------------------------------------------------------
    | STATUT FILTER
    |--------------------------------------------------------------------------
    */

    function populateStatutFilter() {

        const select = document.getElementById(
            "crStatutFilter"
        );

        if (!select) {
            return;
        }

        select.innerHTML = `
            <option value="">
                Tous les statuts
            </option>
        `;

        STATUTS.forEach(function (statut) {

            const option =
                document.createElement("option");

            option.value = statut;
            option.textContent =
                STATUT_LABELS[statut] || statut;

            select.appendChild(option);
        });

        select.value = currentStatut;
    }


    /*
    |--------------------------------------------------------------------------
    | OFFRES FILTER
    |--------------------------------------------------------------------------
    */

    async function loadOffresFilter() {

        const select = document.getElementById(
            "crOffreFilter"
        );

        if (!select) {
            return;
        }

        try {

            const result = await postAction(
                "get_offres_filtre"
            );

            const offres = result.offres || [];

            select.innerHTML = `
                <option value="">
                    Toutes les offres
                </option>
            `;

            offres.forEach(function (offre) {

                const option =
                    document.createElement("option");

                option.value = offre.id_offre;

                option.textContent =
                    safeText(
                        offre.titre,
                        "Offre sans titre"
                    );

                select.appendChild(option);
            });

            select.value =
                currentOffreId
                    ? String(currentOffreId)
                    : "";

        } catch (error) {

            console.error(
                "Erreur chargement offres :",
                error
            );
        }
    }


    /*
    |--------------------------------------------------------------------------
    | FILTRE DES STATISTIQUES
    |--------------------------------------------------------------------------
    */

    function setupStatsFilters() {

        const statsContainer =
            document.getElementById("crStats");

        if (!statsContainer) {
            return;
        }

        $all(".cr-stat", statsContainer)
            .forEach(function (card) {

                /* Protection contre les doubles bindings */
                if (card.dataset.bound === "1") {
                    return;
                }

                card.dataset.bound = "1";

                card.addEventListener(
                    "click",
                    function () {

                        const filter =
                            card.dataset.filter || "";

                        if (filter === "__en_cours__") {

                            currentStatut =
                                "__en_cours__";

                        } else {

                            currentStatut =
                                filter;
                        }

                        const select =
                            document.getElementById(
                                "crStatutFilter"
                            );

                        if (select) {

                            select.value =
                                STATUTS.includes(
                                    currentStatut
                                )
                                    ? currentStatut
                                    : "";
                        }

                        updateActiveStatCard();

                        loadCandidatures();
                    }
                );
            });
    }


    /*
    |--------------------------------------------------------------------------
    | CARTE STAT ACTIVE
    |--------------------------------------------------------------------------
    */

    function updateActiveStatCard() {

        const container =
            document.getElementById("crStats");

        if (!container) {
            return;
        }

        $all(".cr-stat", container)
            .forEach(function (card) {

                const filter =
                    card.dataset.filter || "";

                const active =
                    filter === currentStatut;

                card.classList.toggle(
                    "active",
                    active
                );
            });
    }


    /*
    |--------------------------------------------------------------------------
    | RECHERCHE
    |--------------------------------------------------------------------------
    */

    function setupSearch() {

        const input =
            document.getElementById(
                "crSearchInput"
            );

        const clearButton =
            document.getElementById(
                "crSearchClear"
            );

        if (!input) {
            return;
        }

        /* Protection contre les doubles bindings */
        if (input.dataset.bound === "1") {
            return;
        }

        input.dataset.bound = "1";

        const executeSearch =
            debounce(function () {

                currentQuery =
                    input.value.trim();

                updateSearchClear();

                loadCandidatures();

            }, 350);

        input.addEventListener(
            "input",
            executeSearch
        );


        if (clearButton) {

            if (clearButton.dataset.bound !== "1") {

                clearButton.dataset.bound = "1";

                clearButton.addEventListener(
                    "click",
                    function () {

                        input.value = "";

                        currentQuery = "";

                        updateSearchClear();

                        input.focus();

                        loadCandidatures();
                    }
                );
            }
        }
    }


    /*
    |--------------------------------------------------------------------------
    | BOUTON EFFACER RECHERCHE
    |--------------------------------------------------------------------------
    */

    function updateSearchClear() {

        const input =
            document.getElementById(
                "crSearchInput"
            );

        const button =
            document.getElementById(
                "crSearchClear"
            );

        if (!input || !button) {
            return;
        }

        button.style.display =
            input.value.trim() !== ""
                ? ""
                : "none";
    }


    /*
    |--------------------------------------------------------------------------
    | FILTRES SELECT
    |--------------------------------------------------------------------------
    */

    function setupSelectFilters() {

        const statut =
            document.getElementById(
                "crStatutFilter"
            );

        const offre =
            document.getElementById(
                "crOffreFilter"
            );


        if (statut && statut.dataset.bound !== "1") {

            statut.dataset.bound = "1";

            statut.addEventListener(
                "change",
                function () {

                    currentStatut =
                        statut.value;

                    updateActiveStatCard();

                    loadCandidatures();
                }
            );
        }


        if (offre && offre.dataset.bound !== "1") {

            offre.dataset.bound = "1";

            offre.addEventListener(
                "change",
                function () {

                    currentOffreId =
                        parseInt(
                            offre.value || "0",
                            10
                        );

                    /* Si on change l'offre, on retire le filtre poste */
                    currentPosteId = 0;

                    /* On retire aussi le bandeau URL */
                    if (!currentOffreId) {
                        currentFilterFromUrl = false;
                    }

                    loadCandidatures();
                }
            );
        }
    }


    /*
    |--------------------------------------------------------------------------
    | BANDEAU FILTRE ACTIF
    |--------------------------------------------------------------------------
    */

    function updateFilterBanner(filtre) {

        const banner = document.getElementById("crFilterBanner");
        const label = document.getElementById("crFilterLabel");

        if (!banner || !label) {
            return;
        }

        if (!filtre) {
            banner.hidden = true;
            label.textContent = "";
            return;
        }

        const prefix = filtre.type === "poste"
            ? "Poste :"
            : "Offre :";

        label.textContent = prefix + " " + (filtre.libelle || "");

        banner.hidden = false;
    }


    /*
    |--------------------------------------------------------------------------
    | RETIRER LE FILTRE
    |--------------------------------------------------------------------------
    */

    function clearFilterFromUrl() {

        currentOffreId = 0;
        currentPosteId = 0;
        currentFilterFromUrl = false;

        /* Réinitialise le select */
        const offreSelect = document.getElementById("crOffreFilter");
        if (offreSelect) {
            offreSelect.value = "";
        }

        /* Cache le bandeau */
        updateFilterBanner(null);

        /* Recharge la liste */
        loadCandidatures();
    }


    /*
    |--------------------------------------------------------------------------
    | SKELETON LISTE
    |--------------------------------------------------------------------------
    */

    function renderListSkeleton() {

        const list =
            document.getElementById(
                "crList"
            );

        if (!list) {
            return;
        }

        list.innerHTML = `
            <div class="cr-skeleton-row">
                <div class="cr-skeleton-avatar"></div>

                <div class="cr-skeleton-lines">
                    <span></span>
                    <span></span>
                    <span></span>
                </div>
            </div>

            <div class="cr-skeleton-row">
                <div class="cr-skeleton-avatar"></div>

                <div class="cr-skeleton-lines">
                    <span></span>
                    <span></span>
                    <span></span>
                </div>
            </div>

            <div class="cr-skeleton-row">
                <div class="cr-skeleton-avatar"></div>

                <div class="cr-skeleton-lines">
                    <span></span>
                    <span></span>
                    <span></span>
                </div>
            </div>
        `;
    }


    /*
    |--------------------------------------------------------------------------
    | LISTE VIDE
    |--------------------------------------------------------------------------
    */

    function renderEmptyList(message) {

        const list =
            document.getElementById(
                "crList"
            );

        if (!list) {
            return;
        }

        list.innerHTML = `
            <div class="cr-list-empty">

                <div class="cr-list-empty-icon">
                    <i class="fa-solid fa-inbox"></i>
                </div>

                <h3>
                    Aucune candidature
                </h3>

                <p>
                    ${escapeHtml(
                        message ||
                        "Aucune candidature ne correspond à votre recherche."
                    )}
                </p>

            </div>
        `;
    }


    /*
    |--------------------------------------------------------------------------
    | CLASSE STATUT
    |--------------------------------------------------------------------------
    */

    function statutClass(statut) {

        return STATUT_CLASSES[statut]
            || "pending";
    }


    /*
    |--------------------------------------------------------------------------
    | RENDU D'UNE CANDIDATURE
    |--------------------------------------------------------------------------
    */

    function renderCandidatureRow(candidature) {

        const id =
            Number(candidature.id_candidature);

        const nomComplet =
            safeText(
                candidature.nom_complet,
                (
                    safeText(candidature.prenom) +
                    " " +
                    safeText(candidature.nom)
                ).trim()
            ) || "Candidat";


        const photo =
            safeText(
                candidature.photo,
                ""
            );

        const initiales =
            getInitials(
                candidature.prenom,
                candidature.nom
            );


        const statut =
            safeText(
                candidature.statut,
                ""
            );

        const statutLabel =
            safeText(
                candidature.statut_label,
                STATUT_LABELS[statut] || statut
            );


        const offer =
            safeText(
                candidature.offre_titre,
                "Offre"
            );

        const post =
            safeText(
                candidature.titre_poste,
                ""
            );

        const date =
            safeText(
                candidature.date_relative,
                ""
            );


        return `
            <button
                type="button"
                class="cr-candidature-row ${
                    selectedCandidatureId === id
                        ? "active"
                        : ""
                }"
                data-candidature-id="${id}"
            >

                <div class="cr-candidate-avatar">

                    <img
                        src="${escapeHtml(photo)}"
                        alt=""
                        loading="lazy"
                        onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                    >

                    <span
                        class="cr-avatar-initials"
                        style="display:none;"
                    >
                        ${escapeHtml(initiales)}
                    </span>

                </div>


                <div class="cr-candidate-main">

                    <div class="cr-candidate-top">

                        <strong class="cr-candidate-name">
                            ${escapeHtml(nomComplet)}
                        </strong>

                        <span class="cr-candidate-date">
                            ${escapeHtml(date)}
                        </span>

                    </div>


                    <div class="cr-candidate-offer">

                        <i class="fa-solid fa-briefcase"></i>

                        <span>
                            ${escapeHtml(offer)}
                        </span>

                    </div>


                    ${
                        post
                            ? `
                                <div class="cr-candidate-post">

                                    <i class="fa-solid fa-user-tie"></i>

                                    <span>
                                        ${escapeHtml(post)}
                                    </span>

                                </div>
                            `
                            : ""
                    }

                </div>


                <span
                    class="cr-status-badge cr-status-${statutClass(statut)}"
                >
                    ${escapeHtml(statutLabel)}
                </span>

            </button>
        `;
    }


    /*
    |--------------------------------------------------------------------------
    | INITIALES
    |--------------------------------------------------------------------------
    */

    function getInitials(prenom, nom) {

        const first =
            safeText(prenom).trim();

        const last =
            safeText(nom).trim();

        let initials = "";

        if (first) {
            initials += first.charAt(0);
        }

        if (last) {
            initials += last.charAt(0);
        }

        return initials.toUpperCase() || "?";
    }


    /*
    |--------------------------------------------------------------------------
    | CHARGEMENT DES CANDIDATURES
    |--------------------------------------------------------------------------
    */

    async function loadCandidatures() {

        const list =
            document.getElementById(
                "crList"
            );

        if (!list) {
            return;
        }

        renderListSkeleton();

        try {

            const result =
                await postAction(
                    "get_candidatures",
                    {
                        q: currentQuery,
                        statut:
                            currentStatut === "__en_cours__"
                                ? ""
                                : currentStatut,
                        id_offre:
                            currentOffreId || "",
                        id_poste:
                            currentPosteId || ""
                    }
                );


            let candidatures =
                result.candidatures || [];


            if (currentStatut === "__en_cours__") {

                candidatures =
                    candidatures.filter(
                        function (item) {

                            return STATUTS_EN_COURS.includes(
                                item.statut
                            );
                        }
                    );
            }


            updateListCount(
                candidatures.length
            );


            /* Bandeau de filtre actif */
            updateFilterBanner(
                result.filtre_actif || null
            );


            if (!candidatures.length) {

                renderEmptyList(
                    currentQuery ||
                    currentStatut ||
                    currentOffreId ||
                    currentPosteId
                        ? "Aucune candidature ne correspond aux filtres sélectionnés."
                        : "Aucune candidature reçue pour le moment."
                );

                return;
            }


            list.innerHTML =
                candidatures
                    .map(renderCandidatureRow)
                    .join("");


            attachCandidatureEvents();


        } catch (error) {

            console.error(
                "Erreur candidatures :",
                error
            );

            updateListCount(0);

            list.innerHTML = `
                <div class="cr-list-error">

                    <div class="cr-list-error-icon">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                    </div>

                    <h3>
                        Impossible de charger les candidatures
                    </h3>

                    <p>
                        ${escapeHtml(
                            error.message ||
                            "Une erreur est survenue."
                        )}
                    </p>

                    <button
                        type="button"
                        class="cr-btn cr-btn-secondary"
                        id="crRetryList"
                    >
                        <i class="fa-solid fa-rotate-right"></i>
                        Réessayer
                    </button>

                </div>
            `;


            const retry =
                document.getElementById(
                    "crRetryList"
                );

            if (retry) {

                retry.addEventListener(
                    "click",
                    loadCandidatures
                );
            }
        }
    }


    /*
    |--------------------------------------------------------------------------
    | COMPTEUR LISTE
    |--------------------------------------------------------------------------
    */

    function updateListCount(count) {

        const element =
            document.getElementById(
                "crListCount"
            );

        if (!element) {
            return;
        }

        element.textContent =
            Number(count) || 0;
    }


    /*
    |--------------------------------------------------------------------------
    | ÉVÉNEMENTS DES LIGNES
    |--------------------------------------------------------------------------
    */

    function attachCandidatureEvents() {

        $all(
            ".cr-candidature-row"
        ).forEach(function (row) {

            /* Protection contre les doubles bindings */
            if (row.dataset.bound === "1") {
                return;
            }

            row.dataset.bound = "1";

            row.addEventListener("click", function () {

                const id = Number(
                    row.dataset.candidatureId
                );

                if (id <= 0) {
                    return;
                }

                if (typeof window.loadPage !== "function") {

                    console.error(
                        "La fonction loadPage() est introuvable."
                    );

                    return;
                }

                window.loadPage(
                    "candidature_detail",
                    true,
                    {
                        id_candidature: id
                    }
                );
            });
        });
    }


    /*
    |--------------------------------------------------------------------------
    | INITIALISATION
    |--------------------------------------------------------------------------
    */

    async function initCandidaturesRecruteurPage() {

        const page =
            getPage();

        if (!page) {
            return;
        }


        /*
        |--------------------------------------------------------------------------
        | Lecture des paramètres URL (id_offre / id_poste)
        |--------------------------------------------------------------------------
        */

        const urlOffreId = parseInt(
            getParamFromUrl("id_offre") || "0",
            10
        );

        const urlPosteId = parseInt(
            getParamFromUrl("id_poste") || "0",
            10
        );

        currentFilterFromUrl = urlOffreId > 0 || urlPosteId > 0;


        /*
        |--------------------------------------------------------------------------
        | Reset state
        |--------------------------------------------------------------------------
        */

        currentQuery = "";

        currentStatut = "";

        currentOffreId = urlOffreId > 0 ? urlOffreId : 0;

        currentPosteId = urlPosteId > 0 ? urlPosteId : 0;

        selectedCandidatureId = null;


        /*
        |--------------------------------------------------------------------------
        | Reset UI
        |--------------------------------------------------------------------------
        */

        const search =
            document.getElementById(
                "crSearchInput"
            );

        if (search) {
            search.value = "";
        }


        const statutSelect =
            document.getElementById(
                "crStatutFilter"
            );

        if (statutSelect) {
            statutSelect.value = "";
        }


        updateSearchClear();


        /*
        |--------------------------------------------------------------------------
        | Filtres
        |--------------------------------------------------------------------------
        */

        populateStatutFilter();

        setupStatsFilters();

        setupSearch();

        setupSelectFilters();


        /*
        |--------------------------------------------------------------------------
        | Offres
        |--------------------------------------------------------------------------
        */

        await loadOffresFilter();


        /*
        |--------------------------------------------------------------------------
        | Bouton "Retirer le filtre"
        |--------------------------------------------------------------------------
        */

        const clearFilterBtn = document.getElementById("crFilterClear");

        if (clearFilterBtn) {

            if (clearFilterBtn.dataset.bound !== "1") {

                clearFilterBtn.dataset.bound = "1";

                clearFilterBtn.addEventListener(
                    "click",
                    clearFilterFromUrl
                );
            }
        }


        /*
        |--------------------------------------------------------------------------
        | Statistiques + liste
        |--------------------------------------------------------------------------
        */

        await Promise.all([
            loadStats(),
            loadCandidatures()
        ]);


        updateActiveStatCard();


        initialized = true;
    }


    /*
    |--------------------------------------------------------------------------
    | EXPOSER L'INIT
    |--------------------------------------------------------------------------
    */

    window.initCandidaturesRecruteurPage =
        initCandidaturesRecruteurPage;


    /*
    |--------------------------------------------------------------------------
    | AUTO INIT
    |--------------------------------------------------------------------------
    */

    if (
        document.readyState ===
        "loading"
    ) {

        document.addEventListener(
            "DOMContentLoaded",
            initCandidaturesRecruteurPage,
            {
                once: true
            }
        );

    } else {

        initCandidaturesRecruteurPage();
    }

})();