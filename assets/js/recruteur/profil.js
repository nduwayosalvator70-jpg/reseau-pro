(function () {
    "use strict";

    const page = document.getElementById("recruteurProfilPage");
    if (!page) return;

    const VIEW_URL = page.dataset.viewUrl;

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
                catch (e) { console.error("[recruteur profil] Réponse non-JSON :", text); return { success: false, message: "Erreur serveur." }; }
            })
            .catch(() => ({ success: false, message: "Erreur réseau." }));
    }

    function showToast(type, title, description) {
        const container = document.getElementById("rpToastContainer");
        const icons = { success: "fa-circle-check", error: "fa-circle-exclamation" };
        const toast = document.createElement("div");
        toast.className = `rp-toast rp-toast--${type}`;
        toast.innerHTML = `<i class="fa-solid ${icons[type] || icons.success}"></i><div><strong>${escapeHtml(title)}</strong><span>${escapeHtml(description || '')}</span></div>`;
        container.appendChild(toast);
        requestAnimationFrame(() => toast.classList.add("is-open"));
        setTimeout(() => { toast.classList.remove("is-open"); setTimeout(() => toast.remove(), 250); }, 3000);
    }

    function loadProfile() {
        postAction({ action: "get_profile" }).then((res) => {
            const card = document.getElementById("rpCard");
            if (!res.success) { card.innerHTML = `<p class="rp-empty-text">${escapeHtml(res.message)}</p>`; return; }

            const p = res.profil;
            const e = res.entreprise;

            card.innerHTML = `
                <div class="rp-avatar-section">
                    <div class="rp-avatar-wrap">
                        <img src="${escapeHtml(p.photo)}" id="rpAvatarPreview" alt="">
                        <label for="rpAvatarInput" class="rp-avatar-edit"><i class="fa-solid fa-camera"></i></label>
                        <input type="file" id="rpAvatarInput" accept=".jpg,.jpeg,.png,.webp" hidden>
                    </div>
                    <div>
                        <strong>${escapeHtml(p.prenom)} ${escapeHtml(p.nom)}</strong>
                        <span class="rp-role-tag">Recruteur</span>
                    </div>
                </div>

                ${e ? `
                    <div class="rp-company-preview">
                        <img src="${escapeHtml(e.logo)}" alt="">
                        <div>
                            <strong>${escapeHtml(e.nom)}</strong>
                            ${e.verifiee ? `<span class="rp-verified"><i class="fa-solid fa-circle-check"></i> Vérifiée</span>` : `<span class="rp-unverified">En attente de vérification</span>`}
                        </div>
                    </div>
                ` : ''}

                <h3 class="rp-section-title">Informations personnelles</h3>

                <form id="rpForm">
                    <div class="rp-form-grid">
                        <div class="rp-form-group">
                            <label>Prénom</label>
                            <input type="text" name="prenom" value="${escapeHtml(p.prenom)}" required>
                        </div>
                        <div class="rp-form-group">
                            <label>Nom</label>
                            <input type="text" name="nom" value="${escapeHtml(p.nom)}" required>
                        </div>
                        <div class="rp-form-group">
                            <label>Email</label>
                            <input type="email" value="${escapeHtml(p.email)}" disabled>
                            <small>L'adresse email ne peut pas être modifiée depuis cette page.</small>
                        </div>
                        <div class="rp-form-group">
                            <label>Téléphone</label>
                            <input type="tel" name="telephone" value="${escapeHtml(p.telephone || '')}">
                        </div>
                    </div>
                    <button type="submit" class="rp-btn-primary" id="rpSubmitBtn">Enregistrer</button>
                </form>
            `;

            wireForm();
            wireAvatar();
        });
    }

    function wireForm() {
        document.getElementById("rpForm").addEventListener("submit", function (e) {
            e.preventDefault();
            const btn = document.getElementById("rpSubmitBtn");
            btn.disabled = true;
            btn.textContent = "Enregistrement...";

            postAction({
                action: "update_profile",
                nom: this.nom.value.trim(),
                prenom: this.prenom.value.trim(),
                telephone: this.telephone.value.trim(),
            }).then((res) => {
                btn.disabled = false;
                btn.textContent = "Enregistrer";

                if (res.success) {
                    showToast("success", "Profil mis à jour", "");
                    const btnHeader = document.querySelector(".profile-name");
                    if (btnHeader) btnHeader.textContent = this.prenom.value.trim() + " " + this.nom.value.trim();
                } else {
                    showToast("error", "Erreur", res.message);
                }
            });
        });
    }

    function wireAvatar() {
        const input = document.getElementById("rpAvatarInput");
        input.addEventListener("change", function () {
            if (!this.files[0]) return;

            const fd = new FormData();
            fd.append("action", "upload_avatar");
            fd.append("avatar", this.files[0]);

            postAction(fd, true).then((res) => {
                if (!res.success) { showToast("error", "Erreur", res.message); return; }
                document.getElementById("rpAvatarPreview").src = res.photo;
                showToast("success", "Photo mise à jour", "");
            });
        });
    }

    window.initProfilPage = function () { loadProfile(); };
    window.initProfilPage();

})();