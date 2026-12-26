"use strict";

(function () {

    /*
    |--------------------------------------------------------------------------
    | État
    |--------------------------------------------------------------------------
    */

    let page = null;

    let viewUrl = "";
    let messagesUrl = "";

    let currentFilter = "all";
    let currentSort = "recent";
    let currentQuery = "";

    let currentCandidatures = [];

    let searchTimer = null;
    let pollingTimer = null;

    let pendingActionCandidatureId = null;


    /*
    |--------------------------------------------------------------------------
    | Initialisation
    |--------------------------------------------------------------------------
    */

    function initCandidaturesPage() {

        page = document.getElementById("candidaturesPage");

        if (!page) {
            return;
        }

        viewUrl =
            page.dataset.viewUrl || "";

        messagesUrl =
            page.dataset.messagesUrl || "";

        currentFilter = "all";
        currentSort = "recent";
        currentQuery = "";

        currentCandidatures = [];

        bindEvents();

        loadStats();
        loadFilterCounts();
        loadCandidatures();

        startPolling();
    }


    /*
    |--------------------------------------------------------------------------
    | Utilitaires
    |--------------------------------------------------------------------------
    */

    function escapeHtml(value) {

        if (
            value === null ||
            value === undefined
        ) {
            return "";
        }

        return String(value)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");
    }


    function formatDate(dateString) {

        if (!dateString) {
            return "Date inconnue";
        }

        const date = new Date(
            String(dateString).replace(" ", "T")
        );

        if (Number.isNaN(date.getTime())) {
            return dateString;
        }

        return date.toLocaleDateString(
            "fr-FR",
            {
                day: "2-digit",
                month: "long",
                year: "numeric"
            }
        );
    }


    function getStatusClass(status) {

        switch (status) {

            case "en_attente":
                return "is-pending";

            case "consultee":
                return "is-consulted";

            case "en_etude":
                return "is-study";

            case "preselection":
                return "is-preselection";

            case "entretien":
                return "is-interview";

            case "test_technique":
                return "is-test";

            case "negociation":
                return "is-negotiation";

            case "acceptee":
                return "is-accepted";

            case "refusee":
                return "is-refused";

            case "retiree":
                return "is-withdrawn";

            default:
                return "";
        }
    }


    function getContractLabel(type) {

        const labels = {
            cdi: "CDI",
            cdd: "CDD",
            stage: "Stage",
            freelance: "Freelance",
            temps_partiel: "Temps partiel"
        };

        return labels[type] ||
            type ||
            "Non précisé";
    }


    function showToast(
        type,
        title,
        message
    ) {

        const toast =
            document.getElementById(
                "candidaturesToast"
            );

        if (!toast) {
            return;
        }

        const titleElement =
            document.getElementById(
                "candidaturesToastTitle"
            );

        const messageElement =
            document.getElementById(
                "candidaturesToastMessage"
            );

        const icon =
            toast.querySelector(
                ".ca-toast-icon i"
            );

        toast.classList.remove(
            "success",
            "error",
            "warning",
            "info"
        );

        toast.classList.add(
            type || "success"
        );

        if (titleElement) {

            titleElement.textContent =
                title || "Information";
        }

        if (messageElement) {

            messageElement.textContent =
                message || "";
        }

        if (icon) {

            icon.className =
                type === "error"
                    ? "fa-solid fa-circle-xmark"
                    : type === "warning"
                        ? "fa-solid fa-triangle-exclamation"
                        : "fa-solid fa-circle-check";
        }

        toast.hidden = false;

        clearTimeout(
            toast._hideTimer
        );

        toast._hideTimer =
            setTimeout(
                () => {
                    toast.hidden = true;
                },
                4000
            );
    }


    /*
    |--------------------------------------------------------------------------
    | Requête POST
    |--------------------------------------------------------------------------
    */

    async function postAction(payload) {

        const formData =
            new FormData();

        Object.entries(payload).forEach(
            ([key, value]) => {

                if (
                    value !== null &&
                    value !== undefined
                ) {

                    formData.append(
                        key,
                        String(value)
                    );
                }
            }
        );

        const response =
            await fetch(
                viewUrl,
                {
                    method: "POST",
                    body: formData,
                    credentials: "same-origin",
                    headers: {
                        "X-Requested-With":
                            "XMLHttpRequest"
                    }
                }
            );

        const text =
            await response.text();

        let result;

        try {

            result =
                JSON.parse(text);

        } catch (error) {

            console.error(
                "Réponse serveur invalide :",
                text
            );

            throw new Error(
                "La réponse du serveur est invalide."
            );
        }

        if (
            !response.ok ||
            result.success === false
        ) {

            throw new Error(
                result.message ||
                "Une erreur est survenue."
            );
        }

        return result;
    }


    /*
    |--------------------------------------------------------------------------
    | Événements
    |--------------------------------------------------------------------------
    */

    function bindEvents() {

        /*
        | Recherche
        */

        const search =
            document.getElementById(
                "candidaturesSearch"
            );

        if (search) {

            search.addEventListener(
                "input",
                function () {

                    currentQuery =
                        this.value.trim();

                    clearTimeout(
                        searchTimer
                    );

                    searchTimer =
                        setTimeout(
                            () => {
                                loadCandidatures();
                            },
                            350
                        );
                }
            );
        }


        /*
        | Tri
        */

        const sort =
            document.getElementById(
                "candidaturesSort"
            );

        if (sort) {

            sort.addEventListener(
                "change",
                function () {

                    currentSort =
                        this.value;

                    loadCandidatures();
                }
            );
        }


        /*
        | Filtres
        */

        const filters =
            document.getElementById(
                "candidaturesFilters"
            );

        if (filters) {

            filters.addEventListener(
                "click",
                function (event) {

                    const button =
                        event.target.closest(
                            ".ca-filter"
                        );

                    if (!button) {
                        return;
                    }

                    currentFilter =
                        button.dataset.filter ||
                        "all";

                    filters
                        .querySelectorAll(
                            ".ca-filter"
                        )
                        .forEach(
                            item => {

                                item.classList.remove(
                                    "active"
                                );
                            }
                        );

                    button.classList.add(
                        "active"
                    );

                    loadCandidatures();
                }
            );
        }


        /*
        | Clics sur la page
        */

        if (page) {

            page.addEventListener(
                "click",
                handlePageClick
            );
        }


        /*
        | Fermeture des modales
        */

        document.addEventListener(
            "click",
            function (event) {

                const closeButton =
                    event.target.closest(
                        "[data-close-modal]"
                    );

                if (closeButton) {
                    closeAllModals();
                }

                if (
                    event.target.classList.contains(
                        "ca-modal-overlay"
                    )
                ) {
                    closeAllModals();
                }
            }
        );


        /*
        | Confirmation retrait
        */

        const confirmWithdraw =
            document.getElementById(
                "confirmWithdrawCandidature"
            );

        if (confirmWithdraw) {

            confirmWithdraw.addEventListener(
                "click",
                confirmWithdrawAction
            );
        }


        /*
        | Confirmation archivage
        */

        const confirmArchive =
            document.getElementById(
                "confirmArchiveCandidature"
            );

        if (confirmArchive) {

            confirmArchive.addEventListener(
                "click",
                confirmArchiveAction
            );
        }


        /*
        | Fermeture toast
        */

        const toastClose =
            document.querySelector(
                ".ca-toast-close"
            );

        if (toastClose) {

            toastClose.addEventListener(
                "click",
                function () {

                    const toast =
                        document.getElementById(
                            "candidaturesToast"
                        );

                    if (toast) {
                        toast.hidden = true;
                    }
                }
            );
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Gestion des clics
    |--------------------------------------------------------------------------
    */

    function handlePageClick(event) {

        /*
        | Recharger
        */

        const reloadButton =
            event.target.closest(
                "[data-action='reload-candidatures']"
            );

        if (reloadButton) {

            loadCandidatures();
            loadStats();
            loadFilterCounts();

            return;
        }


        /*
        | Sélection d'une candidature
        |
        | Le détail est maintenant une page séparée.
        */

        const selectButton =
            event.target.closest(
                "[data-candidature-id]"
            );

        if (
            selectButton &&
            !selectButton.closest(
                ".ca-modal"
            )
        ) {

            const id =
                Number(
                    selectButton.dataset.candidatureId
                );

            if (id) {
                selectCandidature(id);
            }

            return;
        }


        /*
        | Retrait
        */

        const withdrawButton =
            event.target.closest(
                "[data-action='withdraw-candidature']"
            );

        if (withdrawButton) {

            const id =
                Number(
                    withdrawButton.dataset.idCandidature
                );

            if (id) {
                openWithdrawModal(id);
            }

            return;
        }


        /*
        | Archivage
        */

        const archiveButton =
            event.target.closest(
                "[data-action='archive-candidature']"
            );

        if (archiveButton) {

            const id =
                Number(
                    archiveButton.dataset.idCandidature
                );

            if (id) {
                openArchiveModal(id);
            }

            return;
        }


        /*
        | Restauration
        */

        const restoreButton =
            event.target.closest(
                "[data-action='restore-candidature']"
            );

        if (restoreButton) {

            const id =
                Number(
                    restoreButton.dataset.idCandidature
                );

            if (id) {
                restoreCandidature(id);
            }

            return;
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Navigation vers le détail
    |--------------------------------------------------------------------------
    */

    function selectCandidature(
        idCandidature
    ) {

        const id =
            Number(idCandidature);

        if (!id) {
            return;
        }

        if (
            typeof window.loadPage !==
            "function"
        ) {

            showToast(
                "error",
                "Navigation impossible",
                "Le système de navigation n'est pas disponible."
            );

            return;
        }

        window.loadPage(
            "detail_candidature",
            true,
            {
                id_candidature: id
            }
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Statistiques
    |--------------------------------------------------------------------------
    */

    async function loadStats() {

        try {

            const result =
                await postAction({
                    action: "get_stats"
                });

            const stats =
                result.stats || {};

            setText(
                "statTotal",
                stats.total || 0
            );

            setText(
                "statEnCours",
                stats.en_cours || 0
            );

            setText(
                "statAcceptees",
                stats.acceptees || 0
            );

            setText(
                "statRefusees",
                stats.refusees || 0
            );

        } catch (error) {

            console.error(
                "Erreur statistiques :",
                error
            );
        }
    }


    async function loadFilterCounts() {

        try {

            const result =
                await postAction({
                    action: "get_filter_counts"
                });

            const counts =
                result.counts || {};

            setText(
                "countAll",
                counts.all || 0
            );

            setText(
                "countEnCours",
                counts.en_cours || 0
            );

            setText(
                "countAcceptees",
                counts.acceptees || 0
            );

            setText(
                "countRefusees",
                counts.refusees || 0
            );

            setText(
                "countRetirees",
                counts.retirees || 0
            );

            setText(
                "countArchivees",
                counts.archivees || 0
            );

        } catch (error) {

            console.error(
                "Erreur compteurs :",
                error
            );
        }
    }


    function setText(id, value) {

        const element =
            document.getElementById(id);

        if (element) {
            element.textContent = value;
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Chargement des candidatures
    |--------------------------------------------------------------------------
    */

    async function loadCandidatures() {

        const list =
            document.getElementById(
                "candidaturesList"
            );

        if (!list) {
            return;
        }

        list.innerHTML = `
            <div class="ca-loading">

                <div class="ca-spinner"></div>

                <span>
                    Chargement des candidatures...
                </span>

            </div>
        `;

        try {

            const result =
                await postAction({
                    action: "get_candidatures",
                    search: currentQuery,
                    filter: currentFilter,
                    sort: currentSort
                });

            currentCandidatures =
                Array.isArray(
                    result.candidatures
                )
                    ? result.candidatures
                    : [];

            renderList();

        } catch (error) {

            console.error(
                "Erreur chargement candidatures :",
                error
            );

            list.innerHTML = `
                <div class="ca-error">

                    <div class="ca-error-icon">
                        <i class="fa-solid fa-circle-exclamation"></i>
                    </div>

                    <h3>
                        Impossible de charger les candidatures
                    </h3>

                    <p>
                        ${escapeHtml(error.message)}
                    </p>

                    <button
                        type="button"
                        class="ca-btn ca-btn-primary"
                        data-action="reload-candidatures"
                    >
                        Réessayer
                    </button>

                </div>
            `;
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Rendu de la liste
    |--------------------------------------------------------------------------
    */

    function renderList() {

        const list =
            document.getElementById(
                "candidaturesList"
            );

        const empty =
            document.getElementById(
                "candidaturesEmpty"
            );

        const count =
            document.getElementById(
                "candidaturesResultCount"
            );

        if (!list) {
            return;
        }


        /*
        | Aucune candidature
        */

        if (!currentCandidatures.length) {

            list.innerHTML = "";

            if (empty) {
                empty.hidden = false;
            }

            if (count) {
                count.textContent =
                    "0 candidature";
            }

            return;
        }


        /*
        | Candidatures trouvées
        */

        if (empty) {
            empty.hidden = true;
        }

        if (count) {

            count.textContent =
                currentCandidatures.length +
                (
                    currentCandidatures.length > 1
                        ? " candidatures"
                        : " candidature"
                );
        }

        list.innerHTML =
            currentCandidatures
                .map(renderCandidatureCard)
                .join("");
    }


    function renderCandidatureCard(c) {

        const statusClass =
            getStatusClass(c.statut);

        const logo =
            c.entreprise_logo
                ? `
                    <img
                        src="${escapeHtml(
                            c.entreprise_logo
                        )}"
                        alt=""
                    >
                `
                : `
                    <div class="ca-company-logo-placeholder">

                        <i class="fa-solid fa-building"></i>

                    </div>
                `;

        return `
            <article
                class="
                    ca-candidature-card
                    "
                data-candidature-id="${Number(
                    c.id_candidature
                )}"
            >

                <div class="ca-card-top">

                    <div class="ca-company-logo">

                        ${logo}

                    </div>


                    <div class="ca-card-main">

                        <h3>
                            ${escapeHtml(
                                c.titre ||
                                "Poste"
                            )}
                        </h3>

                        <div class="ca-company-name">

                            ${escapeHtml(
                                c.entreprise_nom ||
                                "Entreprise"
                            )}

                        </div>

                    </div>


                    <span
                        class="
                            ca-status
                            ${statusClass}
                        "
                    >
                        ${escapeHtml(
                            c.statut_label ||
                            c.statut ||
                            ""
                        )}
                    </span>

                </div>


                <div class="ca-card-info">

                    <span>

                        <i class="fa-solid fa-location-dot"></i>

                        ${escapeHtml(
                            c.lieu ||
                            "Lieu non précisé"
                        )}

                    </span>


                    <span>

                        <i class="fa-solid fa-file-contract"></i>

                        ${escapeHtml(
                            c.type_contrat_label ||
                            getContractLabel(
                                c.type_contrat
                            )
                        )}

                    </span>


                    <span>

                        <i class="fa-solid fa-layer-group"></i>

                        ${escapeHtml(
                            c.niveau_experience_label ||
                            "Non précisé"
                        )}

                    </span>

                </div>


                <div class="ca-card-bottom">

                    <span class="ca-date">

                        <i class="fa-regular fa-clock"></i>

                        ${escapeHtml(
                            c.temps_ecoule ||
                            formatDate(
                                c.date_candidature
                            )
                        )}

                    </span>


                    <div class="ca-progress">

                        <div class="ca-progress-track">

                            <div
                                class="ca-progress-bar"
                                style="width:${Number(
                                    c.progression || 0
                                )}%"
                            ></div>

                        </div>


                        <span>

                            ${Number(
                                c.progression || 0
                            )}%

                        </span>

                    </div>

                </div>

            </article>
        `;
    }


    /*
    |--------------------------------------------------------------------------
    | Retrait
    |--------------------------------------------------------------------------
    */

    function openWithdrawModal(
        idCandidature
    ) {

        pendingActionCandidatureId =
            Number(idCandidature);

        const modal =
            document.getElementById(
                "withdrawCandidatureModal"
            );

        if (modal) {
            modal.hidden = false;
        }
    }


    async function confirmWithdrawAction() {

        const id =
            pendingActionCandidatureId;

        if (!id) {
            return;
        }

        closeAllModals();

        try {

            await postAction({
                action: "withdraw_candidature",
                id_candidature: id
            });

            showToast(
                "success",
                "Candidature retirée",
                "Votre candidature a bien été retirée."
            );

            await loadStats();
            await loadFilterCounts();
            await loadCandidatures();

        } catch (error) {

            showToast(
                "error",
                "Erreur",
                error.message
            );
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Archivage
    |--------------------------------------------------------------------------
    */

    function openArchiveModal(
        idCandidature
    ) {

        pendingActionCandidatureId =
            Number(idCandidature);

        const modal =
            document.getElementById(
                "archiveCandidatureModal"
            );

        if (modal) {
            modal.hidden = false;
        }
    }


    async function confirmArchiveAction() {

        const id =
            pendingActionCandidatureId;

        if (!id) {
            return;
        }

        closeAllModals();

        try {

            await postAction({
                action: "archive_candidature",
                id_candidature: id
            });

            showToast(
                "success",
                "Candidature archivée",
                "La candidature a été archivée."
            );

            await loadStats();
            await loadFilterCounts();
            await loadCandidatures();

        } catch (error) {

            showToast(
                "error",
                "Erreur",
                error.message
            );
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Restaurer
    |--------------------------------------------------------------------------
    */

    async function restoreCandidature(
        idCandidature
    ) {

        const id =
            Number(idCandidature);

        if (!id) {
            return;
        }

        try {

            await postAction({
                action: "restore_candidature",
                id_candidature: id
            });

            showToast(
                "success",
                "Candidature restaurée",
                "La candidature a été restaurée."
            );

            await loadStats();
            await loadFilterCounts();
            await loadCandidatures();

        } catch (error) {

            showToast(
                "error",
                "Erreur",
                error.message
            );
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Modales
    |--------------------------------------------------------------------------
    */

    function closeAllModals() {

        document
            .querySelectorAll(
                ".ca-modal"
            )
            .forEach(
                modal => {
                    modal.hidden = true;
                }
            );

        pendingActionCandidatureId =
            null;
    }


    /*
    |--------------------------------------------------------------------------
    | Polling
    |--------------------------------------------------------------------------
    */

    function startPolling() {

        stopPolling();

        pollingTimer =
            setInterval(
                checkUpdates,
                30000
            );
    }


    function stopPolling() {

        if (pollingTimer) {

            clearInterval(
                pollingTimer
            );

            pollingTimer = null;
        }
    }


    async function checkUpdates() {

        try {

            const lastCheck =
                sessionStorage.getItem(
                    "candidaturesLastCheck"
                ) ||
                new Date()
                    .toISOString()
                    .slice(0, 19)
                    .replace("T", " ");

            const result =
                await postAction({
                    action: "check_updates",
                    depuis: lastCheck
                });


            /*
            | Si des candidatures ont changé,
            | on recharge uniquement la liste,
            | les statistiques et les compteurs.
            */

            if (
                Array.isArray(result.ids) &&
                result.ids.length
            ) {

                await loadStats();

                await loadFilterCounts();

                await loadCandidatures();
            }


            if (result.server_time) {

                sessionStorage.setItem(
                    "candidaturesLastCheck",
                    result.server_time
                );
            }

        } catch (error) {

            console.warn(
                "Polling candidatures :",
                error
            );
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Initialisation globale
    |--------------------------------------------------------------------------
    */

    window.initCandidaturesPage =
        initCandidaturesPage;


    /*
    |--------------------------------------------------------------------------
    | Lancement
    |--------------------------------------------------------------------------
    */

    initCandidaturesPage();

})();

