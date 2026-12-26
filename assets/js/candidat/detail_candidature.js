"use strict";

(function () {

    /*
    |--------------------------------------------------------------------------
    | Toast
    |--------------------------------------------------------------------------
    */

    function showDetailToast(type, title, message) {

        const toast = document.getElementById("detailCandidatureToast");

        if (!toast) {
            return;
        }

        const titleElement   = document.getElementById("detailCandidatureToastTitle");
        const messageElement = document.getElementById("detailCandidatureToastMessage");
        const icon           = toast.querySelector(".ca-toast-icon i");

        toast.classList.remove("success", "error", "warning", "info");
        toast.classList.add(type || "success");

        if (titleElement) {
            titleElement.textContent = title || "Information";
        }

        if (messageElement) {
            messageElement.textContent = message || "";
        }

        if (icon) {
            icon.className =
                type === "error"
                    ? "fa-solid fa-circle-xmark"
                    : type === "warning"
                        ? "fa-solid fa-triangle-exclamation"
                        : type === "info"
                            ? "fa-solid fa-circle-info"
                            : "fa-solid fa-circle-check";
        }

        toast.hidden = false;

        clearTimeout(toast._hideTimer);

        toast._hideTimer = setTimeout(() => {
            toast.hidden = true;
        }, 4000);
    }


    /*
    |--------------------------------------------------------------------------
    | Helpers
    |--------------------------------------------------------------------------
    */

    function getStatusClass(status) {

        switch (status) {

            case "en_attente":     return "is-pending";
            case "consultee":      return "is-consulted";
            case "en_etude":       return "is-study";
            case "preselection":   return "is-preselection";
            case "entretien":      return "is-interview";
            case "test_technique": return "is-test";
            case "negociation":    return "is-negotiation";
            case "acceptee":       return "is-accepted";
            case "refusee":        return "is-refused";
            case "retiree":        return "is-withdrawn";

            default:
                return "";
        }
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


    function formatDate(dateString) {

        if (!dateString) {
            return "Date inconnue";
        }

        const date = new Date(String(dateString).replace(" ", "T"));

        if (Number.isNaN(date.getTime())) {
            return dateString;
        }

        return date.toLocaleDateString("fr-FR", {
            day: "2-digit",
            month: "long",
            year: "numeric"
        });
    }


    function formatFileSize(bytes) {

        const size = Number(bytes);

        if (!size || size <= 0) {
            return "";
        }

        if (size < 1024) {
            return size + " o";
        }

        if (size < 1024 * 1024) {
            return (size / 1024).toFixed(1) + " Ko";
        }

        return (size / (1024 * 1024)).toFixed(1) + " Mo";
    }


    function getContractLabel(type) {

        const labels = {
            cdi: "CDI",
            cdd: "CDD",
            stage: "Stage",
            freelance: "Freelance",
            temps_partiel: "Temps partiel"
        };

        return labels[type] || type || "Non précisé";
    }


    function getDocumentIcon(type) {

        switch (type) {

            case "cv":                     return "fa-file-lines";
            case "diplome":                return "fa-graduation-cap";
            case "certificat_travail":     return "fa-briefcase";
            case "attestation_stage":      return "fa-file-circle-check";
            case "lettre_recommandation":  return "fa-envelope-open-text";
            case "carte_identite":         return "fa-id-card";

            default:
                return "fa-file";
        }
    }


    function getDocumentLabel(type) {

        const labels = {
            cv: "CV",
            diplome: "Diplôme",
            certificat_travail: "Certificat de travail",
            attestation_stage: "Attestation de stage",
            lettre_recommandation: "Lettre de recommandation",
            carte_identite: "Carte d'identité",
            autre: "Autre"
        };

        return labels[type] || "Document";
    }


    /*
    |--------------------------------------------------------------------------
    | Rendus
    |--------------------------------------------------------------------------
    */

    function renderDetail(result, content) {

        if (!content) {
            return;
        }

        const c          = result.candidature || {};
        const offre      = result.offre || {};
        const poste      = result.poste || {};
        const entreprise = result.entreprise || {};

        const documents = Array.isArray(result.documents)
            ? result.documents
            : [];

        const documentsRequis = Array.isArray(result.documents_requis)
            ? result.documents_requis
            : [];

        const competences = Array.isArray(result.competences)
            ? result.competences
            : [];

        const competencesCandidat = Array.isArray(result.competences_candidat)
            ? result.competences_candidat
            : [];

        const suggestions = Array.isArray(result.suggestions)
            ? result.suggestions
            : [];

        content.innerHTML = `

            <div class="ca-detail-header">

                <button
                    type="button"
                    class="ca-detail-back"
                    data-action="close-detail"
                >
                    <i class="fa-solid fa-arrow-left"></i>
                    Retour
                </button>

                <div class="ca-detail-company">

                    <div class="ca-company-logo large">

                        ${
                            entreprise.logo
                                ? `
                                    <img
                                        src="${escapeHtml(entreprise.logo)}"
                                        alt=""
                                    >
                                `
                                : `
                                    <div class="ca-company-logo-placeholder">
                                        <i class="fa-solid fa-building"></i>
                                    </div>
                                `
                        }

                    </div>

                    <div>

                        <h2>
                            ${escapeHtml(
                                offre.titre ||
                                poste.titre ||
                                "Poste"
                            )}
                        </h2>

                        <p>
                            ${escapeHtml(
                                entreprise.nom ||
                                "Entreprise"
                            )}
                        </p>

                    </div>

                </div>

                <span
                    class="
                        ca-status
                        large
                        ${getStatusClass(c.statut)}
                    "
                >
                    ${escapeHtml(
                        c.statut_label ||
                        c.statut ||
                        ""
                    )}
                </span>

            </div>

            <div class="ca-detail-actions">

                <button
                    type="button"
                    class="ca-btn ca-btn-primary"
                    data-action="view-offer"
                    data-id-offre="${Number(
                        offre.id_offre || c.id_offre
                    )}"
                >
                    <i class="fa-solid fa-eye"></i>
                    Voir l'offre
                </button>

                ${
                    result.peut_retirer
                        ? `
                            <button
                                type="button"
                                class="ca-btn ca-btn-danger-outline"
                                data-action="withdraw-candidature"
                                data-id-candidature="${Number(
                                    c.id_candidature
                                )}"
                            >
                                <i class="fa-solid fa-ban"></i>
                                Retirer
                            </button>
                        `
                        : ""
                }

                ${
                    result.peut_archiver
                        ? `
                            <button
                                type="button"
                                class="ca-btn ca-btn-secondary"
                                data-action="archive-candidature"
                                data-id-candidature="${Number(
                                    c.id_candidature
                                )}"
                            >
                                <i class="fa-solid fa-box-archive"></i>
                                Archiver
                            </button>
                        `
                        : ""
                }

                ${
                    result.peut_restaurer
                        ? `
                            <button
                                type="button"
                                class="ca-btn ca-btn-secondary"
                                data-action="restore-candidature"
                                data-id-candidature="${Number(
                                    c.id_candidature
                                )}"
                            >
                                <i class="fa-solid fa-box-open"></i>
                                Restaurer
                            </button>
                        `
                        : ""
                }

            </div>

            <div class="ca-detail-grid">

                <div class="ca-detail-main">

                    ${renderTimeline(
                        result.timeline,
                        c.statut
                    )}

                    ${renderCandidatureInfo(
                        c,
                        offre,
                        poste
                    )}

                    ${renderMotivation(
                        c.lettre_motivation
                    )}

                    ${renderCompetences(
                        competences,
                        competencesCandidat
                    )}

                    ${renderDocuments(
                        documents,
                        documentsRequis
                    )}

                    ${renderFutureSteps(
                        result.etapes_futures
                    )}

                </div>

                <aside class="ca-detail-sidebar">

                    ${renderCompany(entreprise)}

                    ${renderRecruiter(
                        result.recruteur,
                        result.conversation
                    )}

                    ${renderSuggestions(suggestions)}

                </aside>

            </div>
        `;
    }


    function renderTimeline(timeline, currentStatus) {

        const items = Array.isArray(timeline) ? timeline : [];

        if (!items.length) {
            return "";
        }

        return `
            <section class="ca-detail-section">

                <div class="ca-section-title">

                    <i class="fa-solid fa-route"></i>

                    <h3>
                        Évolution de la candidature
                    </h3>

                </div>

                <div class="ca-timeline">

                    ${items.map(item => {

                        const active = item.statut === currentStatus;

                        return `
                            <div
                                class="
                                    ca-timeline-item
                                    ${active ? "active" : ""}
                                "
                            >

                                <div class="ca-timeline-dot">
                                    <i class="fa-solid fa-check"></i>
                                </div>

                                <div class="ca-timeline-content">

                                    <div class="ca-timeline-title">

                                        <strong>
                                            ${escapeHtml(
                                                item.label ||
                                                item.statut
                                            )}
                                        </strong>

                                        <span>
                                            ${escapeHtml(
                                                item.temps_ecoule ||
                                                formatDate(
                                                    item.created_at
                                                )
                                            )}
                                        </span>

                                    </div>

                                    ${
                                        item.commentaire
                                            ? `
                                                <p>
                                                    ${escapeHtml(
                                                        item.commentaire
                                                    )}
                                                </p>
                                            `
                                            : ""
                                    }

                                </div>

                            </div>
                        `;
                    }).join("")}

                </div>

            </section>
        `;
    }


    function renderCandidatureInfo(candidature, offre, poste) {

        return `
            <section class="ca-detail-section">

                <div class="ca-section-title">

                    <i class="fa-solid fa-circle-info"></i>

                    <h3>
                        Informations du poste
                    </h3>

                </div>

                <div class="ca-info-grid">

                    <div class="ca-info-item">
                        <span>Type de contrat</span>
                        <strong>
                            ${escapeHtml(
                                offre.type_contrat_label ||
                                getContractLabel(offre.type_contrat)
                            )}
                        </strong>
                    </div>

                    <div class="ca-info-item">
                        <span>Niveau d'expérience</span>
                        <strong>
                            ${escapeHtml(
                                offre.niveau_experience_label ||
                                "Non précisé"
                            )}
                        </strong>
                    </div>

                    <div class="ca-info-item">
                        <span>Lieu</span>
                        <strong>
                            ${escapeHtml(
                                offre.lieu || "Non précisé"
                            )}
                        </strong>
                    </div>

                    <div class="ca-info-item">
                        <span>Date de candidature</span>
                        <strong>
                            ${escapeHtml(
                                formatDate(candidature.date_candidature)
                            )}
                        </strong>
                    </div>

                    <div class="ca-info-item">
                        <span>Date limite</span>
                        <strong>
                            ${escapeHtml(
                                formatDate(offre.date_limite)
                            )}
                        </strong>
                    </div>

                    <div class="ca-info-item">
                        <span>Télétravail</span>
                        <strong>
                            ${offre.teletravail ? "Oui" : "Non"}
                        </strong>
                    </div>

                </div>

            </section>
        `;
    }


    function renderMotivation(letter) {

        if (!letter) {
            return "";
        }

        return `
            <section class="ca-detail-section">

                <div class="ca-section-title">

                    <i class="fa-solid fa-pen"></i>

                    <h3>
                        Lettre de motivation
                    </h3>

                </div>

                <div class="ca-motivation">

                    ${escapeHtml(letter).replace(/\n/g, "<br>")}

                </div>

            </section>
        `;
    }


    function renderCompetences(competences, competencesCandidat) {

        if (!competences.length) {
            return "";
        }

        const candidateIds = new Set(
            competencesCandidat.map(
                item => Number(item.id_competence)
            )
        );

        return `
            <section class="ca-detail-section">

                <div class="ca-section-title">

                    <i class="fa-solid fa-lightbulb"></i>

                    <h3>
                        Compétences demandées
                    </h3>

                </div>

                <div class="ca-skills">

                    ${competences.map(skill => {

                        const owned = candidateIds.has(
                            Number(skill.id_competence)
                        );

                        return `
                            <span
                                class="
                                    ca-skill
                                    ${owned ? "is-owned" : ""}
                                "
                                title="${
                                    owned
                                        ? "Compétence présente dans votre profil"
                                        : "Compétence demandée"
                                }"
                            >
                                ${escapeHtml(skill.nom_competence)}

                                ${
                                    owned
                                        ? `<i class="fa-solid fa-check"></i>`
                                        : ""
                                }

                            </span>
                        `;
                    }).join("")}

                </div>

            </section>
        `;
    }


    function renderDocuments(documents, documentsRequis) {

        const attachedTypes = new Set(
            documents.map(d => d.type_document)
        );

        return `
            <section class="ca-detail-section">

                <div class="ca-section-title">

                    <i class="fa-solid fa-paperclip"></i>

                    <h3>
                        Documents de candidature
                    </h3>

                </div>

                ${
                    documents.length
                        ? `
                            <div class="ca-documents-list">

                                ${documents.map(renderDocument).join("")}

                            </div>
                        `
                        : `
                            <div class="ca-no-data">
                                Aucun document associé à cette candidature.
                            </div>
                        `
                }

                ${
                    documentsRequis.length
                        ? `
                            <div class="ca-required-documents">

                                <h4>
                                    Documents requis pour ce poste
                                </h4>

                                <div class="ca-required-list">

                                    ${documentsRequis.map(required => {

                                        const attached = attachedTypes.has(
                                            required.type_document
                                        );

                                        return `
                                            <div
                                                class="
                                                    ca-required-document
                                                    ${attached
                                                        ? "is-complete"
                                                        : "is-missing"}
                                                "
                                            >

                                                <span>
                                                    <i class="
                                                        fa-solid
                                                        ${
                                                            attached
                                                                ? "fa-circle-check"
                                                                : "fa-circle-xmark"
                                                        }
                                                    "></i>

                                                    ${escapeHtml(
                                                        getDocumentLabel(
                                                            required.type_document
                                                        )
                                                    )}
                                                </span>

                                                ${
                                                    required.obligatoire
                                                        ? `<small>Obligatoire</small>`
                                                        : `<small>Facultatif</small>`
                                                }

                                            </div>
                                        `;
                                    }).join("")}

                                </div>

                            </div>
                        `
                        : ""
                }

            </section>
        `;
    }


    function renderDocument(document) {

        return `
            <div class="ca-document-card">

                <div class="ca-document-icon">

                    <i class="
                        fa-solid
                        ${getDocumentIcon(document.type_document)}
                    "></i>

                </div>

                <div class="ca-document-info">

                    <strong>
                        ${escapeHtml(
                            document.nom_fichier ||
                            getDocumentLabel(document.type_document)
                        )}
                    </strong>

                    <span>
                        ${escapeHtml(
                            getDocumentLabel(document.type_document)
                        )}

                        ${
                            document.taille_fichier
                                ? `
                                    ·
                                    ${escapeHtml(
                                        formatFileSize(document.taille_fichier)
                                    )}
                                `
                                : ""
                        }
                    </span>

                </div>

                ${
                    document.chemin_fichier
                        ? `
                            <a
                                href="${escapeHtml(document.chemin_fichier)}"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="ca-document-open"
                                title="Ouvrir le document"
                            >
                                <i class="fa-solid fa-arrow-up-right-from-square"></i>
                            </a>
                        `
                        : ""
                }

            </div>
        `;
    }


    function renderFutureSteps(steps) {

        if (!Array.isArray(steps) || !steps.length) {
            return "";
        }

        return `
            <section class="ca-detail-section">

                <div class="ca-section-title">

                    <i class="fa-solid fa-forward"></i>

                    <h3>
                        Prochaines étapes possibles
                    </h3>

                </div>

                <div class="ca-future-steps">

                    ${steps.map(step => `
                        <div class="ca-future-step">

                            <span class="ca-future-number">
                                <i class="fa-solid fa-arrow-right"></i>
                            </span>

                            <span>
                                ${escapeHtml(step.label || step.statut)}
                            </span>

                        </div>
                    `).join("")}

                </div>

            </section>
        `;
    }


    function renderCompany(company) {

        if (!company) {
            return "";
        }

        return `
            <section class="ca-sidebar-card">

                <div class="ca-sidebar-title">

                    <i class="fa-solid fa-building"></i>

                    <h3>
                        Entreprise
                    </h3>

                </div>

                <div class="ca-company-profile">

                    <div class="ca-company-logo large">

                        ${
                            company.logo
                                ? `
                                    <img
                                        src="${escapeHtml(company.logo)}"
                                        alt=""
                                    >
                                `
                                : `
                                    <div class="ca-company-logo-placeholder">
                                        <i class="fa-solid fa-building"></i>
                                    </div>
                                `
                        }

                    </div>

                    <strong>
                        ${escapeHtml(company.nom || "Entreprise")}
                    </strong>

                    ${
                        company.secteur
                            ? `
                                <span>
                                    ${escapeHtml(company.secteur)}
                                </span>
                            `
                            : ""
                    }

                </div>

                ${
                    company.adresse
                        ? `
                            <div class="ca-company-detail">
                                <i class="fa-solid fa-location-dot"></i>
                                <span>
                                    ${escapeHtml(company.adresse)}
                                </span>
                            </div>
                        `
                        : ""
                }

                ${
                    company.site_web
                        ? `
                            <div class="ca-company-detail">
                                <i class="fa-solid fa-globe"></i>
                                <a
                                    href="${escapeHtml(company.site_web)}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    Site web
                                </a>
                            </div>
                        `
                        : ""
                }

            </section>
        `;
    }


    function renderRecruiter(recruiter, conversation) {

        if (!recruiter) {
            return "";
        }

        const fullName =
            [recruiter.prenom, recruiter.nom]
                .filter(Boolean)
                .join(" ") ||
            "Recruteur";

        return `
            <section class="ca-sidebar-card">

                <div class="ca-sidebar-title">

                    <i class="fa-solid fa-user-tie"></i>

                    <h3>
                        Recruteur
                    </h3>

                </div>

                <div class="ca-recruiter">

                    <div class="ca-recruiter-avatar">

                        ${escapeHtml(
                            (
                                recruiter.prenom ||
                                recruiter.nom ||
                                "R"
                            )
                                .charAt(0)
                                .toUpperCase()
                        )}

                    </div>

                    <div>

                        <strong>
                            ${escapeHtml(fullName)}
                        </strong>

                        ${
                            recruiter.email
                                ? `
                                    <span>
                                        ${escapeHtml(recruiter.email)}
                                    </span>
                                `
                                : ""
                        }

                    </div>

                </div>

                <button
                    type="button"
                    class="ca-btn ca-btn-secondary ca-btn-full"
                    data-action="contact-recruteur"
                    data-recruteur-id="${Number(
                        recruiter.id_utilisateur || 0
                    )}"
                    data-conversation-id="${
                        conversation
                            ? Number(conversation.id_conversation)
                            : ""
                    }"
                >
                    <i class="fa-regular fa-message"></i>
                    Contacter le recruteur
                </button>

            </section>
        `;
    }


    function renderSuggestions(suggestions) {

        if (!suggestions.length) {
            return "";
        }

        return `
            <section class="ca-sidebar-card">

                <div class="ca-sidebar-title">

                    <i class="fa-solid fa-wand-magic-sparkles"></i>

                    <h3>
                        Vous pourriez aussi aimer
                    </h3>

                </div>

                <div class="ca-suggestions">

                    ${suggestions.map(suggestion => {

                        const logo = suggestion.entreprise_logo
                            ? `
                                <img
                                    src="${escapeHtml(
                                        suggestion.entreprise_logo
                                    )}"
                                    alt=""
                                >
                            `
                            : `<i class="fa-solid fa-building"></i>`;

                        return `
                            <button
                                type="button"
                                class="ca-suggestion"
                                data-action="view-suggestion"
                                data-id-offre="${Number(suggestion.id_offre)}"
                            >

                                <div class="ca-suggestion-logo">
                                    ${logo}
                                </div>

                                <div class="ca-suggestion-content">

                                    <strong>
                                        ${escapeHtml(suggestion.titre)}
                                    </strong>

                                    <span>
                                        ${escapeHtml(
                                            suggestion.entreprise_nom
                                        )}
                                    </span>

                                    <small>
                                        ${escapeHtml(
                                            suggestion.lieu ||
                                            "Lieu non précisé"
                                        )}
                                    </small>

                                </div>

                                <i class="fa-solid fa-chevron-right"></i>

                            </button>
                        `;
                    }).join("")}

                </div>

            </section>
        `;
    }


    /*
    |--------------------------------------------------------------------------
    | Initialisation
    |--------------------------------------------------------------------------
    */

    async function initDetailCandidaturePage() {

        const page = document.getElementById("detailCandidaturePage");

        if (!page) {
            return;
        }

        const content = document.getElementById("detailCandidatureContent");

        if (!content) {
            return;
        }

        // Anti double-binding des clics
        initDetailCandidatureActions();

        const idCandidature = Number(page.dataset.idCandidature || 0);

        console.log(
            "ID candidature récupéré depuis la vue :",
            idCandidature
        );

        if (!idCandidature) {

            content.innerHTML = `
                <div class="ca-error">

                    <div class="ca-error-icon">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                    </div>

                    <h3>
                        Candidature invalide
                    </h3>

                    <p>
                        Impossible d'identifier cette candidature.
                    </p>

                </div>
            `;

            return;
        }

        /*
        |----------------------------------------------------------------------
        | URL du fichier PHP
        |----------------------------------------------------------------------
        */

        const url =
            page.dataset.url ||
            `${window.BASE_URL}pages/candidat/views/detail_candidature.php`;

        /*
        |----------------------------------------------------------------------
        | Chargement
        |----------------------------------------------------------------------
        */

        content.innerHTML = `
            <div class="ca-detail-loading">
                <i class="fa-solid fa-spinner fa-spin"></i>
                Chargement de la candidature...
            </div>
        `;

        try {

            const formData = new FormData();

            formData.append("action", "get_candidature_detail");
            formData.append("id_candidature", String(idCandidature));

            console.log(
                "ID candidature envoyé au PHP :",
                idCandidature
            );

            const response = await fetch(url, {
                method: "POST",
                body: formData,
                credentials: "same-origin",
                headers: {
                    "X-Requested-With": "XMLHttpRequest"
                }
            });

            const text = await response.text();

            let result;

            try {
                result = JSON.parse(text);
            } catch (error) {

                console.error("Réponse serveur invalide :", text);

                throw new Error(
                    "La réponse du serveur est invalide."
                );
            }

            if (!response.ok || result.success === false) {
                throw new Error(
                    result.message ||
                    "Impossible de charger la candidature."
                );
            }

            renderDetail(result, content);

        } catch (error) {

            console.error("Erreur détail candidature :", error);

            content.innerHTML = `
                <div class="ca-error">

                    <div class="ca-error-icon">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                    </div>

                    <h3>
                        Impossible de charger la candidature
                    </h3>

                    <p>
                        ${escapeHtml(
                            error.message ||
                            "Une erreur est survenue."
                        )}
                    </p>

                </div>
            `;
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Gestion des clics
    |--------------------------------------------------------------------------
    */

    function initDetailCandidatureActions() {

        const page = document.getElementById("detailCandidaturePage");

        if (!page) {
            return;
        }

        // 🔒 Anti double-binding : on n'attache l'écouteur qu'une seule fois
        if (page.dataset.actionsBound === "1") {
            return;
        }

        page.dataset.actionsBound = "1";

        page.addEventListener("click", function (event) {

            const target = event.target.closest("[data-action]");

            if (!target) {
                return;
            }

            const action = target.dataset.action;

            /*
            |------------------------------------------------------------------
            | Retour aux candidatures
            |------------------------------------------------------------------
            */

            if (action === "close-detail") {

                window.loadPage("candidatures");

                return;
            }

            /*
            |------------------------------------------------------------------
            | Voir l'offre
            |------------------------------------------------------------------
            */

            if (action === "view-offer") {

                const idOffre = Number(target.dataset.idOffre || 0);

                if (!idOffre) {
                    return;
                }

                window.loadPage("offres", true, { id_offre: idOffre });

                return;
            }

            /*
            |------------------------------------------------------------------
            | Contacter le recruteur
            |------------------------------------------------------------------
            */

            if (action === "contact-recruteur") {

                const idConversation = Number(
                    target.dataset.conversationId || 0
                );

                if (idConversation) {

                    window.loadPage("messages", true, {
                        conversation: idConversation
                    });

                    return;
                }

                const idRecruteur = Number(
                    target.dataset.recruteurId || 0
                );

                if (!idRecruteur) {
                    console.error("Recruteur introuvable.");
                    return;
                }

                const messagesUrl =
                    `${window.BASE_URL}pages/candidat/views/messages.php`;

                const formData = new FormData();

                formData.append("action", "start_conversation");
                formData.append("id_utilisateur", String(idRecruteur));

                fetch(messagesUrl, {
                    method: "POST",
                    body: formData,
                    credentials: "same-origin",
                    headers: {
                        "X-Requested-With": "XMLHttpRequest"
                    }
                })
                    .then(async response => {

                        const result = await response.json();

                        if (
                            !response.ok ||
                            result.success === false
                        ) {
                            throw new Error(
                                result.message ||
                                "Impossible de démarrer la conversation."
                            );
                        }

                        return result;
                    })
                    .then(result => {

                        const idNouvelleConversation = Number(
                            result.id_conversation ||
                            result.conversation?.id_conversation ||
                            0
                        );

                        if (!idNouvelleConversation) {
                            throw new Error(
                                "La conversation n'a pas pu être récupérée."
                            );
                        }

                        window.loadPage("messages", true, {
                            conversation: idNouvelleConversation
                        });
                    })
                    .catch(error => {

                        console.error(
                            "Erreur démarrage conversation :",
                            error
                        );

                        showDetailToast(
                            "error",
                            "Messagerie",
                            error.message
                        );
                    });

                return;
            }

            /*
            |------------------------------------------------------------------
            | Suggestion
            |------------------------------------------------------------------
            */

            if (action === "view-suggestion") {

                const idOffre = Number(target.dataset.idOffre || 0);

                if (!idOffre) {
                    return;
                }

                window.loadPage("offres", true, { id_offre: idOffre });

                return;
            }

            /*
            |------------------------------------------------------------------
            | Actions candidature
            |------------------------------------------------------------------
            */

            if (
                action === "withdraw-candidature" ||
                action === "archive-candidature" ||
                action === "restore-candidature"
            ) {

                const idCandidature = Number(
                    target.dataset.idCandidature ||
                    page.dataset.idCandidature ||
                    0
                );

                if (!idCandidature) {
                    return;
                }

                const endpoint = page.dataset.candidaturesActionUrl;

                if (!endpoint) {
                    console.error(
                        "URL de l'endpoint candidatures manquante."
                    );
                    return;
                }

                // withdraw-candidature → withdraw_candidature
                const phpAction = action.replace(/-/g, "_");

                const formData = new FormData();

                formData.append("action", phpAction);
                formData.append("id_candidature", idCandidature);

                const originalContent = target.innerHTML;

                target.disabled = true;
                target.innerHTML =
                    '<i class="fa-solid fa-spinner fa-spin"></i> Traitement...';

                fetch(endpoint, {
                    method: "POST",
                    body: formData,
                    credentials: "same-origin",
                    headers: {
                        "X-Requested-With": "XMLHttpRequest"
                    }
                })
                    .then(response => response.json())
                    .then(result => {

                        if (!result.success) {
                            throw new Error(
                                result.message ||
                                "Une erreur est survenue."
                            );
                        }

                        showDetailToast(
                            "success",
                            "Succès",
                            result.message || "Action effectuée."
                        );

                        if (typeof initDetailCandidaturePage === "function") {
                            initDetailCandidaturePage();
                        }
                    })
                    .catch(error => {

                        showDetailToast(
                            "error",
                            "Erreur",
                            error.message ||
                            "Impossible d'effectuer l'action."
                        );
                    })
                    .finally(() => {

                        target.disabled = false;
                        target.innerHTML = originalContent;
                    });

                return;
            }
        });
    }


    /*
    |--------------------------------------------------------------------------
    | Exposition globale
    |--------------------------------------------------------------------------
    */

    window.initDetailCandidaturePage = initDetailCandidaturePage;

})();