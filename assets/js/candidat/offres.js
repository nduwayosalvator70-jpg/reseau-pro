(function () {

    "use strict";

    const page = document.getElementById("offresPage");

    if (!page) {
        return;
    }

    const ACTION_URL = page.dataset.actionUrl;

    let currentOffers = [];
    let selectedOfferId = null;
    let selectedOffer = null;

    let currentFilters = {};
    let searchDebounceTimer = null;

    let applicationState = {
        offer: null,
        poste: null,
        documents: [],
        requirements: [],
        selectedDocuments: {},
        newDocuments: {},
        letter: ""
    };


    /* =========================================================
       UTILITAIRES
    ========================================================== */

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


    function nl2br(value) {

        return escapeHtml(value).replace(/\n/g, "<br>");
    }


    function postAction(payload) {

        const formData = new FormData();

        Object.keys(payload).forEach(key => {

            const value = payload[key];

            if (
                value !== null &&
                typeof value === "object" &&
                !Array.isArray(value)
            ) {

                Object.keys(value).forEach(subKey => {

                    formData.append(`${key}[${subKey}]`, value[subKey]);

                });

            } else {

                formData.append(key, value ?? "");

            }

        });

        return fetch(ACTION_URL, {
            method: "POST",
            credentials: "same-origin",
            headers: {
                "X-Requested-With": "XMLHttpRequest"
            },
            body: formData

        }).then(async response => {

            const data = await response.json();

            if (!response.ok && !data.message) {

                throw new Error("Une erreur serveur est survenue.");

            }

            return data;

        });

    }


    function debounce(fn, delay) {

        return function (...args) {

            clearTimeout(searchDebounceTimer);

            searchDebounceTimer = setTimeout(
                () => fn.apply(this, args),
                delay
            );

        };

    }


    function animateCounter(element, target) {

        if (!element) {
            return;
        }

        target = Number(target) || 0;

        const duration = 700;
        const startTime = performance.now();

        function step(now) {

            const progress = Math.min((now - startTime) / duration, 1);

            element.textContent = Math.floor(target * progress);

            if (progress < 1) {
                requestAnimationFrame(step);
            }

        }

        requestAnimationFrame(step);

    }


    /* =========================================================
       TOAST
    ========================================================== */

    function showToast(type, title, description = "") {

        const container = document.getElementById("ofToastContainer");

        if (!container) {
            return;
        }

        const icons = {
            success: "fa-circle-check",
            error: "fa-circle-exclamation",
            info: "fa-circle-info",
            warning: "fa-triangle-exclamation"
        };

        const toast = document.createElement("div");

        toast.className = `of-toast of-toast--${type}`;

        toast.innerHTML = `
            <div class="of-toast-icon">
                <i class="fa-solid ${icons[type] || icons.info}"></i>
            </div>
            <div class="of-toast-body">
                <strong>${escapeHtml(title)}</strong>
                ${description ? `<span>${escapeHtml(description)}</span>` : ""}
            </div>
            <button type="button" class="of-toast-close" aria-label="Fermer">
                <i class="fa-solid fa-xmark"></i>
            </button>
            <div class="of-toast-progress"><span></span></div>
        `;

        container.appendChild(toast);

        requestAnimationFrame(() => {
            toast.classList.add("is-open");
        });

        const close = () => {
            toast.classList.remove("is-open");
            setTimeout(() => toast.remove(), 250);
        };

        toast.querySelector(".of-toast-close").addEventListener("click", close);

        setTimeout(close, 3500);

    }


    /* =========================================================
       STATISTIQUES
    ========================================================== */

    function loadStats() {

        postAction({ action: "get_stats" })

        .then(res => {

            if (!res.success) {
                return;
            }

            animateCounter(document.getElementById("statDisponibles"), res.stats?.disponibles || 0);
            animateCounter(document.getElementById("statNouvelles"), res.stats?.nouvelles || 0);
            animateCounter(document.getElementById("statCandidatures"), res.stats?.candidatures || 0);
            animateCounter(document.getElementById("statSauvegardees"), res.stats?.sauvegardees || 0);

        })

        .catch(error => {
            console.error("Erreur statistiques :", error);
        });

    }


    /* =========================================================
       SKELETON
    ========================================================== */

    function skeletonOffersList(count = 5) {

        return Array.from({ length: count }, () => `
            <div class="of-skeleton-card">
                <div class="of-skeleton-top">
                    <div class="of-skeleton-logo"></div>
                    <div class="of-skeleton-content">
                        <div class="of-skeleton-line short"></div>
                        <div class="of-skeleton-line"></div>
                        <div class="of-skeleton-line tiny"></div>
                    </div>
                </div>
                <div class="of-skeleton-line"></div>
                <div class="of-skeleton-line short"></div>
            </div>
        `).join("");

    }


    /* =========================================================
       CHARGEMENT DES OFFRES
    ========================================================== */

    function buildFilterPayload(q) {

        const select = document.getElementById("ofSortSelect");

        return {
            action: "get_offers",
            q: q || "",
            tri: select ? select.value : "",
            ...currentFilters
        };

    }


    function loadOffers(q = "", requestedOfferId = 0) {

        const list = document.getElementById("ofOffersList");
        const count = document.getElementById("ofResultCount");

        if (!list || !count) {
            return;
        }

        list.innerHTML = skeletonOffersList(5);
        count.textContent = "Recherche en cours...";

        postAction(buildFilterPayload(q))

        .then(res => {

            if (!res.success) {

                list.innerHTML = `
                    <div class="of-error-state">
                        <i class="fa-solid fa-circle-exclamation"></i>
                        <h3>Impossible de charger les offres</h3>
                        <p>${escapeHtml(res.message || "Une erreur est survenue.")}</p>
                        <button type="button" class="of-btn-primary" id="ofRetryOffers">Réessayer</button>
                    </div>
                `;

                document.getElementById("ofRetryOffers")
                    ?.addEventListener("click", () => loadOffers(q));

                return;

            }

            currentOffers = res.resultats || [];

            renderOffersList(currentOffers);
            if (requestedOfferId) {

    selectOffer(requestedOfferId);

}

        })

        .catch(error => {

            console.error("Erreur chargement offres :", error);

            list.innerHTML = `
                <div class="of-error-state">
                    <i class="fa-solid fa-wifi"></i>
                    <h3>Connexion impossible</h3>
                    <p>Vérifiez votre connexion puis réessayez.</p>
                    <button type="button" class="of-btn-primary" id="ofRetryOffers">Réessayer</button>
                </div>
            `;

            document.getElementById("ofRetryOffers")
                ?.addEventListener("click", () => loadOffers(q));

        });

    }


    /* =========================================================
       LISTE DES OFFRES
    ========================================================== */

    function renderOffersList(offers) {

        const list = document.getElementById("ofOffersList");
        const countEl = document.getElementById("ofResultCount");

        if (!list || !countEl) {
            return;
        }

        if (!offers.length) {

            countEl.textContent = "Aucun résultat";

            list.innerHTML = `
                <div class="of-empty-state">
                    <div class="of-empty-state-icon">
                        <i class="fa-solid fa-magnifying-glass"></i>
                    </div>
                    <h3>Aucune offre trouvée</h3>
                    <p>Essayez de modifier votre recherche ou vos filtres.</p>
                    <button type="button" class="of-btn-light" id="ofResetFiltersBtn">Réinitialiser les filtres</button>
                </div>
            `;

            document.getElementById("ofResetFiltersBtn")
                ?.addEventListener("click", resetFilters);

            return;
        }

        countEl.textContent = `${offers.length} offre${offers.length > 1 ? "s" : ""} trouvée${offers.length > 1 ? "s" : ""}`;

        list.innerHTML = offers.map(offer => {

            const nombrePostes = Number(
                offer.nombre_postes ??
                offer.nombre_de_postes ??
                offer.nb_postes ??
                offer.postes_count ??
                0
            );

            return `
                <article
                    class="of-offer-card ${Number(offer.id_offre) === Number(selectedOfferId) ? "active" : ""}"
                    data-id="${escapeHtml(offer.id_offre)}"
                >
                    <div class="of-offer-accent"></div>

                    <div class="of-offer-card__top">

                        <div class="of-company-logo-wrap">
                            <img src="${escapeHtml(offer.entreprise_logo)}" class="of-offer-logo" alt="" loading="lazy">
                        </div>

                        <div class="of-offer-meta">
                            <div class="of-offer-company">${escapeHtml(offer.entreprise_nom)}</div>
                            <h3>${escapeHtml(offer.titre)}</h3>
                            <div class="of-offer-location">
                                <i class="fa-solid fa-location-dot"></i>
                                ${escapeHtml(offer.lieu)}
                            </div>
                        </div>

                        <div class="of-pertinence-badge" title="${escapeHtml(offer.label_pertinence || "")}">
                            <strong>${Number(offer.pourcentage) || 0}%</strong>
                            <small>match</small>
                        </div>

                    </div>

                    <div class="of-offer-card__badges">
                        ${(offer.badges || []).map(badge => `
                            <span class="of-badge of-badge--${escapeHtml(badge.type)}">
                                ${escapeHtml(badge.label)}
                            </span>
                        `).join("")}
                    </div>

                    <div class="of-offer-card__info">
                        <span>
                            <i class="fa-solid fa-file-contract"></i>
                            ${escapeHtml(formatContract(offer.type_contrat))}
                        </span>
                        <span>
                            <i class="fa-solid fa-briefcase"></i>
                            ${nombrePostes > 0 ? `${nombrePostes} poste${nombrePostes > 1 ? "s" : ""}` : "Postes à pourvoir"}
                        </span>
                        ${offer.teletravail ? `
                            <span>
                                <i class="fa-solid fa-house-laptop"></i>
                                Télétravail
                            </span>
                        ` : ""}
                    </div>

                    <div class="of-offer-card__bottom">
                        <strong><i class="fa-solid fa-users"></i> Recrutement</strong>
                        <span>Limite : ${escapeHtml(offer.date_limite)}</span>
                    </div>

                </article>
            `;

        }).join("");


        list.querySelectorAll(".of-offer-card").forEach(card => {

            card.addEventListener("click", () => {
                selectOffer(parseInt(card.dataset.id, 10));
            });

        });

    }


    function formatContract(value) {

        const labels = {
            cdi: "CDI",
            cdd: "CDD",
            stage: "Stage",
            freelance: "Freelance",
            temps_partiel: "Temps partiel"
        };

        return labels[value] || value || "Non précisé";

    }


    function formatExperience(value) {

        const labels = {
            debutant: "Débutant",
            junior: "Junior",
            intermediaire: "Intermédiaire",
            senior: "Senior",
            expert: "Expert"
        };

        return labels[value] || value || "Non précisé";

    }


    /* =========================================================
       FILTRES
    ========================================================== */

    function updateFilterCount() {

        const countEl = document.getElementById("ofFilterCount");

        if (!countEl) {
            return;
        }

        let count = 0;

        Object.values(currentFilters).forEach(value => {

            if (value !== "" && value !== null && value !== undefined && value !== "0") {
                count++;
            }

        });

        countEl.textContent = count;
        countEl.classList.toggle("has-value", count > 0);

    }


    function resetFilters() {

        currentFilters = {};

        document.querySelectorAll("#ofFiltersOverlay input").forEach(input => {

            if (input.type === "checkbox") {
                input.checked = false;
            } else {
                input.value = "";
            }

        });

        const typeContrat = document.getElementById("filterTypeContrat");
        if (typeContrat) {
            typeContrat.value = "";
        }

        const niveau = document.getElementById("filterNiveau");
        if (niveau) {
            niveau.value = "";
        }

        updateFilterCount();

        const search = document.getElementById("ofSearchInput");

        loadOffers(search ? search.value.trim() : "");

    }


    /* =========================================================
       DÉTAIL DE L'OFFRE
    ========================================================== */

    function selectOffer(idOffre) {

        selectedOfferId = idOffre;

        document.querySelectorAll(".of-offer-card").forEach(card => {

            card.classList.toggle(
                "active",
                parseInt(card.dataset.id, 10) === idOffre
            );

        });

        const emptyEl = document.getElementById("ofDetailEmpty");
        const contentEl = document.getElementById("ofDetailContent");

        if (!emptyEl || !contentEl) {
            return;
        }

        emptyEl.style.display = "none";
        contentEl.style.display = "block";

        contentEl.innerHTML = `
            <div class="of-loading">
                <div class="of-spinner"></div>
                <p>Chargement de la campagne...</p>
            </div>
        `;

        if (window.innerWidth <= 1100) {
            document.getElementById("ofMain")?.classList.add("of-main--show-detail");
        }

        postAction({ action: "get_offer_detail", id_offre: idOffre })

        .then(res => {

            if (!res.success) {

                contentEl.innerHTML = `
                    <div class="of-error-state">
                        <i class="fa-solid fa-circle-exclamation"></i>
                        <h3>Offre indisponible</h3>
                        <p>${escapeHtml(res.message || "Cette offre est indisponible.")}</p>
                    </div>
                `;

                return;
            }

            selectedOffer = res.offre;

            renderOfferDetail(contentEl, res.offre);

        })

        .catch(error => {

            console.error("Erreur détail :", error);

            contentEl.innerHTML = `
                <div class="of-error-state">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                    <h3>Erreur de chargement</h3>
                    <p>Impossible de récupérer les informations de cette campagne.</p>
                </div>
            `;

        });

    }


    /* =========================================================
       RENDU DU DÉTAIL
    ========================================================== */

    function renderOfferDetail(container, offer) {

        const postes = Array.isArray(offer.postes) ? offer.postes : [];

        const timelineClass = offer.expiree
            ? "expiree"
            : (offer.expire_bientot ? "urgent" : "");

        const nbCandidatures = Array.isArray(offer.candidatures)
            ? offer.candidatures.length
            : (offer.nb_candidatures ?? 0);


        container.innerHTML = `

            <button type="button" class="of-back-btn" id="ofBackBtn">
                <i class="fa-solid fa-arrow-left"></i>
                Retour aux offres
            </button>

            <div class="of-detail-hero">

                <div class="of-detail-company-logo">
                    <img src="${escapeHtml(offer.entreprise_logo)}" alt="">
                </div>

                <div class="of-detail-header-info">

                    <div class="of-detail-company-name">${escapeHtml(offer.entreprise_nom)}</div>

                    <h1>${escapeHtml(offer.titre)}</h1>

                    <div class="of-detail-location">
                        <span>
                            <i class="fa-solid fa-location-dot"></i>
                            ${escapeHtml(offer.lieu)}
                        </span>
                        ${offer.entreprise_secteur ? `
                            <span>
                                <i class="fa-solid fa-building"></i>
                                ${escapeHtml(offer.entreprise_secteur)}
                            </span>
                        ` : ""}
                    </div>

                    <div class="of-detail-badges">
                        ${renderDetailBadges(offer)}
                    </div>

                </div>

            </div>


            <div class="of-detail-quickinfo">

                <div>
                    <i class="fa-solid fa-file-contract"></i>
                    <span>
                        <small>Contrat</small>
                        <strong>${escapeHtml(formatContract(offer.type_contrat))}</strong>
                    </span>
                </div>

                <div>
                    <i class="fa-solid fa-briefcase"></i>
                    <span>
                        <small>Postes proposés</small>
                        <strong>${postes.length}</strong>
                    </span>
                </div>

                <div>
                    <i class="fa-solid fa-users"></i>
                    <span>
                        <small>Candidatures reçues</small>
                        <strong>${nbCandidatures}</strong>
                    </span>
                </div>

                <div>
                    <i class="fa-solid fa-calendar-check"></i>
                    <span>
                        <small>Date limite</small>
                        <strong>${escapeHtml(offer.date_limite)}</strong>
                    </span>
                </div>

            </div>


            <div class="of-detail-callout">
                <div class="of-callout-icon">
                    <i class="fa-solid fa-bullhorn"></i>
                </div>
                <div>
                    <strong>Campagne de recrutement</strong>
                    <span>
                        Cette entreprise recrute pour
                        ${postes.length} poste${postes.length > 1 ? "s" : ""}.
                    </span>
                </div>
            </div>


            <div class="of-timeline ${timelineClass}">

                <div class="of-timeline-step">
                    <span>Publication</span>
                    <small>${escapeHtml(offer.date_publication)}</small>
                </div>

                <div class="of-timeline-line"></div>

                <div class="of-timeline-step active">
                    <span>Aujourd'hui</span>
                </div>

                <div class="of-timeline-line"></div>

                <div class="of-timeline-step">
                    <span>Date limite</span>
                    <small>${escapeHtml(offer.date_limite)}</small>
                </div>

            </div>


            <div class="of-detail-section">
                <div class="of-content-heading">
                    <span>Campagne</span>
                    <h3>Présentation</h3>
                </div>
                ${offer.description
                    ? `<p>${nl2br(offer.description)}</p>`
                    : emptyPanel("Aucune présentation générale n'a été renseignée.")
                }
            </div>


            <div class="of-detail-section">
                <div class="of-content-heading">
                    <span>Postes disponibles</span>
                    <h3>Choisissez le poste qui vous intéresse</h3>
                </div>
                <div class="of-postes-list">
                    ${postes.length
                        ? postes.map(poste => renderPosteCard(poste, offer)).join("")
                        : emptyPanel("Aucun poste n'est actuellement associé à cette campagne.")
                    }
                </div>
            </div>


            <div class="of-detail-section">
                <div class="of-content-heading">
                    <span>Organisation</span>
                    <h3>À propos de l'entreprise</h3>
                </div>
                ${renderEntreprise(offer)}
            </div>


            <div class="of-detail-actions">

                <button type="button" class="of-btn-primary of-btn-large" id="ofApplyBtn" ${offer.expiree ? "disabled" : ""}>
                    ${offer.expiree
                        ? `<i class="fa-solid fa-lock"></i> Campagne expirée`
                        : `<i class="fa-solid fa-paper-plane"></i> Choisir un poste et postuler`
                    }
                </button>

                <button type="button" class="of-btn-icon-large ${offer.deja_sauvegardee ? "active" : ""}" id="ofSaveBtn" title="Sauvegarder">
                    <i class="fa-${offer.deja_sauvegardee ? "solid" : "regular"} fa-bookmark"></i>
                </button>

                <button type="button" class="of-btn-icon-large" id="ofShareBtn" title="Partager">
                    <i class="fa-solid fa-share-nodes"></i>
                </button>

                <button type="button" class="of-btn-icon-large" id="ofReportBtn" title="Signaler">
                    <i class="fa-solid fa-flag"></i>
                </button>

            </div>

        `;

        wireDetailActions(container, offer);
        wirePosteSelection(container, offer);

    }


    /* =========================================================
       CARTE POSTE
    ========================================================== */

    function renderPosteCard(poste, offer) {

        const competences = Array.isArray(poste.competences) ? poste.competences : [];
        const documentsRequis = Array.isArray(poste.documents_requis) ? poste.documents_requis : [];
        const dejaPostule = Boolean(poste.deja_postule);

        return `
            <article class="of-poste-card ${dejaPostule ? "is-applied" : ""}" data-poste-id="${escapeHtml(poste.id_poste)}">

                <div class="of-poste-card-header">
                    <div>
                        <span class="of-poste-eyebrow">Poste</span>
                        <h4>${escapeHtml(poste.titre_poste)}</h4>
                    </div>
                    ${dejaPostule ? `
                        <span class="of-badge of-badge--postule">
                            <i class="fa-solid fa-check"></i>
                            Déjà postulé
                        </span>
                    ` : ""}
                </div>

                <div class="of-poste-meta">
                    <span>
                        <i class="fa-solid fa-user-group"></i>
                        ${Number(poste.nombre_de_candidats_voulus) || 1}
                        candidat${Number(poste.nombre_de_candidats_voulus) > 1 ? "s" : ""}
                        recherché${Number(poste.nombre_de_candidats_voulus) > 1 ? "s" : ""}
                    </span>
                    <span>
                        <i class="fa-solid fa-layer-group"></i>
                        ${escapeHtml(formatExperience(poste.niveau_experience))}
                    </span>
                </div>

                ${poste.description ? `
                    <div class="of-poste-description">
                        <strong>Description</strong>
                        <p>${nl2br(poste.description)}</p>
                    </div>
                ` : ""}

                ${poste.profil_recherche ? `
                    <div class="of-poste-description">
                        <strong>Profil recherché</strong>
                        <p>${nl2br(poste.profil_recherche)}</p>
                    </div>
                ` : ""}

                ${competences.length ? `
                    <div class="of-poste-block">
                        <strong>Compétences</strong>
                        <div class="of-competences-chips">
                            ${competences.map(competence => `
                                <span class="of-comp-chip ${competence.possede ? "possede" : ""}">
                                    <i class="fa-solid ${competence.possede ? "fa-check" : "fa-plus"}"></i>
                                    ${escapeHtml(competence.nom)}
                                </span>
                            `).join("")}
                        </div>
                    </div>
                ` : ""}

                ${documentsRequis.length ? `
                    <div class="of-poste-block">
                        <strong>Documents demandés</strong>
                        <div class="of-poste-documents">
                            ${documentsRequis.map(doc => `
                                <span>
                                    <i class="fa-solid ${documentIcon(doc.type_document)}"></i>
                                    ${escapeHtml(doc.label)}
                                    ${doc.obligatoire ? `<small>obligatoire</small>` : ""}
                                </span>
                            `).join("")}
                        </div>
                    </div>
                ` : ""}

                <div class="of-poste-action">
                    ${dejaPostule
                        ? `
                            <button type="button" class="of-btn-light" disabled>
                                <i class="fa-solid fa-circle-check"></i>
                                Candidature envoyée
                            </button>
                          `
                        : offer.expiree
                            ? `
                                <button type="button" class="of-btn-light" disabled>
                                    <i class="fa-solid fa-lock"></i>
                                    Campagne expirée
                                </button>
                              `
                            : `
                                <button type="button" class="of-btn-primary of-select-poste" data-poste-id="${escapeHtml(poste.id_poste)}">
                                    <i class="fa-solid fa-paper-plane"></i>
                                    Postuler à ce poste
                                </button>
                              `
                    }
                </div>

            </article>
        `;

    }


    /* =========================================================
       SÉLECTION DU POSTE
    ========================================================== */

    function wirePosteSelection(container, offer) {

        container.querySelectorAll(".of-select-poste").forEach(button => {

            button.addEventListener("click", event => {

                event.stopPropagation();

                const idPoste = parseInt(button.dataset.posteId, 10);

                const poste = (offer.postes || []).find(
                    item => Number(item.id_poste) === idPoste
                );

                if (!poste) {

                    showToast("error", "Poste introuvable", "Impossible de sélectionner ce poste.");

                    return;
                }

                openApplyModal(offer, poste);

            });

        });

    }


    /* =========================================================
       ENTREPRISE
    ========================================================== */

    function renderEntreprise(offer) {

        return `
            <div class="of-entreprise-card">

                <img src="${escapeHtml(offer.entreprise_logo)}" alt="">

                <div>
                    <span>Entreprise</span>
                    <h3>${escapeHtml(offer.entreprise_nom)}</h3>
                    ${offer.entreprise_secteur ? `<p class="of-entreprise-secteur">${escapeHtml(offer.entreprise_secteur)}</p>` : ""}
                </div>

                <div class="of-entreprise-details">
                    ${offer.entreprise_adresse ? `
                        <p><i class="fa-solid fa-location-dot"></i> ${escapeHtml(offer.entreprise_adresse)}</p>
                    ` : ""}
                    ${offer.entreprise_annee ? `
                        <p><i class="fa-solid fa-calendar"></i> Créée en ${escapeHtml(offer.entreprise_annee)}</p>
                    ` : ""}
                </div>

                ${offer.entreprise_description ? `
                    <p class="of-entreprise-desc">${nl2br(offer.entreprise_description)}</p>
                ` : ""}

                ${offer.entreprise_site_web ? `
                    <a href="${escapeHtml(offer.entreprise_site_web)}" target="_blank" rel="noopener noreferrer" class="of-btn-light">
                        Voir le site
                        <i class="fa-solid fa-arrow-up-right-from-square"></i>
                    </a>
                ` : ""}

            </div>
        `;

    }


    /* =========================================================
       BADGES
    ========================================================== */

    function renderDetailBadges(offer) {

        const badges = [];

        if (offer.nouveau) {
            badges.push(`
                <span class="of-badge of-badge--nouveau">
                    <i class="fa-solid fa-sparkles"></i>
                    Nouveau
                </span>
            `);
        }

        if (offer.expire_bientot) {
            badges.push(`
                <span class="of-badge of-badge--urgent">
                    <i class="fa-solid fa-clock"></i>
                    Expire bientôt
                </span>
            `);
        }

        if (offer.teletravail) {
            badges.push(`
                <span class="of-badge of-badge--teletravail">
                    <i class="fa-solid fa-house-laptop"></i>
                    Télétravail
                </span>
            `);
        }

        if (offer.deja_sauvegardee) {
            badges.push(`
                <span class="of-badge of-badge--sauvegardee">
                    <i class="fa-solid fa-bookmark"></i>
                    Sauvegardée
                </span>
            `);
        }

        return badges.join("");

    }


    function emptyPanel(message) {

        return `
            <div class="of-panel-empty">
                <i class="fa-solid fa-circle-info"></i>
                <p>${escapeHtml(message)}</p>
            </div>
        `;

    }


    /* =========================================================
       ACTIONS DÉTAIL
    ========================================================== */

    function wireDetailActions(container, offer) {

        const applyBtn = document.getElementById("ofApplyBtn");

        if (applyBtn && !offer.expiree) {

            applyBtn.addEventListener("click", () => {

                const firstAvailablePoste = (offer.postes || []).find(
                    poste => !poste.deja_postule
                );

                if (firstAvailablePoste) {

                    openApplyModal(offer, firstAvailablePoste);

                } else {

                    showToast("info", "Candidature", "Vous avez déjà postulé à tous les postes disponibles.");

                }

            });

        }


        const saveBtn = document.getElementById("ofSaveBtn");

        saveBtn?.addEventListener("click", function () {

            const isSaved = this.classList.contains("active");
            const action = isSaved ? "remove_saved_offer" : "save_offer";

            this.disabled = true;

            postAction({ action, id_offre: offer.id_offre })

            .then(res => {

                this.disabled = false;

                if (!res.success) {

                    showToast("error", "Erreur", res.message);

                    return;

                }

                this.classList.toggle("active");

                const icon = this.querySelector("i");

                if (icon) {

                    icon.className = this.classList.contains("active")
                        ? "fa-solid fa-bookmark"
                        : "fa-regular fa-bookmark";

                }

                showToast(
                    "success",
                    this.classList.contains("active") ? "Offre sauvegardée" : "Offre retirée",
                    this.classList.contains("active")
                        ? "Vous pourrez la retrouver dans vos offres sauvegardées."
                        : "L'offre a été retirée de vos favoris."
                );

                loadStats();

                updateOfferCardSavedState(offer.id_offre, this.classList.contains("active"));

            })

            .catch(error => {

                this.disabled = false;

                console.error(error);

                showToast("error", "Erreur", "Impossible de modifier vos favoris.");

            });

        });


        document.getElementById("ofShareBtn")?.addEventListener("click", () => openShareModal(offer));

        document.getElementById("ofReportBtn")?.addEventListener("click", () => openReportModal(offer));

        document.getElementById("ofBackBtn")?.addEventListener("click", () => {

            document.getElementById("ofMain")?.classList.remove("of-main--show-detail");

        });

    }


    function updateOfferCardSavedState(idOffre, saved) {

        const card = document.querySelector(`.of-offer-card[data-id="${idOffre}"]`);

        if (!card) {
            return;
        }

        const badges = card.querySelector(".of-offer-card__badges");

        if (!badges) {
            return;
        }

        const existing = badges.querySelector(".of-badge--sauvegardee");

        if (saved && !existing) {

            badges.insertAdjacentHTML("beforeend", `
                <span class="of-badge of-badge--sauvegardee">
                    <i class="fa-solid fa-bookmark"></i>
                    Sauvegardée
                </span>
            `);

        }

        if (!saved && existing) {
            existing.remove();
        }

    }


    /* =========================================================
       CANDIDATURE
    ========================================================== */

    function openApplyModal(offer, poste) {

        const modal = document.getElementById("ofApplyModal");
        const body = document.getElementById("ofApplyModalBody");

        if (!modal || !body) {
            return;
        }

        applicationState = {
            offer,
            poste,
            documents: [],
            requirements: poste.documents_requis || [],
            selectedDocuments: {},
            newDocuments: {},
            letter: ""
        };

        document.getElementById("ofApplyModalTitle").textContent =
            "Postuler — " + poste.titre_poste;

        updateApplicationProgress(1);

        body.innerHTML = `
            <div class="of-loading">
                <div class="of-spinner"></div>
                <p>Préparation de votre candidature...</p>
            </div>
        `;

        modal.classList.add("is-open");
        modal.setAttribute("aria-hidden", "false");

        postAction({ action: "get_documents" })

        .then(res => {

            if (!res.success) {

                body.innerHTML = applicationError(res.message);

                return;

            }

            applicationState.documents = res.documents || [];

            renderApplicationDocuments();

        })

        .catch(error => {

            console.error(error);

            body.innerHTML = applicationError("Impossible de charger vos documents.");

        });

    }


    /* =========================================================
       DOCUMENTS
    ========================================================== */

    const OF_UPLOAD_MAX_SIZE = 5 * 1024 * 1024; // 5 Mo
    const OF_UPLOAD_ALLOWED_EXTENSIONS = ["pdf", "doc", "docx"];


    function renderApplicationDocuments() {

        const body = document.getElementById("ofApplyModalBody");
        const requirements = applicationState.requirements;

        if (!requirements.length) {

            body.innerHTML = `
                <div class="of-application-step">

                    <div class="of-application-heading">
                        <div class="of-application-icon"><i class="fa-solid fa-file-circle-check"></i></div>
                        <div>
                            <span>Étape 1</span>
                            <h3>Documents de candidature</h3>
                            <p>Aucun document particulier n'a été demandé pour ce poste.</p>
                        </div>
                    </div>

                    <div class="of-no-document-required">
                        <i class="fa-solid fa-circle-check"></i>
                        <div>
                            <strong>Vous pouvez continuer</strong>
                            <span>Passez directement à votre lettre de motivation.</span>
                        </div>
                    </div>

                    <div class="of-modal-footer">
                        <button type="button" class="of-btn-light of-closeModal">Annuler</button>
                        <button type="button" class="of-btn-primary" id="ofApplicationDocumentsNext">
                            Continuer
                            <i class="fa-solid fa-arrow-right"></i>
                        </button>
                    </div>

                </div>
            `;

            document.getElementById("ofApplicationDocumentsNext")
                ?.addEventListener("click", renderApplicationLetter);

            return;

        }

        body.innerHTML = `
            <div class="of-application-step">

                <div class="of-application-heading">
                    <div class="of-application-icon"><i class="fa-solid fa-folder-open"></i></div>
                    <div>
                        <span>Étape 1</span>
                        <h3>Préparez vos documents</h3>
                        <p>
                            Sélectionnez un document existant ou ajoutez-en un nouveau pour le poste
                            « ${escapeHtml(applicationState.poste.titre_poste)} ».
                        </p>
                    </div>
                </div>

                <div class="of-document-requirements">
                    ${requirements.map(requirement => renderDocumentRequirement(requirement)).join("")}
                </div>

                <div class="of-document-tip">
                    <i class="fa-solid fa-lightbulb"></i>
                    <span>Vous pouvez sélectionner un document déjà enregistré ou en ajouter un nouveau directement ici.</span>
                </div>

                <div class="of-modal-footer">
                    <button type="button" class="of-btn-light of-closeModal">Annuler</button>
                    <button type="button" class="of-btn-primary" id="ofApplicationDocumentsNext">
                        Continuer
                        <i class="fa-solid fa-arrow-right"></i>
                    </button>
                </div>

            </div>
        `;

        wireDocumentChoices();

        document.getElementById("ofApplicationDocumentsNext")
            ?.addEventListener("click", validateDocumentsStep);

    }


    function renderDocumentRequirement(requirement) {

        const type = requirement.type_document;
        const required = Boolean(requirement.obligatoire);
        const newFile = applicationState.newDocuments[type];

        const documents = applicationState.documents.filter(
            doc => doc.type_document === type
        );

        let bodyHtml;

        if (newFile) {

            bodyHtml = renderNewDocumentPreview(type, newFile);

        } else if (documents.length) {

            bodyHtml = `
                <div class="of-candidate-documents">
                    ${documents.map(doc => renderCandidateDocument(doc, type)).join("")}
                </div>

                <button type="button" class="of-add-document-btn" data-document-type="${escapeHtml(type)}">
                    <i class="fa-solid fa-plus"></i>
                    Ajouter un nouveau fichier
                </button>

                <input
                    type="file"
                    class="of-document-file-input"
                    data-document-type="${escapeHtml(type)}"
                    accept=".pdf,.doc,.docx"
                    hidden
                >
            `;

        } else {

            bodyHtml = `
                <div class="of-document-missing">
                    <i class="fa-solid fa-file-circle-xmark"></i>
                    <div>
                        <strong>Aucun document disponible</strong>
                        <span>Vous n'avez aucun ${escapeHtml(requirement.label || type)} enregistré.</span>
                    </div>
                </div>

                <button type="button" class="of-add-document-btn of-add-document-btn--primary" data-document-type="${escapeHtml(type)}">
                    <i class="fa-solid fa-upload"></i>
                    Choisir un fichier
                </button>

                <input
                    type="file"
                    class="of-document-file-input"
                    data-document-type="${escapeHtml(type)}"
                    accept=".pdf,.doc,.docx"
                    hidden
                >
            `;

        }

        return `
            <section class="of-document-requirement ${required ? "is-required" : "is-optional"}" data-document-type="${escapeHtml(type)}">

                <div class="of-requirement-header">

                    <div class="of-requirement-title">
                        <span class="of-requirement-icon"><i class="fa-solid ${documentIcon(type)}"></i></span>
                        <div>
                            <h4>${escapeHtml(requirement.label || type)}</h4>
                            <span>${required ? "Obligatoire" : "Facultatif"}</span>
                        </div>
                    </div>

                    ${required
                        ? `<span class="of-required-mark">Requis</span>`
                        : `<span class="of-optional-mark">Facultatif</span>`
                    }

                </div>

                ${bodyHtml}

            </section>
        `;

    }


    function renderCandidateDocument(doc, type) {

        const checked = applicationState.selectedDocuments[type] == doc.id_document;

        return `
            <label class="of-candidate-document">

                <input
                    type="radio"
                    name="document_${escapeHtml(type)}"
                    value="${escapeHtml(doc.id_document)}"
                    data-document-type="${escapeHtml(type)}"
                    ${checked ? "checked" : ""}
                >

                <span class="of-document-radio"></span>

                <span class="of-document-file-icon"><i class="fa-solid ${documentIcon(type)}"></i></span>

                <span class="of-document-info">
                    <strong>${escapeHtml(doc.nom_fichier)}</strong>
                    <span>
                        ${escapeHtml(doc.extension || "")}
                        ${doc.taille ? `• ${escapeHtml(doc.taille)}` : ""}
                        ${doc.date ? `• ${escapeHtml(doc.date)}` : ""}
                    </span>
                </span>

                ${doc.est_principal ? `<span class="of-principal-document">Principal</span>` : ""}

            </label>
        `;

    }


    function renderNewDocumentPreview(type, file) {

        return `
            <div class="of-new-document">

                <span class="of-new-document-icon"><i class="fa-solid fa-circle-check"></i></span>

                <span class="of-new-document-info">
                    <strong>${escapeHtml(file.name)}</strong>
                    <small>Nouveau document — sera ajouté à vos documents</small>
                </span>

                <button type="button" class="of-new-document-change" data-document-type="${escapeHtml(type)}">
                    Modifier
                </button>

            </div>

            <input
                type="file"
                class="of-document-file-input"
                data-document-type="${escapeHtml(type)}"
                accept=".pdf,.doc,.docx"
                hidden
            >
        `;

    }


    function wireDocumentChoices() {

        document.querySelectorAll(".of-candidate-document input").forEach(input => {

            input.addEventListener("change", function () {

                applicationState.selectedDocuments[this.dataset.documentType] =
                    parseInt(this.value, 10);

                this.closest(".of-document-requirement")?.classList.remove("has-error");

            });

        });

        document.querySelectorAll(".of-add-document-btn, .of-new-document-change").forEach(button => {

            button.addEventListener("click", function () {

                const type = this.dataset.documentType;

                const input = document.querySelector(
                    `.of-document-file-input[data-document-type="${type}"]`
                );

                input?.click();

            });

        });

        document.querySelectorAll(".of-document-file-input").forEach(input => {

            input.addEventListener("change", function () {

                const file = this.files && this.files[0]
                    ? this.files[0]
                    : null;

                handleNewDocumentSelected(this.dataset.documentType, file);

            });

        });

    }


    function handleNewDocumentSelected(type, file) {

        if (!file) {
            return;
        }

        const extension = (file.name.split(".").pop() || "").toLowerCase();

        if (!OF_UPLOAD_ALLOWED_EXTENSIONS.includes(extension)) {

            showToast("warning", "Format non autorisé", "Utilisez uniquement PDF, DOC ou DOCX.");

            return;
        }

        if (file.size > OF_UPLOAD_MAX_SIZE) {

            showToast("warning", "Fichier trop volumineux", "La taille maximale est de 5 Mo.");

            return;
        }

        applicationState.newDocuments[type] = file;

        delete applicationState.selectedDocuments[type];

        renderApplicationDocuments();

    }


    function validateDocumentsStep() {

        const requirements = applicationState.requirements;

        let missingRequired = [];

        requirements.forEach(requirement => {

            const type = requirement.type_document;

            const hasExisting = Boolean(applicationState.selectedDocuments[type]);
            const hasNew = Boolean(applicationState.newDocuments[type]);

            if (requirement.obligatoire && !hasExisting && !hasNew) {

                missingRequired.push(requirement.label || type);

                document.querySelector(`[data-document-type="${type}"]`)
                    ?.classList.add("has-error");

            }

        });

        if (missingRequired.length) {

            showToast("warning", "Documents requis", `Sélectionnez ou ajoutez : ${missingRequired.join(", ")}.`);

            return;

        }

        renderApplicationLetter();

    }


    /* =========================================================
       LETTRE DE MOTIVATION
    ========================================================== */

    function renderApplicationLetter() {

        updateApplicationProgress(2);

        const body = document.getElementById("ofApplyModalBody");

        body.innerHTML = `
            <div class="of-application-step">

                <div class="of-application-heading">
                    <div class="of-application-icon"><i class="fa-solid fa-pen-nib"></i></div>
                    <div>
                        <span>Étape 2</span>
                        <h3>Lettre de motivation</h3>
                        <p>
                            Expliquez pourquoi vous souhaitez rejoindre l'entreprise pour le poste
                            « ${escapeHtml(applicationState.poste.titre_poste)} ».
                        </p>
                    </div>
                </div>

                <div class="of-letter-wrapper">

                    <textarea
                        id="ofLettreTextarea"
                        maxlength="2000"
                        rows="9"
                        placeholder="Expliquez pourquoi ce poste vous intéresse, ce que vous pouvez apporter à l'entreprise et pourquoi votre profil correspond..."
                    >${escapeHtml(applicationState.letter)}</textarea>

                    <div class="of-letter-footer">
                        <span>Votre lettre peut être concise et personnalisée.</span>
                        <strong><span id="ofCharCount">${applicationState.letter.length}</span> / 2000</strong>
                    </div>

                </div>

                <div class="of-letter-tip">
                    <i class="fa-solid fa-circle-info"></i>
                    <span>Une lettre personnalisée augmente la qualité de votre candidature.</span>
                </div>

                <div class="of-modal-footer">
                    <button type="button" class="of-btn-light" id="ofApplicationLetterBack">
                        <i class="fa-solid fa-arrow-left"></i>
                        Retour
                    </button>
                    <button type="button" class="of-btn-primary" id="ofApplicationLetterNext">
                        Vérifier ma candidature
                        <i class="fa-solid fa-arrow-right"></i>
                    </button>
                </div>

            </div>
        `;

        const textarea = document.getElementById("ofLettreTextarea");

        textarea.addEventListener("input", function () {

            applicationState.letter = this.value;

            document.getElementById("ofCharCount").textContent = this.value.length;

        });

        document.getElementById("ofApplicationLetterBack")
            ?.addEventListener("click", () => {

                updateApplicationProgress(1);
                renderApplicationDocuments();

            });

        document.getElementById("ofApplicationLetterNext")
            ?.addEventListener("click", () => {

                applicationState.letter = textarea.value.trim();

                renderApplicationConfirmation();

            });

    }


    /* =========================================================
       CONFIRMATION
    ========================================================== */

    function renderApplicationConfirmation() {

        updateApplicationProgress(3);

        const body = document.getElementById("ofApplyModalBody");
        const selected = applicationState.selectedDocuments;
        const newDocs = applicationState.newDocuments;

        const totalDocuments =
            Object.keys(selected).length + Object.keys(newDocs).length;

        const documentsHtml = applicationState.requirements.map(requirement => {

            const type = requirement.type_document;
            const newFile = newDocs[type];

            if (newFile) {

                return `
                    <div class="of-confirm-document">
                        <span class="of-confirm-document-icon"><i class="fa-solid ${documentIcon(type)}"></i></span>
                        <span>
                            <strong>${escapeHtml(requirement.label || type)}</strong>
                            <small>${escapeHtml(newFile.name)}</small>
                        </span>
                        <i class="fa-solid fa-circle-check"></i>
                    </div>
                `;

            }

            const id = selected[type];

            const doc = applicationState.documents.find(
                item => Number(item.id_document) === Number(id)
            );

            if (!doc) {

                return `
                    <div class="of-confirm-document is-empty">
                        <i class="fa-solid fa-minus"></i>
                        <span>${escapeHtml(requirement.label || type)}</span>
                        <small>Aucun document</small>
                    </div>
                `;

            }

            return `
                <div class="of-confirm-document">
                    <span class="of-confirm-document-icon"><i class="fa-solid ${documentIcon(type)}"></i></span>
                    <span>
                        <strong>${escapeHtml(requirement.label || type)}</strong>
                        <small>${escapeHtml(doc.nom_fichier)}</small>
                    </span>
                    <i class="fa-solid fa-circle-check"></i>
                </div>
            `;

        }).join("");


        body.innerHTML = `
            <div class="of-application-step">

                <div class="of-application-heading">
                    <div class="of-application-icon"><i class="fa-solid fa-shield-check"></i></div>
                    <div>
                        <span>Étape 3</span>
                        <h3>Vérifiez votre candidature</h3>
                        <p>Tout est prêt. Vérifiez les informations avant l'envoi définitif.</p>
                    </div>
                </div>

                <div class="of-confirm-offer">
                    <img src="${escapeHtml(applicationState.offer.entreprise_logo)}" alt="">
                    <div>
                        <span>${escapeHtml(applicationState.offer.entreprise_nom)}</span>
                        <strong>${escapeHtml(applicationState.offer.titre)}</strong>
                    </div>
                </div>

                <div class="of-confirm-section">
                    <div class="of-confirm-section-header"><h4>Poste choisi</h4></div>
                    <div class="of-confirm-letter">
                        <strong>${escapeHtml(applicationState.poste.titre_poste)}</strong>
                        <br>
                        <small>${escapeHtml(formatExperience(applicationState.poste.niveau_experience))}</small>
                    </div>
                </div>

                <div class="of-confirm-section">
                    <div class="of-confirm-section-header">
                        <h4>Documents</h4>
                        <span>${totalDocuments} sélectionné(s)</span>
                    </div>
                    <div class="of-confirm-documents">
                        ${documentsHtml || `
                            <div class="of-confirm-document is-empty">
                                <i class="fa-solid fa-file"></i>
                                <span>Aucun document particulier</span>
                            </div>
                        `}
                    </div>
                </div>

                <div class="of-confirm-section">
                    <div class="of-confirm-section-header"><h4>Lettre de motivation</h4></div>
                    <div class="of-confirm-letter">
                        ${applicationState.letter
                            ? nl2br(applicationState.letter)
                            : `<em>Aucune lettre de motivation.</em>`
                        }
                    </div>
                </div>

                <div class="of-confirm-notice">
                    <i class="fa-solid fa-lock"></i>
                    <span>En envoyant votre candidature, vous confirmez que les informations et documents transmis sont exacts.</span>
                </div>

                <div class="of-modal-footer">
                    <button type="button" class="of-btn-light" id="ofApplicationConfirmBack">
                        <i class="fa-solid fa-arrow-left"></i>
                        Modifier
                    </button>
                    <button type="button" class="of-btn-primary" id="ofApplicationSubmit">
                        <i class="fa-solid fa-paper-plane"></i>
                        Envoyer ma candidature
                    </button>
                </div>

            </div>
        `;

        document.getElementById("ofApplicationConfirmBack")
            ?.addEventListener("click", renderApplicationLetter);

        document.getElementById("ofApplicationSubmit")
            ?.addEventListener("click", submitApplication);

    }


    /* =========================================================
       ENVOI CANDIDATURE
    ========================================================== */

    function submitApplication() {

        const button = document.getElementById("ofApplicationSubmit");

        if (!button) {
            return;
        }

        if (!applicationState.offer || !applicationState.poste) {

            showToast("error", "Poste non sélectionné", "Veuillez choisir le poste auquel vous souhaitez postuler.");

            return;

        }

        button.disabled = true;

        button.innerHTML = `<span class="of-button-spinner"></span> Envoi en cours...`;

        const formData = new FormData();

        formData.append("action", "apply_offer");
        formData.append("id_offre", applicationState.offer.id_offre);
        formData.append("id_poste", applicationState.poste.id_poste);
        formData.append("lettre_motivation", applicationState.letter);

        Object.entries(applicationState.selectedDocuments).forEach(([type, idDocument]) => {

            formData.append(`documents[${type}]`, idDocument);

        });

        Object.entries(applicationState.newDocuments).forEach(([type, file]) => {

            formData.append(`new_documents[${type}]`, file, file.name);

        });

        fetch(ACTION_URL, {

            method: "POST",
            credentials: "same-origin",
            headers: { "X-Requested-With": "XMLHttpRequest" },
            body: formData

        })

        .then(response => response.json())

        .then(res => {

            if (!res.success) {

                button.disabled = false;

                button.innerHTML = `<i class="fa-solid fa-paper-plane"></i> Envoyer ma candidature`;

                showToast("error", "Candidature non envoyée", res.message || "Une erreur est survenue.");

                return;

            }

            renderApplicationSuccess();

            showToast("success", "Candidature envoyée", "Votre candidature a bien été transmise au recruteur.");

            loadStats();

            setTimeout(() => {

                selectOffer(applicationState.offer.id_offre);

                const search = document.getElementById("ofSearchInput");

                loadOffers(search ? search.value.trim() : "");

            }, 600);

        })

        .catch(error => {

            console.error(error);

            button.disabled = false;

            button.innerHTML = `<i class="fa-solid fa-paper-plane"></i> Envoyer ma candidature`;

            showToast("error", "Erreur", "Impossible d'envoyer votre candidature.");

        });

    }


    /* =========================================================
       SUCCÈS
    ========================================================== */

    function renderApplicationSuccess() {

        updateApplicationProgress(3);

        const body = document.getElementById("ofApplyModalBody");

        body.innerHTML = `
            <div class="of-application-success">

                <div class="of-success-animation">
                    <span class="of-success-ring"></span>
                    <i class="fa-solid fa-check"></i>
                </div>

                <span class="of-success-eyebrow">Candidature envoyée</span>

                <h3>Votre candidature est partie ! 🎉</h3>

                <p>
                    Votre candidature pour le poste
                    <strong>${escapeHtml(applicationState.poste.titre_poste)}</strong>
                    a été transmise à l'entreprise.
                </p>

                <div class="of-success-next">
                    <i class="fa-solid fa-clock"></i>
                    <span>Elle est maintenant en attente de traitement par le recruteur.</span>
                </div>

                <button type="button" class="of-btn-primary" id="ofApplicationCloseSuccess">Fermer</button>

            </div>
        `;

        document.getElementById("ofApplicationCloseSuccess")
            ?.addEventListener("click", closeAllModals);

    }


    function applicationError(message) {

        return `
            <div class="of-application-error">
                <div><i class="fa-solid fa-file-circle-xmark"></i></div>
                <h3>Impossible de préparer votre candidature</h3>
                <p>${escapeHtml(message || "Une erreur est survenue.")}</p>
                <button type="button" class="of-btn-primary of-closeModal">Fermer</button>
            </div>
        `;

    }


    /* =========================================================
       PROGRESSION
    ========================================================== */

    function updateApplicationProgress(step) {

        document.querySelectorAll(".of-progress-step").forEach(item => {

            const itemStep = parseInt(item.dataset.step, 10);

            item.classList.toggle("active", itemStep === step);
            item.classList.toggle("completed", itemStep < step);

        });

        document.querySelectorAll(".of-progress-line").forEach((line, index) => {

            line.classList.toggle("completed", index < step - 1);

        });

    }


    /* =========================================================
       PARTAGE
    ========================================================== */

    function openShareModal(offer) {

        const modal = document.getElementById("ofShareModal");

        if (!modal) {
            return;
        }

        modal.dataset.offerId = offer.id_offre;
        modal.dataset.offerTitle = offer.titre;

        modal.classList.add("is-open");
        modal.setAttribute("aria-hidden", "false");

    }


    document.getElementById("ofCopyLinkBtn")?.addEventListener("click", async function () {

        const modal = document.getElementById("ofShareModal");

        const link =
            `${window.location.origin}` +
            `${window.BASE_URL || "/"}` +
            `#offres/${modal.dataset.offerId}`;

        try {

            await navigator.clipboard.writeText(link);

            showToast("success", "Lien copié", "Le lien de l'offre a été copié.");

            closeAllModals();

        } catch (error) {

            showToast("error", "Copie impossible", "Votre navigateur ne permet pas la copie automatique.");

        }

    });


    document.getElementById("ofShareMessageBtn")?.addEventListener("click", function () {

        showToast("info", "Bientôt disponible", "Le partage par message interne sera ajouté prochainement.");

        closeAllModals();

    });


    /* =========================================================
       SIGNALEMENT
    ========================================================== */

    function openReportModal(offer) {

        const modal = document.getElementById("ofReportModal");

        if (!modal) {
            return;
        }

        modal.dataset.offerId = offer.id_offre;

        modal.querySelectorAll('input[name="motif"]').forEach(radio => {
            radio.checked = false;
        });

        modal.classList.add("is-open");
        modal.setAttribute("aria-hidden", "false");

    }


    document.getElementById("ofReportConfirmBtn")?.addEventListener("click", function () {

        const modal = document.getElementById("ofReportModal");
        const selected = modal.querySelector('input[name="motif"]:checked');

        if (!selected) {

            showToast("warning", "Motif requis", "Veuillez choisir une raison.");

            return;

        }

        this.disabled = true;

        postAction({
            action: "report_offer",
            id_offre: modal.dataset.offerId,
            motif: selected.value
        })

        .then(res => {

            this.disabled = false;

            closeAllModals();

            showToast(
                res.success ? "success" : "error",
                res.success ? "Signalement enregistré" : "Erreur",
                res.message || ""
            );

        })

        .catch(error => {

            this.disabled = false;

            console.error(error);

            showToast("error", "Erreur", "Impossible d'envoyer le signalement.");

        });

    });


    /* =========================================================
       MODALS
    ========================================================== */

    function closeAllModals() {

        document.querySelectorAll(".of-modal.is-open").forEach(modal => {

            modal.classList.remove("is-open");
            modal.setAttribute("aria-hidden", "true");

        });

    }


    document.querySelectorAll(".of-closeModal").forEach(button => {

        button.addEventListener("click", closeAllModals);

    });


    document.querySelectorAll(".of-modal").forEach(modal => {

        modal.addEventListener("click", function (event) {

            if (event.target === modal) {
                closeAllModals();
            }

        });

    });


    document.addEventListener("keydown", event => {

        if (event.key === "Escape") {
            closeAllModals();
        }

    });


    /* =========================================================
       ICÔNES DOCUMENTS
    ========================================================== */

    function documentIcon(type) {

        const icons = {
            cv: "fa-file-user",
            diplome: "fa-graduation-cap",
            certificat_travail: "fa-file-circle-check",
            attestation_stage: "fa-briefcase",
            lettre_recommandation: "fa-envelope",
            carte_identite: "fa-id-card",
            autre: "fa-file"
        };

        return icons[type] || "fa-file";

    }


    /* =========================================================
       TIROIR FILTRES
    ========================================================== */

    const filtersOverlay = document.getElementById("ofFiltersOverlay");

    document.getElementById("ofFiltersBtn")?.addEventListener("click", () => {

        filtersOverlay?.classList.add("is-open");

    });

    document.getElementById("ofFiltersCloseBtn")?.addEventListener("click", () => {

        filtersOverlay?.classList.remove("is-open");

    });

    filtersOverlay?.addEventListener("click", event => {

        if (event.target === filtersOverlay) {
            filtersOverlay.classList.remove("is-open");
        }

    });

    document.getElementById("ofFiltersResetBtn")?.addEventListener("click", () => {

        resetFilters();

        filtersOverlay?.classList.remove("is-open");

    });

    document.getElementById("ofFiltersApplyBtn")?.addEventListener("click", () => {

        currentFilters = {

            province: document.getElementById("filterProvince")?.value.trim() || "",
            commune: document.getElementById("filterCommune")?.value.trim() || "",
            entreprise: document.getElementById("filterEntreprise")?.value.trim() || "",
            secteur: document.getElementById("filterSecteur")?.value.trim() || "",
            type_contrat: document.getElementById("filterTypeContrat")?.value || "",
            niveau_experience: document.getElementById("filterNiveau")?.value || "",
            teletravail: document.getElementById("filterTeletravail")?.checked ? "1" : ""

        };

        updateFilterCount();

        filtersOverlay?.classList.remove("is-open");

        const search = document.getElementById("ofSearchInput");

        loadOffers(search ? search.value.trim() : "");

    });


    /* =========================================================
       RECHERCHE
    ========================================================== */

    const searchInput = document.getElementById("ofSearchInput");

    searchInput?.addEventListener("input", debounce(function () {

        document.getElementById("ofSearchClear")
            ?.classList.toggle("is-visible", this.value.trim() !== "");

        loadOffers(this.value.trim());

    }, 350));

    document.getElementById("ofSearchClear")?.addEventListener("click", () => {

        if (searchInput) {
            searchInput.value = "";
            searchInput.focus();
        }

        document.getElementById("ofSearchClear")?.classList.remove("is-visible");

        loadOffers("");

    });

    document.getElementById("ofSortSelect")?.addEventListener("change", () => {

        loadOffers(searchInput ? searchInput.value.trim() : "");

    });


    /* =========================================================
       INITIALISATION
    ========================================================== */
window.initOffresPage = function () {

    loadStats();

    const hash =
        window.location.hash || "";

    const queryString =
        hash.includes("?")
            ? hash.split("?")[1]
            : "";

    const params =
        new URLSearchParams(queryString);

    const requestedOfferId =
        Number(
            params.get("id_offre") || 0
        );

    loadOffers(
        "",
        requestedOfferId
    );

};

window.initOffresPage();

})();