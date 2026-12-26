(function () {
    "use strict";

    const page = document.getElementById("devenirRecruteurPage");
    if (!page) return;

    const VIEW_URL = page.dataset.viewUrl;

    /* ================================================================
       UTILITAIRES
       ================================================================ */

    function escapeHtml(v) {
        if (v === null || v === undefined) return "";
        return String(v).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;");
    }

    function postAction(payload, isFormData = false) {
        const options = { method: "POST", headers: { "X-Requested-With": "XMLHttpRequest" } };
        if (isFormData) {
            options.body = payload;
        } else {
            const fd = new FormData();
            Object.keys(payload).forEach(k => fd.append(k, payload[k]));
            options.body = fd;
        }
        return fetch(VIEW_URL, options)
            .then(r => r.text())
            .then(text => {
                try { return JSON.parse(text); }
                catch (e) { console.error("[devenir-recruteur.js] Réponse non-JSON :", text); return { success: false, message: "Erreur serveur." }; }
            })
            .catch(() => ({ success: false, message: "Erreur réseau." }));
    }

    function showToast(type, title, description) {
        const container = document.getElementById("drToastContainer");
        const icons = { success: "fa-circle-check", error: "fa-circle-exclamation", info: "fa-circle-info" };
        const toast = document.createElement("div");
        toast.className = `dr-toast dr-toast--${type}`;
        toast.innerHTML = `<i class="fa-solid ${icons[type] || icons.info}"></i><div class="dr-toast-body"><strong>${escapeHtml(title)}</strong><span>${escapeHtml(description || '')}</span></div>`;
        container.appendChild(toast);
        requestAnimationFrame(() => toast.classList.add("is-open"));
        setTimeout(() => { toast.classList.remove("is-open"); setTimeout(() => toast.remove(), 250); }, 3500);
    }

    /* ================================================================
       CHARGEMENT DU STATUT ET AFFICHAGE ADAPTÉ
       ================================================================ */

    function loadStatus() {
        const container = document.getElementById("drContainer");
        container.innerHTML = `<div class="dr-loading"><div class="dr-spinner"></div></div>`;

        postAction({ action: "get_status" }).then((res) => {
            if (!res.success) {
                container.innerHTML = `<div class="dr-state-card"><p class="dr-empty-text">${escapeHtml(res.message || 'Erreur de chargement.')}</p></div>`;
                return;
            }

            if (res.etat === 'deja_recruteur') renderAlreadyRecruiter(container);
            else if (res.etat === 'en_attente') renderPending(container, res.demande);
            else if (res.etat === 'rejetee') renderRejected(container, res.demande);
            else if (res.etat === 'approuvee') renderApprovedPending(container);
            else renderForm(container);
        });
    }

    /* ================================================================
       ÉTATS D'AFFICHAGE
       ================================================================ */

    function renderAlreadyRecruiter(container) {
        container.innerHTML = `
            <div class="dr-state-card dr-state-card--success">
                <i class="fa-solid fa-circle-check"></i>
                <h2>Vous êtes déjà recruteur</h2>
                <p>Votre compte dispose déjà des droits recruteur. Vous pouvez gérer votre entreprise et publier des offres depuis votre espace recruteur.</p>
            </div>
        `;
    }

    function renderPending(container, demande) {
        container.innerHTML = `
            <div class="dr-state-card dr-state-card--pending">
                <i class="fa-solid fa-hourglass-half"></i>
                <h2>Demande en cours de traitement</h2>
                <p>Votre demande pour <strong>${escapeHtml(demande.nom_entreprise)}</strong> a été envoyée le ${escapeHtml(demande.date_demande)}.</p>
                <p class="dr-hint">Un administrateur va examiner votre dossier prochainement. Vous serez notifié dès qu'une décision sera prise.</p>
            </div>
        `;
    }

    function renderRejected(container, demande) {
        container.innerHTML = `
            <div class="dr-state-card dr-state-card--rejected">
                <i class="fa-solid fa-circle-xmark"></i>
                <h2>Demande refusée</h2>
                <p>Votre précédente demande pour <strong>${escapeHtml(demande.nom_entreprise)}</strong> ${demande.date_traitement ? 'a été refusée le ' + escapeHtml(demande.date_traitement) : 'a été refusée'}.</p>
                ${demande.commentaire_admin ? `
                    <div class="dr-admin-comment">
                        <i class="fa-solid fa-quote-left"></i>
                        <p>${escapeHtml(demande.commentaire_admin)}</p>
                    </div>
                ` : ''}
                <button type="button" class="dr-btn-primary" id="drRetryBtn">Soumettre une nouvelle demande</button>
            </div>
        `;

        document.getElementById("drRetryBtn").addEventListener("click", () => renderForm(container));
    }

    function renderApprovedPending(container) {
        container.innerHTML = `
            <div class="dr-state-card dr-state-card--pending">
                <i class="fa-solid fa-circle-info"></i>
                <h2>Demande approuvée</h2>
                <p>Votre demande a été approuvée. Vos droits recruteur seront actifs très prochainement. Si ce message persiste, contactez le support.</p>
            </div>
        `;
    }

    /* ================================================================
       FORMULAIRE DE DEMANDE
       ================================================================ */

    function renderForm(container) {
        container.innerHTML = `
            <div class="dr-form-card">
                <div class="dr-form-header">
                    <i class="fa-solid fa-user-tie"></i>
                    <div>
                        <h2>Devenir recruteur</h2>
                        <p>Renseignez les informations de votre entreprise pour soumettre votre demande.</p>
                    </div>
                </div>

                <form id="drForm" enctype="multipart/form-data">
                    <div class="dr-form-grid">
                        <div class="dr-form-group dr-form-group--full">
                            <label>Nom de l'entreprise <span class="dr-required">*</span></label>
                            <input type="text" name="nom_entreprise" required>
                        </div>

                        <div class="dr-form-group">
                            <label>Secteur d'activité</label>
                            <input type="text" name="secteur_activite" placeholder="Ex: Télécommunications">
                        </div>

                        <div class="dr-form-group">
                            <label>Site web</label>
                            <input type="url" name="site_web" placeholder="https://...">
                        </div>

                        <div class="dr-form-group">
                            <label>Email de contact</label>
                            <input type="email" name="email_entreprise" placeholder="contact@entreprise.bi">
                        </div>

                        <div class="dr-form-group">
                            <label>Téléphone</label>
                            <input type="tel" name="telephone_entreprise" placeholder="+257 ...">
                        </div>

                        <div class="dr-form-group dr-form-group--full">
                            <label>Description de l'entreprise</label>
                            <textarea name="description_entreprise" rows="5" placeholder="Présentez brièvement votre entreprise..."></textarea>
                        </div>

                        <div class="dr-form-group dr-form-group--full">
                            <label>Document justificatif <span class="dr-required">*</span></label>
                            <p class="dr-hint">Registre de commerce, attestation d'existence ou tout document prouvant l'existence de l'entreprise (PDF, JPG, PNG — max 10 Mo).</p>
                            <div class="dr-file-upload" id="drFileUpload">
                                <input type="file" name="document_justificatif" id="drFileInput" accept=".pdf,.jpg,.jpeg,.png" required hidden>
                                <label for="drFileInput" class="dr-file-upload-label">
                                    <i class="fa-solid fa-cloud-arrow-up"></i>
                                    <span id="drFileLabel">Cliquez pour choisir un fichier</span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="dr-form-footer">
                        <button type="submit" class="dr-btn-primary" id="drSubmitBtn">Envoyer ma demande</button>
                    </div>
                </form>
            </div>
        `;

        wireForm(container);
    }

    function wireForm(container) {
        const fileInput = document.getElementById("drFileInput");
        const fileLabel = document.getElementById("drFileLabel");

        fileInput.addEventListener("change", function () {
            if (this.files[0]) {
                fileLabel.textContent = this.files[0].name;
                document.getElementById("drFileUpload").classList.add("has-file");
            }
        });

        document.getElementById("drForm").addEventListener("submit", function (e) {
            e.preventDefault();

            const submitBtn = document.getElementById("drSubmitBtn");
            submitBtn.disabled = true;
            submitBtn.textContent = "Envoi en cours...";

            const fd = new FormData(this);
            fd.append("action", "submit_demande");

            postAction(fd, true).then((res) => {
                if (!res.success) {
                    showToast("error", "Erreur", res.message);
                    submitBtn.disabled = false;
                    submitBtn.textContent = "Envoyer ma demande";
                    return;
                }

                showToast("success", "Demande envoyée", "");
                loadStatus();
            });
        });
    }

    /* ================================================================
       INITIALISATION
       ================================================================ */

    window.initDevenirRecruteurPage = function () {
        loadStatus();
    };

    window.initDevenirRecruteurPage();

})();