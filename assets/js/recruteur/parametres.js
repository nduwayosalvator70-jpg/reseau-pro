(function () {
    "use strict";

    const page = document.getElementById("recruteurParametresPage");
    if (!page) return;

    const VIEW_URL = page.dataset.viewUrl;
    const LOGOUT_URL = page.dataset.logoutUrl;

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
                catch (e) { console.error("[parametres.js] Réponse non-JSON :", text); return { success: false, message: "Erreur serveur." }; }
            })
            .catch(() => ({ success: false, message: "Erreur réseau." }));
    }

    function showToast(type, title, description) {
        const container = document.getElementById("prToastContainer");
        const icons = { success: "fa-circle-check", error: "fa-circle-exclamation" };
        const toast = document.createElement("div");
        toast.className = `pr-toast pr-toast--${type}`;
        toast.innerHTML = `<i class="fa-solid ${icons[type] || icons.success}"></i><div><strong>${escapeHtml(title)}</strong><span>${escapeHtml(description || '')}</span></div>`;
        container.appendChild(toast);
        requestAnimationFrame(() => toast.classList.add("is-open"));
        setTimeout(() => { toast.classList.remove("is-open"); setTimeout(() => toast.remove(), 250); }, 3500);
    }

    /* ================================================================
       COMPTE
       ================================================================ */

    document.getElementById("prGoProfilBtn").addEventListener("click", () => {
        if (typeof window.loadPage === "function") window.loadPage("profil");
    });

    /* ================================================================
       SÉCURITÉ — formulaire mot de passe
       ================================================================ */

    const passwordFormWrap = document.getElementById("prPasswordForm");

    document.getElementById("prTogglePasswordFormBtn").addEventListener("click", () => {
        passwordFormWrap.style.display = passwordFormWrap.style.display === "none" ? "block" : "none";
    });

    document.getElementById("prCancelPasswordBtn").addEventListener("click", () => {
        document.getElementById("prPasswordFormEl").reset();
        passwordFormWrap.style.display = "none";
    });

    document.getElementById("prPasswordFormEl").addEventListener("submit", function (e) {
        e.preventDefault();

        const nouveau = this.nouveau_mot_de_passe.value;
        const confirmation = this.confirmation.value;

        if (nouveau !== confirmation) {
            showToast("error", "Erreur", "La confirmation ne correspond pas au nouveau mot de passe.");
            return;
        }

        const btn = document.getElementById("prSubmitPasswordBtn");
        btn.disabled = true;
        btn.textContent = "Enregistrement...";

        postAction({
            action: "change_password",
            ancien_mot_de_passe: this.ancien_mot_de_passe.value,
            nouveau_mot_de_passe: nouveau,
            confirmation: confirmation,
        }).then((res) => {
            btn.disabled = false;
            btn.textContent = "Enregistrer";

            if (res.success) {
                showToast("success", "Mot de passe modifié", "");
                this.reset();
                passwordFormWrap.style.display = "none";
            } else {
                showToast("error", "Erreur", res.message);
            }
        });
    });

    /* ================================================================
       SESSION — déconnexion
       ================================================================ */

    document.getElementById("prLogoutBtn").addEventListener("click", () => {
        window.location.href = LOGOUT_URL;
    });

    window.initParametresPage = function () {
        // Rien à charger dynamiquement pour l'instant, tout est statique
    };
    window.initParametresPage();

})();