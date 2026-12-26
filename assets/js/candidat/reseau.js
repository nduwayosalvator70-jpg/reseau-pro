(function () {
    "use strict";

    const page = document.getElementById("connexionsPage");
    if (!page) return;

    const VIEW_URL = page.getAttribute("data-view-url");
    const MESSAGES_URL = page.getAttribute("data-messages-url");

    let activeTab = localStorage.getItem("cx_active_tab") || "discover";
    let searchDebounceTimer = null;
    let pendingRemoveId = null;
    let initDone = false;

    /* ================================================================
       UTILITAIRES
       ================================================================ */

    function escapeHtml(value) {
        if (value === null || value === undefined) return "";
        return String(value)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;");
    }

    function postAction(payload) {
        const formData = new FormData();
        Object.keys(payload).forEach((key) => formData.append(key, payload[key]));
        return fetch(VIEW_URL, {
            method: "POST",
            headers: { "X-Requested-With": "XMLHttpRequest" },
            body: formData,
        }).then((r) => r.json());
    }

    function debounce(fn, delay) {
        return function (...args) {
            clearTimeout(searchDebounceTimer);
            searchDebounceTimer = setTimeout(() => fn.apply(this, args), delay);
        };
    }

    /* ================================================================
       COMPTEURS ANIMÉS
       ================================================================ */

    function animateCounter(el, target) {
        if (!el) return;

        const currentText = el.textContent.replace(/[^\d]/g, "");
        const start = parseInt(currentText, 10) || 0;

        if (start === target) {
            el.textContent = target;
            return;
        }

        const duration = 500;
        const startTime = performance.now();

        function step(now) {
            const progress = Math.min((now - startTime) / duration, 1);
            const value = Math.floor(start + (target - start) * progress);
            el.textContent = value;
            if (progress < 1) requestAnimationFrame(step);
        }
        requestAnimationFrame(step);
    }

    /* ================================================================
       CHARGEMENT DES STATISTIQUES
       ================================================================ */

    function loadStats() {
        postAction({ action: "get_stats" }).then((res) => {
            if (!res.success) return;
            const s = res.stats;

            animateCounter(document.getElementById("statDisponibles"), s.disponibles);
            animateCounter(document.getElementById("statInvitations"), s.invitations_recues);
            animateCounter(document.getElementById("statReseau"), s.mon_reseau);
            animateCounter(document.getElementById("statEnvoyees"), s.demandes_envoyees);

            const badge = document.getElementById("statInvitationsBadge");
            const tabBadge = document.getElementById("tabInvitationsBadge");

            if (s.invitations_recues > 0) {
                badge.textContent = s.invitations_recues;
                badge.style.display = "flex";
                tabBadge.textContent = s.invitations_recues;
                tabBadge.style.display = "inline-flex";
            } else {
                badge.style.display = "none";
                tabBadge.style.display = "none";
            }
        });
    }

    /* ================================================================
       TOASTS
       ================================================================ */

    /**
     * Affiche un toast basique.
     */
    function showToast(type, title, description) {
        renderToast({ type, title, description });
    }

    /**
     * ✅ NOUVEAU — Affiche un toast avec un bouton d'action (ex: "Annuler").
     * Feature C — Toast d'annulation 5s
     */
    function showToastWithAction(type, title, description, actionLabel, onAction, duration = 5000) {
        renderToast({
            type,
            title,
            description,
            action: {
                label: actionLabel,
                callback: onAction,
            },
            duration,
        });
    }

    /**
     * Moteur de rendu du toast (utilisé par showToast + showToastWithAction).
     */
    function renderToast({ type, title, description, action = null, duration = 3000 }) {
        const container = document.getElementById("cxToastContainer");

        const icons = {
            success: "fa-circle-check",
            error: "fa-circle-exclamation",
            info: "fa-circle-info",
        };

        const toast = document.createElement("div");
        toast.className = `cx-toast cx-toast--${type}${action ? " cx-toast--has-action" : ""}`;

        const actionHtml = action
            ? `<button type="button" class="cx-toast-action">${escapeHtml(action.label)}</button>`
            : "";

        toast.innerHTML = `
            <i class="fa-solid ${icons[type] || icons.info}"></i>
            <div class="cx-toast-body">
                <strong>${escapeHtml(title)}</strong>
                <span>${escapeHtml(description || '')}</span>
            </div>
            ${actionHtml}
            <div class="cx-toast-progress"><span></span></div>
        `;

        container.appendChild(toast);
        requestAnimationFrame(() => toast.classList.add("is-open"));

        const progressBar = toast.querySelector(".cx-toast-progress span");
        let elapsed = 0;
        const total = duration;
        let paused = false;
        let lastTick = performance.now();
        let closed = false;

        progressBar.style.transition = `width ${total}ms linear`;
        requestAnimationFrame(() => { progressBar.style.width = "0%"; });

        function closeToast() {
            if (closed) return;
            closed = true;
            toast.classList.remove("is-open");
            setTimeout(() => toast.remove(), 250);
        }

        function tick(now) {
            if (!paused) elapsed += now - lastTick;
            lastTick = now;

            if (elapsed >= total) {
                closeToast();
                return;
            }
            requestAnimationFrame(tick);
        }
        requestAnimationFrame(tick);

        toast.addEventListener("mouseenter", () => {
            paused = true;
            progressBar.style.transition = "none";
        });
        toast.addEventListener("mouseleave", () => {
            paused = false;
            lastTick = performance.now();
            const remaining = total - elapsed;
            progressBar.style.transition = `width ${remaining}ms linear`;
            progressBar.style.width = "0%";
        });

        /* Action (bouton Annuler par ex.) */
        if (action) {
            const actionBtn = toast.querySelector(".cx-toast-action");
            if (actionBtn) {
                actionBtn.addEventListener("click", (e) => {
                    e.stopPropagation();
                    closeToast();
                    if (typeof action.callback === "function") action.callback();
                });
            }
        }
    }

    /* ================================================================
       GESTION DES ONGLETS
       ================================================================ */

    function switchTab(tab) {
        activeTab = tab;
        localStorage.setItem("cx_active_tab", tab);

        document.querySelectorAll(".cx-tab").forEach((btn) => {
            btn.classList.toggle("active", btn.dataset.tab === tab);
        });

        document.querySelectorAll(".cx-tab-content").forEach((content) => {
            content.classList.remove("active");
        });

        const target = document.getElementById(
            "tabContent" + tab.charAt(0).toUpperCase() + tab.slice(1)
        );
        if (target) target.classList.add("active");

        const placeholders = {
            discover: "Rechercher de nouveaux professionnels...",
            invitations: "Rechercher une invitation...",
            network: "Rechercher une connexion...",
        };
        document.getElementById("cxSearchInput").placeholder = placeholders[tab] || "Rechercher...";
        document.getElementById("cxSearchInput").value = "";

        loadTabData(tab, "");
    }

    document.querySelectorAll(".cx-tab").forEach((btn) => {
        btn.addEventListener("click", () => switchTab(btn.dataset.tab));
    });

    /* ================================================================
       RECHERCHE
       ================================================================ */

    document.getElementById("cxSearchInput").addEventListener("input", debounce(function () {
        loadTabData(activeTab, this.value.trim());
    }, 350));

    /* ================================================================
       CHARGEMENT DES DONNÉES SELON L'ONGLET
       ================================================================ */

    function loadTabData(tab, q) {
        if (tab === "discover") loadDiscover(q);
        if (tab === "invitations") loadInvitations(q);
        if (tab === "network") loadNetwork(q);
    }

    function emptyState(message) {
        return `
            <div class="cx-empty-state">
                <i class="fa-solid fa-inbox"></i>
                <p>${escapeHtml(message)}</p>
            </div>
        `;
    }

    function skeletonGrid(count) {
        return Array(count).fill(`
            <div class="cx-skeleton-card">
                <div class="cx-skeleton-photo"></div>
                <div class="cx-skeleton-line short"></div>
                <div class="cx-skeleton-line"></div>
                <div class="cx-skeleton-line short"></div>
            </div>
        `).join("");
    }

    /**
     * ✅ NOUVEAU — Feature B : applique un délai progressif à chaque carte
     * pour créer un effet de cascade visuelle.
     */
    function applyCascade(root, selector = ".cx-card, .cx-skeleton-card") {
        const cards = root.querySelectorAll(selector);
        cards.forEach((card, i) => {
            card.style.animationDelay = `${Math.min(i * 40, 400)}ms`;
            card.classList.add("cx-cascade");
        });
    }

    /* ================================================================
       ONGLET DÉCOUVRIR
       ================================================================ */

    function loadDiscover(q) {
        const grid = document.getElementById("discoverGrid");
        grid.innerHTML = skeletonGrid(8);
        applyCascade(grid);

        postAction({ action: "get_discover", q }).then((res) => {
            if (!res.success || res.resultats.length === 0) {
                grid.innerHTML = emptyState("Aucun professionnel ne correspond à votre recherche.");
                return;
            }

            grid.innerHTML = res.resultats.map((r) => `
                <div class="cx-card cx-card--discover" data-id="${r.id}">
                    <div class="cx-card-photo-wrap">
                        <img src="${escapeHtml(r.photo)}" class="cx-card-photo" alt="" loading="lazy">
                    </div>
                    <div class="cx-card-body">
                        <h4>${escapeHtml(r.nom)}</h4>
                        <p class="cx-card-title">${escapeHtml(r.titre || 'Titre non renseigné')}</p>
                        <p class="cx-card-location">
                            <i class="fa-solid fa-location-dot"></i>
                            ${escapeHtml(r.commune || '-')} • ${escapeHtml(r.province || '-')}
                        </p>
                        ${r.connexions_communes > 0 ? `
                            <p class="cx-card-mutual">
                                <i class="fa-solid fa-users"></i>
                                ${r.connexions_communes} connexion(s) commune(s)
                            </p>
                        ` : ''}
                    </div>
                    <div class="cx-card-actions">
                        <button class="cx-btn-add" data-id="${r.id}">
                            <i class="fa-solid fa-user-plus"></i> Ajouter
                        </button>
                    </div>
                </div>
            `).join("");

            applyCascade(grid);
            wireDiscoverButtons(grid);
        });
    }

    function wireDiscoverButtons(grid) {
        grid.querySelectorAll(".cx-btn-add").forEach((btn) => {
            btn.addEventListener("click", function () {
                const id = this.dataset.id;
                const card = this.closest(".cx-card-actions");
                const btnEl = this;

                btnEl.disabled = true;

                postAction({ action: "send_request", id_utilisateur: id }).then((res) => {
                    if (!res.success) {
                        showToast("error", "Erreur", res.message);
                        btnEl.disabled = false;
                        return;
                    }

                    /* Met à jour le bouton */
                    card.innerHTML = `
                        <button class="cx-btn-sent" disabled>
                            <i class="fa-solid fa-check"></i> Demande envoyée
                        </button>
                        <button class="cx-btn-cancel-request" data-id="${id}">
                            Annuler
                        </button>
                    `;

                    /* ✅ Feature C — Toast avec bouton Annuler (5s) */
                    const cancelAction = () => {
                        postAction({ action: "cancel_request", id_utilisateur: id }).then((res2) => {
                            if (!res2.success) {
                                showToast("error", "Erreur", res2.message);
                                return;
                            }
                            card.innerHTML = `
                                <button class="cx-btn-add" data-id="${id}">
                                    <i class="fa-solid fa-user-plus"></i> Ajouter
                                </button>
                            `;
                            wireDiscoverButtons(card.closest(".cx-grid"));
                            showToast("info", "Demande annulée", "");
                            loadStats();
                        });
                    };

                    /* Bouton "Annuler" DANS la carte */
                    card.querySelector(".cx-btn-cancel-request").addEventListener("click", function () {
                        cancelAction();
                    });

                    /* Bouton "Annuler" DANS le toast */
                    showToastWithAction(
                        "success",
                        "Demande envoyée",
                        "Cliquez sur Annuler pour retirer votre demande.",
                        "Annuler",
                        cancelAction,
                        5000
                    );

                    loadStats();
                });
            });
        });
    }

    /* ================================================================
       ONGLET INVITATIONS
       ================================================================ */

    function loadInvitations(q) {
        const grid = document.getElementById("invitationsGrid");
        grid.innerHTML = skeletonGrid(6);
        applyCascade(grid);

        postAction({ action: "get_invitations", q }).then((res) => {
            if (!res.success || res.resultats.length === 0) {
                grid.innerHTML = emptyState("Aucune invitation en attente.");
                return;
            }

            grid.innerHTML = res.resultats.map((r) => `
                <div class="cx-card cx-card--invitation" data-id-connexion="${r.id_connexion}">
                    <div class="cx-card-photo-wrap">
                        <img src="${escapeHtml(r.photo)}" class="cx-card-photo" alt="" loading="lazy">
                    </div>
                    <div class="cx-card-body">
                        <h4>${escapeHtml(r.nom)}</h4>
                        <p class="cx-card-title">${escapeHtml(r.titre || 'Titre non renseigné')}</p>
                        <p class="cx-card-location">
                            <i class="fa-solid fa-location-dot"></i>
                            ${escapeHtml(r.commune || '-')} • ${escapeHtml(r.province || '-')}
                        </p>
                        ${r.message ? `
                            <div class="cx-card-message">
                                <i class="fa-solid fa-quote-left"></i>
                                <span>${escapeHtml(r.message)}</span>
                            </div>
                        ` : ''}
                    </div>
                    <div class="cx-card-actions cx-card-actions--split">
                        <button class="cx-btn-accept" data-id="${r.id_connexion}">Accepter</button>
                        <button class="cx-btn-reject" data-id="${r.id_connexion}">Refuser</button>
                    </div>
                    <div class="cx-card-overlay"></div>
                </div>
            `).join("");

            applyCascade(grid);
            wireInvitationButtons(grid);
        });
    }

    function wireInvitationButtons(grid) {
        grid.querySelectorAll(".cx-btn-accept").forEach((btn) => {
            btn.addEventListener("click", function () {
                handleInvitationAction(this, "accept_request", "success", "Connexion établie");
            });
        });

        grid.querySelectorAll(".cx-btn-reject").forEach((btn) => {
            btn.addEventListener("click", function () {
                handleInvitationAction(this, "reject_request", "neutral", "Invitation refusée");
            });
        });
    }

    function handleInvitationAction(btn, action, style, label) {
        const card = btn.closest(".cx-card--invitation");
        const idConnexion = btn.dataset.id;
        const overlay = card.querySelector(".cx-card-overlay");

        card.querySelectorAll("button").forEach((b) => (b.disabled = true));

        postAction({ action, id_connexion: idConnexion }).then((res) => {
            if (!res.success) {
                showToast("error", "Erreur", res.message);
                card.querySelectorAll("button").forEach((b) => (b.disabled = false));
                return;
            }

            overlay.className = `cx-card-overlay is-visible cx-card-overlay--${style}`;
            overlay.innerHTML = `
                <div class="cx-overlay-content">
                    <i class="fa-solid ${style === 'success' ? 'fa-circle-check' : 'fa-circle-xmark'}"></i>
                    <p>${label}</p>
                    <div class="cx-overlay-progress"><span></span></div>
                </div>
            `;

            const progressSpan = overlay.querySelector(".cx-overlay-progress span");
            requestAnimationFrame(() => {
                progressSpan.style.transition = "width 2s linear";
                progressSpan.style.width = "0%";
            });

            setTimeout(() => {
                card.classList.add("cx-card--sliding-out");
                setTimeout(() => {
                    card.remove();
                    loadStats();
                    if (document.getElementById("invitationsGrid").children.length === 0) {
                        document.getElementById("invitationsGrid").innerHTML =
                            emptyState("Aucune invitation en attente.");
                    }
                }, 350);
            }, 2000);

            showToast(style === "success" ? "success" : "info", label, "");
        });
    }

    /* ================================================================
       ONGLET MON RÉSEAU
       ================================================================ */

    function loadNetwork(q) {
        const grid = document.getElementById("networkGrid");
        grid.innerHTML = skeletonGrid(8);
        applyCascade(grid);

        postAction({ action: "get_network", q }).then((res) => {
            if (!res.success || res.resultats.length === 0) {
                grid.innerHTML = emptyState("Aucune connexion trouvée.");
                return;
            }

            grid.innerHTML = res.resultats.map((r) => `
                <div class="cx-card cx-card--network" data-id-connexion="${r.id_connexion}" data-id-utilisateur="${r.id_utilisateur}">
                    <div class="cx-card-menu-wrap">
                        <button class="cx-card-menu-btn"><i class="fa-solid fa-ellipsis-vertical"></i></button>
                    </div>
                    <img src="${escapeHtml(r.photo)}" class="cx-card-photo cx-card-photo--round" alt="" loading="lazy">
                    <div class="cx-card-body cx-card-body--center">
                        <h4>${escapeHtml(r.nom)}</h4>
                        <p class="cx-card-title">${escapeHtml(r.titre || 'Titre non renseigné')}</p>
                        <p class="cx-card-location">
                            <i class="fa-solid fa-location-dot"></i>
                            ${escapeHtml(r.commune || '-')} • ${escapeHtml(r.province || '-')}
                        </p>
                        <p class="cx-card-mutual">${r.nb_connexions} connexion(s)
                            ${r.connexions_communes > 0 ? ` • ${r.connexions_communes} commune(s)` : ''}
                        </p>
                    </div>
                    <div class="cx-card-actions">
                        <button class="cx-btn-message" data-id="${r.id_utilisateur}">
                            <i class="fa-regular fa-paper-plane"></i> Message
                        </button>
                        <button class="cx-btn-profile" data-id="${r.id_utilisateur}">
                            Voir le profil
                        </button>
                    </div>
                </div>
            `).join("");

            applyCascade(grid);
            wireNetworkButtons(grid);
        });
    }

    function wireNetworkButtons(grid) {
        grid.querySelectorAll(".cx-card-menu-btn").forEach((btn) => {
            btn.addEventListener("click", function (e) {
                e.stopPropagation();
                openNetworkMenu(this);
            });
        });

        grid.querySelectorAll(".cx-btn-message").forEach((btn) => {
            btn.addEventListener("click", function () {
                openMessageWith(this.dataset.id);
            });
        });

        grid.querySelectorAll(".cx-btn-profile").forEach((btn) => {
            btn.addEventListener("click", function () {
                if (typeof window.openProfilePage === "function") {
                    window.openProfilePage(this.dataset.id);
                }
            });
        });
    }

    function openNetworkMenu(btn) {
        document.querySelectorAll(".cx-glass-menu").forEach((m) => m.remove());

        const card = btn.closest(".cx-card--network");
        const idConnexion = card.dataset.idConnexion;
        const idUtilisateur = card.dataset.idUtilisateur;

        const menu = document.createElement("div");
        menu.className = "cx-glass-menu";
        menu.innerHTML = `
            <button type="button" data-action="profil"><i class="fa-solid fa-id-card"></i> Voir le profil</button>
            <button type="button" data-action="message"><i class="fa-solid fa-paper-plane"></i> Envoyer un message</button>
            <button type="button" data-action="remove" class="danger"><i class="fa-solid fa-user-xmark"></i> Retirer de mon réseau</button>
        `;

        document.body.appendChild(menu);

        const rect = btn.getBoundingClientRect();
        menu.style.top = (rect.bottom + 6) + "px";
        menu.style.left = Math.max(10, rect.left - 160) + "px";
        requestAnimationFrame(() => menu.classList.add("is-open"));

        menu.querySelector('[data-action="profil"]').addEventListener("click", () => {
            if (typeof window.openProfilePage === "function") {
                window.openProfilePage(idUtilisateur);
            }
            menu.remove();
        });

        menu.querySelector('[data-action="message"]').addEventListener("click", () => {
            openMessageWith(idUtilisateur);
            menu.remove();
        });

        menu.querySelector('[data-action="remove"]').addEventListener("click", () => {
            menu.remove();
            openRemoveModal(idConnexion, card);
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
       MODAL SUPPRESSION CONNEXION
       ================================================================ */

    function openRemoveModal(idConnexion, cardEl) {
        pendingRemoveId = { id: idConnexion, card: cardEl };
        document.getElementById("cxRemoveModal").classList.add("is-open");
    }

    function closeRemoveModal() {
        document.getElementById("cxRemoveModal").classList.remove("is-open");
        pendingRemoveId = null;
    }

    document.getElementById("cxRemoveCancel").addEventListener("click", closeRemoveModal);

    document.getElementById("cxRemoveModal").addEventListener("click", function (e) {
        if (e.target === this) closeRemoveModal();
    });

    document.getElementById("cxRemoveConfirm").addEventListener("click", function () {
        if (!pendingRemoveId) return;

        const { id, card } = pendingRemoveId;

        postAction({ action: "remove_connection", id_connexion: id }).then((res) => {
            closeRemoveModal();

            if (!res.success) {
                showToast("error", "Erreur", res.message);
                return;
            }

            card.classList.add("cx-card--sliding-out");
            setTimeout(() => {
                card.remove();
                loadStats();
                if (document.getElementById("networkGrid").children.length === 0) {
                    document.getElementById("networkGrid").innerHTML =
                        emptyState("Aucune connexion trouvée.");
                }
            }, 350);

            showToast("info", "Connexion retirée", "");
        });
    });

    document.addEventListener("keydown", function (e) {
        if (e.key === "Escape") closeRemoveModal();
    });

    /* ================================================================
       MESSAGERIE
       ================================================================ */

    function openMessageWith(idUtilisateur) {
        const formData = new FormData();
        formData.append("action", "start_conversation");
        formData.append("id_utilisateur", idUtilisateur);

        fetch(MESSAGES_URL, {
            method: "POST",
            headers: { "X-Requested-With": "XMLHttpRequest" },
            body: formData,
        })
            .then((r) => r.json())
            .then((res) => {
                if (res.success && typeof window.msgOpenConversation === "function") {
                    window.msgOpenConversation(res.id_conversation);
                } else if (!res.success) {
                    showToast("error", "Impossible", res.message || "Vous devez être connectés pour discuter.");
                }
            })
            .catch(() => showToast("error", "Erreur", "Une erreur réseau est survenue."));
    }

    /* ================================================================
       INITIALISATION
       ================================================================ */

    window.initReseauPage = function () {
        if (initDone) {
            loadStats();
            return;
        }
        initDone = true;

        switchTab(activeTab);
        loadStats();
    };

})();