"use strict";

(function () {

    let initialized = false;

    let currentQuery = "";
    let currentOffreId = 0;
    let currentPosteId = 0;

    let selectedIds = new Set();

    let searchTimer = null;


    function getPage() {
        return document.getElementById("preselectionnesRecruteurPage");
    }

    function $(selector, parent = document) {
        return parent.querySelector(selector);
    }

    function $all(selector, parent = document) {
        return Array.from(parent.querySelectorAll(selector));
    }

    function escapeHtml(value) {
        if (value === null || value === undefined) return "";
        return String(value)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");
    }

    function safeText(value, fallback = "") {
        if (value === null || value === undefined || String(value).trim() === "") {
            return fallback;
        }
        return String(value);
    }

    function debounce(callback, delay = 350) {
        return function (...args) {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(() => callback(...args), delay);
        };
    }

    function getActionUrl() {
        const page = getPage();
        return page ? page.dataset.actionUrl : "";
    }

    async function postAction(action, data = {}) {

        const actionUrl = getActionUrl();

        if (!actionUrl) {
            throw new Error("URL des actions introuvable.");
        }

        const formData = new FormData();
        formData.append("action", action);

        Object.keys(data).forEach(function (key) {
            const value = data[key];
            if (value !== undefined && value !== null) {
                formData.append(key, value);
            }
        });

        const response = await fetch(actionUrl, {
            method: "POST",
            body: formData,
            credentials: "same-origin",
            headers: { "X-Requested-With": "XMLHttpRequest" }
        });

        let result;

        try {
            result = await response.json();
        } catch (error) {
            throw new Error("La réponse du serveur est invalide.");
        }

        if (!response.ok || !result.success) {
            throw new Error(result.message || "Une erreur est survenue.");
        }

        return result;
    }

    function showToast(message, type = "success") {

        const container = document.getElementById("pcrToastContainer");
        if (!container) return;

        const toast = document.createElement("div");
        toast.className = "pcr-toast pcr-toast-" + type;

        const icon = type === "success" ? "fa-circle-check"
            : type === "error" ? "fa-circle-exclamation"
            : "fa-circle-info";

        toast.innerHTML = `<i class="fa-solid ${icon}"></i><span>${escapeHtml(message)}</span>`;
        container.appendChild(toast);

        requestAnimationFrame(() => toast.classList.add("show"));

        setTimeout(() => {
            toast.classList.remove("show");
            setTimeout(() => toast.remove(), 250);
        }, 3500);
    }


    /*
    |--------------------------------------------------------------------------
    | STATISTIQUES
    |--------------------------------------------------------------------------
    */

    async function loadStats() {

        try {
            const result = await postAction("get_stats");
            const stats = result.stats || {};

            const candidats = document.getElementById("pcrStatCandidats");
            const offres = document.getElementById("pcrStatOffres");
            const postes = document.getElementById("pcrStatPostes");

            if (candidats) candidats.textContent = stats.candidats || 0;
            if (offres) offres.textContent = stats.offres || 0;
            if (postes) postes.textContent = stats.postes || 0;

        } catch (error) {
            console.error("Erreur statistiques :", error);
        }
    }


    /*
    |--------------------------------------------------------------------------
    | FILTRES
    |--------------------------------------------------------------------------
    */

    async function loadOffresFilter() {

        const select = document.getElementById("pcrOffreFilter");
        if (!select) return;

        try {
            const result = await postAction("get_offres_filtre");
            const offres = result.offres || [];

            select.innerHTML = `<option value="">Toutes les offres</option>`;

            offres.forEach(function (offre) {
                const option = document.createElement("option");
                option.value = offre.id_offre;
                option.textContent = safeText(offre.titre, "Offre sans titre");
                select.appendChild(option);
            });

        } catch (error) {
            console.error("Erreur chargement offres :", error);
        }
    }


    async function loadPostesFilter() {

        const select = document.getElementById("pcrPosteFilter");
        if (!select) return;

        try {
            const result = await postAction("get_postes_filtre", {
                id_offre: currentOffreId || ""
            });
            const postes = result.postes || [];

            select.innerHTML = `<option value="">Tous les postes</option>`;

            postes.forEach(function (poste) {
                const option = document.createElement("option");
                option.value = poste.id_poste;
                option.textContent = safeText(poste.titre_poste, "Poste sans titre");
                select.appendChild(option);
            });

        } catch (error) {
            console.error("Erreur chargement postes :", error);
        }
    }


    function setupFilters() {

        const search = document.getElementById("pcrSearchInput");
        const clearButton = document.getElementById("pcrSearchClear");
        const offreSelect = document.getElementById("pcrOffreFilter");
        const posteSelect = document.getElementById("pcrPosteFilter");

        if (search) {

            const executeSearch = debounce(function () {
                currentQuery = search.value.trim();
                updateSearchClear();
                loadList();
            }, 350);

            search.addEventListener("input", executeSearch);
        }

        if (clearButton) {
            clearButton.addEventListener("click", function () {
                search.value = "";
                currentQuery = "";
                updateSearchClear();
                search.focus();
                loadList();
            });
        }

        if (offreSelect) {
            offreSelect.addEventListener("change", async function () {
                currentOffreId = parseInt(offreSelect.value || "0", 10);
                currentPosteId = 0;
                await loadPostesFilter();
                loadList();
            });
        }

        if (posteSelect) {
            posteSelect.addEventListener("change", function () {
                currentPosteId = parseInt(posteSelect.value || "0", 10);
                loadList();
            });
        }
    }


    function updateSearchClear() {
        const input = document.getElementById("pcrSearchInput");
        const button = document.getElementById("pcrSearchClear");
        if (!input || !button) return;
        button.style.display = input.value.trim() !== "" ? "" : "none";
    }


    /*
    |--------------------------------------------------------------------------
    | LISTE HIÉRARCHIQUE
    |--------------------------------------------------------------------------
    */

    function renderLoading() {
        const content = document.getElementById("pcrContent");
        if (!content) return;
        content.innerHTML = `
            <div class="pcr-loading-box">
                <div class="pcr-spinner"></div>
                <p>Chargement...</p>
            </div>
        `;
    }

    function renderEmpty(message) {
        const content = document.getElementById("pcrContent");
        if (!content) return;
        content.innerHTML = `
            <div class="pcr-empty-state">
                <div class="pcr-empty-icon"><i class="fa-solid fa-inbox"></i></div>
                <h3>Aucun candidat présélectionné</h3>
                <p>${escapeHtml(message)}</p>
            </div>
        `;
    }

    function getInitials(prenom, nom) {
        const first = safeText(prenom).trim();
        const last = safeText(nom).trim();
        let initials = "";
        if (first) initials += first.charAt(0);
        if (last) initials += last.charAt(0);
        return initials.toUpperCase() || "?";
    }

    function formatDate(value) {
        if (!value) return "";
        const date = new Date(value.replace(" ", "T"));
        if (Number.isNaN(date.getTime())) return value;
        return new Intl.DateTimeFormat("fr-FR", {
            day: "2-digit", month: "2-digit", year: "numeric"
        }).format(date);
    }

    function renderCandidateCard(candidat) {

        const id = Number(candidat.id_candidature);
        const nomComplet = safeText(candidat.nom_complet, "Candidat");
        const initiales = getInitials(candidat.prenom, candidat.nom);
        const checked = selectedIds.has(id) ? "checked" : "";

        return `
            <div class="pcr-candidate-card" data-candidature-id="${id}">

                <label class="pcr-checkbox pcr-candidate-check" onclick="event.stopPropagation();">
                    <input type="checkbox" class="pcr-candidate-checkbox" data-id="${id}" ${checked}>
                </label>

                <button type="button" class="pcr-candidate-main" data-open-id="${id}">

                    <div class="pcr-candidate-avatar">
                        <img src="${escapeHtml(candidat.photo)}" alt="" loading="lazy"
                            onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                        <span class="pcr-avatar-initials" style="display:none;">${escapeHtml(initiales)}</span>
                    </div>

                    <div class="pcr-candidate-info">
                        <strong>${escapeHtml(nomComplet)}</strong>
                        <span>${escapeHtml(safeText(candidat.email))}</span>
                        <span class="pcr-candidate-date">
                            Candidature : ${escapeHtml(formatDate(candidat.date_candidature))}
                            ${candidat.date_preselection ? " • Présélectionné : " + escapeHtml(formatDate(candidat.date_preselection)) : ""}
                        </span>
                    </div>

                    <span class="pcr-status-badge">Présélectionné</span>

                </button>

            </div>
        `;
    }

    function renderPosteGroup(poste, idOffre) {
        return `
            <div class="pcr-poste-group">

                <div class="pcr-poste-header">
                    <div>
                        <strong>${escapeHtml(safeText(poste.titre_poste, "Poste"))}</strong>
                        <span class="pcr-count-badge">${poste.total}</span>
                    </div>

                    <button type="button" class="pcr-btn pcr-btn-ghost pcr-export-poste" data-id-poste="${poste.id_poste}">
                        <i class="fa-solid fa-file-excel"></i>
                        Exporter
                    </button>
                </div>

                <div class="pcr-candidates-list">
                    ${poste.candidats.map(renderCandidateCard).join("")}
                </div>

            </div>
        `;
    }

    function renderOffreGroup(offre) {
        return `
            <div class="pcr-offre-group">

                <div class="pcr-offre-header">
                    <div>
                        <i class="fa-solid fa-briefcase"></i>
                        <strong>${escapeHtml(safeText(offre.titre, "Offre"))}</strong>
                        <span class="pcr-count-badge">${offre.total} candidat(s)</span>
                    </div>

                    <button type="button" class="pcr-btn pcr-btn-ghost pcr-export-offre" data-id-offre="${offre.id_offre}">
                        <i class="fa-solid fa-file-excel"></i>
                        Exporter l'offre
                    </button>
                </div>

                <div class="pcr-postes-list">
                    ${offre.postes.map(function (poste) {
                        return renderPosteGroup(poste, offre.id_offre);
                    }).join("")}
                </div>

            </div>
        `;
    }

    async function loadList() {

        renderLoading();

        try {

            const result = await postAction("get_preselectionnes", {
                q: currentQuery,
                id_offre: currentOffreId || "",
                id_poste: currentPosteId || ""
            });

            const offres = result.offres || [];

            if (!offres.length) {
                renderEmpty(
                    currentQuery || currentOffreId || currentPosteId
                        ? "Aucun candidat ne correspond aux filtres sélectionnés."
                        : "Aucun candidat présélectionné pour le moment."
                );
                return;
            }

            const content = document.getElementById("pcrContent");
            if (!content) return;

            content.innerHTML = offres.map(renderOffreGroup).join("");

            attachListEvents();
            updateSelectionBar();

        } catch (error) {

            console.error("Erreur liste :", error);

            const content = document.getElementById("pcrContent");
            if (content) {
                content.innerHTML = `
                    <div class="pcr-empty-state">
                        <div class="pcr-empty-icon"><i class="fa-solid fa-triangle-exclamation"></i></div>
                        <h3>Impossible de charger les candidats</h3>
                        <p>${escapeHtml(error.message || "Une erreur est survenue.")}</p>
                    </div>
                `;
            }
        }
    }


    /*
    |--------------------------------------------------------------------------
    | ÉVÉNEMENTS DE LA LISTE
    |--------------------------------------------------------------------------
    */

    function attachListEvents() {

        $all("[data-open-id]").forEach(function (button) {
            button.addEventListener("click", function () {

                const id = Number(button.dataset.openId);
                if (id <= 0) return;

                if (typeof window.loadPage !== "function") {
                    console.error("La fonction loadPage() est introuvable.");
                    return;
                }

                window.loadPage("candidature_detail", true, { id_candidature: id });
            });
        });

        $all(".pcr-candidate-checkbox").forEach(function (checkbox) {
            checkbox.addEventListener("change", function () {

                const id = Number(checkbox.dataset.id);

                if (checkbox.checked) {
                    selectedIds.add(id);
                } else {
                    selectedIds.delete(id);
                }

                updateSelectionBar();
            });
        });

        $all(".pcr-export-poste").forEach(function (button) {
            button.addEventListener("click", function () {
                const idPoste = button.dataset.idPoste;
                window.open(getActionUrl() + "?action=export_poste&id_poste=" + encodeURIComponent(idPoste), "_blank");
            });
        });

        $all(".pcr-export-offre").forEach(function (button) {
            button.addEventListener("click", function () {
                const idOffre = button.dataset.idOffre;
                window.open(getActionUrl() + "?action=export_offre&id_offre=" + encodeURIComponent(idOffre), "_blank");
            });
        });
    }


    /*
    |--------------------------------------------------------------------------
    | SÉLECTION MULTIPLE
    |--------------------------------------------------------------------------
    */

    function updateSelectionBar() {

        const bar = document.getElementById("pcrSelectionBar");
        const countLabel = document.getElementById("pcrSelectionCount");
        const selectAll = document.getElementById("pcrSelectAll");

        if (!bar) return;

        if (selectedIds.size > 0) {
            bar.style.display = "";
        } else {
            bar.style.display = "none";
        }

        if (countLabel) {
            countLabel.textContent = selectedIds.size + " sélectionné(s)";
        }

        const allCheckboxes = $all(".pcr-candidate-checkbox");
        const allChecked = allCheckboxes.length > 0 && allCheckboxes.every(function (checkbox) {
            return checkbox.checked;
        });

        if (selectAll) {
            selectAll.checked = allChecked;
        }
    }

    function setupSelection() {

        const selectAll = document.getElementById("pcrSelectAll");

        if (selectAll) {
            selectAll.addEventListener("change", function () {

                $all(".pcr-candidate-checkbox").forEach(function (checkbox) {

                    checkbox.checked = selectAll.checked;

                    const id = Number(checkbox.dataset.id);

                    if (selectAll.checked) {
                        selectedIds.add(id);
                    } else {
                        selectedIds.delete(id);
                    }
                });

                updateSelectionBar();
            });
        }

        const exportSelection = document.getElementById("pcrExportSelection");

        if (exportSelection) {
            exportSelection.addEventListener("click", function () {
                exportViaForm("export_selection", Array.from(selectedIds));
            });
        }

        const exportAll = document.getElementById("pcrExportAll");

        if (exportAll) {
            exportAll.addEventListener("click", function () {
                window.open(getActionUrl() + "?action=export_all", "_blank");
            });
        }
    }

    function exportViaForm(action, ids) {

        if (!ids.length) {
            showToast("Aucun candidat sélectionné.", "error");
            return;
        }

        const form = document.createElement("form");
        form.method = "POST";
        form.action = getActionUrl();
        form.target = "_blank";

        const actionInput = document.createElement("input");
        actionInput.type = "hidden";
        actionInput.name = "action";
        actionInput.value = action;
        form.appendChild(actionInput);

        ids.forEach(function (id) {
            const input = document.createElement("input");
            input.type = "hidden";
            input.name = "ids[]";
            input.value = id;
            form.appendChild(input);
        });

        document.body.appendChild(form);
        form.submit();
        form.remove();
    }


    /*
    |--------------------------------------------------------------------------
    | INITIALISATION
    |--------------------------------------------------------------------------
    */

    async function initPreselectionnesPage() {

        const page = getPage();
        if (!page) return;

        if (initialized) return;
        initialized = true;

        currentQuery = "";
        currentOffreId = 0;
        currentPosteId = 0;
        selectedIds = new Set();

        setupFilters();
        setupSelection();
        updateSearchClear();

        await loadOffresFilter();
        await loadPostesFilter();

        await Promise.all([
            loadStats(),
            loadList()
        ]);
    }

    window.initPreselectionnesPage = initPreselectionnesPage;

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", initPreselectionnesPage, { once: true });
    } else {
        initPreselectionnesPage();
    }

})();