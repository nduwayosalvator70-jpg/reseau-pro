"use strict";

/* =========================================================
DEMANDES RECRUTEUR — ADMIN
Compatible avec chargement dynamique dans #mainContent
========================================================= */

(function () {


console.log("demandes_recruteur.js chargé");


/* =========================================================
   CONFIGURATION
   ========================================================= */

const BASE_URL =
    window.BASE_URL || "/reseau/";

const MODULE_URL =
    `${BASE_URL}pages/admin/views/demandes_recruteur.php`;


/* =========================================================
   INITIALISATION
   ========================================================= */

window.initDemandesRecruteurAdminPage = function () {

    const container =
        document.querySelector(".admin-demandes");


    if (!container) {

        console.warn(
            "Demandes recruteur : .admin-demandes introuvable."
        );

        return;
    }


    console.log(
        "initDemandesRecruteurAdminPage appelé"
    );


    /* =====================================================
       MODAL
       ===================================================== */

    const modal =
        document.getElementById("demandeModal");

    const closeModalButton =
        document.getElementById("closeDemandeModal");

    const backdrop =
        modal
            ? modal.querySelector(
                ".admin-modal-backdrop"
            )
            : null;


    /* =====================================================
       HELPERS
       ===================================================== */

    function normalize(value) {

        return value
            ? String(value).trim()
            : "";
    }


    function setText(selector, value) {

        const element =
            document.querySelector(selector);


        if (!element) {
            return;
        }


        const text =
            normalize(value);


        element.textContent =
            text !== ""
                ? text
                : "Non renseigné";
    }


    function escapeHtml(value) {

        const div =
            document.createElement("div");

        div.textContent =
            value == null
                ? ""
                : String(value);

        return div.innerHTML;
    }


    /* =====================================================
       URL
       ===================================================== */

    function resolveUrl(path) {

        path =
            normalize(path);


        if (!path) {
            return "";
        }


        if (
            path.startsWith("http://") ||
            path.startsWith("https://") ||
            path.startsWith("//")
        ) {
            return path;
        }


        if (path.startsWith("/")) {
            return path;
        }


        return `${BASE_URL}${path}`;
    }


    /* =====================================================
       MODAL DE CONFIRMATION PROFESSIONNEL
       ===================================================== */

    function showConfirmationModal(options = {}) {

        return new Promise(function (resolve) {

            /*
             * Supprimer un éventuel ancien modal
             */

            const oldModal =
                document.getElementById(
                    "adminConfirmationModal"
                );

            if (oldModal) {
                oldModal.remove();
            }


            const title =
                options.title ||
                "Confirmer l'action";

            const message =
                options.message ||
                "Voulez-vous vraiment continuer ?";

            const confirmText =
                options.confirmText ||
                "Confirmer";

            const cancelText =
                options.cancelText ||
                "Annuler";

            const type =
                options.type ||
                "warning";


            /*
             * Icône selon le type
             */

            let icon =
                "fa-circle-exclamation";

            if (type === "danger") {

                icon =
                    "fa-triangle-exclamation";

            } else if (type === "success") {

                icon =
                    "fa-circle-check";
            }


            /*
             * Création du modal
             */

            const confirmationModal =
                document.createElement("div");

            confirmationModal.id =
                "adminConfirmationModal";

            confirmationModal.className =
                "admin-confirmation-modal";


            confirmationModal.innerHTML = `
                <div class="admin-confirmation-backdrop"></div>

                <div
                    class="admin-confirmation-box"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="adminConfirmationTitle"
                >

                    <div class="admin-confirmation-icon ${escapeHtml(type)}">
                        <i class="fa-solid ${icon}"></i>
                    </div>

                    <div class="admin-confirmation-content">

                        <h3 id="adminConfirmationTitle">
                            ${escapeHtml(title)}
                        </h3>

                        <p>
                            ${escapeHtml(message)}
                        </p>

                    </div>

                    <div class="admin-confirmation-actions">

                        <button
                            type="button"
                            class="admin-confirmation-cancel"
                            id="adminConfirmationCancel"
                        >
                            ${escapeHtml(cancelText)}
                        </button>

                        <button
                            type="button"
                            class="admin-confirmation-confirm ${escapeHtml(type)}"
                            id="adminConfirmationConfirm"
                        >
                            <i class="fa-solid ${icon}"></i>
                            ${escapeHtml(confirmText)}
                        </button>

                    </div>

                </div>
            `;


            document.body.appendChild(
                confirmationModal
            );


            /*
             * Références
             */

            const cancelButton =
                confirmationModal.querySelector(
                    "#adminConfirmationCancel"
                );

            const confirmButton =
                confirmationModal.querySelector(
                    "#adminConfirmationConfirm"
                );

            const confirmationBackdrop =
                confirmationModal.querySelector(
                    ".admin-confirmation-backdrop"
                );


            let finished =
                false;


            /*
             * Terminer la confirmation
             */

            function finish(value) {

                if (finished) {
                    return;
                }

                finished = true;


                confirmationModal.classList.remove(
                    "is-open"
                );


                document.body.classList.remove(
                    "confirmation-modal-open"
                );


                setTimeout(
                    function () {

                        if (
                            confirmationModal &&
                            confirmationModal.parentNode
                        ) {

                            confirmationModal.remove();
                        }

                    },
                    180
                );


                resolve(value);
            }


            /*
             * Annuler
             */

            if (cancelButton) {

                cancelButton.addEventListener(
                    "click",
                    function (event) {

                        event.preventDefault();

                        finish(false);
                    }
                );
            }


            /*
             * Confirmer
             */

            if (confirmButton) {

                confirmButton.addEventListener(
                    "click",
                    function (event) {

                        event.preventDefault();

                        finish(true);
                    }
                );
            }


            /*
             * Cliquer sur l'arrière-plan
             */

            if (confirmationBackdrop) {

                confirmationBackdrop.addEventListener(
                    "click",
                    function () {

                        finish(false);
                    }
                );
            }


            /*
             * ESC
             */

            function escapeHandler(event) {

                if (
                    event.key === "Escape"
                ) {

                    finish(false);

                    document.removeEventListener(
                        "keydown",
                        escapeHandler
                    );
                }
            }


            document.addEventListener(
                "keydown",
                escapeHandler
            );


            /*
             * Ouverture
             */

            requestAnimationFrame(
                function () {

                    confirmationModal.classList.add(
                        "is-open"
                    );

                    document.body.classList.add(
                        "confirmation-modal-open"
                    );


                    /*
                     * Focus sur Annuler
                     */

                    if (cancelButton) {

                        setTimeout(
                            function () {

                                cancelButton.focus();

                            },
                            50
                        );
                    }
                }
            );

        });
    }


    /* =====================================================
       OUVRIR MODAL
       ===================================================== */

    function openModal(button) {

        if (!modal) {

            console.error(
                "#demandeModal introuvable."
            );

            return;
        }


        console.log(
            "Examiner détecté :",
            button.dataset
        );


        /* -------------------------------------------------
           DONNÉES
           ------------------------------------------------- */

        const id =
            normalize(
                button.dataset.id
            );

        const user =
            normalize(
                button.dataset.user
            );

        const userEmail =
            normalize(
                button.dataset.userEmail
            );

        const company =
            normalize(
                button.dataset.company
            );

        const sector =
            normalize(
                button.dataset.sector
            );

        const description =
            normalize(
                button.dataset.description
            );

        const email =
            normalize(
                button.dataset.email
            );

        const phone =
            normalize(
                button.dataset.phone
            );

        const site =
            normalize(
                button.dataset.site
            );

        const documentPath =
            normalize(
                button.dataset.document
            );

        const status =
            normalize(
                button.dataset.status
            );

        const comment =
            normalize(
                button.dataset.comment
            );


        /* -------------------------------------------------
           TITRE
           ------------------------------------------------- */

        setText(
            "#demandeModalTitle",
            company || "Demande recruteur"
        );


        /* -------------------------------------------------
           UTILISATEUR
           ------------------------------------------------- */

        setText(
            "#modalUserName",
            user
        );

        setText(
            "#modalUserEmail",
            userEmail
        );


        /* -------------------------------------------------
           ENTREPRISE
           ------------------------------------------------- */

        setText(
            "#modalCompany",
            company
        );

        setText(
            "#modalSector",
            sector
        );

        setText(
            "#modalEmail",
            email
        );

        setText(
            "#modalPhone",
            phone
        );


        /* -------------------------------------------------
           SITE WEB
           ------------------------------------------------- */

        const siteElement =
            document.querySelector(
                "#modalSite"
            );


        if (siteElement) {

            siteElement.innerHTML = "";


            if (site) {

                let siteUrl =
                    site;


                if (
                    !siteUrl.startsWith(
                        "http://"
                    ) &&
                    !siteUrl.startsWith(
                        "https://"
                    )
                ) {

                    siteUrl =
                        "https://" +
                        siteUrl;
                }


                const link =
                    document.createElement(
                        "a"
                    );


                link.href =
                    siteUrl;

                link.target =
                    "_blank";

                link.rel =
                    "noopener noreferrer";

                link.textContent =
                    site;


                siteElement.appendChild(
                    link
                );

            } else {

                siteElement.textContent =
                    "Non renseigné";
            }
        }


        /* -------------------------------------------------
           DESCRIPTION
           ------------------------------------------------- */

        setText(
            "#modalDescription",
            description
        );


        /* -------------------------------------------------
           DOCUMENT
           ------------------------------------------------- */

        const documentElement =
            document.querySelector(
                "#modalDocument"
            );


        if (documentElement) {

            documentElement.innerHTML =
                "";


            if (documentPath) {

                const url =
                    resolveUrl(
                        documentPath
                    );


                documentElement.href =
                    url;

                documentElement.target =
                    "_blank";

                documentElement.rel =
                    "noopener noreferrer";

                documentElement.style.display =
                    "inline-flex";

            } else {

                documentElement.removeAttribute(
                    "href"
                );

                documentElement.removeAttribute(
                    "target"
                );

                documentElement.style.display =
                    "none";
            }
        }


        /* -------------------------------------------------
           COMMENTAIRE ADMIN
           ------------------------------------------------- */

        const commentSection =
            document.querySelector(
                "#adminCommentSection"
            );

        const commentElement =
            document.querySelector(
                "#modalAdminComment"
            );


        if (
            commentSection &&
            commentElement
        ) {

            if (comment) {

                commentElement.textContent =
                    comment;

                commentSection.style.display =
                    "block";

            } else {

                commentElement.textContent =
                    "";

                commentSection.style.display =
                    "none";
            }
        }


        /* -------------------------------------------------
           IDS FORMULAIRES
           ------------------------------------------------- */

        const approveId =
            document.querySelector(
                "#approveDemandeId"
            );

        const rejectId =
            document.querySelector(
                "#rejectDemandeId"
            );


        if (approveId) {

            approveId.value =
                id;
        }


        if (rejectId) {

            rejectId.value =
                id;
        }


        /* -------------------------------------------------
           FORMULAIRE APPROBATION
           ------------------------------------------------- */

        const approveForm =
            document.querySelector(
                "#approveForm"
            );


        /* -------------------------------------------------
           BOUTON REJET
           ------------------------------------------------- */

        const rejectButton =
            document.querySelector(
                "#openRejectBox"
            );


        /* -------------------------------------------------
           FORMULAIRE REJET
           ------------------------------------------------- */

        const rejectForm =
            document.querySelector(
                "#rejectForm"
            );


        /*
         * Demande déjà traitée
         */

        if (
            status !== "en_attente"
        ) {

            if (approveForm) {

                approveForm.style.display =
                    "none";
            }


            if (rejectButton) {

                rejectButton.style.display =
                    "none";
            }

        } else {

            if (approveForm) {

                approveForm.style.display =
                    "";
            }


            if (rejectButton) {

                rejectButton.style.display =
                    "";
            }
        }


        /* -------------------------------------------------
           RESET REJET
           ------------------------------------------------- */

        if (rejectForm) {

            rejectForm.style.display =
                "none";
        }


        const commentInput =
            document.querySelector(
                "#adminComment"
            );


        if (commentInput) {

            commentInput.value =
                "";
        }


        if (rejectButton) {

            rejectButton.style.display =
                status === "en_attente"
                    ? ""
                    : "none";
        }


        /* -------------------------------------------------
           OUVRIR
           ------------------------------------------------- */

        modal.classList.add(
            "is-open"
        );

        modal.setAttribute(
            "aria-hidden",
            "false"
        );

        document.body.classList.add(
            "modal-open"
        );
    }


    /* =====================================================
       FERMER MODAL
       ===================================================== */

    function closeModal() {

        if (!modal) {
            return;
        }


        modal.classList.remove(
            "is-open"
        );

        modal.setAttribute(
            "aria-hidden",
            "true"
        );

        document.body.classList.remove(
            "modal-open"
        );


        const rejectForm =
            document.querySelector(
                "#rejectForm"
            );


        const commentInput =
            document.querySelector(
                "#adminComment"
            );


        if (rejectForm) {

            rejectForm.style.display =
                "none";
        }


        if (commentInput) {

            commentInput.value =
                "";
        }
    }


    /* =====================================================
       EXAMINER
       ===================================================== */

    container.addEventListener(
        "click",
        function (event) {

            const button =
                event.target.closest(
                    ".btn-view-demande"
                );


            if (!button) {
                return;
            }


            event.preventDefault();
            event.stopPropagation();


            console.log(
                "Bouton Examiner cliqué."
            );


            openModal(button);
        }
    );


    /* =====================================================
       FERMER AVEC X
       ===================================================== */

    if (closeModalButton) {

        closeModalButton.addEventListener(
            "click",
            function (event) {

                event.preventDefault();

                closeModal();
            }
        );
    }


    /* =====================================================
       FERMER AVEC BACKDROP
       ===================================================== */

    if (backdrop) {

        backdrop.addEventListener(
            "click",
            function () {

                closeModal();
            }
        );
    }


    /* =====================================================
       ESCAPE
       ===================================================== */

    if (
        !window.__demandesModalEscapeHandler
    ) {

        window.__demandesModalEscapeHandler =
            function (event) {

                if (
                    event.key !== "Escape"
                ) {
                    return;
                }


                const activeModal =
                    document.querySelector(
                        "#demandeModal.is-open"
                    );


                if (activeModal) {

                    closeModal();
                }
            };


        document.addEventListener(
            "keydown",
            window.__demandesModalEscapeHandler
        );
    }


    /* =====================================================
       REJET — OUVRIR
       ===================================================== */

    const openRejectBox =
        document.querySelector(
            "#openRejectBox"
        );


    const rejectForm =
        document.querySelector(
            "#rejectForm"
        );


    const cancelReject =
        document.querySelector(
            "#cancelReject"
        );


    if (openRejectBox) {

        openRejectBox.addEventListener(
            "click",
            function (event) {

                event.preventDefault();


                if (!rejectForm) {
                    return;
                }


                rejectForm.style.display =
                    "block";


                openRejectBox.style.display =
                    "none";


                const textarea =
                    document.querySelector(
                        "#adminComment"
                    );


                if (textarea) {

                    setTimeout(
                        function () {

                            textarea.focus();

                        },
                        50
                    );
                }
            }
        );
    }


    /* =====================================================
       REJET — ANNULER
       ===================================================== */

    if (cancelReject) {

        cancelReject.addEventListener(
            "click",
            function (event) {

                event.preventDefault();


                if (rejectForm) {

                    rejectForm.style.display =
                        "none";
                }


                if (openRejectBox) {

                    openRejectBox.style.display =
                        "";
                }


                const textarea =
                    document.querySelector(
                        "#adminComment"
                    );


                if (textarea) {

                    textarea.value =
                        "";
                }
            }
        );
    }


    /* =====================================================
       RECHERCHE + FILTRE
       ===================================================== */

    const searchInput =
        document.querySelector(
            "#searchDemandes"
        );


    const statusFilter =
        document.querySelector(
            "#statutFilter"
        );


    const cards =
        Array.from(
            container.querySelectorAll(
                ".demande-card"
            )
        );


    /* -----------------------------------------------------
       FILTRAGE
       ----------------------------------------------------- */

    function filterDemandes() {

        const search =
            normalize(
                searchInput
                    ? searchInput.value
                    : ""
            ).toLowerCase();


        const selectedStatus =
            normalize(
                statusFilter
                    ? statusFilter.value
                    : "toutes"
            );


        let visibleCount =
            0;


        cards.forEach(
            function (card) {

                const searchData =
                    normalize(
                        card.dataset.search
                    ).toLowerCase();


                const searchableText =
                    searchData ||
                    normalize(
                        card.textContent
                    ).toLowerCase();


                let cardStatus =
                    normalize(
                        card.dataset.statut ||
                        card.dataset.status ||
                        ""
                    );


                if (!cardStatus) {

                    const badge =
                        card.querySelector(
                            ".status-badge"
                        );


                    if (badge) {

                        if (
                            badge.classList.contains(
                                "en_attente"
                            )
                        ) {

                            cardStatus =
                                "en_attente";

                        } else if (
                            badge.classList.contains(
                                "approuvee"
                            )
                        ) {

                            cardStatus =
                                "approuvee";

                        } else if (
                            badge.classList.contains(
                                "rejetee"
                            )
                        ) {

                            cardStatus =
                                "rejetee";
                        }
                    }
                }


                const matchesSearch =
                    search === "" ||
                    searchableText.includes(
                        search
                    );


                const matchesStatus =
                    selectedStatus === "toutes" ||
                    selectedStatus === "" ||
                    cardStatus === selectedStatus;


                if (
                    matchesSearch &&
                    matchesStatus
                ) {

                    card.style.display =
                        "";

                    visibleCount++;

                } else {

                    card.style.display =
                        "none";
                }
            }
        );


        updateEmptyState(
            visibleCount
        );
    }


    /* =====================================================
       ÉTAT VIDE
       ===================================================== */

    function updateEmptyState(
        visibleCount
    ) {

        const list =
            container.querySelector(
                ".demandes-list"
            );


        if (!list) {
            return;
        }


        let empty =
            list.querySelector(
                ".demandes-empty-filter"
            );


        if (
            cards.length > 0 &&
            visibleCount === 0
        ) {

            if (!empty) {

                empty =
                    document.createElement(
                        "div"
                    );


                empty.className =
                    "demandes-empty-filter";


                empty.innerHTML = `
                    <div class="empty-icon">
                        <i class="fa-solid fa-magnifying-glass"></i>
                    </div>

                    <h3>
                        Aucune demande trouvée
                    </h3>

                    <p>
                        Aucune demande ne correspond
                        aux critères sélectionnés.
                    </p>
                `;


                list.appendChild(
                    empty
                );
            }


            empty.style.display =
                "block";

        } else if (empty) {

            empty.style.display =
                "none";
        }
    }


    /* =====================================================
       ÉCOUTEUR RECHERCHE
       ===================================================== */

    if (searchInput) {

        searchInput.addEventListener(
            "input",
            filterDemandes
        );
    }


    /* =====================================================
       ÉCOUTEUR STATUT
       ===================================================== */

    if (statusFilter) {

        statusFilter.addEventListener(
            "change",
            filterDemandes
        );
    }


    /* =====================================================
       CARTES STATISTIQUES
       ===================================================== */

    const statCards =
        container.querySelectorAll(
            ".demande-stat-card"
        );


    statCards.forEach(
        function (card) {

            card.addEventListener(
                "click",
                function () {

                    const status =
                        normalize(
                            card.dataset.statut
                        ) || "toutes";


                    if (statusFilter) {

                        statusFilter.value =
                            status;
                    }


                    statCards.forEach(
                        function (item) {

                            item.classList.remove(
                                "active"
                            );
                        }
                    );


                    card.classList.add(
                        "active"
                    );


                    filterDemandes();
                }
            );
        }
    );


    /* =====================================================
       NOTIFICATION
       ===================================================== */

    function showNotification(
        message,
        type = "success"
    ) {

        const old =
            container.querySelector(
                ".admin-alert.dynamic-alert"
            );


        if (old) {
            old.remove();
        }


        const alert =
            document.createElement(
                "div"
            );


        alert.className =
            `admin-alert ${type} dynamic-alert`;


        const icon =
            type === "success"
                ? "fa-circle-check"
                : "fa-circle-exclamation";


        alert.innerHTML = `
            <i class="fa-solid ${icon}"></i>
            <span>
                ${escapeHtml(message)}
            </span>
        `;


        const header =
            container.querySelector(
                ".demandes-page-header"
            );


        if (header) {

            header.insertAdjacentElement(
                "afterend",
                alert
            );

        } else {

            container.prepend(
                alert
            );
        }


        setTimeout(
            function () {

                if (
                    alert &&
                    alert.parentNode
                ) {

                    alert.remove();
                }

            },
            5000
        );
    }


    /* =====================================================
       RECHARGER LE MODULE
       ===================================================== */

    async function reloadModule() {

        const mainContent =
            document.getElementById(
                "mainContent"
            );


        if (!mainContent) {

            throw new Error(
                "#mainContent introuvable."
            );
        }


        try {

            const response =
                await fetch(
                    MODULE_URL,
                    {
                        method: "GET",

                        credentials:
                            "same-origin",

                        headers: {
                            "X-Requested-With":
                                "XMLHttpRequest"
                        },

                        cache:
                            "no-store"
                    }
                );


            if (!response.ok) {

                throw new Error(
                    `Erreur HTTP ${response.status}`
                );
            }


            const html =
                await response.text();


            const range =
                document.createRange();


            const fragment =
                range.createContextualFragment(
                    html
                );


            mainContent.innerHTML =
                "";


            mainContent.appendChild(
                fragment
            );


            if (
                typeof window
                    .initDemandesRecruteurAdminPage ===
                "function"
            ) {

                window
                    .initDemandesRecruteurAdminPage();
            }


        } catch (error) {

            console.error(
                "Erreur reloadModule :",
                error
            );


            throw error;
        }
    }


    /* =====================================================
       APPROBATION
       ===================================================== */

    const approveForm =
        document.querySelector(
            "#approveForm"
        );


    if (approveForm) {

        approveForm.addEventListener(
            "submit",
            async function (event) {

                /*
                 * BLOQUER LE POST CLASSIQUE
                 */

                event.preventDefault();
                event.stopPropagation();


                console.log(
                    "Approbation interceptée."
                );


                const idInput =
                    document.querySelector(
                        "#approveDemandeId"
                    );


                const id =
                    idInput
                        ? normalize(
                            idInput.value
                        )
                        : "";


                if (!id) {

                    showNotification(
                        "Identifiant de demande invalide.",
                        "error"
                    );

                    return;
                }


                /*
                 * =================================================
                 * NOUVELLE CONFIRMATION PROFESSIONNELLE
                 * =================================================
                 */

                const confirmed =
                    await showConfirmationModal({

                        title:
                            "Approuver cette demande ?",

                        message:
                            "Cette action va transformer l'utilisateur en recruteur et créer officiellement son entreprise. Voulez-vous continuer ?",

                        confirmText:
                            "Approuver la demande",

                        cancelText:
                            "Annuler",

                        type:
                            "success"
                    });


                if (!confirmed) {

                    return;
                }


                const button =
                    approveForm.querySelector(
                        ".btn-approve"
                    );


                /*
                 * Protection double clic.
                 */

                if (
                    button &&
                    button.disabled
                ) {

                    return;
                }


                let originalText =
                    "";


                if (button) {

                    originalText =
                        button.innerHTML;

                    button.disabled =
                        true;

                    button.innerHTML =
                        `
                        <i class="fa-solid fa-spinner fa-spin"></i>
                        Traitement...
                        `;
                }


                try {

                    const formData =
                        new FormData(
                            approveForm
                        );


                    const response =
                        await fetch(
                            MODULE_URL,
                            {
                                method: "POST",

                                body: formData,

                                credentials:
                                    "same-origin",

                                headers: {
                                    "X-Requested-With":
                                        "XMLHttpRequest"
                                },

                                cache:
                                    "no-store"
                            }
                        );


                    if (!response.ok) {

                        throw new Error(
                            `Erreur HTTP ${response.status}`
                        );
                    }


                    const html =
                        await response.text();


                    const temp =
                        document.createElement(
                            "div"
                        );


                    temp.innerHTML =
                        html;


                    const errorAlert =
                        temp.querySelector(
                            ".admin-alert.error"
                        );


                    if (errorAlert) {

                        throw new Error(
                            errorAlert
                                .textContent
                                .trim()
                        );
                    }


                    /*
                     * Fermer le modal.
                     */

                    closeModal();


                    /*
                     * Recharger la liste.
                     */

                    await reloadModule();


                    /*
                     * Afficher confirmation.
                     */

                    const newContainer =
                        document.querySelector(
                            ".admin-demandes"
                        );


                    if (newContainer) {

                        const success =
                            document.createElement(
                                "div"
                            );


                        success.className =
                            "admin-alert success dynamic-alert";


                        success.innerHTML = `
                            <i class="fa-solid fa-circle-check"></i>
                            <span>
                                La demande a été approuvée,
                                l'utilisateur est maintenant recruteur
                                et l'entreprise a été créée.
                            </span>
                        `;


                        const header =
                            newContainer.querySelector(
                                ".demandes-page-header"
                            );


                        if (header) {

                            header.insertAdjacentElement(
                                "afterend",
                                success
                            );
                        }


                        setTimeout(
                            function () {

                                if (
                                    success.parentNode
                                ) {

                                    success.remove();
                                }

                            },
                            5000
                        );
                    }


                } catch (error) {

                    console.error(
                        "Erreur approbation :",
                        error
                    );


                    showNotification(
                        error.message ||
                        "Impossible d'approuver la demande.",
                        "error"
                    );


                    if (button) {

                        button.disabled =
                            false;

                        button.innerHTML =
                            originalText;
                    }
                }
            }
        );
    }


    /* =====================================================
       REJET
       ===================================================== */

    if (rejectForm) {

        rejectForm.addEventListener(
            "submit",
            async function (event) {

                /*
                 * BLOQUER POST CLASSIQUE
                 */

                event.preventDefault();
                event.stopPropagation();


                console.log(
                    "Rejet intercepté."
                );


                const idInput =
                    document.querySelector(
                        "#rejectDemandeId"
                    );


                const textarea =
                    document.querySelector(
                        "#adminComment"
                    );


                const id =
                    idInput
                        ? normalize(
                            idInput.value
                        )
                        : "";


                const commentaire =
                    textarea
                        ? normalize(
                            textarea.value
                        )
                        : "";


                /*
                 * Validation ID.
                 */

                if (!id) {

                    showNotification(
                        "Identifiant de demande invalide.",
                        "error"
                    );

                    return;
                }


                /*
                 * Validation commentaire.
                 */

                if (!commentaire) {

                    showNotification(
                        "Veuillez indiquer la raison du rejet.",
                        "error"
                    );


                    if (textarea) {
                        textarea.focus();
                    }

                    return;
                }


                if (
                    commentaire.length < 3
                ) {

                    showNotification(
                        "La raison du rejet est trop courte.",
                        "error"
                    );


                    if (textarea) {
                        textarea.focus();
                    }

                    return;
                }


                const button =
                    rejectForm.querySelector(
                        ".btn-confirm-reject"
                    );


                if (
                    button &&
                    button.disabled
                ) {

                    return;
                }


                let originalText =
                    "";


                if (button) {

                    originalText =
                        button.innerHTML;

                    button.disabled =
                        true;

                    button.innerHTML =
                        `
                        <i class="fa-solid fa-spinner fa-spin"></i>
                        Traitement...
                        `;
                }


                try {

                    const formData =
                        new FormData(
                            rejectForm
                        );


                    const response =
                        await fetch(
                            MODULE_URL,
                            {
                                method: "POST",

                                body: formData,

                                credentials:
                                    "same-origin",

                                headers: {
                                    "X-Requested-With":
                                        "XMLHttpRequest"
                                },

                                cache:
                                    "no-store"
                            }
                        );


                    if (!response.ok) {

                        throw new Error(
                            `Erreur HTTP ${response.status}`
                        );
                    }


                    const html =
                        await response.text();


                    const temp =
                        document.createElement(
                            "div"
                        );


                    temp.innerHTML =
                        html;


                    const errorAlert =
                        temp.querySelector(
                            ".admin-alert.error"
                        );


                    if (errorAlert) {

                        throw new Error(
                            errorAlert
                                .textContent
                                .trim()
                        );
                    }


                    /*
                     * Fermer modal.
                     */

                    closeModal();


                    /*
                     * Recharger module.
                     */

                    await reloadModule();


                    /*
                     * Confirmation.
                     */

                    const newContainer =
                        document.querySelector(
                            ".admin-demandes"
                        );


                    if (newContainer) {

                        const success =
                            document.createElement(
                                "div"
                            );


                        success.className =
                            "admin-alert success dynamic-alert";


                        success.innerHTML = `
                            <i class="fa-solid fa-circle-check"></i>
                            <span>
                                La demande a été rejetée.
                            </span>
                        `;


                        const header =
                            newContainer.querySelector(
                                ".demandes-page-header"
                            );


                        if (header) {

                            header.insertAdjacentElement(
                                "afterend",
                                success
                            );
                        }


                        setTimeout(
                            function () {

                                if (
                                    success.parentNode
                                ) {

                                    success.remove();
                                }

                            },
                            5000
                        );
                    }


                } catch (error) {

                    console.error(
                        "Erreur rejet :",
                        error
                    );


                    showNotification(
                        error.message ||
                        "Impossible de rejeter la demande.",
                        "error"
                    );


                    if (button) {

                        button.disabled =
                            false;

                        button.innerHTML =
                            originalText;
                    }
                }
            }
        );
    }


    /* =====================================================
       FILTRAGE INITIAL
       ===================================================== */

    filterDemandes();


    /* =====================================================
       STYLE COMPLÉMENTAIRE
       ===================================================== */

    if (
        !document.getElementById(
            "demandes-modal-body-style"
        )
    ) {

        const style =
            document.createElement(
                "style"
            );


        style.id =
            "demandes-modal-body-style";


        style.textContent = `
            body.modal-open {
                overflow: hidden;
            }

            body.confirmation-modal-open {
                overflow: hidden;
            }

            .demandes-empty-filter {
                padding: 50px 20px;
                text-align: center;
                color: #64748b;
                width: 100%;
                box-sizing: border-box;
            }

            .demandes-empty-filter .empty-icon {
                width: 60px;
                height: 60px;
                margin: 0 auto 15px;
                display: flex;
                align-items: center;
                justify-content: center;
                border-radius: 50%;
                background: #f1f5f9;
                color: #64748b;
                font-size: 22px;
            }

            .demandes-empty-filter h3 {
                margin: 0 0 7px;
                color: #334155;
                font-size: 17px;
            }

            .demandes-empty-filter p {
                margin: 0;
                font-size: 13px;
            }

            .admin-alert.dynamic-alert {
                display: flex;
                align-items: center;
                gap: 10px;
            }
        `;


        document.head.appendChild(
            style
        );
    }


    console.log(
        "Demandes recruteur : initialisation terminée."
    );
};

/* =========================================================
   CSS DU MODAL DE CONFIRMATION
   ========================================================= */

if (!document.getElementById("admin-confirmation-modal-style")) {
    const style = document.createElement("style");
    style.id = "admin-confirmation-modal-style";

    style.textContent = `
        .admin-confirmation-modal {
            position: fixed !important;
            inset: 0 !important;
            z-index: 999999 !important;

            display: flex !important;
            align-items: center !important;
            justify-content: center !important;

            padding: 20px !important;
            box-sizing: border-box !important;

            opacity: 0;
            visibility: hidden;
            pointer-events: none;

            transition:
                opacity 0.2s ease,
                visibility 0.2s ease;
        }

        .admin-confirmation-modal.is-open {
            opacity: 1 !important;
            visibility: visible !important;
            pointer-events: auto !important;
        }

        .admin-confirmation-backdrop {
            position: absolute !important;
            inset: 0 !important;

            background: rgba(15, 23, 42, 0.65) !important;

            backdrop-filter: blur(5px);
            -webkit-backdrop-filter: blur(5px);
        }

        .admin-confirmation-box {
            position: relative !important;
            z-index: 2 !important;

            width: 100% !important;
            max-width: 460px !important;

            padding: 30px !important;
            box-sizing: border-box !important;

            background: #ffffff !important;

            border-radius: 18px !important;

            box-shadow:
                0 25px 70px rgba(15, 23, 42, 0.28),
                0 10px 30px rgba(15, 23, 42, 0.15) !important;

            text-align: center !important;

            transform: translateY(15px) scale(0.96);
            opacity: 0;

            transition:
                transform 0.22s ease,
                opacity 0.22s ease;
        }

        .admin-confirmation-modal.is-open
        .admin-confirmation-box {
            transform: translateY(0) scale(1) !important;
            opacity: 1 !important;
        }

        /* Icône */
        .admin-confirmation-icon {
            width: 64px !important;
            height: 64px !important;

            margin: 0 auto 18px !important;

            display: flex !important;
            align-items: center !important;
            justify-content: center !important;

            border-radius: 50% !important;

            font-size: 25px !important;
        }

        .admin-confirmation-icon.success {
            background: #dcfce7 !important;
            color: #16a34a !important;
        }

        .admin-confirmation-icon.warning {
            background: #fef3c7 !important;
            color: #d97706 !important;
        }

        .admin-confirmation-icon.danger {
            background: #fee2e2 !important;
            color: #dc2626 !important;
        }

        /* Contenu */
        .admin-confirmation-content h3 {
            margin: 0 0 10px !important;

            color: #0f172a !important;

            font-family: inherit !important;
            font-size: 21px !important;
            font-weight: 700 !important;

            line-height: 1.35 !important;
        }

        .admin-confirmation-content p {
            margin: 0 auto !important;

            max-width: 380px !important;

            color: #64748b !important;

            font-family: inherit !important;
            font-size: 14px !important;

            line-height: 1.65 !important;
        }

        /* Boutons */
        .admin-confirmation-actions {
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;

            gap: 10px !important;

            margin-top: 25px !important;
        }

        .admin-confirmation-cancel,
        .admin-confirmation-confirm {
            min-height: 44px !important;

            padding: 0 18px !important;

            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;

            gap: 8px !important;

            border-radius: 10px !important;

            font-family: inherit !important;
            font-size: 13px !important;
            font-weight: 700 !important;

            cursor: pointer !important;

            transition:
                background 0.2s ease,
                border-color 0.2s ease,
                color 0.2s ease,
                transform 0.15s ease,
                box-shadow 0.2s ease !important;
        }

        /* Annuler */
        .admin-confirmation-cancel {
            background: #ffffff !important;
            border: 1px solid #dbe2ea !important;

            color: #475569 !important;
        }

        .admin-confirmation-cancel:hover {
            background: #f8fafc !important;
            border-color: #cbd5e1 !important;

            transform: translateY(-1px);
        }

        /* Approuver */
        .admin-confirmation-confirm.success {
            background: #16a34a !important;
            border: 1px solid #16a34a !important;

            color: #ffffff !important;
        }

        .admin-confirmation-confirm.success:hover {
            background: #15803d !important;
            border-color: #15803d !important;

            box-shadow:
                0 7px 18px rgba(22, 163, 74, 0.25) !important;

            transform: translateY(-1px);
        }

        /* Warning */
        .admin-confirmation-confirm.warning {
            background: #d97706 !important;
            border: 1px solid #d97706 !important;

            color: #ffffff !important;
        }

        /* Danger */
        .admin-confirmation-confirm.danger {
            background: #dc2626 !important;
            border: 1px solid #dc2626 !important;

            color: #ffffff !important;
        }

        /* Focus clavier */
        .admin-confirmation-cancel:focus-visible,
        .admin-confirmation-confirm:focus-visible {
            outline: 3px solid rgba(37, 99, 235, 0.20) !important;
            outline-offset: 2px !important;
        }

        /* Empêcher le scroll derrière le modal */
        body.confirmation-modal-open {
            overflow: hidden !important;
        }

        /* Mobile */
        @media (max-width: 480px) {

            .admin-confirmation-modal {
                padding: 15px !important;
            }

            .admin-confirmation-box {
                max-width: 100% !important;
                padding: 25px 20px !important;

                border-radius: 16px !important;
            }

            .admin-confirmation-icon {
                width: 55px !important;
                height: 55px !important;

                font-size: 22px !important;
            }

            .admin-confirmation-content h3 {
                font-size: 18px !important;
            }

            .admin-confirmation-content p {
                font-size: 13px !important;
            }

            .admin-confirmation-actions {
                flex-direction: column-reverse !important;
                align-items: stretch !important;
            }

            .admin-confirmation-cancel,
            .admin-confirmation-confirm {
                width: 100% !important;
            }
        }
    `;

    document.head.appendChild(style);
}
})();
