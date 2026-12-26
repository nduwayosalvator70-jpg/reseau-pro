(function () {
    "use strict";

    const page = document.getElementById("mesOffresPage");
    if (!page) return;

    const VIEW_URL = page.dataset.viewUrl;
    let currentFilter = "toutes";
    let currentQuery = "";
    let searchDebounceTimer = null;

    function escapeHtml(v) {
        if (v === null || v === undefined) return "";
        return String(v).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;");
    }

    function postAction(payload) {
        const fd = new FormData();
        Object.keys(payload).forEach(k => fd.append(k, payload[k]));
        return fetch(VIEW_URL, { method: "POST", headers: { "X-Requested-With": "XMLHttpRequest" }, body: fd })
            .then(r => r.text())
            .then(text => {
                try { return JSON.parse(text); }
                catch (e) { console.error("[mes_offres.js] Réponse non-JSON :", text); return { success: false, message: "Erreur serveur." }; }
            })
            .catch(() => ({ success: false, message: "Erreur réseau." }));
    }

    function debounce(fn, delay) {
        return function (...args) {
            clearTimeout(searchDebounceTimer);
            searchDebounceTimer = setTimeout(() => fn.apply(this, args), delay);
        };
    }

    function animateCounter(el, target) {
        const startTime = performance.now();
        function step(now) {
            const progress = Math.min((now - startTime) / 500, 1);
            el.textContent = Math.floor(target * progress);
            if (progress < 1) requestAnimationFrame(step);
        }
        requestAnimationFrame(step);
    }

    function showToast(type, title, description) {
        const container = document.getElementById("moToastContainer");
        const icons = { success: "fa-circle-check", error: "fa-circle-exclamation", info: "fa-circle-info" };
        const toast = document.createElement("div");
        toast.className = `mo-toast mo-toast--${type}`;
        toast.innerHTML = `<i class="fa-solid ${icons[type] || icons.info}"></i><div class="mo-toast-body"><strong>${escapeHtml(title)}</strong><span>${escapeHtml(description || '')}</span></div>`;
        container.appendChild(toast);
        requestAnimationFrame(() => toast.classList.add("is-open"));
        setTimeout(() => { toast.classList.remove("is-open"); setTimeout(() => toast.remove(), 250); }, 3000);
    }

     function goTo(route, params = {}) {
        if (typeof window.loadPage === "function") {
            window.loadPage(route, true, params);
        }
    }

    /* ================================================================
       STATISTIQUES
       ================================================================ */

    function loadStats() {
        postAction({ action: "get_stats" }).then((res) => {
            if (!res.success) return;
            animateCounter(document.getElementById("moStatToutes"), res.stats.toutes);
            animateCounter(document.getElementById("moStatActives"), res.stats.actives);
            animateCounter(document.getElementById("moStatBrouillons"), res.stats.brouillons);
            animateCounter(document.getElementById("moStatCloturees"), res.stats.cloturees);
        });
    }

    document.getElementById("moStats").addEventListener("click", function (e) {
        const stat = e.target.closest(".mo-stat");
        if (!stat) return;
        applyFilter(stat.dataset.filter);
    });

    /* ================================================================
       ACTION PRINCIPALE
       ================================================================ */

    document.getElementById("moPublishBtn").addEventListener("click", () => goTo("publier_offre"));

    /* ================================================================
       RECHERCHE + FILTRES
       ================================================================ */

    document.getElementById("moSearchInput").addEventListener("input", debounce(function () {
        currentQuery = this.value.trim();
        loadOffers();
    }, 350));

    document.getElementById("moFilters").addEventListener("click", function (e) {
        const btn = e.target.closest(".mo-filter");
        if (!btn) return;
        applyFilter(btn.dataset.filter);
    });

    function applyFilter(filterKey) {
        currentFilter = filterKey;
        document.querySelectorAll(".mo-filter").forEach(f => f.classList.toggle("active", f.dataset.filter === filterKey));
        loadOffers();
    }

    /* ================================================================
       LISTE DES OFFRES
       ================================================================ */

    function skeletonList(count) {
        return Array(count).fill(`<div class="mo-skeleton-card"></div>`).join('');
    }

    function loadOffers() {
        const list = document.getElementById("moList");
        list.innerHTML = skeletonList(3);

        postAction({ action: "get_offers", q: currentQuery, filtre: currentFilter }).then((res) => {
            if (!res.success) {
                if (res.no_entreprise) {
                    list.innerHTML = `
                        <div class="mo-empty-state">
                            <i class="fa-solid fa-building"></i>
                            <p>Aucune entreprise configurée</p>
                            <span>Vous devez configurer votre entreprise avant de publier des offres.</span>
                            <button type="button" class="primary-action" id="moGoEntrepriseBtn">Configurer mon entreprise</button>
                        </div>
                    `;
                    document.getElementById("moGoEntrepriseBtn").addEventListener("click", () => goTo("entreprise"));
                }
                return;
            }

            if (res.offres.length === 0) {
                if (currentFilter === 'toutes' && currentQuery === '') {
                    list.innerHTML = `
                        <div class="mo-empty-state">
                            <i class="fa-solid fa-briefcase"></i>
                            <p>Aucune offre pour le moment</p>
                            <span>Publiez votre première offre pour commencer à recevoir des candidatures.</span>
                            <button type="button" class="primary-action" id="moEmptyPublishBtn">Publier ma première offre</button>
                        </div>
                    `;
                    document.getElementById("moEmptyPublishBtn").addEventListener("click", () => goTo("publier_offre"));
                } else {
                    list.innerHTML = `
                        <div class="mo-empty-state">
                            <i class="fa-solid fa-magnifying-glass-minus"></i>
                            <p>Aucune offre ne correspond à votre recherche.</p>
                        </div>
                    `;
                }
                return;
            }

            list.innerHTML = res.offres.map(renderOfferCard).join('');
            wireOfferCards(list);
        });
    }

    function renderOfferCard(o) {
        const statutClass = o.statut === 'active' ? 'success' : (o.statut === 'brouillon' ? 'pending' : 'danger');
        return `
            <article class="mo-card" data-id="${o.id_offre}">
                <div class="mo-card-main">
                    <h3>${escapeHtml(o.titre)}</h3>
                    <div class="mo-card-meta">
                        <span><i class="fa-solid fa-location-dot"></i> ${escapeHtml(o.lieu)}</span>
                        <span><i class="fa-solid fa-file-contract"></i> ${escapeHtml(o.type_contrat.toUpperCase())}</span>
                        <span><i class="fa-regular fa-clock"></i> ${escapeHtml(o.date_publication)}</span>
                    </div>
                    <div class="mo-card-badges">
                        <span class="status-badge ${statutClass}">${escapeHtml(o.statut_label)}</span>
                        ${o.expire_bientot ? `<span class="status-badge pending">Expire bientôt</span>` : ''}
                        <span class="mo-count-badge">${o.nb_candidatures} candidature${o.nb_candidatures > 1 ? 's' : ''}</span>
                    </div>
                </div>
                <div class="mo-card-actions">
                    <button type="button" class="secondary-action mo-view-btn" data-id="${o.id_offre}">Voir</button>
                    <button type="button" class="secondary-action mo-edit-btn" data-id="${o.id_offre}">Modifier</button>
                    <button type="button" class="secondary-action mo-candidatures-btn" data-id="${o.id_offre}">Candidatures</button>
                    ${o.statut === 'active' || o.statut === 'fermee' ? `
                        <button type="button" class="mo-toggle-btn ${o.statut === 'active' ? 'is-danger' : ''}" data-id="${o.id_offre}" data-statut="${o.statut}">
                            ${o.statut === 'active' ? 'Désactiver' : 'Réactiver'}
                        </button>
                    ` : ''}
                </div>
            </article>
        `;
    }

    function wireOfferCards(list) {
       list.querySelectorAll(".mo-view-btn").forEach(btn => {
    btn.addEventListener("click", function () {
        const id = this.dataset.id;
        if (typeof window.loadPage === "function") {
            window.loadPage("offre_detail", true, { id_offre: id });
        }
    });
});

list.querySelectorAll(".mo-edit-btn").forEach(btn => {
    btn.addEventListener("click", function () { goTo("publier_offre"); });
});

                list.querySelectorAll(".mo-candidatures-btn").forEach(btn => {
            btn.addEventListener("click", function () {
                const id = this.dataset.id;
                if (!id) return;
                if (typeof window.loadPage === "function") {
                    window.loadPage("candidatures", true, { id_offre: id });
                }
            });
        });
        list.querySelectorAll(".mo-toggle-btn").forEach(btn => {
            btn.addEventListener("click", function () {
                const id = this.dataset.id;
                const btnEl = this;
                btnEl.disabled = true;

                postAction({ action: "toggle_offer_status", id_offre: id }).then((res) => {
                    btnEl.disabled = false;
                    if (!res.success) { showToast("error", "Erreur", res.message); return; }

                    showToast("success", res.message, "");
                    loadOffers();
                    loadStats();
                });
            });
        });
    }

    /* ================================================================
       INITIALISATION
       ================================================================ */

    window.initMesOffresPage = function () {
        currentFilter = "toutes";
        currentQuery = "";
        document.getElementById("moSearchInput").value = "";
        document.querySelectorAll(".mo-filter").forEach((f, i) => f.classList.toggle("active", i === 0));

        loadStats();
        loadOffers();
    };

    window.initMesOffresPage();

})();