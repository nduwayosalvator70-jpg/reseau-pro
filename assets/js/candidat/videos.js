(function () {
    "use strict";

    let page = null;
    let VIEW_URL = "";
    let currentOffset = 0;
    let isLoading = false;
    let hasMore = true;
    let startId = 0;
    let filterTag = "";
    let muted = true;
    let observer = null;
    const videoStates = {}; // id_publication => { element, video }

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

    function formatContent(content) {
        if (!content) return "";
        let html = escapeHtml(content);
        html = html.replace(/#([\p{L}\p{N}_-]{2,50})/gu, function (match, tag) {
            const slug = String(tag).toLowerCase()
                .replace(/[^\p{L}\p{N}]+/gu, "-")
                .replace(/^-+|-+$/g, "");
            if (!slug) return match;
            return `<a href="#" class="vd-hashtag" data-tag-slug="${slug}">#${tag}</a>`;
        });
        return html.replace(/\n/g, "<br>");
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
            headers: { "X-Requested-With": "XMLHttpRequest" }
        })
        .then(r => r.text())
        .then(t => {
            try { return JSON.parse(t); }
            catch { return { success: false, message: "Erreur serveur." }; }
        })
        .catch(() => ({ success: false, message: "Erreur réseau." }));
    }

    function showToast(type, title, desc) {
        let c = document.getElementById("vdToastContainer");
        if (!c) {
            c = document.createElement("div");
            c.id = "vdToastContainer";
            c.className = "vd-toast-container";
            document.body.appendChild(c);
        }
        const icons = { success: "fa-circle-check", error: "fa-circle-exclamation", info: "fa-circle-info" };
        const t = document.createElement("div");
        t.className = `vd-toast vd-toast--${type}`;
        t.innerHTML = `<i class="fa-solid ${icons[type] || icons.info}"></i><div><strong>${escapeHtml(title)}</strong><span>${escapeHtml(desc || '')}</span></div>`;
        c.appendChild(t);
        requestAnimationFrame(() => t.classList.add("is-open"));
        setTimeout(() => { t.classList.remove("is-open"); setTimeout(() => t.remove(), 250); }, 2800);
    }

    /* ================================================================
       RENDU D'UN SLIDE VIDÉO
       ================================================================ */

    function renderVideoSlide(v) {
        const likeActive = v.ma_reaction === "like" ? "active" : "";

        const tagsHtml = (v.tags && v.tags.length > 0)
            ? `<div class="vd-tags">
                ${v.tags.map(t => `<button class="vd-tag-chip" data-tag-slug="${escapeHtml(t.slug)}">#${escapeHtml(t.nom_tag)}</button>`).join('')}
               </div>`
            : '';

        return `
            <div class="vd-slide" data-id="${v.id_publication}">
                <video class="vd-video"
                       src="${escapeHtml(v.video_url)}"
                       loop
                       muted
                       playsinline
                       preload="metadata"></video>

                <div class="vd-overlay-gradient"></div>

                <!-- Bouton son individuel -->
                <button class="vd-slide-sound-btn" type="button" aria-label="Son">
                    <i class="fa-solid fa-volume-xmark"></i>
                </button>

                <!-- Actions à droite -->
                <div class="vd-actions">
                    <button class="vd-action vd-like-btn ${likeActive}" data-id="${v.id_publication}">
                        <i class="fa-${likeActive ? 'solid' : 'regular'} fa-heart"></i>
                        <span class="vd-action-count vd-like-count">${v.nb_reactions}</span>
                    </button>
                    <button class="vd-action vd-comment-btn" data-id="${v.id_publication}">
                        <i class="fa-solid fa-comment"></i>
                        <span class="vd-action-count vd-comment-count">${v.nb_commentaires}</span>
                    </button>
                    <button class="vd-action vd-share-btn" data-id="${v.id_publication}">
                        <i class="fa-solid fa-share"></i>
                        <span class="vd-action-count vd-share-count">${v.nb_partages}</span>
                    </button>
                </div>

                <!-- Infos auteur + description en bas -->
                <div class="vd-info">
                    <div class="vd-author">
                        <img src="${escapeHtml(v.auteur.photo)}" class="vd-author-photo" alt="">
                        <div class="vd-author-text">
                            <strong>${escapeHtml(v.auteur.nom)}</strong>
                            ${v.auteur.titre ? `<small>${escapeHtml(v.auteur.titre)}</small>` : ''}
                        </div>
                    </div>

                    ${v.contenu ? `<div class="vd-description">${formatContent(v.contenu)}</div>` : ''}
                    ${tagsHtml}
                    <div class="vd-time">${escapeHtml(v.temps_ecoule)}</div>
                </div>

                <!-- Panneau commentaires -->
                <div class="vd-comments-panel" data-id="${v.id_publication}" style="display:none;">
                    <div class="vd-comments-header">
                        <strong>Commentaires</strong>
                        <button class="vd-comments-close" type="button"><i class="fa-solid fa-xmark"></i></button>
                    </div>
                    <div class="vd-comments-list"></div>
                    <div class="vd-comment-form">
                        <input type="text" class="vd-comment-input" placeholder="Ajouter un commentaire...">
                        <button class="vd-comment-send" type="button"><i class="fa-solid fa-paper-plane"></i></button>
                    </div>
                </div>
            </div>
        `;
    }

    /* ================================================================
       CHARGEMENT DU FEED
       ================================================================ */

    function loadFeed(reset = false) {
        if (isLoading) return;
        if (!hasMore && !reset) return;

        if (reset) {
            currentOffset = 0;
            hasMore = true;
            document.getElementById("vdFeed").innerHTML = "";
        }

        isLoading = true;

        const loaderInit = document.getElementById("vdInitialLoader");
        const loaderBottom = document.getElementById("vdLoaderBottom");
        const endEl = document.getElementById("vdEnd");

        if (loaderInit) loaderInit.style.display = "flex";
        if (loaderBottom) loaderBottom.style.display = "flex";
        if (endEl) endEl.style.display = "none";

        postAction("get_video_feed", {
            offset: currentOffset,
            start_id: (reset && currentOffset === 0) ? startId : 0,
            filter_tag: filterTag
        })
        .then((res) => {
            isLoading = false;
            if (loaderInit) loaderInit.style.display = "none";
            if (loaderBottom) loaderBottom.style.display = "none";

            if (!res.success) {
                showToast("error", "Erreur", res.message);
                return;
            }

            const feed = document.getElementById("vdFeed");
            if (!feed) return;

            if (reset && (!res.items || res.items.length === 0)) {
                feed.innerHTML = `<div class="vd-empty">
                    <i class="fa-solid fa-video-slash"></i>
                    <p>Aucune vidéo disponible.</p>
                </div>`;
                return;
            }

            if (res.items && res.items.length > 0) {
                res.items.forEach(v => {
                    feed.insertAdjacentHTML("beforeend", renderVideoSlide(v));
                });
                wireNewSlides();
                setupObserver();
            }

            currentOffset = res.next_offset || 0;
            hasMore = res.has_more === true;

            if (!hasMore && endEl) endEl.style.display = "flex";
        })
        .catch(() => {
            isLoading = false;
            if (loaderInit) loaderInit.style.display = "none";
            if (loaderBottom) loaderBottom.style.display = "none";
        });
    }

    /* ================================================================
       AUTO-PLAY / PAUSE AU SCROLL
       ================================================================ */

    function setupObserver() {
        if (observer) observer.disconnect();

        observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                const video = entry.target.querySelector(".vd-video");
                if (!video) return;

                if (entry.isIntersecting && entry.intersectionRatio > 0.6) {
                    video.muted = muted;
                    video.play().catch(() => {});
                } else {
                    video.pause();
                }
            });
        }, { threshold: [0, 0.6, 1] });

        document.querySelectorAll(".vd-slide").forEach(slide => observer.observe(slide));
    }

    /* ================================================================
       WIRING DES SLIDES
       ================================================================ */

    function wireNewSlides() {
        document.querySelectorAll(".vd-slide").forEach(slide => {
            if (slide.dataset.wired === "1") return;
            slide.dataset.wired = "1";

            const video = slide.querySelector(".vd-video");
            const id = slide.dataset.id;

            /* Double-tap pour liker */
            let lastTap = 0;
            slide.addEventListener("click", (e) => {
                if (e.target.closest("button, a, .vd-comments-panel")) return;

                const now = Date.now();
                if (now - lastTap < 300) {
                    handleLike(slide.querySelector(".vd-like-btn"));
                }
                lastTap = now;

                /* Toggle play/pause */
                if (video.paused) video.play().catch(() => {});
                else video.pause();
            });

            /* Bouton son individuel */
            const soundBtn = slide.querySelector(".vd-slide-sound-btn");
            if (soundBtn) {
                soundBtn.addEventListener("click", (e) => {
                    e.stopPropagation();
                    muted = !muted;
                    updateAllSoundIcons();
                    document.querySelectorAll(".vd-video").forEach(v => { v.muted = muted; });
                });
            }
        });

        /* Actions */
        document.querySelectorAll(".vd-like-btn").forEach(btn => {
            if (btn.dataset.bound === "1") return;
            btn.dataset.bound = "1";
            btn.addEventListener("click", (e) => { e.stopPropagation(); handleLike(btn); });
        });

        document.querySelectorAll(".vd-comment-btn").forEach(btn => {
            if (btn.dataset.bound === "1") return;
            btn.dataset.bound = "1";
            btn.addEventListener("click", (e) => { e.stopPropagation(); toggleComments(btn); });
        });

        document.querySelectorAll(".vd-share-btn").forEach(btn => {
            if (btn.dataset.bound === "1") return;
            btn.dataset.bound = "1";
            btn.addEventListener("click", (e) => { e.stopPropagation(); handleShare(btn); });
        });

        /* Tags */
        document.querySelectorAll(".vd-tag-chip, .vd-hashtag").forEach(chip => {
            if (chip.dataset.bound === "1") return;
            chip.dataset.bound = "1";
            chip.addEventListener("click", (e) => {
                e.preventDefault();
                e.stopPropagation();
                const slug = chip.dataset.tagSlug;
                if (!slug) return;
                applyTagFilter(slug);
            });
        });
    }

    /* ================================================================
       ACTIONS
       ================================================================ */

    function handleLike(btn) {
        if (!btn) return;
        const id = btn.dataset.id;
        const wasActive = btn.classList.contains("active");
        const icon = btn.querySelector("i");
        const countEl = btn.querySelector(".vd-like-count");
        let count = parseInt(countEl.textContent || "0", 10);

        btn.classList.toggle("active");
        const nowActive = btn.classList.contains("active");
        if (icon) icon.className = nowActive ? "fa-solid fa-heart" : "fa-regular fa-heart";
        countEl.textContent = nowActive ? count + 1 : Math.max(0, count - 1);

        postAction("toggle_reaction", { id_publication: id })
            .then(res => {
                if (!res.success) {
                    btn.classList.toggle("active", wasActive);
                    if (icon) icon.className = wasActive ? "fa-solid fa-heart" : "fa-regular fa-heart";
                    countEl.textContent = count;
                    return;
                }
                countEl.textContent = res.nb_reactions;
            });
    }

    function handleShare(btn) {
        const id = btn.dataset.id;
        postAction("share_publication", { id_publication: id })
            .then(res => {
                if (!res.success) {
                    showToast("error", "Erreur", res.message);
                    return;
                }
                btn.querySelector(".vd-share-count").textContent = res.nb_partages;
                showToast("success", "Publication partagée", "");
            });
    }

    function toggleComments(btn) {
        const id = btn.dataset.id;
        const slide = btn.closest(".vd-slide");
        const panel = slide.querySelector(".vd-comments-panel");
        if (!panel) return;

        if (panel.style.display === "block") {
            panel.style.display = "none";
            return;
        }

        panel.style.display = "block";

        if (panel.dataset.loaded === "1") return;

        postAction("get_comments", { id_publication: id })
            .then(res => {
                if (!res.success) return;
                const list = panel.querySelector(".vd-comments-list");
                list.innerHTML = (res.commentaires || []).map(c => `
                    <div class="vd-comment">
                        <img src="${escapeHtml(c.photo)}" class="vd-comment-avatar" alt="">
                        <div class="vd-comment-body">
                            <strong>${escapeHtml(c.auteur)}</strong>
                            <p>${escapeHtml(c.contenu)}</p>
                            <small>${escapeHtml(c.temps)}</small>
                        </div>
                    </div>
                `).join('') || `<div class="vd-empty-comments">Aucun commentaire</div>`;

                panel.dataset.loaded = "1";

                /* Envoi */
                const input = panel.querySelector(".vd-comment-input");
                const sendBtn = panel.querySelector(".vd-comment-send");
                const closeBtn = panel.querySelector(".vd-comments-close");

                closeBtn.addEventListener("click", () => panel.style.display = "none");

                const submit = () => {
                    const contenu = input.value.trim();
                    if (!contenu) return;
                    sendBtn.disabled = true;
                    postAction("add_comment", { id_publication: id, contenu })
                        .then(r => {
                            sendBtn.disabled = false;
                            if (!r.success) { showToast("error", "Erreur", r.message); return; }
                            input.value = "";
                            list.insertAdjacentHTML("beforeend", `
                                <div class="vd-comment">
                                    <img src="${escapeHtml(r.commentaire.photo)}" class="vd-comment-avatar" alt="">
                                    <div class="vd-comment-body">
                                        <strong>${escapeHtml(r.commentaire.auteur)}</strong>
                                        <p>${escapeHtml(r.commentaire.contenu)}</p>
                                        <small>${escapeHtml(r.commentaire.temps)}</small>
                                    </div>
                                </div>
                            `);
                            btn.querySelector(".vd-comment-count").textContent = r.nb_commentaires;
                            list.scrollTop = list.scrollHeight;
                        });
                };

                sendBtn.addEventListener("click", submit);
                input.addEventListener("keypress", (e) => {
                    if (e.key === "Enter") { e.preventDefault(); submit(); }
                });
            });
    }

    /* ================================================================
       FILTRE PAR TAG
       ================================================================ */

    function applyTagFilter(slug) {
        if (filterTag === slug) {
            clearTagFilter();
            return;
        }
        filterTag = slug;
        const banner = document.getElementById("vdTagFilterBanner");
        document.getElementById("vdTagFilterSlug").textContent = "#" + slug;
        banner.style.display = "flex";
        window.scrollTo({ top: 0, behavior: "smooth" });
        loadFeed(true);
    }

    function clearTagFilter() {
        filterTag = "";
        document.getElementById("vdTagFilterBanner").style.display = "none";
        loadFeed(true);
    }

    /* ================================================================
       SON GLOBAL
       ================================================================ */

    function updateAllSoundIcons() {
        const icon = muted ? "fa-volume-xmark" : "fa-volume-high";
        document.querySelectorAll(".vd-slide-sound-btn i, #vdSoundBtn i").forEach(i => {
            i.className = `fa-solid ${icon}`;
        });
    }

    /* ================================================================
       SCROLL INFINI
       ================================================================ */

    function onScroll() {
        if (isLoading || !hasMore) return;
        const feed = document.getElementById("vdFeed");
        if (!feed) return;

        const scrollBottom = window.scrollY + window.innerHeight;
        const feedBottom = feed.offsetTop + feed.offsetHeight;

        if (scrollBottom >= feedBottom - 200) loadFeed(false);
    }

    let scrollTimer = null;
    window.addEventListener("scroll", () => {
        if (scrollTimer) return;
        scrollTimer = setTimeout(() => {
            onScroll();
            scrollTimer = null;
        }, 120);
    }, { passive: true });

    /* ================================================================
       POINT D'ENTRÉE
       ================================================================ */

    window.initVideosPage = function () {
        const p = document.getElementById("videosPage");
        if (!p) return;

        page = p;
        VIEW_URL = p.dataset.viewUrl || "";
        if (!VIEW_URL) return;

        /* Récupère l'ID de la vidéo cliquée */
        startId = parseInt(sessionStorage.getItem("vd_start_id") || "0", 10);
        sessionStorage.removeItem("vd_start_id");

        /* Bouton retour */
        const backBtn = document.getElementById("vdBackBtn");
        if (backBtn) {
            backBtn.addEventListener("click", () => {
                if (typeof window.loadPage === "function") window.loadPage("accueil");
                else window.history.back();
            });
        }

        /* Bouton son global */
        const soundBtn = document.getElementById("vdSoundBtn");
        if (soundBtn) {
            soundBtn.addEventListener("click", () => {
                muted = !muted;
                updateAllSoundIcons();
                document.querySelectorAll(".vd-video").forEach(v => { v.muted = muted; });
            });
        }

        /* Retirer filtre */
        const clearBtn = document.getElementById("vdClearTagFilter");
        if (clearBtn) clearBtn.addEventListener("click", clearTagFilter);

        /* Charge */
        loadFeed(true);
    };

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", () => {
            if (document.getElementById("videosPage")) window.initVideosPage();
        }, { once: true });
    } else {
        setTimeout(() => {
            if (document.getElementById("videosPage")) window.initVideosPage();
        }, 0);
    }

})();