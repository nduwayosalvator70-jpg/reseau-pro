"use strict";

(function () {

    let initialized = false;
    let currentUsers = [];
    let currentViewedUser = null;

    let searchTimer = null;

    let confirmationCallback = null;


    /*
    |--------------------------------------------------------------------------
    | Initialisation
    |--------------------------------------------------------------------------
    */

    function initUtilisateursAdminPage() {

        const page = document.getElementById("adminUtilisateursPage");

        if (!page) {
            return;
        }

        if (initialized) {
            loadUsers();
            return;
        }
initialized = true;

/*
|--------------------------------------------------------------------------
| Garantir que le modal de confirmation est fermé au démarrage
|--------------------------------------------------------------------------
*/

closeConfirmation();

bindEvents();

loadUsers();
    }


    /*
    |--------------------------------------------------------------------------
    | Configuration
    |--------------------------------------------------------------------------
    */

    function getPage() {
        return document.getElementById("adminUtilisateursPage");
    }

    function getActionUrl() {

        const page = getPage();

        return page?.dataset.actionUrl ||
            `${window.BASE_URL}pages/admin/views/utilisateurs.php`;
    }

    function getCsrfToken() {

        const page = getPage();

        return page?.dataset.csrfToken || "";
    }


    /*
    |--------------------------------------------------------------------------
    | Events
    |--------------------------------------------------------------------------
    */

    function bindEvents() {

        const page = getPage();

        if (!page) {
            return;
        }


        /*
        | Ajouter
        */

        document
            .getElementById("users-add-btn")
            ?.addEventListener("click", () => {

                resetAddForm();

                openPanel("panel-add-user");
            });


        /*
        | Actualiser
        */

        document
            .getElementById("users-refresh-btn")
            ?.addEventListener("click", () => {

                loadUsers(true);
            });


        /*
        | Recherche
        */

        const search = document.getElementById("user-search");

        search?.addEventListener("input", () => {

            updateSearchClearButton();

            clearTimeout(searchTimer);

            searchTimer = setTimeout(() => {
                loadUsers();
            }, 350);

        });


        /*
        | Clear search
        */

        document
            .getElementById("user-search-clear")
            ?.addEventListener("click", () => {

                if (search) {
                    search.value = "";
                }

                updateSearchClearButton();

                loadUsers();
            });


        /*
        | Filtres
        */

        document
            .getElementById("filter-type")
            ?.addEventListener("change", loadUsers);

        document
            .getElementById("filter-statut")
            ?.addEventListener("change", loadUsers);


        /*
        | Reset filtres
        */

        document
            .getElementById("users-reset-filters")
            ?.addEventListener("click", resetFilters);


        /*
        | Formulaire ajout
        */

        document
            .getElementById("form-add-user")
            ?.addEventListener("submit", handleAdd);


        /*
        | Formulaire modification
        */

        document
            .getElementById("form-edit-user")
            ?.addEventListener("submit", handleEdit);


        /*
        | Fermeture panneaux
        */

        document
            .querySelectorAll("[data-close-panel]")
            .forEach(button => {

                button.addEventListener("click", closeAllPanels);

            });


        document
            .getElementById("panel-overlay")
            ?.addEventListener("click", closeAllPanels);


        /*
        | Toast
        */

        document
            .getElementById("users-toast-close")
            ?.addEventListener("click", hideToast);


        /*
        | Confirmation
        */

        document
            .getElementById("confirmation-cancel")
            ?.addEventListener("click", closeConfirmation);


        document
            .getElementById("confirmation-submit")
            ?.addEventListener("click", () => {

                if (typeof confirmationCallback === "function") {
                    confirmationCallback();
                }

                closeConfirmation();

            });


        document
            .querySelector("#users-confirmation-modal .users-confirmation-backdrop")
            ?.addEventListener("click", closeConfirmation);


        /*
        | Password toggles
        */

        document
            .querySelectorAll("[data-password-toggle]")
            .forEach(button => {

                button.addEventListener("click", () => {

                    const inputId =
                        button.dataset.passwordToggle;

                    const input =
                        document.getElementById(inputId);

                    if (!input) {
                        return;
                    }

                    if (input.type === "password") {

                        input.type = "text";

                        button.innerHTML =
                            '<i class="fa-solid fa-eye-slash"></i>';

                    } else {

                        input.type = "password";

                        button.innerHTML =
                            '<i class="fa-solid fa-eye"></i>';
                    }

                });

            });


        /*
        | Voir → Modifier
        */

        document
            .getElementById("view-edit-btn")
            ?.addEventListener("click", () => {

                if (!currentViewedUser) {
                    return;
                }

                closeAllPanels();

                fillEditForm(currentViewedUser);

                openPanel("panel-edit-user");

            });


        /*
        | Voir → Reset password
        */

        document
            .getElementById("view-reset-password-btn")
            ?.addEventListener("click", () => {

                if (!currentViewedUser) {
                    return;
                }

                confirmAction(
                    "Réinitialiser le mot de passe ?",
                    `Un nouveau mot de passe temporaire sera généré pour ${currentViewedUser.nom_complet}.`,
                    "warning",
                    () => resetPassword(currentViewedUser.id_utilisateur)
                );

            });


        /*
        | ESC
        */

        document.addEventListener("keydown", event => {

            if (event.key === "Escape") {

                closeAllPanels();
                closeConfirmation();

            }

        });

    }


    /*
    |--------------------------------------------------------------------------
    | Charger utilisateurs
    |--------------------------------------------------------------------------
    */

    async function loadUsers(showRefreshAnimation = false) {

        const page = getPage();

        if (!page) {
            return;
        }

        showLoading(true);

        const refreshButton =
            document.getElementById("users-refresh-btn");

        if (showRefreshAnimation && refreshButton) {

            refreshButton.classList.add("is-loading");

        }

        const formData = new FormData();

        formData.append("action", "lister");

        formData.append(
            "search",
            document.getElementById("user-search")?.value.trim() || ""
        );

        formData.append(
            "type_utilisateur",
            document.getElementById("filter-type")?.value || ""
        );

        formData.append(
            "statut_compte",
            document.getElementById("filter-statut")?.value || ""
        );

        try {

            const response = await fetch(
                getActionUrl(),
                {
                    method: "POST",
                    body: formData,
                    credentials: "same-origin",
                    headers: {
                        "X-Requested-With": "XMLHttpRequest"
                    }
                }
            );

            const data = await response.json();

            if (!response.ok || !data.success) {

                throw new Error(
                    data.message ||
                    "Impossible de charger les utilisateurs."
                );
            }

            currentUsers = Array.isArray(data.users)
                ? data.users
                : [];

            renderStats(data.stats || {});

            renderUsers(currentUsers);

        } catch (error) {

            console.error(error);

            showToast(
                "Erreur",
                error.message ||
                "Une erreur est survenue.",
                "error"
            );

        } finally {

            showLoading(false);

            if (refreshButton) {
                refreshButton.classList.remove("is-loading");
            }

        }

    }


    /*
    |--------------------------------------------------------------------------
    | Statistiques
    |--------------------------------------------------------------------------
    */

    function renderStats(stats) {

        setText("stat-total", stats.total ?? 0);
        setText("stat-actifs", stats.actifs ?? 0);
        setText("stat-bloques", stats.bloques ?? 0);
        setText("stat-attentes", stats.attentes ?? 0);

        setText("stat-admins", stats.admins ?? 0);
        setText("stat-recruteurs", stats.recruteurs ?? 0);
        setText("stat-candidats", stats.candidats ?? 0);

    }


    /*
    |--------------------------------------------------------------------------
    | Render users
    |--------------------------------------------------------------------------
    */

    function renderUsers(users) {

        const tbody =
            document.getElementById("users-table-body");

        const cards =
            document.getElementById("users-cards");

        if (!tbody || !cards) {
            return;
        }

        tbody.innerHTML = "";
        cards.innerHTML = "";


        if (!users.length) {

            document
                .getElementById("users-empty")
                ?.removeAttribute("hidden");

            return;
        }


        document
            .getElementById("users-empty")
            ?.setAttribute("hidden", "");


        users.forEach(user => {

            tbody.appendChild(
                createTableRow(user)
            );

            cards.appendChild(
                createMobileCard(user)
            );

        });

    }


    /*
    |--------------------------------------------------------------------------
    | Desktop row
    |--------------------------------------------------------------------------
    */

    function createTableRow(user) {

        const tr = document.createElement("tr");

        const isCurrent =
            Number(user.id_utilisateur) ===
            Number(getPage().dataset.currentUserId);


        tr.innerHTML = `

            <td>

                <div class="users-person">

                    <div class="users-avatar">
                        ${escapeHtml(user.initiales || "U")}
                    </div>

                    <div class="users-person-info">

                        <strong>
                            ${escapeHtml(user.nom_complet || "Utilisateur")}
                        </strong>

                        ${
                            isCurrent
                                ? `<span class="users-you-badge">Vous</span>`
                                : ""
                        }

                        <small>
                            ID #${escapeHtml(String(user.id_utilisateur))}
                        </small>

                    </div>

                </div>

            </td>


            <td>

                <div class="users-contact">

                    <span>
                        <i class="fa-solid fa-envelope"></i>
                        ${escapeHtml(user.email || "—")}
                    </span>

                    <span>
                        <i class="fa-solid fa-phone"></i>
                        ${escapeHtml(user.telephone || "Non renseigné")}
                    </span>

                </div>

            </td>


            <td>
                ${profileBadge(user.type_utilisateur)}
            </td>


            <td>
                ${statusBadge(user.statut_compte)}
            </td>


            <td>

                <span class="users-date">
                    ${formatDate(user.created_at)}
                </span>

            </td>


            <td>

                <div class="users-row-actions">

                    <button
                        type="button"
                        class="users-action-btn"
                        data-action="view"
                        data-id="${user.id_utilisateur}"
                        title="Voir"
                    >
                        <i class="fa-solid fa-eye"></i>
                    </button>


                    <button
                        type="button"
                        class="users-action-btn"
                        data-action="edit"
                        data-id="${user.id_utilisateur}"
                        title="Modifier"
                    >
                        <i class="fa-solid fa-pen"></i>
                    </button>


                    <button
                        type="button"
                        class="users-action-btn"
                        data-action="status"
                        data-id="${user.id_utilisateur}"
                        title="Changer le statut"
                    >
                        <i class="fa-solid fa-toggle-on"></i>
                    </button>


                    <button
                        type="button"
                        class="users-action-btn"
                        data-action="password"
                        data-id="${user.id_utilisateur}"
                        title="Réinitialiser le mot de passe"
                    >
                        <i class="fa-solid fa-key"></i>
                    </button>


                    <button
                        type="button"
                        class="users-action-btn danger"
                        data-action="delete"
                        data-id="${user.id_utilisateur}"
                        title="Supprimer"
                    >
                        <i class="fa-solid fa-trash"></i>
                    </button>

                </div>

            </td>
        `;


        attachRowActions(tr);

        return tr;
    }


    /*
    |--------------------------------------------------------------------------
    | Mobile card
    |--------------------------------------------------------------------------
    */

    function createMobileCard(user) {

        const article = document.createElement("article");

        article.className = "users-mobile-card";


        article.innerHTML = `

            <div class="users-mobile-card-header">

                <div class="users-person">

                    <div class="users-avatar">
                        ${escapeHtml(user.initiales || "U")}
                    </div>

                    <div class="users-person-info">

                        <strong>
                            ${escapeHtml(user.nom_complet || "Utilisateur")}
                        </strong>

                        <small>
                            ${escapeHtml(user.email || "—")}
                        </small>

                    </div>

                </div>

                ${statusBadge(user.statut_compte)}

            </div>


            <div class="users-mobile-info">

                <div>
                    <span>Profil</span>
                    ${profileBadge(user.type_utilisateur)}
                </div>

                <div>
                    <span>Téléphone</span>
                    <strong>
                        ${escapeHtml(user.telephone || "Non renseigné")}
                    </strong>
                </div>

                <div>
                    <span>Inscription</span>
                    <strong>
                        ${formatDate(user.created_at)}
                    </strong>
                </div>

            </div>


            <div class="users-mobile-actions">

                <button
                    type="button"
                    class="users-btn users-btn-small users-btn-light"
                    data-action="view"
                    data-id="${user.id_utilisateur}"
                >
                    <i class="fa-solid fa-eye"></i>
                    Voir
                </button>

                <button
                    type="button"
                    class="users-btn users-btn-small users-btn-light"
                    data-action="edit"
                    data-id="${user.id_utilisateur}"
                >
                    <i class="fa-solid fa-pen"></i>
                    Modifier
                </button>

                <button
                    type="button"
                    class="users-btn users-btn-small users-btn-light"
                    data-action="password"
                    data-id="${user.id_utilisateur}"
                >
                    <i class="fa-solid fa-key"></i>
                </button>

            </div>
        `;


        attachRowActions(article);

        return article;
    }


    /*
    |--------------------------------------------------------------------------
    | Actions des lignes
    |--------------------------------------------------------------------------
    */

    function attachRowActions(element) {

        element
            .querySelectorAll("[data-action]")
            .forEach(button => {

                button.addEventListener("click", () => {

                    const action =
                        button.dataset.action;

                    const id =
                        Number(button.dataset.id);

                    const user =
                        findUser(id);

                    if (!user) {
                        return;
                    }


                    if (action === "view") {
                        openViewUser(user);
                    }

                    if (action === "edit") {
                        openEditUser(user);
                    }

                    if (action === "status") {
                        askChangeStatus(user);
                    }

                    if (action === "password") {
                        askResetPassword(user);
                    }

                    if (action === "delete") {
                        askDeleteUser(user);
                    }

                });

            });

    }


    /*
    |--------------------------------------------------------------------------
    | Voir utilisateur
    |--------------------------------------------------------------------------
    */

    function openViewUser(user) {

        currentViewedUser = user;

        setText(
            "view-name",
            user.nom_complet || "Utilisateur"
        );

        setText(
            "view-email",
            user.email || "—"
        );

        setText(
            "view-id",
            "#" + user.id_utilisateur
        );

        setText(
            "view-type",
            profileLabel(user.type_utilisateur)
        );

        setText(
            "view-phone",
            user.telephone || "Non renseigné"
        );

        setText(
            "view-created",
            formatDate(user.created_at)
        );

        setText(
            "view-updated",
            formatDate(user.updated_at)
        );

        setText(
            "view-avatar",
            user.initiales || "U"
        );

        const status =
            document.getElementById("view-status");

        if (status) {
            status.innerHTML =
                statusBadge(user.statut_compte);
        }

        openPanel("panel-view-user");
    }


    /*
    |--------------------------------------------------------------------------
    | Modifier
    |--------------------------------------------------------------------------
    */

    function openEditUser(user) {

        fillEditForm(user);

        openPanel("panel-edit-user");

    }


    function fillEditForm(user) {

        setValue("edit-id", user.id_utilisateur);
        setValue("edit-prenom", user.prenom);
        setValue("edit-nom", user.nom);
        setValue("edit-email", user.email);
        setValue("edit-telephone", user.telephone || "");
        setValue("edit-type", user.type_utilisateur);
        setValue("edit-statut", user.statut_compte);

        setText(
            "edit-avatar",
            user.initiales || "U"
        );

        setText(
            "edit-user-name-preview",
            user.nom_complet || "Utilisateur"
        );

        setText(
            "edit-user-email-preview",
            user.email || "—"
        );

    }


    /*
    |--------------------------------------------------------------------------
    | Ajouter
    |--------------------------------------------------------------------------
    */

    async function handleAdd(event) {

        event.preventDefault();

        const form = event.currentTarget;

        const submit =
            form.querySelector('button[type="submit"]');

        setButtonLoading(submit, true);

        const formData =
            new FormData(form);

        formData.append("action", "ajouter");
        formData.append("csrf_token", getCsrfToken());


        try {

            const data =
                await sendForm(formData);

            showToast(
                "Utilisateur créé",
                data.message,
                "success"
            );

            form.reset();

            closeAllPanels();

            await loadUsers();

            /*
            | Afficher le mot de passe temporaire
            */

            if (data.temporary_password) {

                showTemporaryPassword(
                    data.temporary_password
                );

            }

        } catch (error) {

            showToast(
                "Impossible de créer le compte",
                error.message,
                "error"
            );

        } finally {

            setButtonLoading(submit, false);

        }

    }


    /*
    |--------------------------------------------------------------------------
    | Modifier
    |--------------------------------------------------------------------------
    */

    async function handleEdit(event) {

        event.preventDefault();

        const form = event.currentTarget;

        const submit =
            form.querySelector('button[type="submit"]');

        setButtonLoading(submit, true);

        const formData =
            new FormData(form);

        formData.append("action", "modifier");
        formData.append("csrf_token", getCsrfToken());


        try {

            const data =
                await sendForm(formData);

            showToast(
                "Modification enregistrée",
                data.message,
                "success"
            );

            closeAllPanels();

            await loadUsers();

        } catch (error) {

            showToast(
                "Modification impossible",
                error.message,
                "error"
            );

        } finally {

            setButtonLoading(submit, false);

        }

    }


    /*
    |--------------------------------------------------------------------------
    | Changer statut
    |--------------------------------------------------------------------------
    */

    function askChangeStatus(user) {

        if (
            Number(user.id_utilisateur) ===
            Number(getPage().dataset.currentUserId)
        ) {

            showToast(
                "Action impossible",
                "Vous ne pouvez pas bloquer votre propre compte.",
                "error"
            );

            return;
        }


        let nextStatus;

        if (user.statut_compte === "actif") {
            nextStatus = "bloque";
        } else {
            nextStatus = "actif";
        }


        confirmAction(
            nextStatus === "bloque"
                ? "Bloquer cet utilisateur ?"
                : "Activer cet utilisateur ?",

            nextStatus === "bloque"
                ? `Le compte de ${user.nom_complet} ne pourra plus être utilisé normalement.`
                : `Le compte de ${user.nom_complet} sera réactivé.`,

            nextStatus === "bloque"
                ? "danger"
                : "success",

            () => changeStatus(user.id_utilisateur, nextStatus)
        );

    }


    async function changeStatus(id, status) {

        const formData = new FormData();

        formData.append("action", "changer_statut");
        formData.append("id_utilisateur", id);
        formData.append("statut_compte", status);
        formData.append("csrf_token", getCsrfToken());


        try {

            const data =
                await sendForm(formData);

            showToast(
                "Statut mis à jour",
                data.message,
                "success"
            );

            await loadUsers();

        } catch (error) {

            showToast(
                "Action impossible",
                error.message,
                "error"
            );

        }

    }


    /*
    |--------------------------------------------------------------------------
    | Reset password
    |--------------------------------------------------------------------------
    */

    function askResetPassword(user) {

        confirmAction(
            "Réinitialiser le mot de passe ?",
            `Un nouveau mot de passe temporaire sera généré pour ${user.nom_complet}.`,
            "warning",
            () => resetPassword(user.id_utilisateur)
        );

    }


    async function resetPassword(id) {

        const formData = new FormData();

        formData.append(
            "action",
            "reinitialiser_mot_de_passe"
        );

        formData.append(
            "id_utilisateur",
            id
        );

        formData.append(
            "csrf_token",
            getCsrfToken()
        );


        try {

            const data =
                await sendForm(formData);

            showToast(
                "Mot de passe réinitialisé",
                data.message,
                "success"
            );

            if (data.temporary_password) {

                showTemporaryPassword(
                    data.temporary_password
                );

            }

        } catch (error) {

            showToast(
                "Réinitialisation impossible",
                error.message,
                "error"
            );

        }

    }


    /*
    |--------------------------------------------------------------------------
    | Supprimer
    |--------------------------------------------------------------------------
    */

    function askDeleteUser(user) {

        const currentId =
            Number(getPage().dataset.currentUserId);

        if (Number(user.id_utilisateur) === currentId) {

            showToast(
                "Action impossible",
                "Vous ne pouvez pas supprimer votre propre compte.",
                "error"
            );

            return;
        }


        confirmAction(
            "Supprimer définitivement ?",
            `Le compte de ${user.nom_complet} sera supprimé définitivement.`,
            "danger",
            () => deleteUser(user.id_utilisateur)
        );

    }


    async function deleteUser(id) {

        const formData = new FormData();

        formData.append(
            "action",
            "supprimer"
        );

        formData.append(
            "id_utilisateur",
            id
        );

        formData.append(
            "csrf_token",
            getCsrfToken()
        );


        try {

            const data =
                await sendForm(formData);

            showToast(
                "Utilisateur supprimé",
                data.message,
                "success"
            );

            await loadUsers();

        } catch (error) {

            showToast(
                "Suppression impossible",
                error.message,
                "error"
            );

        }

    }


    /*
    |--------------------------------------------------------------------------
    | Confirmation
    |--------------------------------------------------------------------------
    */

    function confirmAction(
        title,
        message,
        type,
        callback
    ) {

        const modal =
            document.getElementById(
                "users-confirmation-modal"
            );

        if (!modal) {
            return;
        }

        setText(
            "confirmation-title",
            title
        );

        setText(
            "confirmation-message",
            message
        );


        const icon =
            document.getElementById(
                "confirmation-icon"
            );

        const submit =
            document.getElementById(
                "confirmation-submit"
            );


        icon.className =
            "users-confirmation-icon " + type;

        submit.className =
            "users-btn " +
            (
                type === "danger"
                    ? "users-btn-danger"
                    : "users-btn-primary"
            );


        if (type === "success") {

            icon.innerHTML =
                '<i class="fa-solid fa-circle-check"></i>';

        } else if (type === "warning") {

            icon.innerHTML =
                '<i class="fa-solid fa-triangle-exclamation"></i>';

        } else {

            icon.innerHTML =
                '<i class="fa-solid fa-trash"></i>';

        }


        confirmationCallback = callback;

        modal.removeAttribute("hidden");

        document.body.classList.add(
            "users-modal-open"
        );

    }


    function closeConfirmation() {

        const modal =
            document.getElementById(
                "users-confirmation-modal"
            );

        if (!modal) {
            return;
        }

        modal.setAttribute(
            "hidden",
            ""
        );

        confirmationCallback = null;

        document.body.classList.remove(
            "users-modal-open"
        );

    }


    /*
    |--------------------------------------------------------------------------
    | Panels
    |--------------------------------------------------------------------------
    */

    function openPanel(id) {

        closeAllPanels(false);

        const panel =
            document.getElementById(id);

        const overlay =
            document.getElementById("panel-overlay");

        if (!panel || !overlay) {
            return;
        }

        overlay.removeAttribute("hidden");

        requestAnimationFrame(() => {

            overlay.classList.add("visible");

            panel.classList.add("open");

        });

        panel.setAttribute(
            "aria-hidden",
            "false"
        );

        document.body.classList.add(
            "users-panel-open"
        );

    }


    function closeAllPanels(removeBodyClass = true) {

        document
            .querySelectorAll(".users-side-panel")
            .forEach(panel => {

                panel.classList.remove("open");

                panel.setAttribute(
                    "aria-hidden",
                    "true"
                );

            });


        const overlay =
            document.getElementById(
                "panel-overlay"
            );

        if (overlay) {

            overlay.classList.remove(
                "visible"
            );

            setTimeout(() => {

                if (!overlay.classList.contains("visible")) {
                    overlay.setAttribute("hidden", "");
                }

            }, 250);

        }


        if (removeBodyClass) {

            document.body.classList.remove(
                "users-panel-open"
            );

        }

    }


    /*
    |--------------------------------------------------------------------------
    | Reset formulaire
    |--------------------------------------------------------------------------
    */

    function resetAddForm() {

        const form =
            document.getElementById(
                "form-add-user"
            );

        if (!form) {
            return;
        }

        form.reset();

        setValue(
            "add-type",
            "candidat"
        );

        setValue(
            "add-statut",
            "actif"
        );

    }


    /*
    |--------------------------------------------------------------------------
    | Reset filtres
    |--------------------------------------------------------------------------
    */

    function resetFilters() {

        const search =
            document.getElementById("user-search");

        if (search) {
            search.value = "";
        }

        setValue(
            "filter-type",
            ""
        );

        setValue(
            "filter-statut",
            ""
        );

        updateSearchClearButton();

        loadUsers();

    }


    /*
    |--------------------------------------------------------------------------
    | Temporary password
    |--------------------------------------------------------------------------
    */

    function showTemporaryPassword(password) {

        confirmAction(
            "Mot de passe temporaire",
            `Notez ce mot de passe avant de fermer cette fenêtre : ${password}`,
            "success",
            () => {}
        );

        const submit =
            document.getElementById(
                "confirmation-submit"
            );

        if (submit) {
            submit.textContent = "Fermer";
        }

    }


    /*
    |--------------------------------------------------------------------------
    | Toast
    |--------------------------------------------------------------------------
    */

    let toastTimer = null;

    function showToast(
        title,
        message,
        type = "success"
    ) {

        const toast =
            document.getElementById(
                "users-toast"
            );

        if (!toast) {
            return;
        }

        setText(
            "users-toast-title",
            title
        );

        setText(
            "users-toast-message",
            message
        );


        const icon =
            toast.querySelector(
                ".users-toast-icon"
            );

        if (icon) {

            icon.className =
                "users-toast-icon " + type;

            icon.innerHTML =
                type === "error"
                    ? '<i class="fa-solid fa-xmark"></i>'
                    : '<i class="fa-solid fa-check"></i>';

        }


        toast.classList.add("visible");

        clearTimeout(toastTimer);

        toastTimer =
            setTimeout(
                hideToast,
                4500
            );

    }


    function hideToast() {

        document
            .getElementById("users-toast")
            ?.classList.remove("visible");

    }


    /*
    |--------------------------------------------------------------------------
    | Loading
    |--------------------------------------------------------------------------
    */

    function showLoading(show) {

        const loading =
            document.getElementById(
                "users-loading"
            );

        const table =
            document.getElementById(
                "users-table"
            );

        const empty =
            document.getElementById(
                "users-empty"
            );


        if (show) {

            loading?.removeAttribute("hidden");

            table?.classList.add(
                "is-loading"
            );

            empty?.setAttribute(
                "hidden",
                ""
            );

        } else {

            loading?.setAttribute(
                "hidden",
                ""
            );

            table?.classList.remove(
                "is-loading"
            );

        }

    }


    /*
    |--------------------------------------------------------------------------
    | Fetch
    |--------------------------------------------------------------------------
    */

    async function sendForm(formData) {

        const response =
            await fetch(
                getActionUrl(),
                {
                    method: "POST",
                    body: formData,
                    credentials: "same-origin",
                    headers: {
                        "X-Requested-With": "XMLHttpRequest"
                    }
                }
            );


        let data;

        try {
            data = await response.json();
        } catch {
            throw new Error(
                "Réponse serveur invalide."
            );
        }


        if (!response.ok || !data.success) {

            throw new Error(
                data.message ||
                "Une erreur est survenue."
            );

        }

        return data;

    }


    /*
    |--------------------------------------------------------------------------
    | Helpers UI
    |--------------------------------------------------------------------------
    */

    function findUser(id) {

        return currentUsers.find(
            user =>
                Number(user.id_utilisateur) === Number(id)
        );

    }


    function setText(id, value) {

        const element =
            document.getElementById(id);

        if (element) {
            element.textContent =
                value ?? "";
        }

    }


    function setValue(id, value) {

        const element =
            document.getElementById(id);

        if (element) {
            element.value =
                value ?? "";
        }

    }


    function updateSearchClearButton() {

        const search =
            document.getElementById(
                "user-search"
            );

        const clear =
            document.getElementById(
                "user-search-clear"
            );

        if (!search || !clear) {
            return;
        }

        if (search.value.trim()) {
            clear.removeAttribute("hidden");
        } else {
            clear.setAttribute("hidden", "");
        }

    }


    function setButtonLoading(button, loading) {

        if (!button) {
            return;
        }

        if (loading) {

            button.dataset.originalHtml =
                button.innerHTML;

            button.disabled = true;

            button.innerHTML =
                '<i class="fa-solid fa-spinner fa-spin"></i> Traitement...';

        } else {

            button.disabled = false;

            button.innerHTML =
                button.dataset.originalHtml ||
                button.innerHTML;

        }

    }


    /*
    |--------------------------------------------------------------------------
    | Badges
    |--------------------------------------------------------------------------
    */

    function profileBadge(type) {

        return `
            <span class="users-profile-badge ${escapeHtml(type)}">
                <i class="fa-solid ${profileIcon(type)}"></i>
                ${escapeHtml(profileLabel(type))}
            </span>
        `;

    }


    function statusBadge(status) {

        return `
            <span class="users-status-badge ${escapeHtml(status)}">
                <span class="status-dot"></span>
                ${escapeHtml(statusLabel(status))}
            </span>
        `;

    }


    function profileIcon(type) {

        if (type === "admin") {
            return "fa-shield-halved";
        }

        if (type === "recruteur") {
            return "fa-building";
        }

        return "fa-user";
    }


    function profileLabel(type) {

        if (type === "admin") {
            return "Administrateur";
        }

        if (type === "recruteur") {
            return "Recruteur";
        }

        return "Candidat";
    }


    function statusLabel(status) {

        if (status === "actif") {
            return "Actif";
        }

        if (status === "bloque") {
            return "Bloqué";
        }

        return "En attente";
    }


    /*
    |--------------------------------------------------------------------------
    | Date
    |--------------------------------------------------------------------------
    */

    function formatDate(dateString) {

        if (!dateString) {
            return "—";
        }

        const date =
            new Date(
                String(dateString).replace(" ", "T")
            );

        if (Number.isNaN(date.getTime())) {
            return dateString;
        }

        return new Intl.DateTimeFormat(
            "fr-FR",
            {
                day: "2-digit",
                month: "short",
                year: "numeric"
            }
        ).format(date);

    }


    /*
    |--------------------------------------------------------------------------
    | Sécurité HTML
    |--------------------------------------------------------------------------
    */

    function escapeHtml(value) {

        return String(value ?? "")
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");

    }


    /*
    |--------------------------------------------------------------------------
    | Initialiseur global
    |--------------------------------------------------------------------------
    */

    window.initUtilisateursAdminPage =
        initUtilisateursAdminPage;

})();

