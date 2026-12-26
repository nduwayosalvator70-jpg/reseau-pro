window.initEntreprisesAdminPage = function () {
    "use strict";

    /* ============================================================
       NETTOYAGE DE L'INSTANCE PRÉCÉDENTE
       (la view peut être rechargée plusieurs fois par le dashboard —
       on évite d'empiler des listeners document au fil des navigations)
       ============================================================ */
    if (window.__entCleanup) {
        window.__entCleanup();
        window.__entCleanup = null;
    }

    const root = document.getElementById("entPage");
    if (!root) return;

    const baseUrl   = root.dataset.baseUrl || window.BASE_URL || "/";
    const ACTIONS_URL = baseUrl + "pages/admin/actions/entreprises.php";

    const tableBody     = document.getElementById("entTableBody");
    const emptyState    = document.getElementById("entEmptyState");
    const errorState    = document.getElementById("entErrorState");
    const retryBtn      = document.getElementById("entRetryBtn");
    const searchInput   = document.getElementById("entSearchInput");
    const filterSelect  = document.getElementById("entFilterSelect");

    const statTotal      = document.getElementById("entStatTotal");
    const statVerifie     = document.getElementById("entStatVerifie");
    const statEnCours     = document.getElementById("entStatEnCours");
    const statNonVerifie  = document.getElementById("entStatNonVerifie");

    const modalOverlay = document.getElementById("entModalOverlay");
    const modalBody    = document.getElementById("entModalBody");
    const modalCloseBtn  = document.getElementById("entModalCloseBtn");
    const modalCloseBtn2 = document.getElementById("entModalCloseBtn2");

    const confirmOverlay  = document.getElementById("entConfirmOverlay");
    const confirmTitle    = document.getElementById("entConfirmTitle");
    const confirmText     = document.getElementById("entConfirmText");
    const confirmOkBtn    = document.getElementById("entConfirmOkBtn");
    const confirmCancelBtn = document.getElementById("entConfirmCancelBtn");

    const toastStack = document.getElementById("entToastStack");

    /* ============================================================
       ÉTAT LOCAL
       ============================================================ */
    let entreprises = [];        // données brutes reçues du serveur
    let openPopoverId = null;    // id de l'entreprise dont le popover est ouvert
    let actionEnCours = false;   // anti double-clic pendant une requête
    let pendingConfirmAction = null; // callback exécuté si confirmation validée

    const STATUT_LABELS = {
        non_verifie: "Non vérifiée",
        en_cours: "En cours",
        verifie: "Vérifiée",
        rejete: "Rejetée",
    };

    /* ============================================================
       UTILITAIRES
       ============================================================ */

    function escapeHtml(value) {
        if (value === null || value === undefined) return "";
        return String(value)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;");
    }

    function debounce(fn, delay) {
        let timer = null;
        return function (...args) {
            clearTimeout(timer);
            timer = setTimeout(() => fn.apply(this, args), delay);
        };
    }

    function fetchAction(action, params = {}, method = "GET") {
        if (method === "GET") {
            const qs = new URLSearchParams({ action, ...params }).toString();
            return fetch(`${ACTIONS_URL}?${qs}`, {
                headers: { "X-Requested-With": "XMLHttpRequest" },
            }).then((r) => r.json());
        }

        const formData = new FormData();
        formData.append("action", action);
        Object.keys(params).forEach((k) => formData.append(k, params[k]));

        return fetch(ACTIONS_URL, {
            method: "POST",
            headers: { "X-Requested-With": "XMLHttpRequest" },
            body: formData,
        }).then((r) => r.json());
    }

    function showToast(message, type = "success") {
        const toast = document.createElement("div");
        toast.className = `ent-toast ent-toast--${type}`;
        toast.innerHTML = `
            <i class="fa-solid ${type === "success" ? "fa-circle-check" : "fa-circle-exclamation"}"></i>
            <span>${escapeHtml(message)}</span>
        `;
        toastStack.appendChild(toast);
        requestAnimationFrame(() => toast.classList.add("is-open"));

        setTimeout(() => {
            toast.classList.remove("is-open");
            setTimeout(() => toast.remove(), 200);
        }, 3200);
    }

    /* ============================================================
       CHARGEMENT DE LA LISTE
       ============================================================ */

    function loadEntreprises() {
        errorState.style.display = "none";
        emptyState.style.display = "none";
        tableBody.innerHTML = `<tr><td colspan="7"><div class="ent-loading"><div class="ent-spinner"></div></div></td></tr>`;

        fetchAction("list")
            .then((res) => {
                if (!res.success) throw new Error(res.message || "Erreur");
                entreprises = res.entreprises;
                updateStats(res.stats);
                renderFiltered();
            })
            .catch(() => {
                tableBody.innerHTML = "";
                errorState.style.display = "flex";
            });
    }

    function updateStats(stats) {
        statTotal.textContent     = stats.total;
        statVerifie.textContent    = stats.verifie;
        statEnCours.textContent    = stats.en_cours;
        statNonVerifie.textContent = stats.non_verifie;
    }

    /* ============================================================
       RECHERCHE + FILTRE (client-side, combinés)
       ============================================================ */

    function getFilteredList() {
        const q = searchInput.value.trim().toLowerCase();
        const statut = filterSelect.value;

        return entreprises.filter((e) => {
            if (statut && e.statut_verification !== statut) return false;

            if (q === "") return true;

            const haystack = [
                e.nom, e.secteur, e.responsable, e.email, e.telephone,
            ].filter(Boolean).join(" ").toLowerCase();

            return haystack.includes(q);
        });
    }

    function renderFiltered() {
        const liste = getFilteredList();

        if (liste.length === 0) {
            tableBody.innerHTML = "";
            emptyState.style.display = "flex";
            return;
        }

        emptyState.style.display = "none";
        tableBody.innerHTML = liste.map(rowHtml).join("");
        wireRowActions();
    }

    /* ============================================================
       RENDU D'UNE LIGNE
       ============================================================ */

    function badgeHtml(statut) {
        return `<span class="ent-badge ent-badge--${statut}">${STATUT_LABELS[statut] || statut}</span>`;
    }

    function logoOrIconHtml(e) {
        if (e.logo) {
            return `<img src="${escapeHtml(e.logo)}" class="ent-logo-thumb" alt=""
                         onerror="this.replaceWith(Object.assign(document.createElement('div'),{className:'ent-logo-fallback',innerHTML:'<i class=\\'fa-solid fa-building\\'></i>'}))">`;
        }
        return `<div class="ent-logo-fallback"><i class="fa-solid fa-building"></i></div>`;
    }

    function rowHtml(e) {
        return `
            <tr data-id="${e.id_entreprise}">
                <td>
                    <div class="ent-cell-entreprise">
                        ${logoOrIconHtml(e)}
                        <span class="ent-nom">${escapeHtml(e.nom)}</span>
                    </div>
                </td>
                <td>${escapeHtml(e.secteur || "—")}</td>
                <td>${escapeHtml(e.responsable || "—")}</td>
                <td>
                    <div class="ent-cell-contact">
                        <span>${escapeHtml(e.email || "—")}</span>
                        <span class="ent-cell-contact-tel">${escapeHtml(e.telephone || "")}</span>
                    </div>
                </td>
                <td>${badgeHtml(e.statut_verification)}</td>
                <td>${escapeHtml(e.created_at)}</td>
                <td class="ent-td-actions">
                    <div class="ent-actions-cell">
                        <button type="button" class="ent-menu-btn" data-id="${e.id_entreprise}" title="Actions">
                            <i class="fa-solid fa-ellipsis-vertical"></i>
                        </button>
                    </div>
                </td>
            </tr>
        `;
    }

    /* ============================================================
       POPOVER D'ACTIONS (menu ⋮)
       ============================================================ */

    function buildPopoverActions(statut) {
        const voir = { key: "view", label: "Voir les détails", icon: "fa-eye" };

        switch (statut) {
            case "non_verifie":
                return [
                    voir,
                    { key: "verify", label: "Vérifier", icon: "fa-check" },
                    { key: "reject", label: "Rejeter", icon: "fa-xmark", danger: true },
                    { key: "activate", label: "Activer", icon: "fa-power-off" },
                ];
            case "en_cours":
                return [
                    voir,
                    { key: "verify", label: "Vérifier", icon: "fa-check" },
                    { key: "reject", label: "Rejeter", icon: "fa-xmark", danger: true },
                ];
            case "verifie":
                return [
                    voir,
                    { key: "deactivate", label: "Désactiver", icon: "fa-power-off", danger: true },
                ];
            case "rejete":
                return [
                    voir,
                    { key: "verify", label: "Vérifier", icon: "fa-check" },
                    { key: "activate", label: "Activer", icon: "fa-power-off" },
                ];
            default:
                return [voir];
        }
    }

    function closePopover() {
        const existing = document.querySelector(".ent-popover");
        if (existing) existing.remove();
        openPopoverId = null;
    }

    function openPopover(btn, entreprise) {
        closePopover();

        const actions = buildPopoverActions(entreprise.statut_verification);

        const popover = document.createElement("div");
        popover.className = "ent-popover";
        popover.innerHTML = actions.map((a) => `
            <button type="button" class="ent-popover-item ${a.danger ? "danger" : ""}" data-action="${a.key}">
                <i class="fa-solid ${a.icon}"></i> ${a.label}
            </button>
        `).join("");

        document.body.appendChild(popover);
        positionPopover(popover, btn);
        openPopoverId = entreprise.id_entreprise;

        popover.querySelectorAll(".ent-popover-item").forEach((item) => {
            item.addEventListener("click", () => {
                closePopover();
                handlePopoverAction(item.dataset.action, entreprise);
            });
        });
    }

    function positionPopover(popover, btn) {
        const rect = btn.getBoundingClientRect();
        const popoverHeight = popover.offsetHeight;
        const spaceBelow = window.innerHeight - rect.bottom;

        popover.style.left = Math.max(8, rect.right - popover.offsetWidth) + "px";

        if (spaceBelow < popoverHeight + 12 && rect.top > popoverHeight) {
            // pas assez de place en dessous -> on ouvre au-dessus
            popover.style.top = (rect.top - popoverHeight - 6) + "px";
        } else {
            popover.style.top = (rect.bottom + 6) + "px";
        }
    }

    function wireRowActions() {
        tableBody.querySelectorAll(".ent-menu-btn").forEach((btn) => {
            btn.addEventListener("click", function (e) {
                e.stopPropagation();
                const id = parseInt(this.dataset.id, 10);

                if (openPopoverId === id) {
                    closePopover();
                    return;
                }

                const entreprise = entreprises.find((x) => x.id_entreprise === id);
                if (entreprise) openPopover(this, entreprise);
            });
        });
    }

    function outsideClickPopover(e) {
        if (!openPopoverId) return;
        const popover = document.querySelector(".ent-popover");
        if (popover && !popover.contains(e.target) && !e.target.closest(".ent-menu-btn")) {
            closePopover();
        }
    }

    function escKeyGlobal(e) {
        if (e.key !== "Escape") return;
        if (openPopoverId) { closePopover(); return; }
        if (confirmOverlay.classList.contains("is-open")) { closeConfirm(); return; }
        if (modalOverlay.classList.contains("is-open")) { closeModal(); return; }
    }

    /* ============================================================
       DISPATCH DES ACTIONS DU POPOVER
       ============================================================ */

    function handlePopoverAction(action, entreprise) {
        if (action === "view") {
            openDetailsModal(entreprise.id_entreprise);
            return;
        }

        const CONFIRMATIONS = {
            verify: {
                title: "Vérifier cette entreprise ?",
                text: "L'entreprise pourra être considérée comme vérifiée sur la plateforme.",
            },
            reject: {
                title: "Rejeter cette entreprise ?",
                text: "L'entreprise sera marquée comme rejetée.",
            },
            activate: {
                title: "Activer cette entreprise ?",
                text: "L'entreprise sera considérée comme active sur la plateforme.",
            },
            deactivate: {
                title: "Désactiver cette entreprise ?",
                text: "L'entreprise ne sera plus considérée comme active.",
            },
        };

        const conf = CONFIRMATIONS[action];
        if (!conf) return;

        openConfirm(conf.title, conf.text, () => runStatusAction(action, entreprise.id_entreprise));
    }

    function runStatusAction(action, id) {
        if (actionEnCours) return;
        actionEnCours = true;

        fetchAction(action, { id }, "POST")
            .then((res) => {
                actionEnCours = false;
                if (!res.success) {
                    showToast(res.message || "Une erreur est survenue.", "error");
                    return;
                }

                // Mise à jour locale de l'entreprise concernée
                const idx = entreprises.findIndex((x) => x.id_entreprise === id);
                if (idx !== -1) entreprises[idx] = res.entreprise;

                recomputeStatsLocally();
                renderFiltered();
                showToast(res.message, "success");
            })
            .catch(() => {
                actionEnCours = false;
                showToast("Une erreur est survenue.", "error");
            });
    }

    function recomputeStatsLocally() {
        const stats = { total: entreprises.length, verifie: 0, en_cours: 0, non_verifie: 0, rejete: 0 };
        entreprises.forEach((e) => {
            if (stats[e.statut_verification] !== undefined) stats[e.statut_verification]++;
        });
        updateStats(stats);
    }

    /* ============================================================
       MODAL DÉTAILS
       ============================================================ */

    function openDetailsModal(id) {
        modalOverlay.classList.add("is-open");
        modalBody.innerHTML = `<div class="ent-loading"><div class="ent-spinner"></div></div>`;

        fetchAction("view", { id })
            .then((res) => {
                if (!res.success) {
                    modalBody.innerHTML = `<p class="ent-modal-error">${escapeHtml(res.message || "Erreur.")}</p>`;
                    return;
                }
                renderModalBody(res.entreprise);
            })
            .catch(() => {
                modalBody.innerHTML = `<p class="ent-modal-error">Impossible de charger les détails.</p>`;
            });
    }

    function renderModalBody(e) {
        modalBody.innerHTML = `
            <div class="ent-modal-top">
                ${logoOrIconHtml(e)}
                <div>
                    <h3>${escapeHtml(e.nom)}</h3>
                    <p class="ent-modal-secteur">${escapeHtml(e.secteur || "—")}</p>
                    ${badgeHtml(e.statut_verification)}
                </div>
            </div>

            <dl class="ent-modal-grid">
                <dt>Responsable</dt><dd>${escapeHtml(e.responsable || "—")}</dd>
                <dt>Email</dt><dd>${escapeHtml(e.email || "—")}</dd>
                <dt>Téléphone</dt><dd>${escapeHtml(e.telephone || "—")}</dd>
                <dt>Adresse</dt><dd>${escapeHtml(e.adresse || "—")}</dd>
                <dt>Site web</dt><dd>${e.site_web ? `<a href="${escapeHtml(e.site_web)}" target="_blank" rel="noopener noreferrer">${escapeHtml(e.site_web)}</a>` : "—"}</dd>
                <dt>Année de création</dt><dd>${escapeHtml(e.annee_creation || "—")}</dd>
                <dt>Date d'inscription</dt><dd>${escapeHtml(e.created_at)}</dd>
            </dl>

            <div class="ent-modal-description">
                <h4>Description</h4>
                <p>${e.description ? escapeHtml(e.description) : "Aucune description fournie."}</p>
            </div>
        `;
    }

    function closeModal() {
        modalOverlay.classList.remove("is-open");
    }

    modalCloseBtn.addEventListener("click", closeModal);
    modalCloseBtn2.addEventListener("click", closeModal);
    modalOverlay.addEventListener("click", function (e) {
        if (e.target === modalOverlay) closeModal();
    });

    /* ============================================================
       CONFIRMATION GÉNÉRIQUE
       ============================================================ */

    function openConfirm(title, text, onConfirm) {
        confirmTitle.textContent = title;
        confirmText.textContent = text;
        pendingConfirmAction = onConfirm;
        confirmOverlay.classList.add("is-open");
    }

    function closeConfirm() {
        confirmOverlay.classList.remove("is-open");
        pendingConfirmAction = null;
    }

    confirmOkBtn.addEventListener("click", function () {
        const action = pendingConfirmAction;
        closeConfirm();
        if (typeof action === "function") action();
    });
    confirmCancelBtn.addEventListener("click", closeConfirm);
    confirmOverlay.addEventListener("click", function (e) {
        if (e.target === confirmOverlay) closeConfirm();
    });

    /* ============================================================
       RECHERCHE / FILTRE — ÉVÉNEMENTS
       ============================================================ */

    const debouncedRender = debounce(renderFiltered, 200);
    searchInput.addEventListener("input", debouncedRender);
    filterSelect.addEventListener("change", renderFiltered);
    retryBtn.addEventListener("click", loadEntreprises);

    /* ============================================================
       LISTENERS GLOBAUX (document) + NETTOYAGE
       ============================================================ */

    document.addEventListener("click", outsideClickPopover);
    document.addEventListener("keydown", escKeyGlobal);

    window.__entCleanup = function () {
        document.removeEventListener("click", outsideClickPopover);
        document.removeEventListener("keydown", escKeyGlobal);
        closePopover();
    };

    /* ============================================================
       INITIALISATION
       ============================================================ */

    loadEntreprises();
};