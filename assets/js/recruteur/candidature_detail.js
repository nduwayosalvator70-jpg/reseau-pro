"use strict";

(function () {

    let initialized = false;


    /*
    |--------------------------------------------------------------------------
    | Helpers
    |--------------------------------------------------------------------------
    */

    function getPage() {
        return document.getElementById("candidatureDetailPage");
    }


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


    function safeText(value, fallback = "—") {
        if (
            value === null ||
            value === undefined ||
            String(value).trim() === ""
        ) {
            return fallback;
        }

        return escapeHtml(value);
    }


    async function postAction(actionUrl, action, data = {}) {

        const formData = new FormData();

        formData.append("action", action);

        Object.entries(data).forEach(([key, value]) => {
            if (value !== undefined && value !== null) {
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
            throw new Error("La réponse du serveur est invalide.");
        }

        if (!response.ok || !result.success) {
            throw new Error(
                result.message || "Une erreur est survenue."
            );
        }

        return result;
    }


    function showElement(element) {
        if (element) {
            element.style.display = "";
        }
    }


    function hideElement(element) {
        if (element) {
            element.style.display = "none";
        }
    }


    function getInitials(prenom, nom) {

        const p = String(prenom || "").trim().charAt(0);
        const n = String(nom || "").trim().charAt(0);

        return (p + n).toUpperCase() || "CA";
    }


    function statutLabel(statut) {

        const labels = {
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

        return labels[statut] || statut || "Inconnu";
    }


    function statutClass(statut) {

        const classes = {
            en_attente: "pending",
            consultee: "consulted",
            en_etude: "study",
            preselection: "preselection",
            entretien: "interview",
            test_technique: "test",
            negociation: "negotiation",
            acceptee: "accepted",
            refusee: "refused",
            retiree: "withdrawn"
        };

        return classes[statut] || "default";
    }


    /*
    |--------------------------------------------------------------------------
    | Toasts
    |--------------------------------------------------------------------------
    */

    function showToast(message, type = "success") {

        const container = document.getElementById("crdToastContainer");

        if (!container) {
            return;
        }

        const toast = document.createElement("div");

        toast.className = "crd-toast crd-toast-" + type;

        const icon = type === "success"
            ? "✓"
            : type === "error"
                ? "✕"
                : "⚠";

        toast.innerHTML = `
            <span class="crd-toast-icon">${icon}</span>
            <span>${escapeHtml(message)}</span>
        `;

        container.appendChild(toast);

        requestAnimationFrame(() => toast.classList.add("show"));

        setTimeout(() => {
            toast.classList.remove("show");
            setTimeout(() => toast.remove(), 250);
        }, 3500);
    }


    /*
    |--------------------------------------------------------------------------
    | URLs documents
    |--------------------------------------------------------------------------
    */

    function getDocumentsActionUrl() {
        const page = getPage();
        return page ? page.dataset.documentsActionUrl : "";
    }


    function buildDocumentUrl(action, idDocument = null) {

        const page = getPage();
        const idCandidature = page ? page.dataset.candidatureId : "";
        const base = getDocumentsActionUrl();

        const params = new URLSearchParams();

        params.set("action", action);
        params.set("id_candidature", idCandidature);

        if (idDocument !== null) {
            params.set("id_document", idDocument);
        }

        return base + "?" + params.toString();
    }


    /*
    |--------------------------------------------------------------------------
    | Chargement
    |--------------------------------------------------------------------------
    */

    async function loadCandidature() {

        const page = getPage();

        if (!page) {
            return;
        }

        const idCandidature = Number(page.dataset.candidatureId);
        const actionUrl = page.dataset.actionUrl;

        const loading = document.getElementById("crDetailLoading");
        const content = document.getElementById("crDetailContent");
        const errorBox = document.getElementById("crDetailError");
        const errorMessage = document.getElementById("crDetailErrorMessage");

        if (!idCandidature || idCandidature <= 0) {
            showError("Identifiant de candidature invalide.");
            return;
        }

        hideElement(errorBox);
        hideElement(content);
        showElement(loading);

        try {

            const result = await postAction(
                actionUrl,
                "get_candidature_detail",
                { id_candidature: idCandidature }
            );

            hideElement(loading);
            renderDetail(result);
            showElement(content);

        } catch (error) {

            hideElement(loading);

            if (errorMessage) {
                errorMessage.textContent =
                    error.message || "Impossible de charger la candidature.";
            }

            showElement(errorBox);

            console.error("Erreur candidature :", error);
        }
    }


    function showError(message) {

        const loading = document.getElementById("crDetailLoading");
        const content = document.getElementById("crDetailContent");
        const errorBox = document.getElementById("crDetailError");
        const errorMessage = document.getElementById("crDetailErrorMessage");

        hideElement(loading);
        hideElement(content);

        if (errorMessage) {
            errorMessage.textContent = message;
        }

        showElement(errorBox);
    }


    /*
    |--------------------------------------------------------------------------
    | Rendu principal
    |--------------------------------------------------------------------------
    */

    function renderDetail(result) {

        const content = document.getElementById("crDetailContent");

        if (!content) {
            return;
        }

        const c = result.candidature || {};
        const profil = result.profil || {};

        const experiences =
            Array.isArray(result.experiences) ? result.experiences : [];

        const formations =
            Array.isArray(result.formations) ? result.formations : [];

        const competences =
            Array.isArray(result.competences) ? result.competences : [];

        const competencesRecherchees =
            Array.isArray(result.competences_recherchees)
                ? result.competences_recherchees
                : [];

        const documents =
            Array.isArray(result.documents) ? result.documents : [];

        const timeline =
            Array.isArray(result.timeline) ? result.timeline : [];

        content.innerHTML = `
            <div class="cr-detail-wrapper">

                ${renderHeader(c, profil)}

                <div class="cr-detail-layout cr-detail-layout-top">
                    <div class="cr-detail-column">
                        ${renderOfferSection(c)}
                    </div>
                    <div class="cr-detail-column">
                        ${renderMatchSection(
                            result,
                            competences,
                            competencesRecherchees
                        )}
                    </div>
                </div>

                <div class="cr-detail-layout cr-detail-layout-top">
                    <div class="cr-detail-column">
                        ${renderContactSection(c, profil)}
                    </div>
                    <div class="cr-detail-column">
                        ${renderSkillsSection(competences)}
                    </div>
                </div>

                ${renderDocumentsSection(documents)}

                <div class="cr-detail-layout cr-detail-layout-middle">
                    <div class="cr-detail-column">
                        ${renderExperienceSection(experiences)}
                    </div>
                    <div class="cr-detail-column">
                        ${renderFormationSection(formations)}
                    </div>
                </div>

                ${renderBioSection(profil)}

                ${renderMotivationSection(c)}

                <div class="cr-detail-layout cr-detail-layout-bottom">
                    <div class="cr-detail-column">
                        ${renderTimelineSection(timeline)}
                    </div>
                    <div class="cr-detail-column">
                        ${renderStatusSection(
                            c,
                            result.peut_changer_statut
                        )}
                    </div>
                </div>

            </div>
        `;

        // Animation de la barre circulaire de matching
        const matchEl = content.querySelector(".cr-match-score");

        if (matchEl) {
            const target =
                matchEl.style.getPropertyValue("--score") || "0deg";

            matchEl.style.setProperty("--score", "0deg");

            requestAnimationFrame(() => {
                requestAnimationFrame(() => {
                    matchEl.style.setProperty("--score", target);
                });
            });
        }

        attachEvents();
    }


    /*
    |--------------------------------------------------------------------------
    | Header
    |--------------------------------------------------------------------------
    */

    function renderHeader(c, profil) {

        const prenom = profil.prenom || c.prenom || "";
        const nom = profil.nom || c.nom || "";

        const fullName =
            c.nom_complet ||
            `${prenom} ${nom}`.trim() ||
            "Candidat";

        const photo = profil.photo || c.photo || "";

        const avatar = photo
            ? `
                <img
                    src="${escapeHtml(photo)}"
                    alt="${escapeHtml(fullName)}"
                    class="cr-detail-avatar-image"
                >
            `
            : `
                <div class="cr-detail-avatar">
                    ${escapeHtml(getInitials(prenom, nom))}
                </div>
            `;

        const statut = c.statut || "";

        return `
            <section class="cr-detail-card cr-detail-header-card">
                <div class="cr-detail-candidate-main">
                    <div class="cr-detail-avatar-wrapper">
                        ${avatar}
                    </div>
                    <div class="cr-detail-candidate-info">
                        <div class="cr-detail-candidate-name">
                            ${safeText(fullName, "Candidat")}
                        </div>
                        <div class="cr-detail-candidate-email">
                            ${safeText(c.email, "Email non renseigné")}
                        </div>
                        <div class="cr-detail-status-row">
                            <span class="cr-status-badge ${statutClass(statut)}">
                                ${escapeHtml(statutLabel(statut))}
                            </span>
                            <span class="cr-detail-date">
                                Candidature : ${safeText(c.date_candidature)}
                            </span>
                        </div>
                    </div>
                </div>

                <div class="cr-detail-header-actions">
                    <button
                        type="button"
                        class="cr-btn cr-btn-primary"
                        id="crContactCandidate"
                        data-candidate-id="${Number(
                            c.id_candidat || c.id_utilisateur || 0
                        )}"
                    >
                        Contacter
                    </button>
                </div>
            </section>
        `;
    }


    /*
    |--------------------------------------------------------------------------
    | Offre
    |--------------------------------------------------------------------------
    */

    function renderOfferSection(c) {

        return `
            <section class="cr-detail-card">
                <div class="cr-section-title">
                    <span>💼</span>
                    <div>
                        <h2>Offre concernée</h2>
                        <p>Informations sur le poste</p>
                    </div>
                </div>

                <div class="cr-info-grid">
                    <div class="cr-info-item">
                        <span class="cr-info-label">Offre</span>
                        <strong>
                            ${safeText(c.offre_titre || c.titre_offre)}
                        </strong>
                    </div>
                    <div class="cr-info-item">
                        <span class="cr-info-label">Poste</span>
                        <strong>${safeText(c.titre_poste)}</strong>
                    </div>
                    <div class="cr-info-item">
                        <span class="cr-info-label">Type de contrat</span>
                        <strong>${safeText(c.type_contrat)}</strong>
                    </div>
                    <div class="cr-info-item">
                        <span class="cr-info-label">Localisation</span>
                        <strong>${safeText(c.localisation || c.lieu)}</strong>
                    </div>
                    <div class="cr-info-item">
                        <span class="cr-info-label">Télétravail</span>
                        <strong>${safeText(c.teletravail)}</strong>
                    </div>
                    <div class="cr-info-item">
                        <span class="cr-info-label">Source</span>
                        <strong>${safeText(c.source)}</strong>
                    </div>
                </div>
            </section>
        `;
    }


    /*
    |--------------------------------------------------------------------------
    | Contact — AVEC bouton copier (email + téléphone)
    |--------------------------------------------------------------------------
    */

    function renderContactSection(c, profil) {

        const email = c.email || "";
        const telephone = c.telephone || profil.telephone || "";

        return `
            <section class="cr-detail-card">
                <div class="cr-section-title">
                    <span>📞</span>
                    <div>
                        <h2>Coordonnées</h2>
                        <p>Informations de contact</p>
                    </div>
                </div>

                <div class="cr-info-grid">

                    <div class="cr-info-item">
                        <span class="cr-info-label">Email</span>
                        <div class="cr-copy-row">
                            <a href="mailto:${escapeHtml(email)}">
                                ${safeText(email, "Email non renseigné")}
                            </a>
                            ${email ? `
                                <button
                                    type="button"
                                    class="cr-copy-btn"
                                    data-copy="${escapeHtml(email)}"
                                    title="Copier l'email"
                                    aria-label="Copier l'email"
                                >📋</button>
                            ` : ""}
                        </div>
                    </div>

                    <div class="cr-info-item">
                        <span class="cr-info-label">Téléphone</span>
                        <div class="cr-copy-row">
                            <strong>
                                ${safeText(telephone, "Non renseigné")}
                            </strong>
                            ${telephone ? `
                                <button
                                    type="button"
                                    class="cr-copy-btn"
                                    data-copy="${escapeHtml(telephone)}"
                                    title="Copier le téléphone"
                                    aria-label="Copier le téléphone"
                                >📋</button>
                            ` : ""}
                        </div>
                    </div>

                </div>
            </section>
        `;
    }


    /*
    |--------------------------------------------------------------------------
    | Matching
    |--------------------------------------------------------------------------
    */

    function renderMatchSection(result) {

        const correspondances = Number(result.nb_correspondances || 0);
        const recherchees = Number(result.nb_recherchees || 0);

        const pourcentage = recherchees > 0
            ? Math.round((correspondances / recherchees) * 100)
            : 0;

        const deg = Math.round(pourcentage * 3.6);

        return `
            <section class="cr-detail-card">
                <div class="cr-section-title">
                    <span>🎯</span>
                    <div>
                        <h2>Correspondance</h2>
                        <p>Adéquation du profil avec le poste</p>
                    </div>
                </div>

                <div class="cr-match">
                    <div
                        class="cr-match-score"
                        style="--score:${deg}deg"
                    >
                        <div class="cr-match-number">${pourcentage}%</div>
                        <div class="cr-match-label">correspondance</div>
                    </div>

                    <div class="cr-match-details">
                        <strong>
                            ${correspondances} compétence(s) correspondante(s)
                        </strong>
                        <span>
                            sur ${recherchees} compétence(s) recherchée(s)
                        </span>
                    </div>
                </div>
            </section>
        `;
    }


    /*
    |--------------------------------------------------------------------------
    | Documents
    |--------------------------------------------------------------------------
    */

    function renderDocumentsSection(documents) {

        if (!documents.length) {

            return `
                <section class="cr-detail-card">
                    <div class="cr-section-title">
                        <span>📄</span>
                        <div>
                            <h2>Documents</h2>
                            <p>Pièces jointes à la candidature</p>
                        </div>
                    </div>
                    <div class="cr-empty-section">
                        Aucun document joint.
                    </div>
                </section>
            `;
        }

        return `
            <section class="cr-detail-card">
                <div class="cr-section-title">
                    <span>📄</span>
                    <div>
                        <h2>Documents</h2>
                        <p>Pièces jointes à la candidature</p>
                    </div>
                </div>

                <div class="cr-documents-list">
                    ${documents.map(document => {

                        const name =
                            document.nom_fichier || "Document";

                        const label =
                            document.type_label ||
                            document.type_document ||
                            "Document";

                        const idDocument = Number(document.id_document);

                        return `
                            <div class="cr-document">
                                <div class="cr-document-icon">📄</div>

                                <div class="cr-document-info">
                                    <strong>${safeText(label)}</strong>
                                    <span>${safeText(name)}</span>
                                </div>

                                <div class="cr-document-actions">
                                    <button
                                        type="button"
                                        class="cr-doc-btn"
                                        data-doc-action="view"
                                        data-id="${idDocument}"
                                    >
                                        Consulter
                                    </button>
                                    <button
                                        type="button"
                                        class="cr-doc-btn"
                                        data-doc-action="download"
                                        data-id="${idDocument}"
                                    >
                                        Télécharger
                                    </button>
                                    <button
                                        type="button"
                                        class="cr-doc-btn"
                                        data-doc-action="print"
                                        data-id="${idDocument}"
                                    >
                                        Imprimer
                                    </button>
                                </div>
                            </div>
                        `;
                    }).join("")}
                </div>

                <div class="cr-documents-global-actions">
                    <button
                        type="button"
                        class="cr-btn cr-btn-secondary"
                        id="crDownloadAllDocs"
                    >
                        Télécharger tous les documents
                    </button>
                    <button
                        type="button"
                        class="cr-btn cr-btn-secondary"
                        id="crPrintAllDocs"
                    >
                        Imprimer tous les documents
                    </button>
                </div>
            </section>
        `;
    }


    /*
    |--------------------------------------------------------------------------
    | Compétences
    |--------------------------------------------------------------------------
    */

    function renderSkillsSection(competences) {

        return `
            <section class="cr-detail-card">
                <div class="cr-section-title">
                    <span>🧠</span>
                    <div>
                        <h2>Compétences</h2>
                        <p>Compétences déclarées par le candidat</p>
                    </div>
                </div>

                ${competences.length ? `
                    <div class="cr-skills">
                        ${competences.map(competence => {

                            const label =
                                typeof competence === "string"
                                    ? competence
                                    : (
                                        competence.nom_competence ||
                                        competence.nom ||
                                        competence.libelle ||
                                        ""
                                    );

                            return `
                                <span class="cr-skill">
                                    ${safeText(label)}
                                </span>
                            `;
                        }).join("")}
                    </div>
                ` : `
                    <div class="cr-empty-section">
                        Aucune compétence renseignée.
                    </div>
                `}
            </section>
        `;
    }


    /*
    |--------------------------------------------------------------------------
    | Expériences
    |--------------------------------------------------------------------------
    */

    function renderExperienceSection(experiences) {

        return `
            <section class="cr-detail-card">
                <div class="cr-section-title">
                    <span>💼</span>
                    <div>
                        <h2>Expériences professionnelles</h2>
                        <p>Parcours professionnel du candidat</p>
                    </div>
                </div>

                ${experiences.length ? `
                    <div class="cr-timeline-list">
                        ${experiences.map(experience => `
                            <div class="cr-career-item">
                                <div class="cr-career-dot"></div>
                                <div class="cr-career-content">
                                    <h3>
                                        ${safeText(
                                            experience.poste ||
                                            experience.titre ||
                                            experience.titre_poste
                                        )}
                                    </h3>
                                    <strong>
                                        ${safeText(experience.entreprise)}
                                    </strong>
                                    <span>
                                        ${safeText(experience.date_debut)}
                                        →
                                        ${safeText(
                                            experience.date_fin || "Aujourd'hui"
                                        )}
                                    </span>
                                    ${experience.description ? `
                                        <p>${safeText(experience.description)}</p>
                                    ` : ""}
                                </div>
                            </div>
                        `).join("")}
                    </div>
                ` : `
                    <div class="cr-empty-section">
                        Aucune expérience renseignée.
                    </div>
                `}
            </section>
        `;
    }


    /*
    |--------------------------------------------------------------------------
    | Formations
    |--------------------------------------------------------------------------
    */

    function renderFormationSection(formations) {

        return `
            <section class="cr-detail-card">
                <div class="cr-section-title">
                    <span>🎓</span>
                    <div>
                        <h2>Formations</h2>
                        <p>Parcours académique</p>
                    </div>
                </div>

                ${formations.length ? `
                    <div class="cr-timeline-list">
                        ${formations.map(formation => `
                            <div class="cr-career-item">
                                <div class="cr-career-dot"></div>
                                <div class="cr-career-content">
                                    <h3>
                                        ${safeText(
                                            formation.titre ||
                                            formation.diplome ||
                                            formation.nom_formation
                                        )}
                                    </h3>
                                    <strong>
                                        ${safeText(
                                            formation.universite ||
                                            formation.nom_universite ||
                                            formation.etablissement
                                        )}
                                    </strong>
                                    <span>
                                        ${safeText(formation.date_debut)}
                                        →
                                        ${safeText(formation.date_fin)}
                                    </span>
                                </div>
                            </div>
                        `).join("")}
                    </div>
                ` : `
                    <div class="cr-empty-section">
                        Aucune formation renseignée.
                    </div>
                `}
            </section>
        `;
    }


    /*
    |--------------------------------------------------------------------------
    | Bio
    |--------------------------------------------------------------------------
    */

    function renderBioSection(profil) {

        const bio = profil.bio || profil.description || "";

        return `
            <section class="cr-detail-card">
                <div class="cr-section-title">
                    <span>👤</span>
                    <div>
                        <h2>Présentation</h2>
                        <p>Présentation du candidat</p>
                    </div>
                </div>

                <div class="cr-text-content">
                    ${bio
                        ? safeText(bio)
                        : `<span class="cr-muted">Aucune présentation renseignée.</span>`
                    }
                </div>
            </section>
        `;
    }


    /*
    |--------------------------------------------------------------------------
    | Lettre de motivation
    |--------------------------------------------------------------------------
    */

    function renderMotivationSection(c) {

        const motivation = c.motivation || c.lettre_motivation || "";

        return `
            <section class="cr-detail-card">
                <div class="cr-section-title">
                    <span>✉️</span>
                    <div>
                        <h2>Lettre de motivation</h2>
                        <p>Motivation du candidat</p>
                    </div>
                </div>

                <div class="cr-motivation">
                    ${motivation
                        ? safeText(motivation)
                        : `<span class="cr-muted">Aucune lettre de motivation renseignée.</span>`
                    }
                </div>
            </section>
        `;
    }


    /*
    |--------------------------------------------------------------------------
    | Timeline
    |--------------------------------------------------------------------------
    */

    function renderTimelineSection(timeline) {

        return `
            <section class="cr-detail-card">
                <div class="cr-section-title">
                    <span>🕒</span>
                    <div>
                        <h2>Historique</h2>
                        <p>Évolution de la candidature</p>
                    </div>
                </div>

                ${timeline.length ? `
                    <div class="cr-status-timeline">
                        ${timeline.map(item => `
                            <div class="cr-status-timeline-item">
                                <div class="cr-status-timeline-dot"></div>
                                <div>
                                    <strong>
                                        ${safeText(
                                            statutLabel(item.statut)
                                        )}
                                    </strong>
                                    <span>
                                        ${safeText(
                                            item.date_creation ||
                                            item.created_at ||
                                            item.date
                                        )}
                                    </span>
                                    ${item.commentaire ? `
                                        <p>${safeText(item.commentaire)}</p>
                                    ` : ""}
                                </div>
                            </div>
                        `).join("")}
                    </div>
                ` : `
                    <div class="cr-empty-section">
                        Aucun historique disponible.
                    </div>
                `}
            </section>
        `;
    }


    /*
    |--------------------------------------------------------------------------
    | Changement de statut
    |--------------------------------------------------------------------------
    */

    function renderStatusSection(c, peutChanger) {

        if (!peutChanger) {

            return `
                <section class="cr-detail-card">
                    <div class="cr-section-title">
                        <span>⚙️</span>
                        <div>
                            <h2>Statut</h2>
                            <p>Gestion de la candidature</p>
                        </div>
                    </div>
                    <div class="cr-status-locked">
                        Cette candidature ne peut plus être modifiée.
                    </div>
                </section>
            `;
        }

        const statuses = [
            ["en_attente", "En attente"],
            ["consultee", "Consultée"],
            ["en_etude", "En étude"],
            ["preselection", "Présélection"],
            ["entretien", "Entretien"],
            ["test_technique", "Test technique"],
            ["negociation", "Négociation"],
            ["acceptee", "Acceptée"],
            ["refusee", "Refusée"]
        ];

        return `
            <section class="cr-detail-card cr-status-management">
                <div class="cr-section-title">
                    <span>⚙️</span>
                    <div>
                        <h2>Modifier le statut</h2>
                        <p>Faites évoluer la candidature</p>
                    </div>
                </div>

                <div class="cr-status-form">
                    <div class="cr-form-group">
                        <label for="crDetailStatus">Nouveau statut</label>
                        <select id="crDetailStatus">
                            ${statuses.map(([value, label]) => `
                                <option
                                    value="${value}"
                                    ${c.statut === value ? "selected" : ""}
                                >
                                    ${label}
                                </option>
                            `).join("")}
                        </select>
                    </div>

                    <div class="cr-form-group">
                        <label for="crStatusComment">Commentaire</label>
                        <textarea
                            id="crStatusComment"
                            rows="4"
                            placeholder="Ajouter un commentaire..."
                        ></textarea>
                    </div>

                    <button
                        type="button"
                        class="cr-btn cr-btn-primary"
                        id="crUpdateStatus"
                    >
                        Enregistrer le nouveau statut
                    </button>
                </div>
            </section>
        `;
    }


    /*
    |--------------------------------------------------------------------------
    | Modale document
    |--------------------------------------------------------------------------
    */

    function openDocumentModal(idDocument) {

        const modal = document.getElementById("crDocModal");
        const frame = document.getElementById("crDocFrame");

        if (modal && frame) {
            frame.src = buildDocumentUrl("view", idDocument);
            modal.style.display = "flex";
            return true;
        }

        return false;
    }


    function closeDocumentModal() {

        const modal = document.getElementById("crDocModal");
        const frame = document.getElementById("crDocFrame");

        if (modal) {
            modal.style.display = "none";
        }

        if (frame) {
            frame.src = "";
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Événements
    |--------------------------------------------------------------------------
    */

    function attachEvents() {

        const backButton = document.getElementById("crBackToCandidatures");

        if (backButton && !backButton.dataset.bound) {
            backButton.dataset.bound = "1";
            backButton.addEventListener("click", function () {
                if (typeof window.loadPage === "function") {
                    window.loadPage("candidatures");
                }
            });
        }


        const retryButton = document.getElementById("crDetailRetry");

        if (retryButton && !retryButton.dataset.bound) {
            retryButton.dataset.bound = "1";
            retryButton.addEventListener("click", function () {
                loadCandidature();
            });
        }


        const contactButton = document.getElementById("crContactCandidate");

        if (contactButton && !contactButton.dataset.bound) {
            contactButton.dataset.bound = "1";
            contactButton.addEventListener("click", function () {
                const candidateId = Number(contactButton.dataset.candidateId);
                startConversation(candidateId);
            });
        }


        const updateButton = document.getElementById("crUpdateStatus");

        if (updateButton && !updateButton.dataset.bound) {
            updateButton.dataset.bound = "1";
            updateButton.addEventListener("click", function () {
                updateCandidatureStatus();
            });
        }


        /*
        |----------------------------------------------------------------------
        | Documents — boutons individuels
        |----------------------------------------------------------------------
        */

        document.querySelectorAll(".cr-doc-btn").forEach(function (button) {

            if (button.dataset.bound) {
                return;
            }

            button.dataset.bound = "1";

            button.addEventListener("click", function () {

                const docAction = button.dataset.docAction;
                const idDocument = Number(button.dataset.id);

                if (!idDocument || idDocument <= 0) {
                    return;
                }

                if (docAction === "view") {

                    if (!openDocumentModal(idDocument)) {
                        window.open(
                            buildDocumentUrl("view", idDocument),
                            "_blank"
                        );
                    }

                    return;
                }

                if (docAction === "print") {
                    window.open(
                        buildDocumentUrl("print", idDocument),
                        "_blank"
                    );
                    showToast("Impression préparée.", "success");
                    return;
                }

                if (docAction === "download") {

                    const originalText = button.textContent;

                    button.disabled = true;
                    button.textContent = "Téléchargement...";

                    window.location.href = buildDocumentUrl(
                        "download",
                        idDocument
                    );

                    setTimeout(function () {
                        button.disabled = false;
                        button.textContent = originalText;
                        showToast("Téléchargement démarré.", "success");
                    }, 1200);
                }
            });
        });


        /*
        |----------------------------------------------------------------------
        | Documents — actions globales
        |----------------------------------------------------------------------
        */

        const downloadAllButton =
            document.getElementById("crDownloadAllDocs");

        if (downloadAllButton && !downloadAllButton.dataset.bound) {

            downloadAllButton.dataset.bound = "1";

            downloadAllButton.addEventListener("click", function () {

                const originalText = downloadAllButton.textContent;

                downloadAllButton.disabled = true;
                downloadAllButton.textContent = "Préparation...";

                window.location.href = buildDocumentUrl("download_all");

                setTimeout(function () {
                    downloadAllButton.disabled = false;
                    downloadAllButton.textContent = originalText;
                    showToast("Archive de documents préparée.", "success");
                }, 1500);
            });
        }


        const printAllButton = document.getElementById("crPrintAllDocs");

        if (printAllButton && !printAllButton.dataset.bound) {

            printAllButton.dataset.bound = "1";

            printAllButton.addEventListener("click", function () {
                window.open(buildDocumentUrl("print_all"), "_blank");
                showToast("Impression des documents préparée.", "success");
            });
        }


        /*
        |----------------------------------------------------------------------
        | Boutons "Copier"
        |----------------------------------------------------------------------
        */

        document.querySelectorAll("[data-copy]").forEach(function (btn) {

            if (btn.dataset.bound) {
                return;
            }

            btn.dataset.bound = "1";

            btn.addEventListener("click", async function () {

                const value = btn.dataset.copy;

                try {
                    await navigator.clipboard.writeText(value);
                    showToast("Copié dans le presse-papiers.", "success");
                } catch (error) {
                    showToast("Impossible de copier.", "error");
                }
            });
        });


        /*
        |----------------------------------------------------------------------
        | Fermeture de la modale document
        |----------------------------------------------------------------------
        */

        const modal = document.getElementById("crDocModal");

        if (modal && !modal.dataset.bound) {

            modal.dataset.bound = "1";

            // Clic sur la croix ou le backdrop
            modal.querySelectorAll("[data-close-modal]").forEach(function (el) {
                el.addEventListener("click", closeDocumentModal);
            });

            // Touche Échap
            document.addEventListener("keydown", function (event) {
                if (
                    event.key === "Escape" &&
                    modal.style.display === "flex"
                ) {
                    closeDocumentModal();
                }
            });
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Contact candidat
    |--------------------------------------------------------------------------
    */

    function startConversation(candidateId) {

        if (!candidateId || candidateId <= 0) {
            return;
        }

        if (typeof window.loadPage !== "function") {
            return;
        }

        window.loadPage("messages", true, {
            id_utilisateur: candidateId
        });
    }


    /*
    |--------------------------------------------------------------------------
    | Mise à jour statut
    |--------------------------------------------------------------------------
    */

    async function updateCandidatureStatus() {

        const page = getPage();

        if (!page) {
            return;
        }

        const idCandidature = Number(page.dataset.candidatureId);
        const actionUrl = page.dataset.actionUrl;

        const statusElement = document.getElementById("crDetailStatus");
        const commentElement = document.getElementById("crStatusComment");
        const updateButton = document.getElementById("crUpdateStatus");

        if (!statusElement || !idCandidature) {
            return;
        }

        const statut = statusElement.value;

        const commentaire = commentElement
            ? commentElement.value.trim()
            : "";

        if (updateButton) {
            updateButton.disabled = true;
            updateButton.textContent = "Enregistrement...";
        }

        try {

            await postAction(actionUrl, "update_statut", {
                id_candidature: idCandidature,
                statut: statut,
                commentaire: commentaire
            });

            showToast("Statut mis à jour.", "success");

            await loadCandidature();

        } catch (error) {

            console.error(error);

            showToast(
                error.message || "Impossible de modifier le statut.",
                "error"
            );

        } finally {

            if (updateButton) {
                updateButton.disabled = false;
                updateButton.textContent =
                    "Enregistrer le nouveau statut";
            }
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Initialisation publique
    |--------------------------------------------------------------------------
    */

    function initCandidatureDetailPage() {

        const page = getPage();

        if (!page || initialized) {
            return;
        }

        initialized = true;

        // Reset si la page est rechargée dynamiquement
        const observer = new MutationObserver(() => {
            if (!document.body.contains(page)) {
                initialized = false;
                observer.disconnect();
            }
        });

        observer.observe(document.body, {
            childList: true,
            subtree: true
        });

        loadCandidature();
    }


    window.initCandidatureDetailPage = initCandidatureDetailPage;


    /*
    |--------------------------------------------------------------------------
    | Auto-init
    |--------------------------------------------------------------------------
    */

    if (document.readyState === "loading") {

        document.addEventListener("DOMContentLoaded", function () {
            initCandidatureDetailPage();
        });

    } else {

        initCandidatureDetailPage();
    }

})();