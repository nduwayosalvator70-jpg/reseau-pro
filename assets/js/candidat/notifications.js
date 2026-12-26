"use strict";

/*
|--------------------------------------------------------------------------
| NOTIFICATIONS — Popover candidat
|--------------------------------------------------------------------------
| - Popover fixé en haut à droite, sous le header
| - Filtres : Tous / Non lues / Lues
| - Pas de recherche
| - Navigation contextuelle selon reference_type
|--------------------------------------------------------------------------
*/

(function () {

    const API_URL = (window.BASE_URL || "/reseau/") + "pages/candidat/views/notifications.php";
    const PAGE_SIZE = 20;

    let currentFilter = "tous";
    let currentOffset = 0;
    let hasMore = true;
    let isLoading = false;
    let popoverBuilt = false;
    let previousFocusEl = null;

    /* ================================================================
       HELPERS
       ================================================================ */

    function escapeHtml(value) {
        if (value === null || value === undefined) return "";
        return String(value)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");
    }

    function postAction(payload) {
        const formData = new FormData();
        Object.keys(payload).forEach((key) => formData.append(key, payload[key]));

        return fetch(API_URL, {
            method: "POST",
            headers: { "X-Requested-With": "XMLHttpRequest" },
            body: formData,
        })
            .then((r) => r.text())
            .then((text) => {
                try {
                    return JSON.parse(text);
                } catch (err) {
                    console.error("[notifications] Réponse non-JSON :", text);
                    return { success: false, message: "Erreur serveur (réponse invalide)." };
                }
            })
            .catch((err) => {
                console.error("[notifications] Erreur réseau :", err);
                return { success: false, message: "Erreur réseau." };
            });
    }

    function debounce(fn, delay) {
        let t;
        return function (...args) {
            clearTimeout(t);
            t = setTimeout(() => fn.apply(this, args), delay);
        };
    }

    /* ================================================================
       CONSTRUCTION DU POPOVER
       ================================================================ */

    function buildPopoverIfNeeded() {
        if (popoverBuilt) return true;

        try {
            const overlay = document.createElement("div");
            overlay.id = "noPopoverOverlay";
            overlay.className = "no-popover-overlay";

            overlay.innerHTML = `
                <div class="no-popover" id="noPopover" role="dialog" aria-modal="true" aria-labelledby="noPopoverTitle" tabindex="-1">

                    <header class="no-popover-header">
                        <div class="no-popover-title">
                            <i class="fa-solid fa-bell" aria-hidden="true"></i>
                            <h2 id="noPopoverTitle">Notifications</h2>
                            <span class="no-popover-count" id="noPopoverCount">0</span>
                        </div>

                        <div class="no-popover-actions">
                            <button type="button" class="no-btn-mark-all" id="noMarkAllReadBtn" title="Tout marquer comme lu">
                                <i class="fa-solid fa-check-double" aria-hidden="true"></i>
                                <span>Tout lire</span>
                            </button>
                            <button type="button" class="no-btn-close" id="noCloseBtn" aria-label="Fermer les notifications">
                                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                            </button>
                        </div>
                    </header>

                    <nav class="no-popover-tabs" role="tablist" aria-label="Filtrer les notifications">
                        <button type="button" class="no-tab active" data-filter="tous" role="tab" aria-selected="true">
                            Toutes <span class="no-tab-count" data-count="tous">0</span>
                        </button>
                        <button type="button" class="no-tab" data-filter="non_lues" role="tab" aria-selected="false">
                            Non lues <span class="no-tab-count" data-count="non_lues">0</span>
                        </button>
                        <button type="button" class="no-tab" data-filter="lues" role="tab" aria-selected="false">
                            Lues <span class="no-tab-count" data-count="lues">0</span>
                        </button>
                    </nav>

                    <div class="no-popover-body" id="noPopoverBody">
                        <div class="no-list" id="noList"></div>
                    </div>

                </div>
            `;

            document.body.appendChild(overlay);

            wireInternalEvents();

            popoverBuilt = true;
            return true;

        } catch (err) {
            console.error("[notifications] Exception dans buildPopoverIfNeeded :", err);
            return false;
        }
    }

    /* ================================================================
       OUVERTURE / FERMETURE
       ================================================================ */

    function openPopover() {

        if (!buildPopoverIfNeeded()) return;

        const overlay = document.getElementById("noPopoverOverlay");
        const popover = document.getElementById("noPopover");

        if (!overlay || !popover) return;

        previousFocusEl = document.activeElement;

        overlay.classList.add("is-open");
        popover.focus();

        resetAndLoad();
        refreshBadgeSilently();

        document.addEventListener("keydown", escKeyClose);
    }

    function closePopover() {

        const overlay = document.getElementById("noPopoverOverlay");
        if (!overlay) return;

        overlay.classList.remove("is-open");
        document.removeEventListener("keydown", escKeyClose);

        if (previousFocusEl && typeof previousFocusEl.focus === "function") {
            previousFocusEl.focus();
        }
        previousFocusEl = null;
    }

    function escKeyClose(e) {
        if (e.key === "Escape") closePopover();
    }

    /* ================================================================
       INITIALISATION DU BOUTON DANS LE HEADER
       ================================================================ */

    document.addEventListener("DOMContentLoaded", initTrigger);
    if (document.readyState !== "loading") initTrigger();

    function initTrigger() {

        const btn = document.querySelector('.header-link[data-route="notifications"]');

        if (btn && btn.dataset.notifBound !== "1") {

            btn.dataset.notifBound = "1";

            btn.addEventListener("click", function (e) {
                e.preventDefault();
                e.stopPropagation();

                const overlay = document.getElementById("noPopoverOverlay");

                if (overlay && overlay.classList.contains("is-open")) {
                    closePopover();
                } else {
                    openPopover();
                }
            });
        }

        refreshBadgeSilently();
        setInterval(refreshBadgeSilently, 60000);
    }

    /* ================================================================
       ÉVÉNEMENTS INTERNES
       ================================================================ */

    function wireInternalEvents() {

        document.getElementById("noCloseBtn").addEventListener("click", closePopover);

        document.getElementById("noPopoverOverlay").addEventListener("click", function (e) {
            if (e.target === this) closePopover();
        });

        document.getElementById("noPopover").addEventListener("click", function (e) {
            e.stopPropagation();
        });

        document.querySelectorAll(".no-tab").forEach((tab) => {

            tab.addEventListener("click", function () {

                document.querySelectorAll(".no-tab").forEach((t) => {
                    t.classList.remove("active");
                    t.setAttribute("aria-selected", "false");
                });

                this.classList.add("active");
                this.setAttribute("aria-selected", "true");

                currentFilter = this.dataset.filter;
                resetAndLoad();
            });
        });

        document.getElementById("noMarkAllReadBtn").addEventListener("click", function () {

            postAction({ action: "mark_all_read" }).then((res) => {

                if (res.success) {

                    document.querySelectorAll(".no-card.unread").forEach((c) => {
                        c.classList.remove("unread");
                        const dot = c.querySelector(".no-dot");
                        if (dot) dot.remove();
                    });

                    refreshBadgeSilently();

                } else {
                    console.error("[notifications] mark_all_read :", res.message);
                }
            });
        });

        document.getElementById("noPopoverBody").addEventListener("scroll", debounce(function () {

            if (this.scrollTop + this.clientHeight >= this.scrollHeight - 120) {
                loadMore(false);
            }

        }, 120));
    }

    /* ================================================================
       BADGE
       ================================================================ */

    function refreshBadgeSilently() {

        postAction({ action: "get_badge" }).then((res) => {

            if (!res.success) return;

            updateHeaderBadge(res.non_lues);
            updateTabCounts(res.non_lues, res.lues, res.total);
        });
    }

    function updateHeaderBadge(nonLues) {

        const btn = document.querySelector('.header-link[data-route="notifications"]');
        if (!btn) return;

        let badge = btn.querySelector(".no-header-badge");

        if (nonLues > 0) {

            if (!badge) {
                badge = document.createElement("span");
                badge.className = "no-header-badge";
                btn.appendChild(badge);
            }

            badge.textContent = nonLues > 99 ? "99+" : nonLues;
            badge.classList.add("is-visible");

        } else if (badge) {
            badge.classList.remove("is-visible");
        }
    }

    function updateTabCounts(nonLues, lues, total) {

        const counts = { tous: total, non_lues: nonLues, lues: lues };

        document.querySelectorAll(".no-tab-count").forEach((el) => {

            const key = el.dataset.count;
            const val = counts[key] || 0;

            el.textContent = val > 0 ? val : "";
        });
    }

    /* ================================================================
       CHARGEMENT DES NOTIFICATIONS
       ================================================================ */

    function resetAndLoad() {

        currentOffset = 0;
        hasMore = true;

        const list = document.getElementById("noList");
        list.innerHTML = skeletonList(5);

        loadMore(true);
    }

    function skeletonList(count) {

        return Array(count).fill(`
            <div class="no-skeleton">
                <div class="no-skeleton-avatar"></div>
                <div class="no-skeleton-lines">
                    <div class="no-skeleton-line short"></div>
                    <div class="no-skeleton-line"></div>
                </div>
            </div>
        `).join("");
    }

    function loadMore(isFirstLoad) {

        if (isLoading || !hasMore) return;
        isLoading = true;

        postAction({
            action: "get_notifications",
            offset: currentOffset,
            filtre: currentFilter,
        }).then((res) => {

            isLoading = false;

            const list = document.getElementById("noList");

            if (!res.success) {
                if (isFirstLoad) {
                    list.innerHTML = `<div class="no-empty"><p>${escapeHtml(res.message || 'Erreur de chargement.')}</p></div>`;
                }
                return;
            }

            hasMore = res.has_more;
            currentOffset = res.next_offset;

            if (isFirstLoad) {
                list.innerHTML = "";
            }

            if (isFirstLoad && res.notifications.length === 0) {
                list.innerHTML = emptyState();
                document.getElementById("noPopoverCount").textContent = "0";
                return;
            }

            appendCards(list, res.notifications);
            updatePopoverCount();
        });
    }

    function updatePopoverCount() {
        const count = document.querySelectorAll(".no-card").length;
        document.getElementById("noPopoverCount").textContent = count;
    }

    function emptyState() {
        return `
            <div class="no-empty">
                <i class="fa-solid fa-bell-slash" aria-hidden="true"></i>
                <p>Aucune notification pour le moment.</p>
            </div>
        `;
    }

    /* ================================================================
       RENDU
       ================================================================ */

    function appendCards(container, notifications) {

        notifications.forEach((n) => {
            container.insertAdjacentHTML("beforeend", renderCard(n));
        });

        wireCardEvents(container);
    }

    function renderCard(n) {

        const isUnread = !n._tous_lus;
        const priorityClass = n.priorite === "haute" ? "priorite-haute" : "";

        let avatarHtml;

        if (n._emetteurs.length > 1) {
            avatarHtml = `
                <div class="no-avatar-stack">
                    ${n._emetteurs.slice(0, 3).map((e) => `<img src="${escapeHtml(e.avatar)}" alt="">`).join("")}
                </div>
            `;
        } else {
            avatarHtml = `
                <div class="no-avatar">
                    <img src="${escapeHtml(n.emetteur.avatar)}" alt="">
                </div>
            `;
        }

        let texte;

        if (n._count > 1) {
            const noms = n._emetteurs.map((e) => e.nom);
            const premier = noms[0];
            const reste = n._count - 1;
            const verbe = n.type_notification === "reaction" ? "ont réagi à votre publication" : "ont commenté votre publication";
            texte = `<strong>${escapeHtml(premier)}</strong> et ${reste} autre${reste > 1 ? "s" : ""} ${verbe}.`;
        } else {
            texte = `${n.titre ? `<strong>${escapeHtml(n.titre)}</strong>` : ""}<span class="no-card-msg">${escapeHtml(n.message)}</span>`;
        }

        const contexteHtml = n.contexte ? `<span class="no-card-ctx">${escapeHtml(n.contexte)}</span>` : "";

        return `
            <article class="no-card ${isUnread ? "unread" : ""} ${priorityClass}"
                     data-ids="${n._ids.join(",")}"
                     data-nav-type="${n.navigation ? n.navigation.type : ""}"
                     data-nav-id="${n.navigation ? (n.navigation.id || "") : ""}"
                     role="button"
                     tabindex="0">

                ${avatarHtml}

                <div class="no-card-content">
                    <p class="no-card-text">${texte}</p>
                    ${contexteHtml}
                    <span class="no-card-time">${escapeHtml(n.time_ago)}</span>
                </div>

                ${isUnread ? '<span class="no-dot" aria-hidden="true"></span>' : ""}

                <button type="button" class="no-card-menu" data-ids="${n._ids.join(",")}" aria-label="Options">
                    <i class="fa-solid fa-ellipsis-vertical"></i>
                </button>
            </article>
        `;
    }

    /* ================================================================
       ÉVÉNEMENTS CARTES
       ================================================================ */

    function wireCardEvents(container) {

        container.querySelectorAll(".no-card").forEach((card) => {

            if (card.dataset.bound === "1") return;
            card.dataset.bound = "1";

            card.addEventListener("click", function (e) {
                if (e.target.closest(".no-card-menu")) return;
                handleCardClick(this);
            });

            card.addEventListener("keydown", function (e) {
                if ((e.key === "Enter" || e.key === " ") && !e.target.closest(".no-card-menu")) {
                    e.preventDefault();
                    handleCardClick(this);
                }
            });
        });

        container.querySelectorAll(".no-card-menu").forEach((btn) => {

            if (btn.dataset.bound === "1") return;
            btn.dataset.bound = "1";

            btn.addEventListener("click", function (e) {
                e.stopPropagation();
                openCardMenu(this);
            });
        });
    }

    function handleCardClick(card) {

        const ids = card.dataset.ids;

        if (card.classList.contains("unread")) {

            postAction({ action: "mark_read", ids }).then((res) => {

                if (res.success) {

                    card.classList.remove("unread");

                    const dot = card.querySelector(".no-dot");
                    if (dot) dot.remove();

                    refreshBadgeSilently();
                }
            });
        }

        navigateToTarget(card.dataset.navType, card.dataset.navId);
    }

    /* ================================================================
       NAVIGATION
       ================================================================ */

    function navigateToTarget(type, id) {

        if (!type) {
            showToast("info", "Bientôt disponible", "La page de destination n'est pas encore accessible.");
            return;
        }

        const safeId = id ? parseInt(id, 10) : null;

        /* --- Conversation privée --- */
        if (type === "conversation") {

            closePopover();

            if (typeof window.msgOpenConversation === "function" && safeId) {
                window.msgOpenConversation(safeId);
                return;
            }

            if (typeof window.loadPage === "function") {
                window.loadPage("messages", true, { conversation: safeId });
            }
            return;
        }

        /* --- Profil --- */
        if (type === "profil") {

            closePopover();

            if (typeof window.openProfilePage === "function" && safeId) {
                window.openProfilePage(safeId);
                return;
            }

            if (typeof window.loadPage === "function") {
                window.loadPage("profil", true, { id: safeId });
            }
            return;
        }

        /* --- Invitations réseau --- */
        if (type === "reseau_invitations") {

            closePopover();

            if (typeof window.loadPage === "function") {
                window.loadPage("reseau");

                setTimeout(() => {
                    const tab = document.querySelector('.cx-tab[data-tab="invitations"]');
                    if (tab) tab.click();
                }, 400);
            }
            return;
        }

        /* --- Offre --- */
        if (type === "offre") {

            closePopover();

            if (typeof window.loadPage === "function") {
                window.loadPage("offres");
            }
            return;
        }

        /* --- Candidature --- */
        if (type === "candidature") {

            closePopover();

            if (typeof window.loadPage === "function") {

                window.loadPage("candidatures");

                if (safeId) {
                    setTimeout(() => {

                        const el = document.querySelector(
                            `[data-id-candidature="${safeId}"], [data-candidature-id="${safeId}"]`
                        );

                        if (el && el.scrollIntoView) {
                            el.scrollIntoView({ behavior: "smooth", block: "center" });
                        }
                    }, 600);
                }
            }
            return;
        }

        /* --- Publication (partage / réaction / commentaire) --- */
        if (type === "publication") {

            closePopover();

            if (typeof window.loadPage === "function") {

                window.loadPage("accueil");

                if (safeId) {
                    setTimeout(() => {

                        const el = document.querySelector(
                            `[data-id-publication="${safeId}"], [data-publication-id="${safeId}"]`
                        );

                        if (el && el.scrollIntoView) {

                            el.scrollIntoView({ behavior: "smooth", block: "center" });
                            el.classList.add("no-highlight-target");

                            setTimeout(() => el.classList.remove("no-highlight-target"), 2500);
                        }
                    }, 700);
                }
            }
            return;
        }

        /* --- Entreprise --- */
        if (type === "entreprise") {

            closePopover();

            if (typeof window.loadPage === "function") {
                window.loadPage("devenir-recruteur");
            }
            return;
        }

        /* --- Document --- */
        if (type === "document") {

            closePopover();

            if (typeof window.loadPage === "function") {
                window.loadPage("mes-documents");
            }
            return;
        }

        showToast("info", "Bientôt disponible", "La page de destination n'est pas encore accessible.");
    }

    /* ================================================================
       MENU CONTEXTUEL
       ================================================================ */

    function openCardMenu(btn) {

        document.querySelectorAll(".no-ctx-menu").forEach((m) => m.remove());

        const ids = btn.dataset.ids;
        const card = btn.closest(".no-card");
        const isUnread = card.classList.contains("unread");

        const menu = document.createElement("div");
        menu.className = "no-ctx-menu";
        menu.setAttribute("role", "menu");

        menu.innerHTML = `
            ${isUnread ? '<button type="button" role="menuitem" data-action="read"><i class="fa-solid fa-check"></i> Marquer comme lu</button>' : ""}
            <button type="button" role="menuitem" data-action="delete" class="danger"><i class="fa-solid fa-trash"></i> Supprimer</button>
        `;

        document.body.appendChild(menu);

        const rect = btn.getBoundingClientRect();
        menu.style.top = (rect.bottom + window.scrollY + 4) + "px";
        menu.style.left = (rect.left + window.scrollX - 170) + "px";

        requestAnimationFrame(() => menu.classList.add("is-open"));

        const readBtn = menu.querySelector('[data-action="read"]');
        if (readBtn) {

            readBtn.addEventListener("click", () => {

                postAction({ action: "mark_read", ids }).then((res) => {

                    if (res.success) {

                        card.classList.remove("unread");

                        const dot = card.querySelector(".no-dot");
                        if (dot) dot.remove();

                        refreshBadgeSilently();
                    }
                });

                menu.remove();
            });
        }

        menu.querySelector('[data-action="delete"]').addEventListener("click", () => {

            postAction({ action: "delete_notification", ids }).then((res) => {

                if (res.success) {

                    card.style.transition = "all .25s ease";
                    card.style.opacity = "0";
                    card.style.transform = "translateX(20px)";

                    setTimeout(() => {

                        card.remove();
                        updatePopoverCount();

                        const list = document.getElementById("noList");

                        if (list && list.querySelectorAll(".no-card").length === 0) {
                            list.innerHTML = emptyState();
                        }
                    }, 250);

                    refreshBadgeSilently();
                }
            });

            menu.remove();
        });

        setTimeout(() => {

            document.addEventListener("click", function closeMenu(e) {

                if (!menu.contains(e.target)) {
                    menu.remove();
                    document.removeEventListener("click", closeMenu);
                }
            });

        }, 0);
    }

    /* ================================================================
       TOASTS
       ================================================================ */

    function showToast(type, title, description) {

        let container = document.getElementById("noToastContainer");

        if (!container) {
            container = document.createElement("div");
            container.id = "noToastContainer";
            container.className = "no-toast-container";
            document.body.appendChild(container);
        }

        const icons = { success: "fa-circle-check", error: "fa-circle-exclamation", info: "fa-circle-info" };

        const toast = document.createElement("div");
        toast.className = `no-toast no-toast--${type}`;
        toast.setAttribute("role", "status");
        toast.innerHTML = `
            <i class="fa-solid ${icons[type] || icons.info}"></i>
            <div class="no-toast-body">
                <strong>${escapeHtml(title)}</strong>
                <span>${escapeHtml(description || "")}</span>
            </div>
        `;

        container.appendChild(toast);

        requestAnimationFrame(() => toast.classList.add("is-open"));

        setTimeout(() => {
            toast.classList.remove("is-open");
            setTimeout(() => toast.remove(), 250);
        }, 3000);
    }

})();