"use strict";

(function () {

    let page = null;
    let VIEW_URL = "";
    let hasSalaire = false;
    let initialized = false;

    let currentOffset = 0;
    let currentLimit = 20;
    let currentCount = 0;
    let isLoading = false;
    let filters = { q: "", statut: "", type_contrat: "", teletravail: "", lieu: "" };
    let searchTimer = null;
    let confirmCallback = null;
    let openMenuEl = null;

    /* ================================================================
       UTILITAIRES
       ================================================================ */

    function escapeHtml(v) {
        if (v === null || v === undefined) return "";
        return String(v)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");
    }

    function formatDateLong(s) {
        if (!s) return "—";
        const d = new Date(s.replace(" ", "T"));
        if (isNaN(d)) return "—";
        return d.toLocaleDateString("fr-FR", { day: "2-digit", month: "long", year: "numeric" });
    }

    function formatDateShort(s) {
        if (!s) return "—";
        const d = new Date(s.replace(" ", "T"));
        if (isNaN(d)) return "—";
        return d.toLocaleDateString("fr-FR", { day: "2-digit", month: "2-digit", year: "numeric" });
    }

    function formatDateTime(s) {
        if (!s) return "—";
        const d = new Date(s.replace(" ", "T"));
        if (isNaN(d)) return "—";
        return d.toLocaleDateString("fr-FR", { day: "2-digit", month: "short", year: "numeric" });
    }

    function nl2br(s) {
        if (!s) return "";
        return escapeHtml(s).replace(/\n/g, "<br>");
    }

    function postAction(action, data = {}) {
        const fd = new FormData();
        fd.append("action", action);
        Object.entries(data).forEach(([k, v]) => {
            if (v !== undefined && v !== null) fd.append(k, String(v));
        });

        return fetch(VIEW_URL, {
            method: "POST",
            body: fd,
            credentials: "same-origin",
            headers: { "X-Requested-With": "XMLHttpRequest" },
        })
            .then((r) => r.text())
            .then((t) => {
                try { return JSON.parse(t); }
                catch { return { success: false, message: "Réponse serveur invalide." }; }
            })
            .catch(() => ({ success: false, message: "Erreur réseau." }));
    }

    function debounce(fn, delay) {
        return function (...args) {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(() => fn.apply(this, args), delay);
        };
    }

    /* ================================================================
       TOAST
       ================================================================ */

    function showToast(type, title, description) {
        const c = document.getElementById("aoToastContainer");
        if (!c) return;

        const icons = {
            success: "fa-circle-check",
            error: "fa-circle-exclamation",
            info: "fa-circle-info",
        };

        const t = document.createElement("div");
        t.className = `ao-toast ao-toast--${type}`;
        t.innerHTML = `
            <i class="fa-solid ${icons[type] || icons.info}"></i>
            <div class="ao-toast-body">
                <strong>${escapeHtml(title)}</strong>
                <span>${escapeHtml(description || "")}</span>
            </div>
        `;
        c.appendChild(t);
        requestAnimationFrame(() => t.classList.add("is-open"));
        setTimeout(() => {
            t.classList.remove("is-open");
            setTimeout(() => t.remove(), 250);
        }, 3200);
    }

    /* ================================================================
       MODAL CONFIRMATION
       ================================================================ */

    function openConfirmModal(opts) {
        const modal = document.getElementById("aoConfirmModal");
        const icon = document.getElementById("aoConfirmIcon");
        const title = document.getElementById("aoConfirmTitle");
        const msg = document.getElementById("aoConfirmMessage");
        const okBtn = document.getElementById("aoConfirmOk");

        if (!modal) return;

        const variant = opts.variant || "danger";
        const icons = {
            danger:  { cls: "fa-triangle-exclamation", type: "danger" },
            warning: { cls: "fa-circle-question",      type: "warning" },
            info:    { cls: "fa-circle-info",          type: "info" },
        };
        const cfg = icons[variant] || icons.danger;

        icon.className = `ao-confirm-icon ao-confirm-icon--${cfg.type}`;
        icon.innerHTML = `<i class="fa-solid ${cfg.cls}"></i>`;
        title.textContent = opts.title || "Confirmation";
        msg.innerHTML = opts.messageHtml || escapeHtml(opts.message || "Êtes-vous sûr ?");
        okBtn.textContent = opts.okText || "Confirmer";
        okBtn.className = `ao-btn ao-btn-${variant === "warning" ? "primary" : "danger"}`;

        confirmCallback = opts.onConfirm || null;
        modal.classList.add("is-open");
        modal.setAttribute("aria-hidden", "false");
    }

    function closeConfirmModal() {
        const modal = document.getElementById("aoConfirmModal");
        if (!modal) return;
        modal.classList.remove("is-open");
        modal.setAttribute("aria-hidden", "true");
        confirmCallback = null;
    }

    /* ================================================================
       STATS
       ================================================================ */

    function loadStats() {
        postAction("get_stats").then((res) => {
            if (!res.success) return;
            const s = res.stats;
            setText("aoStatTotal", s.total);
            setText("aoStatActive", s.active);
            setText("aoStatFermee", s.fermee);
            setText("aoStatExpiree", s.expiree);
            setText("aoStatBrouillon", s.brouillon);
        });
    }

    function setText(id, v) {
        const el = document.getElementById(id);
        if (el) el.textContent = v;
    }

    /* ================================================================
       LISTE
       ================================================================ */

    function loadList(reset = true) {
        if (isLoading) return;

        if (reset) {
            currentOffset = 0;
            currentCount = 0;
            renderLoading();
        }

        isLoading = true;

        postAction("get_list", {
            q: filters.q,
            statut: filters.statut,
            type_contrat: filters.type_contrat,
            teletravail: filters.teletravail,
            lieu: filters.lieu,
            limit: currentLimit,
            offset: currentOffset,
        })
            .then((res) => {
                isLoading = false;
                if (!res.success) {
                    renderError(res.message || "Impossible de charger les offres.");
                    return;
                }
                const list = res.offres || [];

                if (reset) {
                    document.getElementById("aoList").innerHTML = "";
                    currentCount = 0;
                }

                if (list.length === 0 && currentCount === 0) {
                    renderEmpty();
                    document.getElementById("aoLoadMoreWrap").hidden = true;
                    return;
                }

                appendOffres(list);
                currentOffset += list.length;
                currentCount += list.length;

                const canLoadMore = list.length >= currentLimit;
                document.getElementById("aoLoadMoreWrap").hidden = !canLoadMore;
            })
            .catch(() => {
                isLoading = false;
                renderError("Erreur réseau.");
            });
    }

    function renderLoading() {
        const list = document.getElementById("aoList");
        list.innerHTML = `
            <div class="ao-loading">
                <div class="ao-spinner"></div>
                <span>Chargement des offres...</span>
            </div>
        `;
    }

    function renderError(msg) {
        document.getElementById("aoList").innerHTML = `
            <div class="ao-empty ao-empty--error">
                <i class="fa-solid fa-triangle-exclamation"></i>
                <p>${escapeHtml(msg)}</p>
            </div>
        `;
        document.getElementById("aoLoadMoreWrap").hidden = true;
    }

    function renderEmpty() {
        document.getElementById("aoList").innerHTML = `
            <div class="ao-empty">
                <i class="fa-solid fa-briefcase"></i>
                <p>Aucune offre d'emploi trouvée.</p>
                <small>Essayez de modifier vos filtres ou votre recherche.</small>
            </div>
        `;
    }

    function appendOffres(offres) {
        const list = document.getElementById("aoList");
        const html = offres.map(renderOffreRow).join("");
        list.insertAdjacentHTML("beforeend", html);
        wireNewRows();
    }

    function renderOffreRow(o) {
        const actions = buildActions(o);
        const logo = o.entreprise.logo;

        const teletravailTag = o.teletravail
            ? `<span class="ao-meta ao-meta--remote"><i class="fa-solid fa-house-laptop"></i> Télétravail</span>`
            : '';

        const dateProcheTag = o.date_limite_proche
            ? `<span class="ao-badge-soft ao-badge-soft--warning"><i class="fa-solid fa-clock"></i> Date proche</span>`
            : '';

        return `
            <article class="ao-row" data-id="${o.id_offre}">
                <div class="ao-cell ao-cell--company">
                    <img src="${escapeHtml(logo)}" alt="" class="ao-logo" loading="lazy"
                         onerror="this.onerror=null;this.src='${window.BASE_URL}assets/images/default-company.png'">
                    <div class="ao-company-info">
                        <strong class="ao-offre-titre" title="${escapeHtml(o.titre)}">${escapeHtml(o.titre)}</strong>
                        <span class="ao-offre-entreprise" title="${escapeHtml(o.entreprise.nom)}">
                            <i class="fa-solid fa-building"></i> ${escapeHtml(o.entreprise.nom)}
                        </span>
                    </div>
                </div>

                <div class="ao-cell ao-cell--meta">
                    <span class="ao-meta"><i class="fa-solid fa-location-dot"></i> ${escapeHtml(o.lieu || "—")}</span>
                    <span class="ao-meta"><i class="fa-solid fa-file-contract"></i> ${escapeHtml(o.type_contrat_lbl)}</span>
                    ${teletravailTag}
                </div>

                <div class="ao-cell ao-cell--counts">
                    <span class="ao-count"><strong>${o.nombre_postes}</strong> poste${o.nombre_postes > 1 ? "s" : ""}</span>
                    <span class="ao-count"><strong>${o.nombre_candidatures}</strong> candidature${o.nombre_candidatures > 1 ? "s" : ""}</span>
                </div>

                <div class="ao-cell ao-cell--dates">
                    <span class="ao-date"><i class="fa-regular fa-calendar-plus"></i> Pub. ${formatDateShort(o.date_publication)}</span>
                    <span class="ao-date"><i class="fa-regular fa-calendar-xmark"></i> Lim. ${formatDateShort(o.date_limite)}</span>
                </div>

                <div class="ao-cell ao-cell--status">
                    <span class="ao-badge ao-badge--${o.statut}">${escapeHtml(o.statut_lbl)}</span>
                    ${dateProcheTag}
                </div>

                <div class="ao-cell ao-cell--actions">
                    <button type="button" class="ao-menu-btn" data-menu-id="${o.id_offre}" aria-label="Actions">
                        <i class="fa-solid fa-ellipsis-vertical"></i>
                    </button>
                </div>

                <script type="application/json" class="ao-actions-data">${JSON.stringify(actions)}</script>
            </article>
        `;
    }

    function buildActions(o) {
        const base = [{ key: "view", label: "Voir les détails", icon: "fa-eye" }];

        if (o.statut === "active") {
            base.push({ key: "edit", label: "Modifier", icon: "fa-pen-to-square" });
            base.push({ key: "candidatures", label: "Voir les candidatures", icon: "fa-users" });
            base.push({ key: "close", label: "Fermer l'offre", icon: "fa-circle-xmark" });
            base.push({ key: "delete", label: "Supprimer", icon: "fa-trash", danger: true });
        } else if (o.statut === "fermee") {
            base.push({ key: "edit", label: "Modifier", icon: "fa-pen-to-square" });
            base.push({ key: "candidatures", label: "Voir les candidatures", icon: "fa-users" });
            base.push({ key: "reactivate", label: "Réactiver", icon: "fa-circle-check" });
            base.push({ key: "delete", label: "Supprimer", icon: "fa-trash", danger: true });
        } else if (o.statut === "expiree") {
            base.push({ key: "candidatures", label: "Voir les candidatures", icon: "fa-users" });
            base.push({ key: "reactivate", label: "Réactiver", icon: "fa-circle-check" });
            base.push({ key: "delete", label: "Supprimer", icon: "fa-trash", danger: true });
        } else if (o.statut === "brouillon") {
            base.push({ key: "edit", label: "Modifier", icon: "fa-pen-to-square" });
            base.push({ key: "delete", label: "Supprimer", icon: "fa-trash", danger: true });
        }

        return base;
    }

    /* ================================================================
       MENU CONTEXTUEL
       ================================================================ */

    function wireNewRows() {
        document.querySelectorAll(".ao-row").forEach((row) => {
            if (row.dataset.wired === "1") return;
            row.dataset.wired = "1";

            const btn = row.querySelector(".ao-menu-btn");
            if (btn) {
                btn.addEventListener("click", (e) => {
                    e.stopPropagation();
                    toggleMenu(row, btn);
                });
            }
        });
    }

    function toggleMenu(row, btn) {
        if (openMenuEl) {
            openMenuEl.remove();
            openMenuEl = null;
            return;
        }

        const id = row.dataset.id;
        const dataEl = row.querySelector(".ao-actions-data");
        if (!dataEl) return;

        let actions = [];
        try { actions = JSON.parse(dataEl.textContent); } catch {}

        const menu = document.createElement("div");
        menu.className = "ao-dropdown";
        menu.innerHTML = actions.map((a) => `
            <button type="button" data-action="${a.key}" class="${a.danger ? "danger" : ""}">
                <i class="fa-solid ${a.icon}"></i>
                <span>${escapeHtml(a.label)}</span>
            </button>
        `).join("");

        document.body.appendChild(menu);

        const rect = btn.getBoundingClientRect();
        const menuW = 220;
        let left = rect.right - menuW;
        if (left < 8) left = 8;
        if (left + menuW > window.innerWidth - 8) left = window.innerWidth - menuW - 8;

        menu.style.top = (rect.bottom + 6) + "px";
        menu.style.left = left + "px";
        menu.style.minWidth = menuW + "px";

        requestAnimationFrame(() => menu.classList.add("is-open"));
        openMenuEl = menu;

        menu.addEventListener("click", (e) => {
            const b = e.target.closest("button[data-action]");
            if (!b) return;
            const action = b.dataset.action;
            menu.remove();
            openMenuEl = null;
            handleRowAction(action, id);
        });

        setTimeout(() => {
            document.addEventListener("click", function onDoc(e) {
                if (!menu.contains(e.target) && !btn.contains(e.target)) {
                    menu.remove();
                    openMenuEl = null;
                    document.removeEventListener("click", onDoc);
                }
            });
        }, 0);
    }

    function handleRowAction(action, idOffre) {
        switch (action) {
            case "view":         openDetail(idOffre); break;
            case "edit":         openEdit(idOffre); break;
            case "close":        confirmClose(idOffre); break;
            case "reactivate":   confirmReactivate(idOffre); break;
            case "delete":       confirmDelete(idOffre); break;
            case "candidatures": openCandidaturesGlobal(idOffre); break;
        }
    }

    /* ================================================================
       DÉTAIL
       ================================================================ */

    function openDetail(idOffre) {
        const modal = document.getElementById("aoDetailModal");
        const body = document.getElementById("aoDetailBody");

        body.innerHTML = `<div class="ao-loading"><div class="ao-spinner"></div><span>Chargement...</span></div>`;
        modal.classList.add("is-open");
        modal.setAttribute("aria-hidden", "false");

        postAction("get_detail", { id_offre: idOffre }).then((res) => {
            if (!res.success) {
                body.innerHTML = `<div class="ao-empty ao-empty--error"><p>${escapeHtml(res.message)}</p></div>`;
                return;
            }
            body.innerHTML = renderDetail(res.offre);
            wireDetailActions();
        });
    }

    function renderDetail(o) {
        const e = o.entreprise;
        const c = o.createur;

        /* Salaire */
        let salaireHtml = "";
        if (hasSalaire) {
            if (o.salaire_min !== null || o.salaire_max !== null) {
                const min = o.salaire_min !== null ? o.salaire_min.toLocaleString("fr-FR") : "—";
                const max = o.salaire_max !== null ? o.salaire_max.toLocaleString("fr-FR") : "—";
                salaireHtml = `${min} – ${max} ${escapeHtml(o.devise || "BIF")}`;
            } else {
                salaireHtml = "Non précisé";
            }
        }

        /* Postes */
        const postesHtml = o.postes.length > 0
            ? o.postes.map((p, idx) => renderPosteDetail(p, idx)).join("")
            : `<div class="ao-empty ao-empty--inline"><p>Aucun poste rattaché à cette offre.</p></div>`;

        return `
            <header class="ao-detail-header">
                <img src="${escapeHtml(e.logo)}" alt="" class="ao-detail-logo"
                     onerror="this.onerror=null;this.src='${window.BASE_URL}assets/images/default-company.png'">
                <div class="ao-detail-headline">
                    <h3>${escapeHtml(o.titre)}</h3>
                    <p class="ao-detail-company">
                        <i class="fa-solid fa-building"></i>
                        ${escapeHtml(e.nom)}${e.secteur ? " · " + escapeHtml(e.secteur) : ""}
                    </p>
                    <div class="ao-detail-tags">
                        <span class="ao-badge ao-badge--${o.statut}">${escapeHtml(o.statut_lbl)}</span>
                        <span class="ao-tag"><i class="fa-solid fa-location-dot"></i> ${escapeHtml(o.lieu)}</span>
                        <span class="ao-tag"><i class="fa-solid fa-file-contract"></i> ${escapeHtml(o.type_contrat_lbl)}</span>
                        ${o.teletravail ? `<span class="ao-tag"><i class="fa-solid fa-house-laptop"></i> Télétravail</span>` : ""}
                    </div>
                </div>
            </header>

            <div class="ao-detail-grid">
                <div class="ao-detail-cell">
                    <span class="ao-detail-label">Nombre de postes</span>
                    <strong>${o.nombre_postes}</strong>
                </div>
                <div class="ao-detail-cell">
                    <span class="ao-detail-label">Candidatures</span>
                    <strong>${o.nombre_candidatures}</strong>
                </div>
                <div class="ao-detail-cell">
                    <span class="ao-detail-label">Publiée le</span>
                    <strong>${formatDateLong(o.date_publication)}</strong>
                </div>
                <div class="ao-detail-cell">
                    <span class="ao-detail-label">Date limite</span>
                    <strong>${formatDateLong(o.date_limite)}</strong>
                </div>
                ${salaireHtml ? `
                <div class="ao-detail-cell">
                    <span class="ao-detail-label">Salaire</span>
                    <strong>${salaireHtml}</strong>
                </div>
                ` : ""}
            </div>

            ${renderBlock("Description générale", o.description)}
            ${renderBlock("Missions", o.missions)}
            ${renderBlock("Profil recherché", o.profil_recherche)}
            ${renderBlock("Avantages", o.avantages)}

            <section class="ao-detail-block">
                <h4 class="ao-detail-block-title">
                    <i class="fa-solid fa-layer-group"></i>
                    Postes proposés (${o.postes.length})
                </h4>
                <div class="ao-postes-detail">${postesHtml}</div>
            </section>

            <section class="ao-detail-block">
                <h4 class="ao-detail-block-title">
                    <i class="fa-solid fa-user-tie"></i>
                    Recruteur
                </h4>
                ${c ? `
                    <div class="ao-recruiter">
                        <strong>${escapeHtml(c.nom)}</strong>
                        ${c.email ? `<span><i class="fa-solid fa-envelope"></i> ${escapeHtml(c.email)}</span>` : ""}
                    </div>
                ` : `<p class="ao-muted">Non renseigné.</p>`}
            </section>

            <section class="ao-detail-block">
                <h4 class="ao-detail-block-title">
                    <i class="fa-solid fa-building"></i>
                    Entreprise
                </h4>
                <div class="ao-entreprise-detail">
                    ${e.adresse ? `<p><i class="fa-solid fa-location-dot"></i> ${escapeHtml(e.adresse)}</p>` : ""}
                    ${e.email ? `<p><i class="fa-solid fa-envelope"></i> ${escapeHtml(e.email)}</p>` : ""}
                    ${e.telephone ? `<p><i class="fa-solid fa-phone"></i> ${escapeHtml(e.telephone)}</p>` : ""}
                    ${e.site_web ? `<p><i class="fa-solid fa-globe"></i> <a href="${escapeHtml(e.site_web)}" target="_blank" rel="noopener">${escapeHtml(e.site_web)}</a></p>` : ""}
                </div>
            </section>
        `;
    }

    function renderBlock(title, content) {
        if (!content || !content.trim()) return "";
        return `
            <section class="ao-detail-block">
                <h4 class="ao-detail-block-title">${escapeHtml(title)}</h4>
                <div class="ao-detail-text">${nl2br(content)}</div>
            </section>
        `;
    }

    function renderPosteDetail(p, idx) {
        const compsHtml = p.competences.length > 0
            ? `<div class="ao-chips">${p.competences.map((c) => `<span class="ao-chip">${escapeHtml(c.nom_competence)}</span>`).join("")}</div>`
            : `<p class="ao-muted">Aucune compétence définie pour ce poste.</p>`;

        const docsHtml = p.documents.length > 0
            ? `<ul class="ao-docs-list">
                ${p.documents.map((d) => `
                    <li>
                        <span class="ao-doc-name">
                            <i class="fa-solid fa-file-lines"></i>
                            ${escapeHtml(d.type_document_lbl)}
                        </span>
                        <span class="ao-doc-required ${d.obligatoire ? "is-required" : "is-optional"}">
                            ${d.obligatoire ? "Obligatoire" : "Facultatif"}
                        </span>
                    </li>
                `).join("")}
               </ul>`
            : `<p class="ao-muted">Aucun document requis.</p>`;

        const repartHtml = p.repartition_statuts.length > 0
            ? `<div class="ao-repartition">
                ${p.repartition_statuts.map((r) => `
                    <span class="ao-repart-item">
                        <span class="ao-repart-label">${escapeHtml(r.statut_lbl)}</span>
                        <span class="ao-repart-nb">${r.nb}</span>
                    </span>
                `).join("")}
               </div>`
            : "";

        return `
            <article class="ao-poste-card">
                <header class="ao-poste-head">
                    <div>
                        <span class="ao-poste-num">Poste ${idx + 1}</span>
                        <h5>${escapeHtml(p.titre_poste)}</h5>
                    </div>
                    <div class="ao-poste-meta-badges">
                        <span class="ao-tag"><i class="fa-solid fa-users"></i> ${p.nombre_de_candidats_voulus} recherché${p.nombre_de_candidats_voulus > 1 ? "s" : ""}</span>
                        <span class="ao-tag"><i class="fa-solid fa-signal"></i> ${escapeHtml(p.niveau_experience_lbl)}</span>
                    </div>
                </header>

                ${p.description ? `
                    <div class="ao-poste-section">
                        <span class="ao-poste-label">Description</span>
                        <div class="ao-detail-text">${nl2br(p.description)}</div>
                    </div>
                ` : ""}

                ${p.profil_recherche ? `
                    <div class="ao-poste-section">
                        <span class="ao-poste-label">Profil recherché</span>
                        <div class="ao-detail-text">${nl2br(p.profil_recherche)}</div>
                    </div>
                ` : ""}

                <div class="ao-poste-section">
                    <span class="ao-poste-label">Compétences</span>
                    ${compsHtml}
                </div>

                <div class="ao-poste-section">
                    <span class="ao-poste-label">Documents requis</span>
                    ${docsHtml}
                </div>

                <footer class="ao-poste-foot">
                    <div class="ao-poste-cands">
                        <span class="ao-poste-cands-count">
                            <i class="fa-solid fa-inbox"></i>
                            <strong>${p.nb_candidatures}</strong>
                            candidature${p.nb_candidatures > 1 ? "s" : ""}
                        </span>
                        ${repartHtml}
                    </div>
                    <button type="button" class="ao-btn ao-btn-light ao-btn-sm"
                            data-cands-poste="${p.id_poste}"
                            data-cands-title="${escapeHtml(p.titre_poste)}">
                        <i class="fa-solid fa-users"></i> Voir les candidatures
                    </button>
                </footer>
            </article>
        `;
    }

    function wireDetailActions() {
        document.querySelectorAll("[data-cands-poste]").forEach((btn) => {
            btn.addEventListener("click", function () {
                openCandidaturesPoste(this.dataset.candsPoste, this.dataset.candsTitle);
            });
        });
    }

    function closeDetailModal() {
        const modal = document.getElementById("aoDetailModal");
        modal.classList.remove("is-open");
        modal.setAttribute("aria-hidden", "true");
    }

    /* ================================================================
       CANDIDATURES
       ================================================================ */

    function openCandidaturesPoste(idPoste, titrePoste) {
        openCandidaturesModal("Candidatures — " + (titrePoste || ""), { id_poste: idPoste });
    }

    function openCandidaturesGlobal(idOffre) {
        /* Récupère le détail pour trouver le 1er poste, sinon charge tout */
        postAction("get_detail", { id_offre: idOffre }).then((res) => {
            if (!res.success) { showToast("error", "Erreur", res.message); return; }
            if (res.offre.postes.length === 0) {
                showToast("info", "Aucun poste", "Cette offre n'a pas encore de poste.");
                return;
            }
            openCandidaturesModal("Candidatures — " + res.offre.titre, { id_poste: res.offre.postes[0].id_poste });
        });
    }

    function openCandidaturesModal(title, data) {
        const modal = document.getElementById("aoCandsModal");
        const body = document.getElementById("aoCandsBody");
        const titleEl = document.getElementById("aoCandsTitle");

        titleEl.textContent = title || "Candidatures";
        body.innerHTML = `<div class="ao-loading"><div class="ao-spinner"></div><span>Chargement...</span></div>`;

        modal.classList.add("is-open");
        modal.setAttribute("aria-hidden", "false");

        postAction("get_candidatures", data).then((res) => {
            if (!res.success) {
                body.innerHTML = `<div class="ao-empty ao-empty--error"><p>${escapeHtml(res.message)}</p></div>`;
                return;
            }
            const cands = res.candidatures || [];

            if (cands.length === 0) {
                body.innerHTML = `<div class="ao-empty ao-empty--inline"><i class="fa-solid fa-inbox"></i><p>Aucune candidature pour ce poste.</p></div>`;
                return;
            }

            body.innerHTML = `
                <ul class="ao-cands-list">
                    ${cands.map((c) => `
                        <li class="ao-cand-item">
                            <div class="ao-cand-main">
                                <strong>${escapeHtml(c.candidat)}</strong>
                                <span class="ao-cand-email">${escapeHtml(c.email || "")}</span>
                            </div>
                            <div class="ao-cand-meta">
                                <span class="ao-cand-badge ao-cand-badge--${c.statut}">${escapeHtml(c.statut_lbl)}</span>
                                <span class="ao-cand-date">${formatDateTime(c.date_candidature)}</span>
                            </div>
                        </li>
                    `).join("")}
                </ul>
            `;
        });
    }

    function closeCandsModal() {
        const modal = document.getElementById("aoCandsModal");
        modal.classList.remove("is-open");
        modal.setAttribute("aria-hidden", "true");
    }

    /* ================================================================
       ÉDITION
       ================================================================ */

    function openEdit(idOffre) {
        const modal = document.getElementById("aoEditModal");
        const form = document.getElementById("aoEditForm");
        form.reset();

        postAction("get_detail", { id_offre: idOffre }).then((res) => {
            if (!res.success) { showToast("error", "Erreur", res.message); return; }
            const o = res.offre;

            document.getElementById("aoEditIdOffre").value = o.id_offre;
            document.getElementById("aoEditTitre").value = o.titre || "";
            document.getElementById("aoEditContrat").value = o.type_contrat || "cdi";
            document.getElementById("aoEditStatut").value = o.statut || "active";
            document.getElementById("aoEditLieu").value = o.lieu || "";
            document.getElementById("aoEditDateLimite").value = (o.date_limite || "").slice(0, 10);
            document.getElementById("aoEditTeletravail").value = o.teletravail ? "1" : "0";
            document.getElementById("aoEditDescription").value = o.description || "";
            document.getElementById("aoEditMissions").value = o.missions || "";
            document.getElementById("aoEditProfil").value = o.profil_recherche || "";
            document.getElementById("aoEditAvantages").value = o.avantages || "";

            if (hasSalaire) {
                document.getElementById("aoEditSalaireMin").value = o.salaire_min ?? "";
                document.getElementById("aoEditSalaireMax").value = o.salaire_max ?? "";
                document.getElementById("aoEditDevise").value = o.devise || "BIF";
            } else {
                const row = document.getElementById("aoEditSalaireRow");
                if (row) row.style.display = "none";
            }

            modal.classList.add("is-open");
            modal.setAttribute("aria-hidden", "false");
        });
    }

    function closeEditModal() {
        const modal = document.getElementById("aoEditModal");
        modal.classList.remove("is-open");
        modal.setAttribute("aria-hidden", "true");
    }

    function submitEdit(e) {
        e.preventDefault();
        const form = document.getElementById("aoEditForm");
        const fd = new FormData(form);
        fd.append("action", "update_offre");

        const btn = document.getElementById("aoEditSubmit");
        btn.disabled = true;

        fetch(VIEW_URL, {
            method: "POST",
            body: fd,
            credentials: "same-origin",
            headers: { "X-Requested-With": "XMLHttpRequest" },
        })
            .then((r) => r.json())
            .then((res) => {
                btn.disabled = false;
                if (!res.success) { showToast("error", "Erreur", res.message); return; }
                closeEditModal();
                showToast("success", "Offre modifiée avec succès", "");
                loadList(true);
                loadStats();
            })
            .catch(() => {
                btn.disabled = false;
                showToast("error", "Erreur", "Erreur réseau.");
            });
    }

    /* ================================================================
       ACTIONS MÉTIER
       ================================================================ */

    function confirmClose(idOffre) {
        openConfirmModal({
            title: "Fermer cette offre ?",
            messageHtml: "L'offre ne sera plus visible pour les candidats.<br>Elle pourra être réactivée plus tard.",
            okText: "Fermer l'offre",
            variant: "warning",
            onConfirm: () => doClose(idOffre),
        });
    }

    function doClose(idOffre) {
        postAction("close_offre", { id_offre: idOffre }).then((res) => {
            if (!res.success) { showToast("error", "Erreur", res.message); return; }
            showToast("success", "Offre fermée", "");
            loadList(true);
            loadStats();
        });
    }

    function confirmReactivate(idOffre) {
        openConfirmModal({
            title: "Réactiver cette offre ?",
            messageHtml: "L'offre redeviendra visible pour les candidats.<br><strong>La date limite sera vérifiée automatiquement.</strong>",
            okText: "Réactiver",
            variant: "info",
            onConfirm: () => doReactivate(idOffre),
        });
    }

    function doReactivate(idOffre) {
        postAction("reactivate_offre", { id_offre: idOffre }).then((res) => {
            if (!res.success) { showToast("error", "Impossible de réactiver", res.message); return; }
            showToast("success", "Offre réactivée", "");
            loadList(true);
            loadStats();
        });
    }

    function confirmDelete(idOffre) {
        openConfirmModal({
            title: "Supprimer cette offre ?",
            messageHtml: `
                Cette action supprimera également :
                <ul class="ao-confirm-list">
                    <li>ses postes</li>
                    <li>les compétences associées aux postes</li>
                    <li>les documents requis</li>
                    <li>les candidatures liées</li>
                </ul>
                <strong>Cette action est irréversible.</strong>
            `,
            okText: "Supprimer définitivement",
            variant: "danger",
            onConfirm: () => doDelete(idOffre),
        });
    }

    function doDelete(idOffre) {
        postAction("delete_offre", { id_offre: idOffre }).then((res) => {
            if (!res.success) { showToast("error", "Erreur", res.message); return; }
            showToast("success", "Offre supprimée", "");
            loadList(true);
            loadStats();
        });
    }

    /* ================================================================
       FILTRES
       ================================================================ */

    function bindFilters() {
        const search = document.getElementById("aoSearch");
        const statut = document.getElementById("aoFilterStatut");
        const contrat = document.getElementById("aoFilterContrat");
        const teletravail = document.getElementById("aoFilterTeletravail");
        const lieu = document.getElementById("aoFilterLieu");
        const reset = document.getElementById("aoResetFilters");

        search.addEventListener("input", debounce(() => {
            filters.q = search.value.trim();
            loadList(true);
        }, 350));

        statut.addEventListener("change", () => {
            filters.statut = statut.value;
            loadList(true);
        });

        contrat.addEventListener("change", () => {
            filters.type_contrat = contrat.value;
            loadList(true);
        });

        teletravail.addEventListener("change", () => {
            filters.teletravail = teletravail.value;
            loadList(true);
        });

        lieu.addEventListener("input", debounce(() => {
            filters.lieu = lieu.value.trim();
            loadList(true);
        }, 350));

        reset.addEventListener("click", () => {
            search.value = "";
            statut.value = "";
            contrat.value = "";
            teletravail.value = "";
            lieu.value = "";
            filters = { q: "", statut: "", type_contrat: "", teletravail: "", lieu: "" };
            loadList(true);
        });

        document.getElementById("aoLoadMore").addEventListener("click", () => loadList(false));
    }

    /* ================================================================
       LISTENERS MODAL
       ================================================================ */

    function bindModals() {
        document.querySelectorAll("[data-close-detail]").forEach((el) => el.addEventListener("click", closeDetailModal));
        document.querySelectorAll("[data-close-cands]").forEach((el) => el.addEventListener("click", closeCandsModal));
        document.querySelectorAll("[data-close-edit]").forEach((el) => el.addEventListener("click", closeEditModal));
        document.querySelectorAll("[data-close-confirm]").forEach((el) => el.addEventListener("click", closeConfirmModal));

        const okBtn = document.getElementById("aoConfirmOk");
        if (okBtn) {
            okBtn.addEventListener("click", () => {
                const cb = confirmCallback;
                closeConfirmModal();
                if (typeof cb === "function") cb();
            });
        }

        const editForm = document.getElementById("aoEditForm");
        if (editForm) editForm.addEventListener("submit", submitEdit);

        document.addEventListener("keydown", (e) => {
            if (e.key !== "Escape") return;
            if (openMenuEl) { openMenuEl.remove(); openMenuEl = null; }
            closeDetailModal();
            closeCandsModal();
            closeEditModal();
            closeConfirmModal();
        });
    }

    /* ================================================================
       POINT D'ENTRÉE
       ================================================================ */
    /* ================================================================
       AUTO-INIT — Surveille l'apparition de la page
       ================================================================ */

    window.initAdminOffresPage = function () {
        const p = document.getElementById("adminOffresPage");
        if (!p) {
            console.warn("[ao] Vue admin/offres absente.");
            return;
        }

        if (initialized && page === p) {
            loadStats();
            loadList(true);
            return;
        }

        page = p;
        VIEW_URL = p.dataset.viewUrl || "";
        hasSalaire = p.dataset.hasSalaire === "1";

        if (!VIEW_URL) {
            console.error("[ao] URL backend manquante.");
            return;
        }

        if (!initialized) {
            bindFilters();
            bindModals();
            initialized = true;
        }

        loadStats();
        loadList(true);

        console.log("[ao] Module admin/offres initialisé.");
    };

    /* ✅ Auto-init quand la page apparaît dans le DOM (chargement dynamique) */
    (function watchForPage() {
        const tryInit = () => {
            const p = document.getElementById("adminOffresPage");
            if (p && !p.dataset.aoInit) {
                p.dataset.aoInit = "1";
                window.initAdminOffresPage();
            }
        };

        /* Cas 1 : la page est déjà là */
        if (document.getElementById("adminOffresPage")) {
            tryInit();
            return;
        }

        /* Cas 2 : la page arrive plus tard (chargement dynamique) */
        const observer = new MutationObserver(() => {
            const p = document.getElementById("adminOffresPage");
            if (p && !p.dataset.aoInit) {
                p.dataset.aoInit = "1";
                observer.disconnect();
                window.initAdminOffresPage();
            }
        });

        observer.observe(document.body, { childList: true, subtree: true });
    })();

})();