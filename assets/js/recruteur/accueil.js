"use strict";

/*
|--------------------------------------------------------------------------
| ACCUEIL RECRUTEUR
|--------------------------------------------------------------------------
| Fichier : assets/js/recruteur/accueil.js
| Backend : pages/recruteur/actions/accueil.php
|--------------------------------------------------------------------------
*/

(function () {

    "use strict";

    console.log("[rh accueil] Fichier chargé.");

    /* =========================================================
       ÉTAT DU MODULE
       ========================================================= */

    let page = null;
    let actionUrl = "";

    let initialized = false;
    let loadingFeed = false;
    let feedFinished = false;
    let confirmCallback = null;

    let feedState = {
        candidat_offset: 0,
        publication_offset: 0,
        offre_offset: 0,
        candidature_offset: 0,
        pattern_index: 0,
        filter_tag: "" /* ➕ */
    };

    const EMOJIS = [
        '😊','😀','😄','😁','😍','🥰','😘','😉','🤗','🤔',
        '👍','👏','🙌','💪','👌','✌️','🤝','🙏','💯','🔥',
        '❤️','💚','💙','💜','🧡','💛','🖤','💖','✨','⭐',
        '🎉','🎊','🎯','🚀','💡','🌟','😎','🤩','😂','🤣'
    ];

    /* =========================================================
       HELPERS DOM
       ========================================================= */

    function $(selector, parent = document) {
        return parent.querySelector(selector);
    }

    function $all(selector, parent = document) {
        return Array.from(parent.querySelectorAll(selector));
    }

    /* =========================================================
       ESCAPE HTML
       ========================================================= */

    function escapeHtml(value) {
        if (value === null || value === undefined) return "";
        return String(value)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");
    }

    /* =========================================================
       URL SÉCURISÉE
       ========================================================= */

    function safeUrl(value) {
        if (!value) return "";
        try {
            const url = new URL(value, window.location.origin);
            if (url.protocol === "http:" || url.protocol === "https:") return url.href;
        } catch (error) {
            console.warn("[rh accueil] URL invalide :", value);
        }
        return "";
    }

    /* =========================================================
       INITIALISATION URL BACKEND
       ========================================================= */

    function resolveActionUrl(currentPage) {
        if (!currentPage) return "";

        let url = currentPage.getAttribute("data-action-url");
        if (url) return url;

        if (typeof window.BASE_URL === "string" && window.BASE_URL) {
            return window.BASE_URL + "pages/recruteur/actions/accueil.php";
        }

        return "/reseau/pages/recruteur/actions/accueil.php";
    }

    /* =========================================================
       POST VERS LE BACKEND
       ========================================================= */

    async function postAction(action, data = {}) {

        if (!actionUrl) throw new Error("URL du module Accueil introuvable.");

        const formData = new FormData();
        formData.append("action", action);

        Object.entries(data).forEach(function ([key, value]) {
            if (value !== undefined && value !== null) {
                formData.append(key, String(value));
            }
        });

        let response;
        try {
            response = await fetch(actionUrl, {
                method: "POST",
                body: formData,
                credentials: "same-origin",
                headers: { "X-Requested-With": "XMLHttpRequest" }
            });
        } catch (error) {
            console.error("[rh accueil] Erreur réseau :", error);
            throw new Error("Impossible de contacter le serveur.");
        }

        const text = await response.text();

        let json;
        try {
            json = JSON.parse(text);
        } catch (error) {
            console.error("[rh accueil] Réponse non-JSON :", text);
            throw new Error("Le serveur a retourné une réponse invalide.");
        }

        if (!response.ok) throw new Error(json.message || "Une erreur serveur est survenue.");
        if (!json.success) throw new Error(json.message || "L'opération a échoué.");

        return json;
    }

    /* =========================================================
       ERREUR / TOAST / MODAL
       ========================================================= */

    function showError(message) {
        console.error("[rh accueil]", message);
        const feed = $("#recruteurFeed");
        if (!feed) return;

        feed.innerHTML = `
            <div class="rh-feed-card">
                <div class="rh-empty">
                    <span class="rh-empty-icon">⚠️</span>
                    <p>${escapeHtml(message)}</p>
                </div>
            </div>
        `;
    }

    function showToast(type, title, description) {

        let container = document.getElementById("rhToastContainer");
        if (!container) {
            container = document.createElement("div");
            container.id = "rhToastContainer";
            container.className = "rh-toast-container";
            document.body.appendChild(container);
        }

        const icons = {
            success: "fa-circle-check",
            error: "fa-circle-exclamation",
            info: "fa-circle-info"
        };

        const toast = document.createElement("div");
        toast.className = `rh-toast rh-toast--${type}`;
        toast.setAttribute("role", "status");
        toast.innerHTML = `
            <i class="fa-solid ${icons[type] || icons.info}"></i>
            <div class="rh-toast-body">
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

    function openConfirmModal(message, onConfirm) {

        let modal = document.getElementById("rhConfirmModal");

        if (!modal) {
            modal = document.createElement("div");
            modal.id = "rhConfirmModal";
            modal.className = "rh-modal";
            modal.innerHTML = `
                <div class="rh-modal-backdrop" data-close-confirm></div>
                <div class="rh-modal-content">
                    <h3>Confirmation</h3>
                    <p id="rhConfirmMessage"></p>
                    <div class="rh-modal-actions">
                        <button type="button" class="rh-btn rh-btn-secondary" data-close-confirm>Annuler</button>
                        <button type="button" class="rh-btn rh-btn-primary" id="rhConfirmOk">Confirmer</button>
                    </div>
                </div>
            `;
            document.body.appendChild(modal);

            modal.querySelectorAll("[data-close-confirm]").forEach(el => {
                el.addEventListener("click", closeConfirmModal);
            });

            document.getElementById("rhConfirmOk").addEventListener("click", () => {
                if (typeof confirmCallback === "function") confirmCallback();
                closeConfirmModal();
            });
        }

        const msg = document.getElementById("rhConfirmMessage");
        if (msg) msg.textContent = message;

        confirmCallback = onConfirm;
        modal.classList.add("is-open");
    }

    function closeConfirmModal() {
        const modal = document.getElementById("rhConfirmModal");
        if (modal) modal.classList.remove("is-open");
        confirmCallback = null;
    }

    /* =========================================================
       EMOJI PICKER
       ========================================================= */

    function attachEmojiPicker(inputEl) {

        if (!inputEl || inputEl.dataset.emojiAttached === "1") return;
        inputEl.dataset.emojiAttached = "1";

        let wrapper = inputEl.parentElement;

        if (!wrapper.classList.contains("rh-input-wrap")) {
            wrapper = document.createElement("div");
            wrapper.className = "rh-input-wrap";
            inputEl.parentNode.insertBefore(wrapper, inputEl);
            wrapper.appendChild(inputEl);
        }

        if (wrapper.querySelector(".rh-emoji-trigger")) return;

        const emojiBtn = document.createElement("button");
        emojiBtn.type = "button";
        emojiBtn.className = "rh-emoji-trigger";
        emojiBtn.setAttribute("aria-label", "Insérer un emoji");
        emojiBtn.innerHTML = '<i class="fa-regular fa-face-smile"></i>';
        wrapper.appendChild(emojiBtn);

        const panel = document.createElement("div");
        panel.className = "rh-emoji-panel";
        panel.innerHTML = EMOJIS.map(e => `<button type="button" class="rh-emoji-item" data-emoji="${e}">${e}</button>`).join("");
        wrapper.appendChild(panel);

        emojiBtn.addEventListener("click", (e) => {
            e.stopPropagation();
            document.querySelectorAll(".rh-emoji-panel.is-open").forEach(p => {
                if (p !== panel) p.classList.remove("is-open");
            });
            panel.classList.toggle("is-open");
        });

        panel.addEventListener("click", (e) => {
            const btn = e.target.closest(".rh-emoji-item");
            if (!btn) return;
            e.stopPropagation();

            const emoji = btn.dataset.emoji;
            const start = inputEl.selectionStart || inputEl.value.length;
            const end = inputEl.selectionEnd || inputEl.value.length;
            inputEl.value = inputEl.value.slice(0, start) + emoji + inputEl.value.slice(end);
            inputEl.selectionStart = inputEl.selectionEnd = start + emoji.length;
            inputEl.focus();
            inputEl.dispatchEvent(new Event("input", { bubbles: true }));
        });

        document.addEventListener("click", (e) => {
            if (!panel.contains(e.target) && !emojiBtn.contains(e.target)) {
                panel.classList.remove("is-open");
            }
        });
    }

    /* =========================================================
       TEMPS
       ========================================================= */

    function renderTime(value) {
        if (!value) return "";
        return `<span class="rh-time">${escapeHtml(value)}</span>`;
    }

    /* =========================================================
       AVATAR
       ========================================================= */

    function renderAvatar(photo, name, className = "rh-author-avatar") {

        const safePhoto = safeUrl(photo);

        if (safePhoto) {
            return `<img src="${escapeHtml(safePhoto)}" alt="" class="${className}" loading="lazy">`;
        }

        return `<div class="${className}" aria-hidden="true">${escapeHtml(getInitials(name))}</div>`;
    }

    function getInitials(name) {
        if (!name) return "?";
        const parts = String(name).trim().split(/\s+/).filter(Boolean);
        if (!parts.length) return "?";
        if (parts.length === 1) return parts[0].substring(0, 2).toUpperCase();
        return (parts[0].charAt(0) + parts[parts.length - 1].charAt(0)).toUpperCase();
    }
        /* ================================================================
       AUTO-PLAY DES VIDÉOS DANS LE FEED
       ================================================================
       - Lecture automatique en mute quand la vidéo entre à l'écran
       - Pause automatique quand elle sort
       - Pause globale quand l'onglet est caché
       - Un seul son actif à la fois
       - Respect de prefers-reduced-motion
       ================================================================ */

    let __videoObserver = null;
    let __videoAutoplayEnabled = true;

    function __prefersReducedMotion() {
        try {
            return window.matchMedia("(prefers-reduced-motion: reduce)").matches;
        } catch (e) {
            return false;
        }
    }

    function __getVideoWraps() {
        return document.querySelectorAll("[data-video-id]");
    }

    function __getVideos() {
        return document.querySelectorAll("[data-video-id] video");
    }

    function __muteAllExcept(exceptVideo) {
        __getVideos().forEach(function (v) {
            if (v !== exceptVideo) {
                v.muted = true;
                const wrap = v.closest("[data-video-id]");
                if (wrap) {
                    const btn = wrap.querySelector(".rh-video-sound-btn, [data-sound-toggle]");
                    if (btn) {
                        const icon = btn.querySelector("i");
                        if (icon) icon.className = "fa-solid fa-volume-xmark";
                    }
                }
            }
        });
    }

    function __updateSoundIcon(video, isMuted) {
        const wrap = video.closest("[data-video-id]");
        if (!wrap) return;

        const btn = wrap.querySelector(".rh-video-sound-btn, [data-sound-toggle]");
        if (!btn) return;

        const icon = btn.querySelector("i");
        if (icon) {
            icon.className = isMuted
                ? "fa-solid fa-volume-xmark"
                : "fa-solid fa-volume-high";
        }
    }

    function __playVideo(video) {
        if (!video || !__videoAutoplayEnabled) return;
        if (!video.paused) return;

        video.muted = true;
        video.preload = "auto";

        const wrap = video.closest("[data-video-id]");
        if (wrap) wrap.classList.add("is-playing");

        const p = video.play();
        if (p && typeof p.catch === "function") {
            p.catch(function () {
                if (wrap) wrap.classList.remove("is-playing");
            });
        }
    }

    function __pauseVideo(video) {
        if (!video) return;
        if (!video.paused) {
            try { video.pause(); } catch (e) {}
        }
        const wrap = video.closest("[data-video-id]");
        if (wrap) wrap.classList.remove("is-playing");
    }

    function __pauseAllVideos() {
        __getVideos().forEach(__pauseVideo);
    }

    function setupVideoAutoplay() {
        if (__prefersReducedMotion()) {
            __videoAutoplayEnabled = false;
            return;
        }

        __videoAutoplayEnabled = true;

        /* Prépare chaque vidéo */
        __getVideos().forEach(function (video) {
            if (video.dataset.autoplayReady === "1") return;
            video.dataset.autoplayReady = "1";

            video.muted = true;
            video.setAttribute("muted", "");
            video.setAttribute("playsinline", "");
            video.setAttribute("webkit-playsinline", "");

            if (!video.getAttribute("preload")) {
                video.setAttribute("preload", "metadata");
            }

            __updateSoundIcon(video, true);

            video.addEventListener("volumechange", function () {
                __updateSoundIcon(video, video.muted);
            });
        });

        /* Bind les boutons son */
        __getVideoWraps().forEach(function (wrap) {
            const btn = wrap.querySelector("[data-sound-toggle], .rh-video-sound-btn");
            if (!btn || btn.dataset.soundBound === "1") return;

            btn.dataset.soundBound = "1";

            btn.addEventListener("click", function (e) {
                e.preventDefault();
                e.stopPropagation();

                const video = wrap.querySelector("video");
                if (!video) return;

                video.muted = !video.muted;

                if (!video.muted) {
                    __muteAllExcept(video);
                }

                __updateSoundIcon(video, video.muted);
            });
        });

        /* (Re)crée l'observer */
        if (__videoObserver) {
            __videoObserver.disconnect();
        }

        if (!("IntersectionObserver" in window)) return;

        __videoObserver = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                const video = entry.target;

                if (entry.isIntersecting && entry.intersectionRatio >= 0.6) {
                    if (!document.hidden) __playVideo(video);
                } else {
                    __pauseVideo(video);
                }
            });
        }, {
            threshold: [0, 0.25, 0.6, 0.9, 1]
        });

        __getVideos().forEach(function (v) {
            __videoObserver.observe(v);
        });
    }

    /* Pause globale quand l'onglet est caché */
    document.addEventListener("visibilitychange", function () {
        if (document.hidden) {
            __pauseAllVideos();
        } else {
            __getVideos().forEach(function (video) {
                const rect = video.getBoundingClientRect();
                const wh = window.innerHeight || document.documentElement.clientHeight;
                if (rect.top < wh * 0.6 && rect.bottom > wh * 0.4) {
                    __playVideo(video);
                }
            });
        }
    });
    /* =========================================================
       INTRODUCTION
       ========================================================= */

    async function loadIntro() {

        const greeting = $("#rhIntroGreeting");
        const message = $("#rhIntroMessage");

        try {
            const data = await postAction("get_intro");

            if (greeting) greeting.textContent = "Bonjour " + (data.prenom || "") + " 👋";

            if (message) {
                if (data.a_entreprise && data.entreprise_nom) {
                    message.textContent = "Bienvenue dans l’espace recruteur de " + data.entreprise_nom + ".";
                } else {
                    message.textContent = "Bienvenue sur votre espace recruteur.";
                }
            }
        } catch (error) {
            console.error("[rh accueil] get_intro :", error);
        }
    }

    /* =========================================================
       BOUTON PUBLIER UNE OFFRE
       ========================================================= */

    function initPublishOfferButton() {

        const button = $("#btnPublierOffre");
        if (!button || button.dataset.bound === "1") return;

        button.dataset.bound = "1";

        button.addEventListener("click", function () {
            if (typeof window.loadPage === "function") {
                window.loadPage("publier_offre");
            } else {
                console.warn("[rh accueil] window.loadPage() indisponible.");
            }
        });
    }

    /* =========================================================
       FEED — RÉINITIALISATION
       ========================================================= */

    function resetFeed() {

        feedState = {
            candidat_offset: 0,
            publication_offset: 0,
            offre_offset: 0,
            candidature_offset: 0,
            pattern_index: 0,
            filter_tag: feedState.filter_tag /* Conserver le filtre */
        };

        loadingFeed = false;
        feedFinished = false;

        const feed = $("#recruteurFeed");
        if (feed) {
            feed.innerHTML = `
                <div class="rh-loading" id="rhFeedLoading">
                    <div class="rh-spinner"></div>
                    <span>Chargement...</span>
                </div>
            `;
        }

        const end = $("#rhFeedEnd");
        if (end) end.hidden = true;
    }

    /* =========================================================
       FEED — CHARGEMENT
       ========================================================= */

    async function loadFeedBatch() {

        if (loadingFeed || feedFinished) return;

        const feed = $("#recruteurFeed");
        if (!feed) return;

        loadingFeed = true;

        const initialLoading = document.getElementById("rhFeedLoading");
        const loader = document.getElementById("rhFeedLoader");

        if (initialLoading) initialLoading.style.display = "flex";
        if (loader) {
            loader.hidden = false;
            loader.style.display = "flex";
        }

        try {

            const data = await postAction("get_feed", {
                candidat_offset: feedState.candidat_offset,
                publication_offset: feedState.publication_offset,
                offre_offset: feedState.offre_offset,
                candidature_offset: feedState.candidature_offset,
                pattern_index: feedState.pattern_index,
                filter_tag: feedState.filter_tag /* ➕ */
            });

            const loadingElement = document.getElementById("rhFeedLoading");
            if (loadingElement) loadingElement.remove();

            if (Array.isArray(data.items) && data.items.length > 0) {
                data.items.forEach(function (item) {
                    renderFeedItem(item, feed);
                });
            }

            if (data.next_state) {
                feedState = {
                    candidat_offset: Number(data.next_state.candidat_offset || 0),
                    publication_offset: Number(data.next_state.publication_offset || 0),
                    offre_offset: Number(data.next_state.offre_offset || 0),
                    candidature_offset: Number(data.next_state.candidature_offset || 0),
                    pattern_index: Number(data.next_state.pattern_index || 0),
                    filter_tag: data.next_state.filter_tag || "" /* ➕ */
                };
            }

            feedFinished = data.has_more !== true;

            const end = document.getElementById("rhFeedEnd");
            if (end) {
                if (feedFinished) {
                    end.hidden = false;
                    end.style.display = "flex";
                } else {
                    end.hidden = true;
                    end.style.display = "none";
                }
            }

            if (
                (!Array.isArray(data.items) || data.items.length === 0) &&
                feed.children.length === 0
            ) {
                feed.innerHTML = `
                    <div class="rh-feed-card">
                        <div class="rh-empty">
                            <span class="rh-empty-icon">📭</span>
                            <p>Aucune actualité disponible pour le moment.</p>
                        </div>
                    </div>
                `;
            }

        } catch (error) {

            console.error("[rh accueil] get_feed :", error);

            const loadingElement = document.getElementById("rhFeedLoading");
            if (loadingElement) loadingElement.remove();

            feed.innerHTML = `
                <div class="rh-feed-card">
                    <div class="rh-empty">
                        <span class="rh-empty-icon">⚠️</span>
                        <p>${escapeHtml(error.message || "Impossible de charger le fil d'actualité.")}</p>
                    </div>
                </div>
            `;

            feedFinished = true;

        }  finally {

            loadingFeed = false;

            const loaderElement = document.getElementById("rhFeedLoader");
            if (loaderElement) {
                loaderElement.hidden = true;
                loaderElement.style.display = "none";
            }

            const initialLoader = document.getElementById("rhFeedLoading");
            if (initialLoader) initialLoader.remove();

            /* ➕ Auto-play des vidéos après chargement du feed */
            setupVideoAutoplay();
        }
    }
            /* ➕ Auto-play des vidéos après chargement */
        setupVideoAutoplay();
    /* =========================================================
       RENDU D'UN ÉLÉMENT DU FEED
       ========================================================= */

    function renderFeedItem(item, container) {

        if (!item || !item.kind) return;

        switch (item.kind) {

            case "candidats":    renderCandidates(item, container); break;
            case "publication":  renderPublication(item, container); break;
            case "offre":        renderOffer(item, container); break;
            case "candidature":  renderCandidature(item, container); break;

            default:
                console.warn("[rh accueil] Type de feed inconnu :", item.kind);
        }
    }

    /* =========================================================
       CANDIDATS
       ========================================================= */

    function renderCandidates(item, container) {

        const candidats = Array.isArray(item.candidats) ? item.candidats : [];
        if (!candidats.length) return;

        const card = document.createElement("section");
        card.className = "rh-feed-card rh-candidates-block";

        let html = `
            <div class="rh-feed-card-header">
                <div>
                    <div class="block-title">Candidats recommandés</div>
                    <div class="rh-card-subtitle">Des profils correspondant aux besoins de recrutement.</div>
                </div>
            </div>
            <div class="rh-feed-card-content">
                <div class="rh-candidate-grid">
        `;

        candidats.forEach(c => { html += renderCandidateCard(c); });

        html += `</div></div>`;
        card.innerHTML = html;
        container.appendChild(card);
    }

    function renderCandidateCard(candidate) {

        const id    = Number(candidate.id || 0);
        const name  = candidate.nom || "Candidat";
        const title = candidate.titre || "Profil professionnel";
        const lieu  = candidate.lieu || "Lieu non renseigné";
        const competences = Array.isArray(candidate.competences) ? candidate.competences : [];

        let skillsHtml = "";
        competences.slice(0, 5).forEach(skill => {
            skillsHtml += `<span class="rh-skill-tag">${escapeHtml(skill)}</span>`;
        });
        if (competences.length > 5) {
            skillsHtml += `<span class="rh-skill-more">+${competences.length - 5}</span>`;
        }

        const matchHtml = candidate.bonne_correspondance
            ? `<div class="rh-match">✓ Bonne correspondance</div>`
            : "";

        return `
            <article class="rh-candidate-card" data-candidate-id="${id}">
                <div class="rh-candidate-top">
                    ${renderAvatar(candidate.photo, name, "rh-candidate-avatar")}
                    <div class="rh-candidate-info">
                        <h3 class="rh-candidate-name" title="${escapeHtml(name)}">${escapeHtml(name)}</h3>
                        <div class="rh-candidate-title" title="${escapeHtml(title)}">${escapeHtml(title)}</div>
                    </div>
                </div>

                <div class="rh-candidate-location">
                    <i class="fa-solid fa-location-dot"></i>
                    ${escapeHtml(lieu)}
                </div>

                ${skillsHtml ? `<div class="rh-skill-list">${skillsHtml}</div>` : ""}
                ${matchHtml}

                <button type="button" class="rh-profile-button" data-action="view-profile" data-user-id="${id}">
                    Voir le profil
                </button>
            </article>
        `;
    }

    /* =========================================================
       PUBLICATION — avec compteur + emoji + suppression + tags
       ========================================================= */

    function renderPublication(item, container) {

        const publicationId = Number(item.id_publication || 0);
        const author = item.auteur || {};
        const authorName = author.nom || "Utilisateur";

        const media = Array.isArray(item.medias) ? item.medias : [];
        const firstType = media[0] && media[0].type ? media[0].type : null;

        let mediaHtml = "";
if (media.length === 1 && firstType === "video") {
    const mediaUrl = safeUrl(media[0].url);
    if (mediaUrl) {
        mediaHtml = `<div class="rh-publication-video-wrap" data-video-id="${publicationId}" style="cursor:pointer;position:relative;">
            <video src="${escapeHtml(mediaUrl)}" preload="metadata" playsinline muted class="rh-publication-video"></video>
        </div>`;
    }
} else if (media.length === 1 && firstType === "image") {
            const mediaUrl = safeUrl(media[0].url);
            if (mediaUrl) mediaHtml = `<img src="${escapeHtml(mediaUrl)}" alt="" class="rh-publication-media" loading="lazy">`;
        } else if (media.length === 1) {
            mediaHtml = `<div class="rh-publication-doc"><i class="fa-solid fa-file-lines"></i> Document joint</div>`;
        } else if (media.length > 1) {
            mediaHtml = `<div class="rh-publication-media-grid">`;
            media.slice(0, 4).forEach(m => {
                const mUrl = safeUrl(m.url);
                if (!mUrl) return;
                mediaHtml += `<img src="${escapeHtml(mUrl)}" alt="" class="rh-publication-media" loading="lazy">`;
            });
            mediaHtml += `</div>`;
        }

        const reactionActive = item.ma_reaction === "like";
        const shared = item.deja_partage === true;
        const nbCommentaires = Number(item.nb_commentaires || 0);

        /* ➕ Chips de tags */
        const tags = Array.isArray(item.tags) ? item.tags : [];
        const tagsHtml = tags.length > 0
            ? `
                <div class="rh-publication-tags">
                    ${tags.map(t => `
                        <button
                            type="button"
                            class="rh-tag-chip"
                            data-tag-slug="${escapeHtml(t.slug)}"
                            title="Filtrer par #${escapeHtml(t.nom_tag)}"
                        >
                            <span class="rh-tag-hash">#</span>${escapeHtml(t.nom_tag)}
                        </button>
                    `).join('')}
                </div>
            `
            : '';

        const card = document.createElement("article");
        card.className = "rh-feed-card rh-publication";
        card.dataset.publicationId = String(publicationId);

        card.innerHTML = `
            <div class="rh-publication-header">
                ${renderAvatar(author.photo, authorName, "rh-author-avatar")}
                <div class="rh-author">
                    <strong>${escapeHtml(authorName)}</strong>
                    ${author.titre ? `<small>${escapeHtml(author.titre)}</small>` : ""}
                    ${item.temps_ecoule ? `<small>${escapeHtml(item.temps_ecoule)}</small>` : ""}
                </div>
            </div>

            <div class="rh-publication-content">
                ${formatPublicationContent(item.contenu)}
                ${mediaHtml}
                ${tagsHtml}
            </div>

            <div class="rh-publication-stats">
                <span class="rh-reaction-count" data-role="reaction-count">${Number(item.nb_reactions || 0)} réaction(s)</span>
                <span class="rh-comment-count" data-role="comment-count">${nbCommentaires} commentaire(s)</span>
                <span class="rh-share-count" data-role="share-count">${Number(item.nb_partages || 0)} partage(s)</span>
            </div>

            <div class="rh-publication-actions">
                <button type="button" class="rh-feed-action ${reactionActive ? "is-active" : ""}"
                        data-action="reaction" data-publication-id="${publicationId}">
                    <i class="fa-regular fa-thumbs-up"></i>
                    <span>J'aime</span>
                </button>

                <button type="button" class="rh-feed-action"
                        data-action="comments" data-publication-id="${publicationId}">
                    <i class="fa-regular fa-comment"></i>
                    <span>Commenter</span>
                    ${nbCommentaires > 0
                        ? `<span class="rh-post-count-badge">${nbCommentaires}</span>`
                        : ""}
                </button>

                <button type="button" class="rh-feed-action ${shared ? "is-active" : ""}"
                        data-action="share" data-publication-id="${publicationId}"
                        ${shared ? "disabled" : ""}>
                    <i class="fa-solid fa-share"></i>
                    <span>${shared ? "Partagé" : "Partager"}</span>
                </button>
            </div>
        `;

        container.appendChild(card);
    }

     /*
    |------------------------------------------------------------------
    | ➕ FORMAT PUBLICATION CONTENT
    |------------------------------------------------------------------
    | Transforme les #hashtags en liens cliquables + convertit les \n
    | en <br>.
    |------------------------------------------------------------------
    */
    function formatPublicationContent(content) {
        if (!content) return "";

        let html = escapeHtml(content);

        /* Transforme #hashtag en lien cliquable */
       html = html.replace(/#([\p{L}\p{N}_-]{2,50})/gu, function (match, tag) {
            const slug = String(tag)
                .toLowerCase()
                .replace(/[^\p{L}\p{N}]+/gu, "-")
                .replace(/^-+|-+$/g, "");

            if (!slug) return match;

            return `<a href="#" class="rh-hashtag" data-tag-slug="${slug}">#${tag}</a>`;
        });

        return html.replace(/\n/g, "<br>");
    }

    /* =========================================================
       COMMENTAIRES
       ========================================================= */

    async function toggleComments(publicationId, button) {

        const publication = document.querySelector(`.rh-publication[data-publication-id="${publicationId}"]`);
        if (!publication) return;

        let commentsContainer = $(".rh-comments", publication);

        if (commentsContainer) {
            commentsContainer.remove();
            return;
        }

        button.disabled = true;

        try {

            const data = await postAction("get_comments", { id_publication: publicationId });

            commentsContainer = document.createElement("div");
            commentsContainer.className = "rh-comments";

            let commentsHtml = `<div class="rh-comments-list">`;
            const commentaires = Array.isArray(data.commentaires) ? data.commentaires : [];

            if (!commentaires.length) {
                commentsHtml += `<div class="rh-empty"><p>Aucun commentaire pour le moment.</p></div>`;
            } else {
                commentaires.forEach(c => { commentsHtml += renderComment(c); });
            }

            commentsHtml += `
                </div>
                <form class="rh-comment-form" data-comment-form>
                    <div class="rh-comment-input-wrap">
                        <input type="text" class="rh-comment-input" name="contenu"
                               placeholder="Écrire un commentaire..." maxlength="1000"
                               autocomplete="off" required>
                        <button type="button" class="rh-comment-send" aria-label="Envoyer">
                            <i class="fa-solid fa-paper-plane"></i>
                        </button>
                    </div>
                </form>
            `;

            commentsContainer.innerHTML = commentsHtml;
            publication.appendChild(commentsContainer);

            const input = $(".rh-comment-input", commentsContainer);
            const sendBtn = $(".rh-comment-send", commentsContainer);

            if (input) {
                attachEmojiPicker(input);

                input.addEventListener("input", function () {
                    if (this.value.trim() === "") {
                        if (sendBtn) sendBtn.classList.remove("is-visible");
                    } else {
                        if (sendBtn) sendBtn.classList.add("is-visible");
                    }
                });

                input.addEventListener("keypress", function (e) {
                    if (e.key === "Enter") {
                        e.preventDefault();
                        const form = this.closest("form");
                        if (form) form.requestSubmit();
                    }
                });
            }

            if (sendBtn && input) {
                sendBtn.addEventListener("click", function () {
                    const form = input.closest("form");
                    if (form) form.requestSubmit();
                });
            }

            wireCommentDeleteButtons(commentsContainer);

        } catch (error) {
            console.error("[rh accueil] get_comments :", error);
            showToast("error", "Erreur", error.message);
        } finally {
            button.disabled = false;
        }
    }

    function renderComment(c) {

        const deleteBtn = c.est_moi
            ? `<button type="button" class="rh-comment-delete" data-id="${c.id_commentaire}" aria-label="Supprimer">
                   <i class="fa-solid fa-trash"></i>
               </button>`
            : "";

        return `
            <div class="rh-comment" data-id="${c.id_commentaire}">
                ${renderAvatar(c.photo, c.auteur, "rh-comment-avatar")}
                <div class="rh-comment-body">
                    <strong>${escapeHtml(c.auteur || "Utilisateur")}</strong>
                    <p>${escapeHtml(c.contenu || "")}</p>
                    <small>${escapeHtml(c.temps || "")}</small>
                </div>
                ${deleteBtn}
            </div>
        `;
    }

    function wireCommentDeleteButtons(scope) {
        $all(".rh-comment-delete", scope).forEach(btn => {
            if (btn.dataset.bound === "1") return;
            btn.dataset.bound = "1";
            btn.addEventListener("click", function () {
                const idCommentaire = Number(this.dataset.id || 0);
                if (!idCommentaire) return;

                openConfirmModal("Voulez-vous vraiment supprimer ce commentaire ?", () => {
                    deleteComment(idCommentaire);
                });
            });
        });
    }

    async function deleteComment(idCommentaire) {

        try {
            const data = await postAction("delete_comment", { id_commentaire: idCommentaire });

            const commentEl = document.querySelector(`.rh-comment[data-id="${idCommentaire}"]`);
            if (commentEl) {
                commentEl.style.transition = "all .25s ease";
                commentEl.style.opacity = "0";
                commentEl.style.transform = "translateX(20px)";
                setTimeout(() => commentEl.remove(), 250);
            }

            const publication = commentEl ? commentEl.closest(".rh-publication") : null;
            if (publication) {
                updateCommentCount(publication, Number(data.nb_commentaires || 0));
            }

            showToast("success", "Commentaire supprimé", "");

        } catch (error) {
            showToast("error", "Erreur", error.message);
        }
    }

    /* =========================================================
       AJOUT COMMENTAIRE
       ========================================================= */

    async function addComment(form) {

        const publication = form.closest(".rh-publication");
        if (!publication) return;

        const publicationId = Number(publication.dataset.publicationId || 0);
        const input = $("input[name='contenu']", form);
        const button = $(".rh-comment-submit", form) || $(".rh-comment-send", form);

        if (!input || !input.value.trim()) return;

        const contenu = input.value.trim();

        if (button) button.disabled = true;

        try {

            const data = await postAction("add_comment", {
                id_publication: publicationId,
                contenu: contenu
            });

            const commentsList = $(".rh-comments-list", publication);

            if (commentsList && data.commentaire) {

                const empty = $(".rh-empty", commentsList);
                if (empty) empty.remove();

                const commentElement = document.createElement("div");
                commentElement.innerHTML = renderComment(data.commentaire);
                const realEl = commentElement.firstElementChild;

                commentsList.appendChild(realEl);
                wireCommentDeleteButtons(commentsList);
            }

            input.value = "";
            if (button && button.classList.contains("rh-comment-send")) {
                button.classList.remove("is-visible");
            }

            updateCommentCount(publication, Number(data.nb_commentaires || 0));

        } catch (error) {
            console.error("[rh accueil] add_comment :", error);
            showToast("error", "Erreur", error.message);
        } finally {
            if (button) button.disabled = false;
        }
    }

    function updateCommentCount(publication, count) {

        const element = $('[data-role="comment-count"]', publication);
        if (element) element.textContent = `${count} commentaire(s)`;

        const btn = $('.rh-feed-action[data-action="comments"]', publication);
        if (!btn) return;

        let badge = $(".rh-post-count-badge", btn);

        if (count > 0) {
            if (!badge) {
                badge = document.createElement("span");
                badge.className = "rh-post-count-badge";
                btn.appendChild(badge);
            }
            badge.textContent = count;
        } else if (badge) {
            badge.remove();
        }
    }

    /* =========================================================
       RÉACTION — UI optimiste
       ========================================================= */

    async function toggleReaction(publicationId, button) {

        const publication = document.querySelector(`.rh-publication[data-publication-id="${publicationId}"]`);
        if (!publication) return;

        const wasActive = button.classList.contains("is-active");
        const count = $('[data-role="reaction-count"]', publication);
        const nbPrev = parseInt(count?.textContent.match(/\d+/)?.[0] || "0", 10);

        button.classList.toggle("is-active", !wasActive);
        if (count) {
            const newNb = wasActive ? Math.max(0, nbPrev - 1) : nbPrev + 1;
            count.textContent = `${newNb} réaction(s)`;
        }

        button.disabled = true;

        try {

            const data = await postAction("toggle_reaction", { id_publication: publicationId });

            button.classList.toggle("is-active", data.ma_reaction === "like");

            if (count) {
                count.textContent = `${Number(data.nb_reactions || 0)} réaction(s)`;
            }

        } catch (error) {

            button.classList.toggle("is-active", wasActive);
            if (count) count.textContent = `${nbPrev} réaction(s)`;

            console.error("[rh accueil] toggle_reaction :", error);
            showToast("error", "Erreur", error.message);

        } finally {
            button.disabled = false;
        }
    }

    /* =========================================================
       PARTAGE
       ========================================================= */

    async function sharePublication(publicationId, button) {

        const publication = document.querySelector(`.rh-publication[data-publication-id="${publicationId}"]`);
        if (!publication) return;

        button.disabled = true;

        try {

            const data = await postAction("share_publication", { id_publication: publicationId });

            const count = $('[data-role="share-count"]', publication);
            if (count) count.textContent = `${Number(data.nb_partages || 0)} partage(s)`;

            button.classList.add("is-active");

            const label = $("span", button);
            if (label) label.textContent = "Partagé";

        } catch (error) {

            console.error("[rh accueil] share_publication :", error);

            if (error.message === "Vous avez déjà partagé cette publication.") {
                button.classList.add("is-active");
                const label = $("span", button);
                if (label) label.textContent = "Partagé";
            } else {
                showToast("error", "Erreur", error.message);
                button.disabled = false;
            }
        }
    }

    /* =========================================================
       OFFRE
       ========================================================= */

    function renderOffer(item, container) {

        const id = Number(item.id_offre || 0);
        const card = document.createElement("article");
        card.className = "rh-feed-card rh-offer";
        card.dataset.offerId = String(id);

        card.innerHTML = `
            <div class="rh-feed-card-header">
                <div>
                    <div class="block-title">Offre d'emploi</div>
                    ${item.temps_ecoule ? renderTime(item.temps_ecoule) : ""}
                </div>
            </div>

            <div class="rh-offer">
                <h3 class="rh-offer-title">${escapeHtml(item.titre || "Offre sans titre")}</h3>

                <div class="rh-offer-meta">
                    ${item.lieu ? `<span class="rh-offer-meta-item"><i class="fa-solid fa-location-dot"></i> ${escapeHtml(item.lieu)}</span>` : ""}
                    ${item.type_contrat ? `<span class="rh-offer-meta-item"><i class="fa-solid fa-file-contract"></i> ${escapeHtml(item.type_contrat)}</span>` : ""}
                    <span class="rh-offer-meta-item">
                        <i class="fa-solid fa-users"></i>
                        ${Number(item.nb_candidatures || 0)} candidature(s)
                    </span>
                </div>

                <div class="rh-offer-description">${escapeHtml(item.description || "")}</div>

                <div class="rh-card-actions">
                    <button type="button" class="rh-btn rh-btn-secondary" data-action="view-offer" data-offer-id="${id}">
                        Voir l'offre
                    </button>
                </div>
            </div>
        `;

        container.appendChild(card);
    }

    /* =========================================================
       CANDIDATURE
       ========================================================= */

    function renderCandidature(item, container) {

        const id = Number(item.id_candidature || 0);
        const status = String(item.statut || "en_attente");
        const statusClass = getStatusClass(status);
        const statusLabel = getStatusLabel(status);

        const card = document.createElement("article");
        card.className = "rh-feed-card rh-candidature";
        card.dataset.candidatureId = String(id);

        card.innerHTML = `
            <div class="rh-candidature-info">
                <div class="block-title">Nouvelle activité de candidature</div>
                <div class="rh-candidature-candidat">${escapeHtml(item.candidat || "Candidat")}</div>
                <div class="rh-candidature-offre">Offre : ${escapeHtml(item.offre || "Offre")}</div>
                <span class="rh-status ${statusClass}">${escapeHtml(statusLabel)}</span>
                ${item.temps_ecoule ? `<div class="rh-candidature-date">${escapeHtml(item.temps_ecoule)}</div>` : ""}
            </div>
        `;

        container.appendChild(card);
    }

    function getStatusClass(status) {
        switch (status) {
            case "acceptee":        return "rh-status-success";
            case "refusee":
            case "retiree":         return "rh-status-danger";
            case "preselection":
            case "entretien":
            case "test_technique":
            case "negociation":
            case "consultee":
            case "en_etude":        return "rh-status-pending";
            default:                return "rh-status-neutral";
        }
    }

    function getStatusLabel(status) {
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
        return labels[status] || status;
    }

    /* =========================================================
       SIDEBAR
       ========================================================= */

    async function loadSidebar() {

        const todo = $("#rhTodoContent");
        const activity = $("#rhActivityContent");
        const company = $("#rhCompanyContent");
        const advice = $("#rhAdviceContent");

        try {

            const data = await postAction("get_sidebar");

            if (todo)     renderTodo(data.a_faire || [], todo);
            if (activity) renderActivity(data.activite || [], activity);
            if (company)  renderCompany(data.entreprise, company);

            if (advice && data.conseil) {
                advice.innerHTML = `<p>${escapeHtml(data.conseil)}</p>`;
            }

        } catch (error) {
            console.error("[rh accueil] get_sidebar :", error);
            if (todo)     todo.innerHTML = renderSidebarError();
            if (activity) activity.innerHTML = renderSidebarError();
            if (company)  company.innerHTML = renderSidebarError();
        }
    }

    function renderSidebarError() {
        return `<div class="rh-empty"><p>Impossible de charger les informations.</p></div>`;
    }

    function renderTodo(items, container) {
        if (!items.length) {
            container.innerHTML = `<div class="rh-empty"><p>Aucune action urgente pour le moment.</p></div>`;
            return;
        }
        let html = `<div class="rh-todo-list">`;
        items.forEach(item => {
            html += `
                <div class="rh-todo-item" data-route="${escapeHtml(item.route || "")}">
                    <div class="rh-todo-icon">✓</div>
                    <div class="rh-todo-text">${escapeHtml(item.label || "")}</div>
                </div>
            `;
        });
        html += `</div>`;
        container.innerHTML = html;
    }

    function renderActivity(items, container) {
        if (!items.length) {
            container.innerHTML = `<div class="rh-empty"><p>Aucune activité récente.</p></div>`;
            return;
        }
        let html = `<div class="rh-activity-list">`;
        items.forEach(item => {
            html += `
                <div class="rh-activity-item">
                    <span class="rh-activity-dot"></span>
                    <div class="rh-activity-text">${escapeHtml(item.texte || "")}</div>
                    ${item.temps ? `<div class="rh-activity-time">${escapeHtml(item.temps)}</div>` : ""}
                </div>
            `;
        });
        html += `</div>`;
        container.innerHTML = html;
    }

    function renderCompany(company, container) {
        if (!company) {
            container.innerHTML = `
                <div class="rh-empty">
                    <span class="rh-empty-icon">🏢</span>
                    <p>Aucune entreprise associée à votre compte.</p>
                </div>
            `;
            return;
        }

        const logo = safeUrl(company.logo);
        const status = String(company.statut || "non_verifie");
        const statusClass = getCompanyStatusClass(status);
        const statusLabel = getCompanyStatusLabel(status);

        container.innerHTML = `
            <div class="rh-company">
                <div class="rh-company-top">
                    ${logo
                        ? `<img src="${escapeHtml(logo)}" alt="" class="rh-company-logo">`
                        : `<div class="rh-company-logo-placeholder">🏢</div>`}
                    <div class="rh-company-info">
                        <div class="rh-company-name">${escapeHtml(company.nom || "Entreprise")}</div>
                        <span class="rh-company-status ${statusClass}">${escapeHtml(statusLabel)}</span>
                    </div>
                </div>
            </div>
        `;
    }

    function getCompanyStatusClass(status) {
        switch (status) {
            case "verifie":   return "verified";
            case "en_cours":  return "pending";
            case "rejete":    return "rejected";
            default:          return "neutral";
        }
    }

    function getCompanyStatusLabel(status) {
        const labels = {
            non_verifie: "Non vérifiée",
            en_cours: "Vérification en cours",
            verifie: "Entreprise vérifiée",
            rejete: "Vérification rejetée"
        };
        return labels[status] || status;
    }

    /* =========================================================
       NAVIGATION
       ========================================================= */

    function navigate(route) {
        if (!route) return;
        if (typeof window.loadPage === "function") {
            window.loadPage(route);
            return;
        }
        console.warn("[rh accueil] window.loadPage() indisponible pour :", route);
    }

    /* =========================================================
       ➕ FILTRAGE PAR TAG
       ========================================================= */

    function applyTagFilter(slug) {

        if (feedState.filter_tag === slug) {
            clearTagFilter();
            return;
        }

        feedState.filter_tag = slug;

        showTagFilterBanner(slug);

        window.scrollTo({ top: 0, behavior: "smooth" });

        resetFeed();
        loadFeedBatch();
    }

    function clearTagFilter() {
        feedState.filter_tag = "";
        hideTagFilterBanner();
        resetFeed();
        loadFeedBatch();
    }

    function showTagFilterBanner(slug) {

        let banner = document.getElementById("rhTagFilterBanner");

        if (!banner) {
            banner = document.createElement("div");
            banner.id = "rhTagFilterBanner";
            banner.className = "rh-tag-filter-banner";
            const pageEl = document.getElementById("recruteurAccueilPage");
            if (pageEl) pageEl.insertBefore(banner, pageEl.firstChild);
        }

        banner.innerHTML = `
            <div class="rh-tag-filter-inner">
                <span class="rh-tag-filter-icon">🏷️</span>
                <span class="rh-tag-filter-label">
                    Publications filtrées par
                    <strong>#${escapeHtml(slug)}</strong>
                </span>
                <button type="button" class="rh-tag-filter-clear" id="rhClearTagFilter">
                    <i class="fa-solid fa-xmark"></i> Retirer le filtre
                </button>
            </div>
        `;

        banner.style.display = "block";

        const clearBtn = document.getElementById("rhClearTagFilter");
        if (clearBtn) {
            clearBtn.addEventListener("click", clearTagFilter);
        }
    }

    function hideTagFilterBanner() {
        const banner = document.getElementById("rhTagFilterBanner");
        if (banner) banner.style.display = "none";
    }

    /* =========================================================
       ÉVÉNEMENTS — DÉLÉGATION
       ========================================================= */

    function initEvents() {

        if (!page || page.dataset.eventsBound === "1") return;
        page.dataset.eventsBound = "1";

        page.addEventListener("click", async function (event) {
/* Vidéo — ouvrir la page TikTok (n'importe où sur la vidéo) */
const videoWrap = event.target.closest("[data-video-id]");
if (videoWrap) {
    const id = videoWrap.dataset.videoId;
    if (id && typeof window.loadPage === "function") {
        window.loadPage("videos", true, { start_id: id });
    }
    return;
}
            /* ➕ Chips de tags — filtrage dynamique */
            const chip = event.target.closest("[data-tag-slug]");
            if (chip) {
                event.preventDefault();
                event.stopPropagation();
                const slug = chip.dataset.tagSlug;
                if (slug) applyTagFilter(slug);
                return;
            }

            const button = event.target.closest("[data-action]");

            if (event.target.closest("#btnPublierOffre")) return;
            if (!button) return;

            const action = button.dataset.action;

            if (action === "view-profile") {
                const userId = Number(button.dataset.userId || 0);
                if (userId && typeof window.openProfilePage === "function") {
                    window.openProfilePage(userId);
                }
                return;
            }

            if (action === "view-offer") {
                const offerId = Number(button.dataset.offerId || 0);
                if (!offerId) return;
                navigate("offres");
                return;
            }

            if (action === "reaction") {
                const publicationId = Number(button.dataset.publicationId || 0);
                if (!publicationId) return;
                await toggleReaction(publicationId, button);
                return;
            }

            if (action === "comments") {
                const publicationId = Number(button.dataset.publicationId || 0);
                if (!publicationId) return;
                await toggleComments(publicationId, button);
                return;
            }

            if (action === "share") {
                const publicationId = Number(button.dataset.publicationId || 0);
                if (!publicationId) return;
                await sharePublication(publicationId, button);
                return;
            }
        });

        page.addEventListener("submit", async function (event) {
            const form = event.target.closest("[data-comment-form]");
            if (!form) return;
            event.preventDefault();
            await addComment(form);
        });

        page.addEventListener("click", function (event) {
            const todo = event.target.closest(".rh-todo-item[data-route]");
            if (!todo) return;
            const route = todo.dataset.route;
            if (route) navigate(route);
        });

        document.addEventListener("keydown", function (e) {
            if (e.key !== "Escape") return;
            document.querySelectorAll(".rh-emoji-panel.is-open").forEach(p => p.classList.remove("is-open"));
            closeConfirmModal();
        });
    }

    /* =========================================================
       INFINITE SCROLL
       ========================================================= */

    function initInfiniteScroll() {

        if (!page || page.dataset.scrollBound === "1") return;
        page.dataset.scrollBound = "1";

        window.addEventListener("scroll", function () {
            if (loadingFeed || feedFinished) return;

            const scrollPosition = window.innerHeight + window.scrollY;
            const documentHeight = document.documentElement.scrollHeight;

            if (scrollPosition >= documentHeight - 500) {
                loadFeedBatch();
            }
        }, { passive: true });
    }

    /* =========================================================
       INITIALISATION
       ========================================================= */

    async function initAccueilRecruteurPage() {

        const currentPage = document.getElementById("recruteurAccueilPage");

        if (!currentPage) {
            console.log("[rh accueil] Vue Accueil absente, initialisation ignorée.");
            return;
        }

        if (currentPage.dataset.initialized === "1") {
            console.log("[rh accueil] Module déjà initialisé.");
            return;
        }

        currentPage.dataset.initialized = "1";
        page = currentPage;

        actionUrl = resolveActionUrl(page);

        if (!actionUrl) {
            console.error("[rh accueil] Impossible de déterminer l'URL backend.");
            showError("Impossible de contacter le module Accueil.");
            return;
        }

        console.log("[rh accueil] URL backend :", actionUrl);

        initialized = true;
                 /* Reset observer vidéo */
        if (__videoObserver) {
            __videoObserver.disconnect();
            __videoObserver = null;
        }
        initPublishOfferButton();
        initEvents();
        initInfiniteScroll();
        hideTagFilterBanner();
        resetFeed();

        await Promise.allSettled([
            loadIntro(),
            loadSidebar(),
            loadFeedBatch()
        ]);

        console.log("[rh accueil] Module initialisé complètement.");
    }

    window.initAccueilRecruteurPage = initAccueilRecruteurPage;

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", function () {
            initAccueilRecruteurPage();
        }, { once: true });
    } else {
        setTimeout(function () {
            initAccueilRecruteurPage();
        }, 0);
    }

})();