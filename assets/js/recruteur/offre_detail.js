(function () {
    "use strict";

    const page = document.getElementById("offreDetailPage");
    if (!page) return;

    if (page.dataset.initialized === "1") return;
    page.dataset.initialized = "1";

    const VIEW_URL = page.dataset.viewUrl;
    const ID_OFFRE = parseInt(page.dataset.idOffre || "0", 10);
    let currentOffre = null;
    let confirmCallback = null;

    /* ================================================================
       UTILITAIRES
       ================================================================ */

    function escapeHtml(v) {
        if (v === null || v === undefined) return "";
        return String(v)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;");
    }

    function nl2br(s) {
        if (!s) return "";
        return escapeHtml(s).replace(/\n/g, "<br>");
    }

    function postAction(payload) {
        const fd = new FormData();
        Object.keys(payload).forEach(k => fd.append(k, payload[k]));
        return fetch(VIEW_URL, {
            method: "POST",
            headers: { "X-Requested-With": "XMLHttpRequest" },
            body: fd
        })
            .then(r => r.text())
            .then(text => {
                try { return JSON.parse(text); }
                catch (e) {
                    console.error("[offre_detail.js] Réponse non-JSON :", text);
                    return { success: false, message: "Erreur serveur." };
                }
            })
            .catch(() => ({ success: false, message: "Erreur réseau." }));
    }

    function showToast(type, title, description) {
        const container = document.getElementById("odToastContainer");
        const icons = { success: "fa-circle-check", error: "fa-circle-exclamation", info: "fa-circle-info" };
        const toast = document.createElement("div");
        toast.className = `od-toast od-toast--${type}`;
        toast.innerHTML = `<i class="fa-solid ${icons[type] || icons.info}"></i><div class="od-toast-body"><strong>${escapeHtml(title)}</strong><span>${escapeHtml(description || '')}</span></div>`;
        container.appendChild(toast);
        requestAnimationFrame(() => toast.classList.add("is-open"));
        setTimeout(() => {
            toast.classList.remove("is-open");
            setTimeout(() => toast.remove(), 250);
        }, 3000);
    }

    function goTo(route, params = {}) {
        if (typeof window.loadPage === "function") {
            window.loadPage(route, true, params);
        }
    }

    /* ================================================================
       MODAL CONFIRMATION
       ================================================================ */

    function openConfirmModal(opts) {
        const modal = document.getElementById("odConfirmModal");
        const icon = document.getElementById("odConfirmIcon");
        const title = document.getElementById("odConfirmTitle");
        const msg = document.getElementById("odConfirmMessage");
        const okBtn = document.getElementById("odConfirmOk");

        const variant = opts.variant || "danger";
        const icons = {
            danger:  { cls: "fa-triangle-exclamation", type: "danger" },
            warning: { cls: "fa-circle-question",      type: "warning" },
            info:    { cls: "fa-circle-info",          type: "info" }
        };
        const cfg = icons[variant] || icons.danger;

        icon.className = `od-modal-icon od-modal-icon--${cfg.type}`;
        icon.innerHTML = `<i class="fa-solid ${cfg.cls}"></i>`;
        title.textContent = opts.title || "Confirmation";
        msg.textContent = opts.message || "Êtes-vous sûr ?";
        okBtn.textContent = opts.okText || "Confirmer";
        okBtn.className = variant === "warning" ? "primary-action" : "od-btn-danger";

        confirmCallback = opts.onConfirm || null;
        modal.classList.add("is-open");
        modal.setAttribute("aria-hidden", "false");
    }

    function closeConfirmModal() {
        const modal = document.getElementById("odConfirmModal");
        if (modal) {
            modal.classList.remove("is-open");
            modal.setAttribute("aria-hidden", "true");
        }
        confirmCallback = null;
    }

    /* ================================================================
       CHARGEMENT
       ================================================================ */

    function loadDetail() {
        if (ID_OFFRE <= 0) {
            renderError("Aucune offre spécifiée.");
            return;
        }

        const content = document.getElementById("odContent");
        content.innerHTML = `
            <div class="od-skeleton-header"></div>
            <div class="od-skeleton-block"></div>
            <div class="od-skeleton-block"></div>
        `;

        postAction({ action: "get_detail", id_offre: ID_OFFRE }).then((res) => {
            if (!res.success) {
                renderError(res.message || "Impossible de charger l'offre.");
                return;
            }
            currentOffre = res.offre;
            renderDetail(res.offre);
        });
    }

    function renderError(msg) {
        document.getElementById("odContent").innerHTML = `
            <div class="od-empty">
                <i class="fa-solid fa-triangle-exclamation"></i>
                <p>${escapeHtml(msg)}</p>
                <button type="button" class="primary-action" id="odRetryBtn">Retour aux offres</button>
            </div>
        `;
        const retry = document.getElementById("odRetryBtn");
        if (retry) retry.addEventListener("click", () => goTo("offres"));
    }

    /* ================================================================
       RENDU
       ================================================================ */

    function renderDetail(o) {
        const content = document.getElementById("odContent");
        const e = o.entreprise;
        const statutClass = o.statut === 'active' ? 'success' : (o.statut === 'brouillon' ? 'pending' : 'danger');

        /* Actions selon statut */
        let actionsHtml = '';
        if (o.statut === 'active') {
            actionsHtml = `
                <button type="button" class="od-btn-secondary" data-action="edit"><i class="fa-solid fa-pen-to-square"></i> Modifier</button>
                <button type="button" class="od-btn-danger-soft" data-action="close"><i class="fa-solid fa-circle-xmark"></i> Fermer</button>
                <button type="button" class="od-btn-danger" data-action="delete"><i class="fa-solid fa-trash"></i> Supprimer</button>
            `;
        } else if (o.statut === 'fermee' || o.statut === 'expiree') {
            actionsHtml = `
                <button type="button" class="od-btn-secondary" data-action="edit"><i class="fa-solid fa-pen-to-square"></i> Modifier</button>
                <button type="button" class="od-btn-success" data-action="reactivate"><i class="fa-solid fa-circle-check"></i> Réactiver</button>
                <button type="button" class="od-btn-danger" data-action="delete"><i class="fa-solid fa-trash"></i> Supprimer</button>
            `;
        } else {
            actionsHtml = `
                <button type="button" class="od-btn-secondary" data-action="edit"><i class="fa-solid fa-pen-to-square"></i> Modifier</button>
                <button type="button" class="od-btn-danger" data-action="delete"><i class="fa-solid fa-trash"></i> Supprimer</button>
            `;
        }

        content.innerHTML = `

            <!-- HEADER -->
            <section class="od-card od-header-card">
                <div class="od-header-top">
                    ${e.logo ? `<img src="${escapeHtml(BASE_URL + e.logo.replace(/^\//, ''))}" alt="" class="od-company-logo" onerror="this.style.display='none'">` : `<div class="od-company-logo-placeholder"><i class="fa-solid fa-building"></i></div>`}
                    <div class="od-header-info">
                        <h1>${escapeHtml(o.titre)}</h1>
                        <p class="od-company-name">
                            <i class="fa-solid fa-building"></i>
                            ${escapeHtml(e.nom)}${e.secteur ? ` · ${escapeHtml(e.secteur)}` : ''}
                        </p>
                        <div class="od-badges">
                            <span class="status-badge ${statutClass}">${escapeHtml(o.statut_label)}</span>
                            ${o.expire_bientot ? `<span class="status-badge pending"><i class="fa-solid fa-clock"></i> Expire bientôt</span>` : ''}
                            ${o.teletravail ? `<span class="od-tag"><i class="fa-solid fa-house-laptop"></i> Télétravail</span>` : ''}
                        </div>
                    </div>
                </div>

                <div class="od-header-actions">
                    ${actionsHtml}
                </div>
            </section>

            <!-- STATS -->
            <section class="od-stats">
                <div class="od-stat">
                    <span class="od-stat-value">${o.nombre_postes}</span>
                    <span class="od-stat-label">Poste${o.nombre_postes > 1 ? 's' : ''}</span>
                </div>
                <div class="od-stat">
                    <span class="od-stat-value">${o.total_candidatures}</span>
                    <span class="od-stat-label">Candidature${o.total_candidatures > 1 ? 's' : ''}</span>
                </div>
                <div class="od-stat">
                    <span class="od-stat-value">${escapeHtml(o.date_publication)}</span>
                    <span class="od-stat-label">Publiée le</span>
                </div>
                <div class="od-stat">
                    <span class="od-stat-value">${escapeHtml(o.date_limite)}</span>
                    <span class="od-stat-label">Date limite</span>
                </div>
            </section>

            <!-- INFOS CAMPAGNE -->
            <section class="od-card">
                <h2 class="od-section-title"><i class="fa-solid fa-circle-info"></i> Informations de la campagne</h2>

                <div class="od-info-grid">
                    <div class="od-info-item">
                        <span class="od-info-label">Lieu</span>
                        <span class="od-info-value"><i class="fa-solid fa-location-dot"></i> ${escapeHtml(o.lieu)}</span>
                    </div>
                    <div class="od-info-item">
                        <span class="od-info-label">Type de contrat</span>
                        <span class="od-info-value"><i class="fa-solid fa-file-contract"></i> ${escapeHtml(o.type_contrat_label)}</span>
                    </div>
                    <div class="od-info-item">
                        <span class="od-info-label">Télétravail</span>
                        <span class="od-info-value">${o.teletravail ? 'Oui' : 'Non'}</span>
                    </div>
                    <div class="od-info-item">
                        <span class="od-info-label">Publiée</span>
                        <span class="od-info-value">${escapeHtml(o.date_publication_ago)}</span>
                    </div>
                </div>

                ${o.description ? `
                    <div class="od-block">
                        <h3 class="od-block-title">Description</h3>
                        <div class="od-block-text">${nl2br(o.description)}</div>
                    </div>
                ` : ''}

                ${o.missions ? `
                    <div class="od-block">
                        <h3 class="od-block-title">Missions</h3>
                        <div class="od-block-text">${nl2br(o.missions)}</div>
                    </div>
                ` : ''}

                ${o.profil_recherche ? `
                    <div class="od-block">
                        <h3 class="od-block-title">Profil recherché</h3>
                        <div class="od-block-text">${nl2br(o.profil_recherche)}</div>
                    </div>
                ` : ''}

                ${o.avantages ? `
                    <div class="od-block">
                        <h3 class="od-block-title">Avantages</h3>
                        <div class="od-block-text">${nl2br(o.avantages)}</div>
                    </div>
                ` : ''}
            </section>

            <!-- POSTES -->
            <section class="od-card">
                <h2 class="od-section-title">
                    <i class="fa-solid fa-layer-group"></i>
                    Postes (${o.postes.length})
                </h2>

                ${o.postes.length === 0 ? `
                    <div class="od-empty-inline">
                        <i class="fa-solid fa-folder-open"></i>
                        <p>Aucun poste rattaché à cette offre.</p>
                    </div>
                ` : o.postes.map((p, idx) => renderPoste(p, idx)).join('')}
            </section>

            <!-- DERNIÈRES CANDIDATURES -->
            ${o.dernieres_candidatures.length > 0 ? `
                <section class="od-card">
                    <h2 class="od-section-title">
                        <i class="fa-solid fa-inbox"></i>
                        Dernières candidatures
                    </h2>
                    <div class="od-cands-list">
                        ${o.dernieres_candidatures.map(c => `
                            <div class="od-cand-item">
                                <div class="od-cand-main">
                                    <strong>${escapeHtml(c.candidat)}</strong>
                                    <span>${escapeHtml(c.poste)}</span>
                                </div>
                                <div class="od-cand-meta">
                                    <span class="status-badge ${getCandStatutClass(c.statut)}">${escapeHtml(c.statut_label)}</span>
                                    <span class="od-cand-date">${escapeHtml(c.date)}</span>
                                </div>
                            </div>
                        `).join('')}
                    </div>
                    <button type="button" class="od-btn-secondary od-full-btn" data-action="voir-candidatures">
                        <i class="fa-solid fa-users"></i> Voir toutes les candidatures
                    </button>
                </section>
            ` : ''}

            <!-- ENTREPRISE -->
            <section class="od-card">
                <h2 class="od-section-title"><i class="fa-solid fa-building"></i> Entreprise</h2>
                <div class="od-entreprise">
                    ${e.adresse ? `<p><i class="fa-solid fa-location-dot"></i> ${escapeHtml(e.adresse)}</p>` : ''}
                    ${e.email ? `<p><i class="fa-solid fa-envelope"></i> ${escapeHtml(e.email)}</p>` : ''}
                    ${e.telephone ? `<p><i class="fa-solid fa-phone"></i> ${escapeHtml(e.telephone)}</p>` : ''}
                    ${e.site_web ? `<p><i class="fa-solid fa-globe"></i> <a href="${escapeHtml(e.site_web)}" target="_blank" rel="noopener">${escapeHtml(e.site_web)}</a></p>` : ''}
                    ${e.description ? `<p class="od-entreprise-desc">${nl2br(e.description)}</p>` : ''}
                </div>
            </section>
        `;

        wireActions();
    }

    function renderPoste(p, idx) {
        const compsHtml = p.competences.length > 0
            ? `<div class="od-chips">${p.competences.map(c => `<span class="od-chip">${escapeHtml(c.nom_competence)}</span>`).join('')}</div>`
            : `<p class="od-muted">Aucune compétence définie.</p>`;

        const docsHtml = p.documents.length > 0
            ? `<ul class="od-docs-list">
                ${p.documents.map(d => `
                    <li>
                        <span class="od-doc-name"><i class="fa-solid fa-file-lines"></i> ${escapeHtml(d.label)}</span>
                        <span class="od-doc-required ${d.obligatoire ? 'is-required' : 'is-optional'}">
                            ${d.obligatoire ? 'Obligatoire' : 'Facultatif'}
                        </span>
                    </li>
                `).join('')}
               </ul>`
            : `<p class="od-muted">Aucun document requis.</p>`;

        const repartHtml = p.repartition_candidatures.length > 0
            ? `<div class="od-repartition">
                ${p.repartition_candidatures.map(r => `
                    <span class="od-repart-item">
                        <span class="od-repart-label">${escapeHtml(r.statut_label)}</span>
                        <span class="od-repart-nb">${r.nb}</span>
                    </span>
                `).join('')}
               </div>`
            : '';

        return `
            <article class="od-poste">
                <header class="od-poste-header">
                    <div class="od-poste-title-wrap">
                        <span class="od-poste-num">Poste ${idx + 1}</span>
                        <h3>${escapeHtml(p.titre_poste)}</h3>
                    </div>
                    <div class="od-poste-badges">
                        <span class="od-tag"><i class="fa-solid fa-users"></i> ${p.nombre_de_candidats_voulus} recherché${p.nombre_de_candidats_voulus > 1 ? 's' : ''}</span>
                        <span class="od-tag"><i class="fa-solid fa-signal"></i> ${escapeHtml(p.niveau_experience_label)}</span>
                    </div>
                </header>

                ${p.description ? `
                    <div class="od-poste-block">
                        <span class="od-poste-label">Description</span>
                        <div class="od-block-text">${nl2br(p.description)}</div>
                    </div>
                ` : ''}

                ${p.profil_recherche ? `
                    <div class="od-poste-block">
                        <span class="od-poste-label">Profil recherché</span>
                        <div class="od-block-text">${nl2br(p.profil_recherche)}</div>
                    </div>
                ` : ''}

                <div class="od-poste-block">
                    <span class="od-poste-label">Compétences</span>
                    ${compsHtml}
                </div>

                <div class="od-poste-block">
                    <span class="od-poste-label">Documents requis</span>
                    ${docsHtml}
                </div>

                <footer class="od-poste-footer">
                    <div class="od-poste-cands-info">
                        <span class="od-cands-count"><i class="fa-solid fa-inbox"></i> <strong>${p.nb_candidatures}</strong> candidature${p.nb_candidatures > 1 ? 's' : ''}</span>
                        ${repartHtml}
                    </div>
                    <button type="button" class="od-btn-secondary od-btn-sm" data-action="voir-candidatures-poste" data-id-poste="${p.id_poste}">
                        <i class="fa-solid fa-users"></i> Voir les candidatures
                    </button>
                </footer>
            </article>
        `;
    }

    function getCandStatutClass(statut) {
        if (statut === 'acceptee') return 'success';
        if (statut === 'refusee' || statut === 'retiree') return 'danger';
        if (statut === 'en_attente' || statut === 'consultee') return 'pending';
        return 'pending';
    }

    /* ================================================================
       ACTIONS
       ================================================================ */

    function wireActions() {
        document.querySelectorAll("[data-action]").forEach(btn => {
            if (btn.dataset.bound === "1") return;
            btn.dataset.bound = "1";

            btn.addEventListener("click", function () {
                const action = this.dataset.action;
                if (!action || !currentOffre) return;

                switch (action) {
                    case "edit":         goTo("publier_offre"); break;
                    case "close":        confirmClose(); break;
                    case "reactivate":   confirmReactivate(); break;
                    case "delete":       confirmDelete(); break;
                    case "voir-candidatures":          goTo("candidatures", { id_offre: currentOffre.id_offre }); break;
                    case "voir-candidatures-poste":    goTo("candidatures", { id_poste: this.dataset.idPoste }); break;
                }
            });
        });
    }

    function confirmClose() {
        openConfirmModal({
            title: "Fermer cette offre ?",
            message: "L'offre ne sera plus visible pour les candidats. Elle pourra être réactivée plus tard.",
            okText: "Fermer l'offre",
            variant: "warning",
            onConfirm: () => doAction("close_offre", "Offre fermée.")
        });
    }

    function confirmReactivate() {
        openConfirmModal({
            title: "Réactiver cette offre ?",
            message: "L'offre redeviendra visible pour les candidats.",
            okText: "Réactiver",
            variant: "info",
            onConfirm: () => doAction("reactivate_offre", "Offre réactivée.")
        });
    }

    function confirmDelete() {
        openConfirmModal({
            title: "Supprimer cette offre ?",
            message: "Cette action est irréversible. Toutes les candidatures et postes associés seront supprimés.",
            okText: "Supprimer définitivement",
            variant: "danger",
            onConfirm: () => doDelete()
        });
    }

    function doAction(action, successMsg) {
        postAction({ action, id_offre: ID_OFFRE }).then((res) => {
            if (!res.success) {
                showToast("error", "Erreur", res.message);
                return;
            }
            showToast("success", successMsg, "");
            loadDetail();
        });
    }

    function doDelete() {
        postAction({ action: "delete_offre", id_offre: ID_OFFRE }).then((res) => {
            if (!res.success) {
                showToast("error", "Erreur", res.message);
                return;
            }
            showToast("success", "Offre supprimée", "");
            setTimeout(() => goTo("offres"), 800);
        });
    }

    /* ================================================================
       INIT
       ================================================================ */

    document.getElementById("odBackBtn").addEventListener("click", () => goTo("offres"));

    document.querySelectorAll("[data-close-modal]").forEach(el => {
        el.addEventListener("click", closeConfirmModal);
    });

    document.getElementById("odConfirmOk").addEventListener("click", () => {
        const cb = confirmCallback;
        closeConfirmModal();
        if (typeof cb === "function") cb();
    });

    document.addEventListener("keydown", (e) => {
        if (e.key === "Escape") closeConfirmModal();
    });

    window.initOffreDetailPage = function () {
        loadDetail();
    };

    window.initOffreDetailPage();

})();