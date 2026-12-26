(function () {
    "use strict";

    let page = null;
    let VIEW_URL = "";
    let MA_PHOTO = "";
    let MON_NOM = "";

    let feedState = {
        publication_offset: 0,
        offre_offset: 0,
        decouvrir_offset: 0,
        pattern_index: 0,
        filter_tag: ""
    };
    let isLoadingFeed = false;
    let hasMoreFeed = true;
    let selectedFiles = [];
    let currentShareTarget = null;
    let lightboxImages = [];
    let lightboxIndex = 0;
    let pendingNewPostsCount = 0;
    let refreshTimer = null;
    let confirmCallback = null;
    const carouselStates = {};

    const EMOJIS = [
        '😊','😀','😄','😁','😍','🥰','😘','😉','🤗','🤔',
        '👍','👏','🙌','💪','👌','✌️','🤝','🙏','💯','🔥',
        '❤️','💚','💙','💜','🧡','💛','🖤','💖','✨','⭐',
        '🎉','🎊','🎯','🚀','💡','🌟','😎','🤩','😂','🤣'
    ];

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

    function formatPublicationContent(content) {
        if (!content) return "";

        let html = escapeHtml(content);

        html = html.replace(/#([\p{L}\p{N}_-]{2,50})/gu, function (match, tag) {
            const slug = String(tag)
                .toLowerCase()
                .replace(/[^\p{L}\p{N}]+/gu, "-")
                .replace(/^-+|-+$/g, "");

            if (!slug) return match;

            return `<a href="#" class="ac-hashtag" data-tag-slug="${slug}">#${tag}</a>`;
        });

        return html.replace(/\n/g, "<br>");
    }

    function postAction(payload, isFormData = false) {
        if (!VIEW_URL) return Promise.resolve({ success: false, message: "Module non initialisé." });

        const options = { method: "POST", headers: { "X-Requested-With": "XMLHttpRequest" } };

        if (isFormData) options.body = payload;
        else {
            const fd = new FormData();
            Object.keys(payload).forEach(k => fd.append(k, payload[k]));
            options.body = fd;
        }

        return fetch(VIEW_URL, options)
            .then(r => r.text())
            .then(text => {
                try { return JSON.parse(text); }
                catch (e) {
                    console.error("[accueil] Réponse non-JSON :", text);
                    return { success: false, message: "Erreur serveur." };
                }
            })
            .catch(() => ({ success: false, message: "Erreur réseau." }));
    }

    function showToast(type, title, description) {
        const container = document.getElementById("acToastContainer");
        if (!container) return;

        const icons = { success: "fa-circle-check", error: "fa-circle-exclamation", info: "fa-circle-info" };
        const toast = document.createElement("div");
        toast.className = `ac-toast ac-toast--${type}`;
        toast.innerHTML = `<i class="fa-solid ${icons[type] || icons.info}"></i><div class="ac-toast-body"><strong>${escapeHtml(title)}</strong><span>${escapeHtml(description || '')}</span></div>`;
        container.appendChild(toast);
        requestAnimationFrame(() => toast.classList.add("is-open"));
        setTimeout(() => { toast.classList.remove("is-open"); setTimeout(() => toast.remove(), 250); }, 3000);
    }

    function openConfirmModal(message, onConfirm) {
        const modal = document.getElementById("acConfirmModal");
        const msg = document.getElementById("acConfirmMessage");
        if (!modal || !msg) return;
        msg.textContent = message;
        confirmCallback = onConfirm;
        modal.classList.add("is-open");
    }

    function closeConfirmModal() {
        const modal = document.getElementById("acConfirmModal");
        if (modal) modal.classList.remove("is-open");
        confirmCallback = null;
    }

    function debounce(fn, delay) {
        let t;
        return function (...args) { clearTimeout(t); t = setTimeout(() => fn.apply(this, args), delay); };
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
                    const btn = wrap.querySelector(".ac-video-sound-btn, [data-sound-toggle]");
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

        const btn = wrap.querySelector(".ac-video-sound-btn, [data-sound-toggle]");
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

        /* Prépare chaque vidéo (attributs + sound button) */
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
            const btn = wrap.querySelector("[data-sound-toggle], .ac-video-sound-btn");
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
            /* Reprend les vidéos visibles */
            __getVideos().forEach(function (video) {
                const rect = video.getBoundingClientRect();
                const wh = window.innerHeight || document.documentElement.clientHeight;
                if (rect.top < wh * 0.6 && rect.bottom > wh * 0.4) {
                    __playVideo(video);
                }
            });
        }
    });
    /* ================================================================
       EMOJI PICKER
       ================================================================ */

    function attachEmojiPicker(inputEl) {
        if (!inputEl || inputEl.dataset.emojiAttached === "1") return;
        inputEl.dataset.emojiAttached = "1";

        let container = inputEl.parentElement;

        const commentWrap = inputEl.closest(".ac-comment-input-wrap");
        if (commentWrap) {
            container = commentWrap;
        } else {
            if (!container.classList.contains("ac-input-wrap")) {
                const newWrap = document.createElement("div");
                newWrap.className = "ac-input-wrap";
                inputEl.parentNode.insertBefore(newWrap, inputEl);
                newWrap.appendChild(inputEl);
                container = newWrap;
            }
        }

        if (container.querySelector(".ac-emoji-trigger")) return;

        const emojiBtn = document.createElement("button");
        emojiBtn.type = "button";
        emojiBtn.className = "ac-emoji-trigger";
        emojiBtn.setAttribute("aria-label", "Insérer un emoji");
        emojiBtn.innerHTML = '<i class="fa-regular fa-face-smile"></i>';
        container.appendChild(emojiBtn);

        const panel = document.createElement("div");
        panel.className = "ac-emoji-panel";
        panel.innerHTML = EMOJIS.map(e => `<button type="button" class="ac-emoji-item" data-emoji="${e}">${e}</button>`).join("");
        container.appendChild(panel);

        emojiBtn.addEventListener("click", (e) => {
            e.stopPropagation();
            document.querySelectorAll(".ac-emoji-panel.is-open").forEach(p => {
                if (p !== panel) p.classList.remove("is-open");
            });
            panel.classList.toggle("is-open");
        });

        panel.addEventListener("click", (e) => {
            const btn = e.target.closest(".ac-emoji-item");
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

    /* ================================================================
       COMPOSER
       ================================================================ */

    function openComposer() {
        const modal = document.getElementById("acCreatePostModal");
        if (modal) modal.classList.add("is-open");
    }

    function renderComposerPreview() {
        const preview = document.getElementById("acComposerPreview");
        if (!preview) return;

        if (selectedFiles.length === 0) { preview.innerHTML = ""; return; }

        preview.innerHTML = selectedFiles.map((f, i) => {
            const ext = (f.name.split('.').pop() || '').toLowerCase();
            const isImage = ['jpg','jpeg','png','webp','gif'].includes(ext);
            const isVideo = ['mp4','webm','mov','m4v','ogv'].includes(ext);

            if (isImage) {
                const url = URL.createObjectURL(f);
                return `<div class="ac-preview-item"><img src="${url}" alt=""><button type="button" class="ac-preview-remove" data-index="${i}"><i class="fa-solid fa-xmark"></i></button></div>`;
            }
            if (isVideo) {
                const url = URL.createObjectURL(f);
                return `<div class="ac-preview-item ac-preview-item--video"><video src="${url}" muted></video><span class="ac-preview-badge"><i class="fa-solid fa-play"></i></span><button type="button" class="ac-preview-remove" data-index="${i}"><i class="fa-solid fa-xmark"></i></button></div>`;
            }
            return `<div class="ac-preview-item ac-preview-item--doc"><i class="fa-solid fa-file"></i><span>${escapeHtml(f.name)}</span><button type="button" class="ac-preview-remove" data-index="${i}"><i class="fa-solid fa-xmark"></i></button></div>`;
        }).join("");

        preview.querySelectorAll(".ac-preview-remove").forEach(btn => {
            btn.addEventListener("click", function () {
                selectedFiles.splice(parseInt(this.dataset.index, 10), 1);
                renderComposerPreview();
                updatePublishButtonState();
            });
        });
    }

    function updatePublishButtonState() {
        const textarea = document.getElementById("acComposerTextarea");
        const publishBtn = document.getElementById("acPublishBtn");
        if (!textarea || !publishBtn) return;
        const text = textarea.value.trim();
        publishBtn.disabled = text === "" && selectedFiles.length === 0;
    }

    function handlePublishClick() {
        const btn = this;
        btn.disabled = true;
        btn.textContent = "Publication en cours...";

        const fd = new FormData();
        fd.append("action", "create_post");
        fd.append("contenu", document.getElementById("acComposerTextarea")?.value.trim() || "");
        fd.append("visibilite", document.getElementById("acVisibilitySelect")?.value || "public");
        selectedFiles.forEach(f => fd.append("medias[]", f));

        postAction(fd, true).then((res) => {
            btn.disabled = false;
            btn.textContent = "Publier";

            if (!res.success) { showToast("error", "Erreur", res.message); return; }

            const textarea = document.getElementById("acComposerTextarea");
            if (textarea) textarea.value = "";

            selectedFiles = [];
            renderComposerPreview();

            const modal = document.getElementById("acCreatePostModal");
            if (modal) modal.classList.remove("is-open");

            const feed = document.getElementById("acFeed");
            if (feed) {
                feed.insertAdjacentHTML("afterbegin", renderPublicationCard(res.item));
                if (feed.firstElementChild) {
                    wireNewCards(feed.firstElementChild);
                    feed.firstElementChild.classList.add("ac-fresh-post");
                }
            }

            showToast("success", "Publication créée", "");
                        /* ➕ Auto-play des vidéos après publication */
            setupVideoAutoplay();
        });
    }

    /* ================================================================
       FEED
       ================================================================ */

    function loadFeedBatch(isFirstLoad = false) {
        if (isLoadingFeed || !hasMoreFeed) return;

        const feed = document.getElementById("acFeed");
        if (!feed) return;

        const feedLoader = document.getElementById("acFeedLoader");
        const feedEnd = document.getElementById("acFeedEnd");

        isLoadingFeed = true;
        if (feedLoader) feedLoader.style.display = "block";

        postAction(Object.assign({ action: "get_feed" }, feedState))
            .then((res) => {
                isLoadingFeed = false;
                if (feedLoader) feedLoader.style.display = "none";

                if (!res.success) {
                    console.error("[accueil] Erreur get_feed :", res.message);
                    if (isFirstLoad) showEmptyError();
                    return;
                }

                feedState = res.next_state;
                hasMoreFeed = res.has_more;

                if (!res.items || !Array.isArray(res.items)) return;

                if (!hasMoreFeed || res.items.length === 0) {
                    if (feedEnd) feedEnd.style.display = "block";
                    hasMoreFeed = false;
                    return;
                }

                const currentFeed = document.getElementById("acFeed");
                if (!currentFeed) return;

                const fragment = document.createDocumentFragment();
                res.items.forEach((item) => {
                    const html = renderFeedItem(item);
                    if (!html) return;
                    const tmp = document.createElement("div");
                    tmp.innerHTML = html;
                    while (tmp.firstChild) fragment.appendChild(tmp.firstChild);
                });
                currentFeed.appendChild(fragment);

                currentFeed.querySelectorAll(":scope > *:not([data-wired])").forEach(el => {
                    wireNewCards(el);
                    el.dataset.wired = "1";
                });

                currentFeed.querySelectorAll(".ac-comment-input").forEach(attachEmojiPicker);
                                /* ➕ Auto-play des vidéos */
                setupVideoAutoplay();
            })
            .catch((error) => {
                isLoadingFeed = false;
                if (feedLoader) feedLoader.style.display = "none";
                console.error("[accueil] Erreur feed :", error);
            });
    }

    function showEmptyError() {
        const feed = document.getElementById("acFeed");
        if (!feed) return;

        feed.innerHTML = `
            <div class="ac-empty-state">
                <div class="ac-empty-state__icon"><i class="fa-solid fa-cloud"></i></div>
                <h3>Impossible de charger le fil</h3>
                <p>Vérifiez votre connexion et réessayez.</p>
                <button type="button" class="ac-btn-primary" id="acRetryFeed"><i class="fa-solid fa-rotate-right"></i> Réessayer</button>
            </div>
        `;

        document.getElementById("acRetryFeed")?.addEventListener("click", () => {
            hasMoreFeed = true;
            feedState = {
                publication_offset: 0,
                offre_offset: 0,
                decouvrir_offset: 0,
                pattern_index: 0,
                filter_tag: feedState.filter_tag
            };
            feed.innerHTML = "";
            loadFeedBatch(true);
        });
    }

    function renderFeedItem(item) {
        if (item.kind === 'publication') return renderPublicationCard(item);
        if (item.kind === 'offre') return renderOfferCard(item);
        if (item.kind === 'decouvrir') return renderDiscoverBlock(item);
        if (item.kind === 'offres_recommandees') return renderRecommendedOffersBlock(item);
        return null;
    }

    /* ================================================================
       RENDU — Publication
       ================================================================ */

    function renderPublicationCard(p) {

        let mediaHtml = "";
        if (p.medias && p.medias.length > 0) {
            const firstType = p.medias[0].type;
            if (firstType === 'image') {
                const gridClass = p.medias.length === 1 ? 'single' : (p.medias.length === 2 ? 'double' : 'grid');
                mediaHtml = `
                    <div class="ac-post-media ac-post-media--${gridClass}">
                        ${p.medias.slice(0, 4).map((m, i) => `<img src="${escapeHtml(m.url)}" data-lightbox-index="${i}" alt="" loading="lazy">`).join('')}
                    </div>
                `;
       } else if (firstType === 'video') {
    mediaHtml = `<div class="ac-post-media ac-post-media--video" data-video-id="${p.id_publication}" style="cursor:pointer;position:relative;">
        <video preload="metadata" playsinline muted src="${escapeHtml(p.medias[0].url)}"></video>
    </div>`;
} else {
                mediaHtml = `<div class="ac-post-doc"><i class="fa-solid fa-file-lines"></i><span>Document joint</span></div>`;
            }
        }

        const reactionActive = p.ma_reaction ? 'active' : '';
        const hasReactions = p.nb_reactions > 0;
        const hasComments = p.nb_commentaires > 0;
        const hasShares = p.nb_partages > 0;

        let statsHtml = '';
        if (hasReactions || hasComments || hasShares) {
            statsHtml = `
                <div class="ac-post__stats">
                    ${hasReactions ? `<span class="ac-stat-reactions">👍 ${p.nb_reactions}</span>` : '<span></span>'}
                    <span class="ac-stat-comments">
                        ${hasComments ? `${p.nb_commentaires} commentaire${p.nb_commentaires > 1 ? 's' : ''}` : ''}
                        ${hasShares ? ` • ${p.nb_partages} partage${p.nb_partages > 1 ? 's' : ''}` : ''}
                    </span>
                </div>
            `;
        }

        const tagsHtml = (p.tags && p.tags.length > 0)
            ? `
                <div class="ac-post__tags">
                    ${p.tags.map(t => `
                        <button
                            type="button"
                            class="ac-tag-chip"
                            data-tag-slug="${escapeHtml(t.slug)}"
                            title="Filtrer les publications avec #${escapeHtml(t.nom_tag)}"
                        >
                            <span class="ac-tag-hash">#</span>${escapeHtml(t.nom_tag)}
                        </button>
                    `).join('')}
                </div>
            `
            : '';

        return `
            <article class="ac-post" data-id="${p.id_publication}">
                <div class="ac-post__top">
                    <img src="${escapeHtml(p.auteur.photo)}" class="ac-avatar" alt="" loading="lazy">
                    <div class="ac-post__meta">
                        <strong>${escapeHtml(p.auteur.nom)}</strong>
                        ${p.auteur.titre ? `<span class="ac-post__title">${escapeHtml(p.auteur.titre)}</span>` : ''}
                        <span class="ac-post__time"><i class="fa-regular fa-clock"></i> ${escapeHtml(p.temps_ecoule)}</span>
                    </div>
                    <button class="ac-post__more-btn" data-id="${p.id_publication}" aria-label="Plus d'options">
                        <i class="fa-solid fa-ellipsis"></i>
                    </button>
                </div>

                ${p.contenu ? `<div class="ac-post__text">${formatPublicationContent(p.contenu)}</div>` : ''}
                ${mediaHtml}
                ${tagsHtml}
                ${statsHtml}

                <div class="ac-post__actions">
                    <button class="ac-post__action ac-like-btn ${reactionActive}"
                            data-id="${p.id_publication}"
                            data-nb-reactions="${p.nb_reactions}"
                            data-my-reaction="${p.ma_reaction || ''}">
                        <i class="fa-${p.ma_reaction ? 'solid' : 'regular'} fa-thumbs-up"></i>
                        <span>J'aime</span>
                    </button>
                    <button class="ac-post__action ac-comment-btn" data-id="${p.id_publication}">
                        <i class="fa-regular fa-comment"></i>
                        <span>Commenter</span>
                        ${p.nb_commentaires > 0 ? `<span class="ac-post__count-badge">${p.nb_commentaires}</span>` : ''}
                    </button>
                    <button class="ac-post__action ac-share-btn ${p.deja_partage ? 'active' : ''}"
                            data-id="${p.id_publication}"
                            ${p.deja_partage ? 'disabled' : ''}>
                        <i class="fa-solid fa-share"></i>
                        <span>${p.deja_partage ? 'Partagé' : 'Partager'}</span>
                    </button>
                </div>

                <div class="ac-comments-section" id="ac-comments-${p.id_publication}" style="display:none;">
                    <div class="ac-comments-list"></div>
                    <div class="ac-comment-form">
                        <img src="${escapeHtml(MA_PHOTO)}" class="ac-avatar ac-avatar--sm" alt="">
                        <div class="ac-comment-input-wrap">
                            <input type="text" class="ac-comment-input"
                                   placeholder="Écrire un commentaire..."
                                   data-id="${p.id_publication}">
                            <button type="button" class="ac-comment-send" data-id="${p.id_publication}"
                                    aria-label="Envoyer le commentaire">
                                <i class="fa-solid fa-paper-plane"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </article>
        `;
    }

    /* ================================================================
       WIRING
       ================================================================ */

    function wireNewCards(root) {
        if (!root) return;

        root.querySelectorAll(".ac-like-btn").forEach(btn => {
            if (btn.dataset.bound === "1") return;
            btn.dataset.bound = "1";
            btn.addEventListener("click", handleLikeClick);
        });

        root.querySelectorAll(".ac-comment-btn").forEach(btn => {
            if (btn.dataset.bound === "1") return;
            btn.dataset.bound = "1";
            btn.addEventListener("click", handleCommentToggle);
        });

        root.querySelectorAll(".ac-share-btn").forEach(btn => {
            if (btn.dataset.bound === "1") return;
            btn.dataset.bound = "1";
            btn.addEventListener("click", handleShareClick);
        });

        root.querySelectorAll(".ac-comment-input").forEach(input => {
            if (input.dataset.bound === "1") return;
            input.dataset.bound = "1";
            input.addEventListener("keypress", handleCommentSubmit);
            input.addEventListener("input", handleCommentInputChange);
        });

        root.querySelectorAll(".ac-comment-send").forEach(btn => {
            if (btn.dataset.bound === "1") return;
            btn.dataset.bound = "1";
            btn.addEventListener("click", handleCommentSend);
        });

        root.querySelectorAll("[data-lightbox-index]").forEach(img => {
            if (img.dataset.bound === "1") return;
            img.dataset.bound = "1";
            img.addEventListener("click", handleImageClick);
        });

        root.querySelectorAll(".ac-connect-btn").forEach(btn => {
            if (btn.dataset.bound === "1") return;
            btn.dataset.bound = "1";
            btn.addEventListener("click", handleConnectClick);
        });

        root.querySelectorAll(".ac-view-profile-btn").forEach(btn => {
            if (btn.dataset.bound === "1") return;
            btn.dataset.bound = "1";
            btn.addEventListener("click", handleViewProfile);
        });

        root.querySelectorAll(".ac-save-offer-btn").forEach(btn => {
            if (btn.dataset.bound === "1") return;
            btn.dataset.bound = "1";
            btn.addEventListener("click", handleSaveOffer);
        });

        root.querySelectorAll(".ac-view-offer-btn").forEach(btn => {
            if (btn.dataset.bound === "1") return;
            btn.dataset.bound = "1";
            btn.addEventListener("click", handleViewOffer);
        });

        root.querySelectorAll(".ac-apply-btn").forEach(btn => {
            if (btn.dataset.bound === "1") return;
            btn.dataset.bound = "1";
            btn.addEventListener("click", handleApplyClick);
        });

        root.querySelectorAll(".ac-carousel-prev, .ac-carousel-next").forEach(btn => {
            if (btn.dataset.bound === "1") return;
            btn.dataset.bound = "1";
            btn.addEventListener("click", handleCarouselNav);
        });

        root.querySelectorAll(".ac-comment-delete").forEach(btn => {
            if (btn.dataset.bound === "1") return;
            btn.dataset.bound = "1";
            btn.addEventListener("click", handleDeleteComment);
        });

        /* ✅ CORRIGÉ — clic vidéo : n'importe où sur la vidéo ouvre la page TikTok */
        root.querySelectorAll("[data-video-id]").forEach(el => {
            if (el.dataset.vdBound === "1") return;
            el.dataset.vdBound = "1";
            el.addEventListener("click", function (e) {
                e.preventDefault();
                e.stopPropagation();
                const id = this.dataset.videoId;
                if (!id) return;
                if (typeof window.loadPage === "function") {
                    window.loadPage("videos", true, { start_id: id });
                } else {
                    console.error("[accueil] window.loadPage() indisponible.");
                }
            });
        });
    }

    /* ================================================================
       LIKE
       ================================================================ */

    function handleLikeClick() {
        const id = this.dataset.id;
        const btn = this;
        const icon = btn.querySelector("i");
        const wasActive = btn.classList.contains("active");
        const nbPrev = parseInt(btn.dataset.nbReactions || "0", 10);

        btn.classList.toggle("active");
        const nowActive = btn.classList.contains("active");

        if (icon) icon.className = nowActive ? "fa-solid fa-thumbs-up" : "fa-regular fa-thumbs-up";

        const newNb = nowActive ? nbPrev + 1 : Math.max(0, nbPrev - 1);
        btn.dataset.nbReactions = newNb;

        const post = btn.closest(".ac-post");
        if (post) updatePostStats(post, newNb, null);

        postAction({ action: "toggle_reaction", id_publication: id, type_reaction: "like" })
            .then((res) => {
                if (!res.success) {
                    btn.classList.toggle("active", wasActive);
                    if (icon) icon.className = wasActive ? "fa-solid fa-thumbs-up" : "fa-regular fa-thumbs-up";
                    btn.dataset.nbReactions = nbPrev;
                    if (post) updatePostStats(post, nbPrev, null);
                    return;
                }
                btn.dataset.nbReactions = res.nb_reactions;
                if (post) updatePostStats(post, res.nb_reactions, null);
            });
    }

    function updatePostStats(post, nbReactions, nbCommentaires) {
        let statsEl = post.querySelector(".ac-post__stats");

        if (!statsEl) {
            statsEl = document.createElement("div");
            statsEl.className = "ac-post__stats";
            const actions = post.querySelector(".ac-post__actions");
            if (actions) post.insertBefore(statsEl, actions);
        }

        let reactionsSpan = statsEl.querySelector(".ac-stat-reactions");
        let commentsSpan = statsEl.querySelector(".ac-stat-comments");

        if (!reactionsSpan) {
            reactionsSpan = document.createElement("span");
            reactionsSpan.className = "ac-stat-reactions";
            statsEl.innerHTML = '';
            statsEl.appendChild(reactionsSpan);
        }
        if (!commentsSpan) {
            commentsSpan = document.createElement("span");
            commentsSpan.className = "ac-stat-comments";
            statsEl.appendChild(commentsSpan);
        }

        if (nbReactions !== null) {
            reactionsSpan.textContent = nbReactions > 0 ? `👍 ${nbReactions}` : '';
        }
        if (nbCommentaires !== null) {
            commentsSpan.textContent = nbCommentaires > 0
                ? `${nbCommentaires} commentaire${nbCommentaires > 1 ? 's' : ''}`
                : '';
            updateCommentButtonBadge(post, nbCommentaires);
        }
    }

    function updateCommentButtonBadge(post, nbCommentaires) {
        const btn = post.querySelector(".ac-comment-btn");
        if (!btn) return;

        let badge = btn.querySelector(".ac-post__count-badge");

        if (nbCommentaires > 0) {
            if (!badge) {
                badge = document.createElement("span");
                badge.className = "ac-post__count-badge";
                btn.appendChild(badge);
            }
            badge.textContent = nbCommentaires;
        } else if (badge) {
            badge.remove();
        }
    }

    /* ================================================================
       COMMENTAIRES
       ================================================================ */

    function handleCommentToggle() {
        const id = this.dataset.id;
        const section = document.getElementById(`ac-comments-${id}`);
        if (!section) return;

        const isVisible = section.style.display !== 'none';

        if (isVisible) {
            section.style.display = 'none';
            return;
        }

        section.style.display = 'block';

        const input = section.querySelector(".ac-comment-input");
        if (input) attachEmojiPicker(input);

        if (!section.dataset.loaded) {
            postAction({ action: "get_comments", id_publication: id }).then((res) => {
                if (!res.success) return;
                const list = section.querySelector(".ac-comments-list");
                if (list) list.innerHTML = res.commentaires.map(renderComment).join('');
                section.dataset.loaded = "1";
                wireNewCards(list);
            });
        }
    }

    function renderComment(c) {
        const deleteBtn = c.est_moi
            ? `<button type="button" class="ac-comment-delete" data-id="${c.id_commentaire}" aria-label="Supprimer ce commentaire">
                   <i class="fa-solid fa-trash"></i>
               </button>`
            : '';

        return `
            <div class="ac-comment" data-id="${c.id_commentaire}">
                <img src="${escapeHtml(c.photo)}" class="ac-avatar ac-avatar--sm" alt="" loading="lazy">
                <div class="ac-comment__body">
                    <div class="ac-comment__head">
                        <strong>${escapeHtml(c.auteur)}</strong>
                    </div>
                    <p>${escapeHtml(c.contenu)}</p>
                    <span>${escapeHtml(c.temps)}</span>
                </div>
                ${deleteBtn}
            </div>
        `;
    }

    function handleCommentInputChange() {
        const input = this;
        const wrap = input.closest(".ac-comment-input-wrap");
        if (!wrap) return;

        const sendBtn = wrap.querySelector(".ac-comment-send");
        if (!sendBtn) return;

        if (input.value.trim() === "") {
            sendBtn.classList.remove("is-visible");
        } else {
            sendBtn.classList.add("is-visible");
        }
    }

    function handleCommentSubmit(e) {
        if (e.key !== "Enter") return;
        e.preventDefault();
        sendComment(this);
    }

    function handleCommentSend() {
        const id = this.dataset.id;
        const section = document.getElementById(`ac-comments-${id}`);
        if (!section) return;

        const input = section.querySelector(".ac-comment-input");
        if (!input) return;

        sendComment(input);
    }

    function sendComment(input) {
        const id = input.dataset.id;
        const contenu = input.value.trim();
        if (contenu === "") return;

        input.disabled = true;

        postAction({ action: "add_comment", id_publication: id, contenu }).then((res) => {
            input.disabled = false;

            if (!res.success) {
                showToast("error", "Erreur", res.message);
                return;
            }

            input.value = "";

            const wrap = input.closest(".ac-comment-input-wrap");
            const sendBtn = wrap ? wrap.querySelector(".ac-comment-send") : null;
            if (sendBtn) sendBtn.classList.remove("is-visible");

            const section = document.getElementById(`ac-comments-${id}`);
            if (section) {
                const list = section.querySelector(".ac-comments-list");
                if (list) {
                    list.insertAdjacentHTML("beforeend", renderComment(res.commentaire));
                    wireNewCards(list);
                }
            }

            const post = document.querySelector(`.ac-post[data-id="${id}"]`);
            if (post) updatePostStats(post, null, res.nb_commentaires);
        });
    }

    function handleDeleteComment() {
        const btn = this;
        const idCommentaire = btn.dataset.id;
        if (!idCommentaire) return;

        openConfirmModal(
            "Voulez-vous vraiment supprimer ce commentaire ?",
            () => {
                postAction({ action: "delete_comment", id_commentaire: idCommentaire })
                    .then((res) => {
                        if (!res.success) {
                            showToast("error", "Erreur", res.message);
                            return;
                        }

                        const commentEl = document.querySelector(`.ac-comment[data-id="${idCommentaire}"]`);
                        if (commentEl) {
                            commentEl.style.transition = "all 0.25s ease";
                            commentEl.style.opacity = "0";
                            commentEl.style.transform = "translateX(20px)";
                            setTimeout(() => commentEl.remove(), 250);
                        }

                        const section = btn.closest(".ac-comments-section");
                        if (section) {
                            const idPub = section.id.replace("ac-comments-", "");
                            const post = document.querySelector(`.ac-post[data-id="${idPub}"]`);
                            if (post) updatePostStats(post, null, res.nb_commentaires);
                        }

                        showToast("success", "Commentaire supprimé", "");
                    });
            }
        );
    }

    /* ================================================================
       PARTAGE
       ================================================================ */

    function handleShareClick() {
        currentShareTarget = this.dataset.id;
        const textarea = document.getElementById("acShareCommentTextarea");
        if (textarea) textarea.value = "";
        const modal = document.getElementById("acShareModal");
        if (modal) modal.classList.add("is-open");
    }

    function handleShareConfirm() {
        if (!currentShareTarget) return;
        const textarea = document.getElementById("acShareCommentTextarea");
        const commentaire = textarea ? textarea.value.trim() : "";

        postAction({ action: "share_publication", id_publication: currentShareTarget, commentaire })
            .then((res) => {
                const modal = document.getElementById("acShareModal");
                if (modal) modal.classList.remove("is-open");

                if (!res.success) { showToast("error", "Erreur", res.message); return; }

                const btn = document.querySelector(`.ac-share-btn[data-id="${currentShareTarget}"]`);
                if (btn) {
                    btn.classList.add("active");
                    btn.disabled = true;
                    btn.innerHTML = `<i class="fa-solid fa-share"></i> <span>Partagé</span>`;
                }
                showToast("success", "Publication partagée", "");
            });
    }

    /* ================================================================
       LIGHTBOX
       ================================================================ */

    function handleImageClick() {
        const post = this.closest(".ac-post");
        if (!post) return;
        lightboxImages = Array.from(post.querySelectorAll("[data-lightbox-index]")).map(img => img.src);
        lightboxIndex = parseInt(this.dataset.lightboxIndex, 10);
        openLightbox();
    }

    function openLightbox() {
        const img = document.getElementById("acLightboxImg");
        const lb = document.getElementById("acLightbox");
        if (!img || !lb) return;
        img.src = lightboxImages[lightboxIndex];
        lb.classList.add("is-open");
    }

    function closeLightbox() {
        const lb = document.getElementById("acLightbox");
        if (lb) lb.classList.remove("is-open");
    }

    /* ================================================================
       OFFRES
       ================================================================ */

    function renderOfferCard(o) {
        return `
            <article class="ac-post ac-offer-post" data-id-offre="${o.id_offre}">
                <div class="ac-post__top">
                    <img src="${escapeHtml(o.entreprise.logo)}" class="ac-avatar" alt="" loading="lazy">
                    <div class="ac-post__meta">
                        <strong>${escapeHtml(o.entreprise.nom)}</strong>
                        <span class="ac-post__title">${escapeHtml(o.titre)}</span>
                        <span class="ac-post__time"><i class="fa-solid fa-location-dot"></i> ${escapeHtml(o.lieu)} • ${escapeHtml(o.type_contrat.toUpperCase())} • ${escapeHtml(o.date_publication)}</span>
                    </div>
                    ${o.badge ? `<span class="ac-offer-badge">${escapeHtml(o.badge)}</span>` : ''}
                </div>
                <div class="ac-post__text">${escapeHtml(o.description)}</div>
                ${o.competences.length > 0 ? `<div class="ac-offer-skills">${o.competences.map(c => `<span class="ac-chip">${escapeHtml(c)}</span>`).join('')}</div>` : ''}
                ${o.score > 0 ? `<div class="ac-offer-score"><div class="ac-offer-score__circle" style="--score:${o.score * 3.6}deg"><span>${o.score}%</span></div><span class="ac-offer-score__label">Correspondance</span></div>` : ''}
                <div class="ac-post__actions">
                    <button class="ac-btn-primary ac-apply-btn" data-id-offre="${o.id_offre}" data-id-candidature="${o.id_candidature || ''}">
                        ${o.deja_postule ? 'Voir ma candidature' : 'Postuler'}
                    </button>
                    <button class="ac-post__action ac-save-offer-btn ${o.deja_sauvegardee ? 'active' : ''}" data-id-offre="${o.id_offre}">
                        <i class="fa-${o.deja_sauvegardee ? 'solid' : 'regular'} fa-bookmark"></i>
                        <span>${o.deja_sauvegardee ? 'Sauvegardée' : 'Sauvegarder'}</span>
                    </button>
                    <button class="ac-post__action ac-view-offer-btn" data-id-offre="${o.id_offre}">
                        <i class="fa-solid fa-arrow-up-right-from-square"></i>
                        <span>Voir</span>
                    </button>
                </div>
            </article>
        `;
    }

    function handleSaveOffer() {
        const idOffre = this.dataset.idOffre;
        const btn = this;
        const wasActive = btn.classList.contains("active");
        btn.classList.toggle("active", !wasActive);
        btn.disabled = true;

        postAction({ action: "toggle_save_offer", id_offre: idOffre }).then((res) => {
            btn.disabled = false;
            if (!res.success) { btn.classList.toggle("active", wasActive); return; }

            btn.classList.toggle("active", res.sauvegardee);
            btn.innerHTML = `<i class="fa-${res.sauvegardee ? 'solid' : 'regular'} fa-bookmark"></i><span>${res.sauvegardee ? 'Sauvegardée' : 'Sauvegarder'}</span>`;
            showToast("success", res.message, "");
        });
    }

    function handleViewOffer() {
        if (typeof window.loadPage === "function") window.loadPage("offres");
    }

    function handleApplyClick() {
        const idCandidature = this.dataset.idCandidature;
        if (idCandidature && typeof window.loadPage === "function") {
            window.loadPage("candidatures");
        } else if (typeof window.loadPage === "function") {
            window.loadPage("offres");
            showToast("info", "Ouvrez cette offre pour postuler", "");
        }
    }

    /* ================================================================
       PERSONNES À DÉCOUVRIR
       ================================================================ */

    function getVisibleCount() {
        if (window.innerWidth <= 700) return 1;
        if (window.innerWidth <= 1000) return 2;
        return 3;
    }

    function renderDiscoverBlock(item) {
        const blockId = "discover-" + Math.random().toString(36).slice(2, 9);
        carouselStates[blockId] = { items: item.personnes, position: 0, visible: getVisibleCount() };

        const canNext = item.personnes.length > getVisibleCount();

        return `
            <div class="ac-carousel-block ac-discover-block" data-carousel-id="${blockId}">
                <div class="ac-carousel-header">
                    <h3><i class="fa-solid fa-user-group"></i> Personnes à découvrir</h3>
                </div>
                <div class="ac-carousel-viewport">
                    <button type="button" class="ac-carousel-arrow ac-carousel-prev" data-carousel-id="${blockId}" aria-label="Précédent" disabled>
                        <i class="fa-solid fa-chevron-left"></i>
                    </button>
                    <div class="ac-carousel-track ac-discover-track" id="track-${blockId}">
                        ${renderDiscoverCards(item.personnes)}
                    </div>
                    <button type="button" class="ac-carousel-arrow ac-carousel-next" data-carousel-id="${blockId}" aria-label="Suivant" ${canNext ? '' : 'disabled'}>
                        <i class="fa-solid fa-chevron-right"></i>
                    </button>
                </div>
            </div>
        `;
    }

    function renderDiscoverCards(personnes) {
        return personnes.map(p => {

            const titre = p.titre && p.titre !== ''
                ? escapeHtml(p.titre)
                : '';

            const lieuHtml = p.lieu
                ? `<span class="ac-discover-location">
                       <i class="fa-solid fa-location-dot"></i> ${escapeHtml(p.lieu)}
                   </span>`
                : '';

            const mutualsHtml = p.mutuals > 0
                ? `<span class="ac-discover-mutuals">
                       <i class="fa-solid fa-user-group"></i>
                       ${p.mutuals} en commun
                   </span>`
                : '';

            return `
                <div class="ac-discover-card" data-id="${p.id}">
                    <div class="ac-discover-avatar">
                        <img src="${escapeHtml(p.photo)}" alt="" loading="lazy">
                    </div>

                    <h4 class="ac-discover-name" title="${escapeHtml(p.nom)}">${escapeHtml(p.nom)}</h4>

                    ${titre ? `<p class="ac-discover-title" title="${titre}">${titre}</p>` : '<p class="ac-discover-title"></p>'}

                    ${lieuHtml}
                    ${mutualsHtml}

                    <div class="ac-discover-actions">
                        <button type="button"
                                class="ac-btn-primary ac-btn-sm ac-connect-btn"
                                data-id="${p.id}">
                            <i class="fa-solid fa-user-plus"></i>
                            <span>Se connecter</span>
                        </button>
                        <button type="button"
                                class="ac-btn-light ac-btn-sm ac-view-profile-btn"
                                data-id="${p.id}">
                            Voir le profil
                        </button>
                    </div>
                </div>
            `;
        }).join('');
    }

    function handleConnectClick() {
        const id = this.dataset.id;
        const btn = this;
        btn.disabled = true;
        btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Envoi...';

        postAction({ action: "send_connection_request", id_utilisateur: id }).then((res) => {
            if (!res.success) {
                btn.disabled = false;
                btn.innerHTML = '<i class="fa-solid fa-user-plus"></i> <span>Se connecter</span>';
                showToast("error", "Erreur", res.message);
                return;
            }
            btn.innerHTML = '<i class="fa-solid fa-check"></i> <span>Envoyée</span>';
            btn.classList.add("ac-btn-success");
            showToast("success", "Invitation envoyée", "");
        });
    }

    function handleViewProfile() {
        const id = this.dataset.id;
        if (typeof window.openProfilePage === "function") window.openProfilePage(id);
    }

    function handleCarouselNav() {
        const blockId = this.dataset.carouselId;
        const state = carouselStates[blockId];
        if (!state) return;

        const isNext = this.classList.contains("ac-carousel-next");
        const visible = getVisibleCount();
        const maxPosition = Math.max(0, state.items.length - visible);

        if (isNext) state.position = Math.min(state.position + 1, maxPosition);
        else state.position = Math.max(state.position - 1, 0);

        state.visible = visible;

        const track = document.getElementById(`track-${blockId}`);
        if (!track) return;

        const cards = track.querySelectorAll(".ac-discover-card");
        if (cards.length === 0) return;

        const cardWidth = cards[0].getBoundingClientRect().width;
        const gap = parseFloat(getComputedStyle(track).gap) || 14;
        const offset = -(state.position * (cardWidth + gap));
        track.style.transform = `translateX(${offset}px)`;

        const blockEl = document.querySelector(`[data-carousel-id="${blockId}"]`);
        if (blockEl) {
            const prevBtn = blockEl.querySelector(".ac-carousel-prev");
            const nextBtn = blockEl.querySelector(".ac-carousel-next");
            if (prevBtn) prevBtn.disabled = state.position === 0;
            if (nextBtn) nextBtn.disabled = state.position >= maxPosition;
        }
    }

    function reflowCarousels() {
        Object.keys(carouselStates).forEach((blockId) => {
            const track = document.getElementById(`track-${blockId}`);
            if (!track) return;

            const state = carouselStates[blockId];
            state.visible = getVisibleCount();

            const cards = track.querySelectorAll(".ac-discover-card");
            if (cards.length === 0) return;

            const cardWidth = cards[0].getBoundingClientRect().width;
            const gap = parseFloat(getComputedStyle(track).gap) || 14;
            const maxPosition = Math.max(0, state.items.length - state.visible);

            if (state.position > maxPosition) state.position = maxPosition;

            const offset = -(state.position * (cardWidth + gap));
            track.style.transform = `translateX(${offset}px)`;

            const blockEl = document.querySelector(`[data-carousel-id="${blockId}"]`);
            if (blockEl) {
                const prevBtn = blockEl.querySelector(".ac-carousel-prev");
                const nextBtn = blockEl.querySelector(".ac-carousel-next");
                if (prevBtn) prevBtn.disabled = state.position === 0;
                if (nextBtn) nextBtn.disabled = state.position >= maxPosition;
            }
        });
    }

    /* ================================================================
       OFFRES RECOMMANDÉES
       ================================================================ */

    function renderRecommendedOffersBlock(item) {
        const blockId = "reco-" + Math.random().toString(36).slice(2, 9);
        carouselStates[blockId] = { items: item.offres, position: 0, visible: getVisibleCount() };
        const canNext = item.offres.length > getVisibleCount();

        return `
            <div class="ac-carousel-block" data-carousel-id="${blockId}">
                <div class="ac-carousel-header">
                    <h3><i class="fa-solid fa-briefcase"></i> Offres recommandées</h3>
                </div>
                <div class="ac-carousel-viewport">
                    <button type="button" class="ac-carousel-arrow ac-carousel-prev" data-carousel-id="${blockId}" disabled aria-label="Précédent">
                        <i class="fa-solid fa-chevron-left"></i>
                    </button>
                    <div class="ac-carousel-track" id="track-${blockId}">
                        ${renderOfferSuggestionCards(item.offres)}
                    </div>
                    <button type="button" class="ac-carousel-arrow ac-carousel-next" data-carousel-id="${blockId}" ${canNext ? '' : 'disabled'} aria-label="Suivant">
                        <i class="fa-solid fa-chevron-right"></i>
                    </button>
                </div>
            </div>
        `;
    }

    function renderOfferSuggestionCards(offres) {
        return offres.map(o => `
            <div class="ac-suggestion-card ac-suggestion-card--offer">
                <img src="${escapeHtml(o.entreprise_logo)}" class="ac-suggestion-logo" alt="" loading="lazy">
                <strong title="${escapeHtml(o.titre)}">${escapeHtml(o.titre)}</strong>
                <span title="${escapeHtml(o.entreprise_nom)}">${escapeHtml(o.entreprise_nom)}</span>
                <button class="ac-btn-light ac-btn-sm ac-save-offer-btn ${o.deja_sauvegardee ? 'active' : ''}" data-id-offre="${o.id_offre}">
                    <i class="fa-${o.deja_sauvegardee ? 'solid' : 'regular'} fa-bookmark"></i>
                </button>
                <button class="ac-btn-primary ac-btn-sm ac-view-offer-btn" data-id-offre="${o.id_offre}">Voir</button>
            </div>
        `).join('');
    }

    /* ================================================================
       SIDEBAR
       ================================================================ */

    function loadSidebar(contexte = 'accueil', extra = {}) {
        postAction(Object.assign({ action: "get_sidebar", contexte }, extra)).then((res) => {
            if (!res.success) return;
            renderSidebar(res.contexte, res.data);
        });
    }

    function renderSidebar(contexte, data) {
        const sidebar = document.getElementById("acSidebar");
        if (!sidebar) return;

        if (contexte === 'accueil') {
            sidebar.innerHTML = `
                <div class="ac-side-card ac-side-card--welcome">
                    <h4>Bonjour ${escapeHtml(data.prenom || '')} 👋</h4>
                    <div class="ac-progress-bar"><span style="width:${data.progression_profil}%"></span></div>
                    <p class="ac-side-hint">${data.progression_profil}% de votre profil est complété</p>
                </div>
                ${data.invitations_recues > 0 ? `
                    <div class="ac-side-card">
                        <h4><i class="fa-solid fa-user-group"></i> Invitations reçues</h4>
                        <p class="ac-side-hint">${data.invitations_recues} invitation(s) en attente</p>
                        <button class="ac-btn-light ac-btn-sm" id="acSeeInvitationsBtn">Voir les invitations</button>
                    </div>
                ` : ''}
                ${data.echeances && data.echeances.length > 0 ? `
                    <div class="ac-side-card">
                        <h4><i class="fa-solid fa-calendar"></i> Prochaines échéances</h4>
                        ${data.echeances.map(e => `<div class="ac-side-item"><strong>${escapeHtml(e.titre)}</strong><span>${escapeHtml(e.date)}</span></div>`).join('')}
                    </div>
                ` : ''}
                ${data.notifications && data.notifications.length > 0 ? `
                    <div class="ac-side-card">
                        <h4><i class="fa-solid fa-bell"></i> Notifications</h4>
                        ${data.notifications.map(n => `<div class="ac-side-item"><strong>${escapeHtml(n.titre || '')}</strong><span>${escapeHtml(n.message)}</span></div>`).join('')}
                    </div>
                ` : ''}
                <div class="ac-side-card ac-side-card--tip">
                    <h4><i class="fa-solid fa-lightbulb"></i> Conseil du jour</h4>
                    <p class="ac-side-hint">Complétez votre profil pour augmenter votre visibilité.</p>
                </div>
            `;

            const invBtn = document.getElementById("acSeeInvitationsBtn");
            if (invBtn) invBtn.addEventListener("click", () => {
                if (typeof window.loadPage === "function") window.loadPage("reseau");
            });
        }
    }

    /* ================================================================
       MENU POST
       ================================================================ */

    function openPostMenu(btn) {
        document.querySelectorAll(".ac-post-menu").forEach(m => m.remove());

        const menu = document.createElement("div");
        menu.className = "ac-post-menu";
        menu.innerHTML = `
            <button type="button" data-action="copy"><i class="fa-solid fa-link"></i> Copier le lien</button>
            <button type="button" data-action="hide"><i class="fa-solid fa-eye-slash"></i> Masquer</button>
            <button type="button" data-action="report" class="danger"><i class="fa-solid fa-flag"></i> Signaler</button>
        `;
        document.body.appendChild(menu);

        const rect = btn.getBoundingClientRect();
        menu.style.top = (rect.bottom + window.scrollY + 4) + "px";
        menu.style.left = (rect.left + window.scrollX - 160) + "px";
        requestAnimationFrame(() => menu.classList.add("is-open"));

        menu.querySelector('[data-action="copy"]').addEventListener("click", () => { showToast("info", "Lien copié", ""); menu.remove(); });
        menu.querySelector('[data-action="hide"]').addEventListener("click", () => {
            const post = btn.closest(".ac-post");
            if (post) post.style.display = "none";
            menu.remove();
        });
        menu.querySelector('[data-action="report"]').addEventListener("click", () => { showToast("info", "Signalement enregistré", "Merci pour votre vigilance."); menu.remove(); });

        setTimeout(() => {
            document.addEventListener("click", function close(e) {
                if (!menu.contains(e.target)) { menu.remove(); document.removeEventListener("click", close); }
            });
        }, 0);
    }

    /* ================================================================
       BANNER NOUVEAUX POSTS
       ================================================================ */

    function ensureNewPostsBanner() {
        let banner = document.getElementById("acNewPostsBanner");
        if (banner) return banner;

        banner = document.createElement("button");
        banner.type = "button";
        banner.id = "acNewPostsBanner";
        banner.className = "ac-new-posts-banner";
        banner.innerHTML = `<i class="fa-solid fa-arrow-up"></i><span id="acNewPostsText">Nouveaux posts</span>`;
        banner.addEventListener("click", () => {
            window.scrollTo({ top: 0, behavior: "smooth" });
            resetFeedAndReload();
            hideNewPostsBanner();
        });
        document.body.appendChild(banner);
        return banner;
    }

    function showNewPostsBanner(count) {
        const banner = ensureNewPostsBanner();
        const txt = document.getElementById("acNewPostsText");
        if (txt) txt.textContent = count > 1 ? `${count} nouveaux posts` : 'Nouveau post';
        requestAnimationFrame(() => banner.classList.add("is-visible"));
    }

    function hideNewPostsBanner() {
        const banner = document.getElementById("acNewPostsBanner");
        if (banner) banner.classList.remove("is-visible");
        pendingNewPostsCount = 0;
    }

    function resetFeedAndReload() {
        const feed = document.getElementById("acFeed");
        if (feed) feed.innerHTML = "";
        feedState = {
            publication_offset: 0,
            offre_offset: 0,
            decouvrir_offset: 0,
            pattern_index: 0,
            filter_tag: feedState.filter_tag
        };
        hasMoreFeed = true;
        loadFeedBatch(true);
    }

    /* ================================================================
       FILTRAGE PAR TAG
       ================================================================ */

    function applyTagFilter(slug) {

        if (feedState.filter_tag === slug) {
            clearTagFilter();
            return;
        }

        feedState.filter_tag = slug;

        showTagFilterBanner(slug);

        window.scrollTo({ top: 0, behavior: "smooth" });

        resetFeedAndReload();
    }

    function clearTagFilter() {
        feedState.filter_tag = "";
        hideTagFilterBanner();
        resetFeedAndReload();
    }

    function showTagFilterBanner(slug) {

        let banner = document.getElementById("acTagFilterBanner");

        if (!banner) {
            banner = document.createElement("div");
            banner.id = "acTagFilterBanner";
            banner.className = "ac-tag-filter-banner";
            const pageEl = document.getElementById("accueilPage");
            if (pageEl) pageEl.insertBefore(banner, pageEl.firstChild);
        }

        banner.innerHTML = `
            <div class="ac-tag-filter-inner">
                <span class="ac-tag-filter-icon">🏷️</span>
                <span class="ac-tag-filter-label">
                    Publications filtrées par
                    <strong>#${escapeHtml(slug)}</strong>
                </span>
                <button
                    type="button"
                    class="ac-tag-filter-clear"
                    id="acClearTagFilter"
                >
                    <i class="fa-solid fa-xmark"></i> Retirer le filtre
                </button>
            </div>
        `;

        banner.style.display = "block";

        const clearBtn = document.getElementById("acClearTagFilter");
        if (clearBtn) {
            clearBtn.addEventListener("click", clearTagFilter);
        }
    }

    function hideTagFilterBanner() {
        const banner = document.getElementById("acTagFilterBanner");
        if (banner) banner.style.display = "none";
    }

    /* ================================================================
       SCROLL
       ================================================================ */

    function onScroll() {
        const feed = document.getElementById("acFeed");
        if (!feed) return;

        if (refreshTimer === null) refreshTimer = setInterval(checkForNewPosts, 30000);

        const scrollTop = window.scrollY;
        const feedHeight = feed.offsetHeight;
        const feedTop = feed.offsetTop;
        const windowHeight = window.innerHeight;

        if (windowHeight + scrollTop >= feedTop + feedHeight - 400) loadFeedBatch(false);
    }

    function checkForNewPosts() {
        if (window.scrollY < 600) return;
        if (isLoadingFeed) return;

        postAction({ action: "get_feed", publication_offset: 0, offre_offset: 0, decouvrir_offset: 0, pattern_index: 0 })
            .then((res) => {
                if (!res.success || !res.items) return;
                const nbNew = res.items.filter(i => i.kind === 'publication').length;
                if (nbNew > 0 && window.scrollY > 600) {
                    pendingNewPostsCount = nbNew;
                    showNewPostsBanner(nbNew);
                }
            });
    }

    const debouncedScroll = debounce(onScroll, 150);
    const debouncedResize = debounce(reflowCarousels, 200);

    /* ================================================================
       WIRING DU FRAGMENT
       ================================================================ */

    function wireFragmentEvents() {
        const p = document.getElementById("accueilPage");
        if (!p) return;

        const safeOn = (selector, event, handler) => {
            const el = document.getElementById(selector);
            if (el && el.dataset.acBound !== event) {
                el.dataset.acBound = event;
                el.addEventListener(event, handler);
            }
        };

        safeOn("acCreatePostTrigger", "click", openComposer);
        safeOn("acAddImageBtn", "click", () => { openComposer(); document.getElementById("acMediaInput")?.click(); });
        safeOn("acAddVideoBtn", "click", () => { openComposer(); document.getElementById("acMediaInput")?.click(); });
        safeOn("acAddDocBtn", "click", () => { openComposer(); document.getElementById("acMediaInput")?.click(); });

        safeOn("acMediaInput", "change", function () {
            selectedFiles = Array.from(this.files);
            renderComposerPreview();
            updatePublishButtonState();
        });

        safeOn("acComposerTextarea", "input", updatePublishButtonState);
        safeOn("acPublishBtn", "click", handlePublishClick);
        safeOn("acShareConfirmBtn", "click", handleShareConfirm);
        safeOn("acLightboxClose", "click", closeLightbox);

        safeOn("acLightboxPrev", "click", () => {
            lightboxIndex = (lightboxIndex - 1 + lightboxImages.length) % lightboxImages.length;
            openLightbox();
        });
        safeOn("acLightboxNext", "click", () => {
            lightboxIndex = (lightboxIndex + 1) % lightboxImages.length;
            openLightbox();
        });

        safeOn("acConfirmOkBtn", "click", () => {
            if (typeof confirmCallback === "function") confirmCallback();
            closeConfirmModal();
        });

        p.querySelectorAll(".ac-modal").forEach(modal => {
            if (modal.dataset.acBound === "1") return;
            modal.dataset.acBound = "1";
            modal.addEventListener("click", e => {
                if (e.target === modal) {
                    if (modal.id === "acConfirmModal") closeConfirmModal();
                    else modal.classList.remove("is-open");
                }
            });
            modal.querySelectorAll(".ac-closeModal").forEach(btn => {
                btn.addEventListener("click", () => {
                    if (modal.id === "acConfirmModal") closeConfirmModal();
                    else modal.classList.remove("is-open");
                });
            });
        });

        const feed = document.getElementById("acFeed");
        if (feed && feed.dataset.acMenuBound !== "1") {
            feed.dataset.acMenuBound = "1";
            feed.addEventListener("click", function (e) {
                const btn = e.target.closest(".ac-post__more-btn");
                if (!btn) return;
                openPostMenu(btn);
            });
        }

        const composer = document.getElementById("acComposerTextarea");
        if (composer) attachEmojiPicker(composer);

        const shareTextarea = document.getElementById("acShareCommentTextarea");
        if (shareTextarea) attachEmojiPicker(shareTextarea);

        if (!p.dataset.tagsBound) {
            p.dataset.tagsBound = "1";

            p.addEventListener("click", function (e) {

                const chip = e.target.closest("[data-tag-slug]");
                if (!chip) return;

                e.preventDefault();
                e.stopPropagation();

                const slug = chip.dataset.tagSlug;
                if (!slug) return;

                applyTagFilter(slug);
            });
        }
    }

    /* ================================================================
       LISTENERS GLOBAUX
       ================================================================ */

    window.addEventListener("scroll", debouncedScroll);
    window.addEventListener("resize", debouncedResize);

    document.addEventListener("keydown", (e) => {
        if (e.key !== "Escape") return;
        document.querySelectorAll(".ac-modal.is-open").forEach(m => m.classList.remove("is-open"));
        document.querySelectorAll(".ac-emoji-panel.is-open").forEach(p => p.classList.remove("is-open"));

        const lb = document.getElementById("acLightbox");
        if (lb) lb.classList.remove("is-open");
    });

    /* ================================================================
       POINT D'ENTRÉE
       ================================================================ */

    window.initAccueilCandidatPage = function () {
        const p = document.getElementById("accueilPage");
        if (!p) return;

        page = p;
        VIEW_URL = p.dataset.viewUrl || "";
        MA_PHOTO = p.dataset.maPhoto || "";
        MON_NOM  = p.dataset.monNom  || "";

        if (!VIEW_URL) return;

        wireFragmentEvents();

        const feed = document.getElementById("acFeed");
        if (!feed) return;

        feed.innerHTML = "";
        feedState = {
            publication_offset: 0,
            offre_offset: 0,
            decouvrir_offset: 0,
            pattern_index: 0,
            filter_tag: ""
        };
        hasMoreFeed = true;
        pendingNewPostsCount = 0;
        hideNewPostsBanner();
        hideTagFilterBanner();

        const feedEnd = document.getElementById("acFeedEnd");
        if (feedEnd) feedEnd.style.display = "none";
                 /* Reset observer vidéo */
        if (__videoObserver) {
            __videoObserver.disconnect();
            __videoObserver = null;
        }
        loadFeedBatch(true);
        loadSidebar("accueil");
    };

})();