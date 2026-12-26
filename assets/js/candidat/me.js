(function () {
    "use strict";

    const mePage = document.getElementById("mePage");
    if (!mePage) return;

    const VIEW_URL = mePage.getAttribute("data-view-url") || "views/me.php";

    /* ================================================================
       OUVERTURE / FERMETURE DES MODALS
       ================================================================ */

    function openModal(id) {
        const modal = document.getElementById(id);
        if (modal) modal.classList.add("is-open");
    }

    function closeModal(modal) {
        if (modal) modal.classList.remove("is-open");
    }

    function closeAllModals() {
        document.querySelectorAll(".modal.is-open").forEach(closeModal);
    }

    mePage.addEventListener("click", function (e) {
        const openBtn = e.target.closest(".openModal");
        if (openBtn) {
            openModal(openBtn.getAttribute("data-modal"));
            return;
        }

        const closeBtn = e.target.closest(".closeModal");
        if (closeBtn) {
            closeModal(closeBtn.closest(".modal"));
            return;
        }

        // Clic en dehors du contenu du modal = fermeture
        if (e.target.classList.contains("modal")) {
            closeModal(e.target);
        }
    });

    document.addEventListener("keydown", function (e) {
        if (e.key === "Escape") {
            closeAllModals();
        }
    });

    /* ================================================================
       PRÉVISUALISATION AVATAR / COUVERTURE
       ================================================================ */

    const avatarInput = document.getElementById("avatarInput");
    const avatarPreview = document.getElementById("avatarPreview");

    if (avatarInput && avatarPreview) {
        avatarInput.addEventListener("change", function () {
            const file = this.files[0];
            if (!file) return;
            const reader = new FileReader();
            reader.onload = (e) => { avatarPreview.src = e.target.result; };
            reader.readAsDataURL(file);
        });
    }

    const coverInput = document.getElementById("coverInput");
    const coverPreview = document.getElementById("coverPreview");

    if (coverInput && coverPreview) {
        coverInput.addEventListener("change", function () {
            const file = this.files[0];
            if (!file) return;
            const reader = new FileReader();
            reader.onload = (e) => { coverPreview.src = e.target.result; };
            reader.readAsDataURL(file);
        });
    }

    /* ================================================================
       PRÉ-REMPLISSAGE MODAL EXPÉRIENCE (ajout / édition)
       ================================================================ */

    const btnAddExperience = document.getElementById("btnAddExperience");
    const experienceForm = document.getElementById("experienceForm");
    const experienceModalTitle = document.getElementById("experienceModalTitle");
    const experienceAction = document.getElementById("experienceAction");
    const experienceId = document.getElementById("experienceId");
    const experiencePoste = document.getElementById("experiencePoste");
    const experienceEntreprise = document.getElementById("experienceEntreprise");
    const experienceDescription = document.getElementById("experienceDescription");
    const experienceDebut = document.getElementById("experienceDebut");
    const experienceFin = document.getElementById("experienceFin");
    const experienceActuel = document.getElementById("experienceActuel");

    function resetExperienceForm() {
        experienceForm.reset();
        experienceAction.value = "add_experience";
        experienceId.value = "";
        experienceModalTitle.textContent = "Ajouter une expérience";
    }

    if (btnAddExperience) {
        btnAddExperience.addEventListener("click", function () {
            resetExperienceForm();
            openModal("experienceModal");
        });
    }

    mePage.addEventListener("click", function (e) {
        const editBtn = e.target.closest(".btn-edit-experience");
        if (!editBtn) return;

        experienceAction.value = "update_experience";
        experienceId.value = editBtn.getAttribute("data-id");
        experiencePoste.value = editBtn.getAttribute("data-poste") || "";
        experienceEntreprise.value = editBtn.getAttribute("data-entreprise") || "";
        experienceDescription.value = editBtn.getAttribute("data-description") || "";
        experienceDebut.value = editBtn.getAttribute("data-debut") || "";
        experienceFin.value = editBtn.getAttribute("data-fin") || "";
        experienceActuel.checked = editBtn.getAttribute("data-actuel") === "1";

        experienceModalTitle.textContent = "Modifier l'expérience";
        openModal("experienceModal");
    });

    /* ================================================================
       PRÉ-REMPLISSAGE MODAL FORMATION (ajout / édition)
       ================================================================ */

    const btnAddFormation = document.getElementById("btnAddFormation");
    const formationForm = document.getElementById("formationForm");
    const formationModalTitle = document.getElementById("formationModalTitle");
    const formationAction = document.getElementById("formationAction");
    const formationId = document.getElementById("formationId");
    const formationUniversite = document.getElementById("formationUniversite");
    const formationFiliere = document.getElementById("formationFiliere");
    const formationNiveau = document.getElementById("formationNiveau");
    const formationDiplome = document.getElementById("formationDiplome");
    const formationDebut = document.getElementById("formationDebut");
    const formationFin = document.getElementById("formationFin");
    const formationEnCours = document.getElementById("formationEnCours");

    function resetFormationForm() {
        formationForm.reset();
        formationAction.value = "add_formation";
        formationId.value = "";
        formationModalTitle.textContent = "Ajouter une formation";
    }

    if (btnAddFormation) {
        btnAddFormation.addEventListener("click", function () {
            resetFormationForm();
            openModal("formationModal");
        });
    }

    mePage.addEventListener("click", function (e) {
        const editBtn = e.target.closest(".btn-edit-formation");
        if (!editBtn) return;

        formationAction.value = "update_formation";
        formationId.value = editBtn.getAttribute("data-id");
        formationUniversite.value = editBtn.getAttribute("data-universite") || "";
        formationFiliere.value = editBtn.getAttribute("data-filiere") || "";
        formationNiveau.value = editBtn.getAttribute("data-niveau") || "licence";
        formationDiplome.value = editBtn.getAttribute("data-diplome") || "";
        formationDebut.value = editBtn.getAttribute("data-debut") || "";
        formationFin.value = editBtn.getAttribute("data-fin") || "";
        formationEnCours.checked = editBtn.getAttribute("data-encours") === "1";

        formationModalTitle.textContent = "Modifier la formation";
        openModal("formationModal");
    });

    /* ================================================================
       SUPPRESSION AVEC CONFIRMATION
       ================================================================ */

    mePage.addEventListener("click", function (e) {
        const deleteBtn = e.target.closest(".btn-delete");
        if (!deleteBtn) return;

        const confirmMsg = deleteBtn.getAttribute("data-confirm") || "Confirmer la suppression ?";
        if (!window.confirm(confirmMsg)) return;

        const formData = new FormData();
        formData.append("action", deleteBtn.getAttribute("data-action"));
        formData.append("id", deleteBtn.getAttribute("data-id"));

        deleteBtn.disabled = true;

        submitToServer(formData)
            .then((result) => {
                showAlert(result.success ? "success" : "error", result.message);
                if (result.success) {
                    reloadView();
                } else {
                    deleteBtn.disabled = false;
                }
            })
            .catch(() => {
                showAlert("error", "Une erreur réseau est survenue.");
                deleteBtn.disabled = false;
            });
    });

    /* ================================================================
       SOUMISSION DES FORMULAIRES (fetch)
       ================================================================ */

    mePage.addEventListener("submit", function (e) {
        const form = e.target.closest(".ajax-form");
        if (!form) return;

        e.preventDefault();

        const submitBtn = form.querySelector('button[type="submit"]');
        const originalText = submitBtn ? submitBtn.innerHTML : "";

        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Enregistrement...';
        }

        const formData = new FormData(form);

        submitToServer(formData)
            .then((result) => {
                showAlert(result.success ? "success" : "error", result.message);

                if (result.success) {
                    closeAllModals();
                    reloadView();
                } else if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = originalText;
                }
            })
            .catch(() => {
                showAlert("error", "Une erreur réseau est survenue.");
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = originalText;
                }
            });
    });

    /* ================================================================
       APPEL SERVEUR
       ================================================================ */

    function submitToServer(formData) {
        return fetch(VIEW_URL, {
            method: "POST",
            headers: { "X-Requested-With": "XMLHttpRequest" },
            body: formData,
        }).then((response) => {
            if (!response.ok) {
                throw new Error("HTTP " + response.status);
            }
            return response.json();
        });
    }

    /* ================================================================
       RECHARGEMENT DE LA VUE APRÈS SUCCÈS
       ================================================================ */

    function reloadView() {
        fetch(VIEW_URL, {
            method: "GET",
            headers: { "X-Requested-With": "XMLHttpRequest-view" },
        })
            .then((response) => response.text())
            .then((html) => {
                const parent = mePage.parentNode;
                const temp = document.createElement("div");
                temp.innerHTML = html;

                const newContent = temp.querySelector("#mePage");
                if (newContent && parent) {
                    parent.replaceChild(newContent, mePage);
                    // Ré-exécuter le script inline chargé (me.js est en <script src>, s'exécute automatiquement)
                }
            })
            .catch(() => {
                // En cas d'échec du rechargement ciblé, on recharge la page entière en dernier recours
                window.location.reload();
            });
    }

    /* ================================================================
       MESSAGES DE SUCCÈS / ERREUR
       ================================================================ */

    function showAlert(type, message) {
        const wrap = document.getElementById("meAlertWrap");
        if (!wrap) return;

        wrap.innerHTML = `
            <div class="me-alert ${type}">
                <i class="fa-solid ${type === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation'}"></i>
                <span>${escapeHtml(message)}</span>
            </div>
        `;

        setTimeout(() => {
            const alertEl = wrap.querySelector(".me-alert");
            if (alertEl) alertEl.classList.add("fade-out");
        }, 3000);
    }

    function escapeHtml(value) {
        if (value === null || value === undefined) return "";
        return String(value)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;");
    }

    /* ================================================================
       ANIMATION D'ENTRÉE DES CARTES
       ================================================================ */

    mePage.querySelectorAll(".me-card, .hero-profile").forEach((el, i) => {
        el.style.animationDelay = (i * 0.06) + "s";
        el.classList.add("me-fade-in");
    });

})();