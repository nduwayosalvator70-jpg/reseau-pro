(function () {
    "use strict";

    const BASE = window.BASE_URL || "/";
    const PROFIL_URL = BASE + "pages/candidat/views/profil.php";

    /* ================================================================
       NAVIGATION VERS LE PROFIL (utilisable depuis tout le projet)
       ================================================================ */

    window.openProfilePage = function (idUtilisateur) {
        const mainContent = document.getElementById("mainContent");
        if (!mainContent) return;

        mainContent.innerHTML = `
            <div class="loading-box">
                <div class="spinner"></div>
                <p>Chargement du profil...</p>
            </div>
        `;

        fetch(`${PROFIL_URL}?id=${encodeURIComponent(idUtilisateur)}`, {
            method: "GET",
            credentials: "same-origin",
            headers: { "X-Requested-With": "XMLHttpRequest" },
        })
            .then((r) => {
                if (!r.ok) throw new Error("HTTP " + r.status);
                return r.text();
            })
            .then((html) => {
                mainContent.innerHTML = "";
                const fragment = document.createRange().createContextualFragment(html);
                mainContent.appendChild(fragment);

                history.pushState({ route: "profil", id: idUtilisateur }, "", `#profil/${idUtilisateur}`);

                initProfilPageBindings();
            })
            .catch(() => {
                mainContent.innerHTML = `<div class="loading-box"><p>Impossible de charger ce profil.</p></div>`;
            });
    };

    /* ================================================================
       INITIALISATION DES INTERACTIONS DE LA PAGE PROFIL
       ================================================================ */

    function initProfilPageBindings() {
        const page = document.getElementById("profilPage");
        if (!page) return;

        const idCible = parseInt(page.dataset.idCible, 10);
        const estMoi = page.dataset.estMoi === "1";
        const statutConnexion = page.dataset.statutConnexion;
        const idConnexion = page.dataset.idConnexion;
        const connexionsUrl = page.dataset.connexionsUrl;
        const messagesUrl = page.dataset.messagesUrl;

        const backBtn = document.getElementById("pfBackBtn");
        if (backBtn) {
            backBtn.addEventListener("click", () => {
                history.back();
            });
        }

        renderHeroActions(page, idCible, estMoi, statutConnexion, idConnexion, connexionsUrl, messagesUrl);
    }

    function renderHeroActions(page, idCible, estMoi, statutConnexion, idConnexion, connexionsUrl, messagesUrl) {
        const container = document.getElementById("pfHeroActions");
        if (!container) return;

        if (estMoi) {
            container.innerHTML = `
                <button type="button" class="pf-btn-primary" id="pfEditProfileBtn">
                    <i class="fa-solid fa-user-pen"></i> Modifier mon profil
                </button>
            `;
            document.getElementById("pfEditProfileBtn").addEventListener("click", () => {
                if (typeof window.loadPage === "function") window.loadPage("profil"); // route interne existante (me.php)
            });
            return;
        }

        let actionsHtml = "";

        if (statutConnexion === "acceptee") {
            actionsHtml = `
                <button type="button" class="pf-btn-primary" id="pfMessageBtn">
                    <i class="fa-regular fa-paper-plane"></i> Message
                </button>
                <span class="pf-connected-badge"><i class="fa-solid fa-check"></i> Connecté</span>
            `;
        } else if (statutConnexion === "en_attente_envoyee") {
            actionsHtml = `
                <button type="button" class="pf-btn-sent" disabled>
                    <i class="fa-solid fa-check"></i> Demande envoyée
                </button>
            `;
        } else if (statutConnexion === "en_attente_recue") {
            actionsHtml = `
                <button type="button" class="pf-btn-primary" id="pfAcceptBtn">Accepter la demande</button>
            `;
        } else {
            actionsHtml = `
                <button type="button" class="pf-btn-primary" id="pfAddBtn">
                    <i class="fa-solid fa-user-plus"></i> Ajouter
                </button>
            `;
        }

        container.innerHTML = actionsHtml;

        const addBtn = document.getElementById("pfAddBtn");
        if (addBtn) {
            addBtn.addEventListener("click", () => {
                addBtn.disabled = true;
                postToConnexions(connexionsUrl, { action: "send_request", id_utilisateur: idCible })
                    .then((res) => {
                        if (res.success) {
                            container.innerHTML = `
                                <button type="button" class="pf-btn-sent" disabled>
                                    <i class="fa-solid fa-check"></i> Demande envoyée
                                </button>
                            `;
                        } else {
                            addBtn.disabled = false;
                        }
                    });
            });
        }

        const acceptBtn = document.getElementById("pfAcceptBtn");
        if (acceptBtn) {
            acceptBtn.addEventListener("click", () => {
                acceptBtn.disabled = true;
                postToConnexions(connexionsUrl, { action: "accept_request", id_connexion: idConnexion })
                    .then((res) => {
                        if (res.success) {
                            container.innerHTML = `
                                <button type="button" class="pf-btn-primary" id="pfMessageBtn">
                                    <i class="fa-regular fa-paper-plane"></i> Message
                                </button>
                                <span class="pf-connected-badge"><i class="fa-solid fa-check"></i> Connecté</span>
                            `;
                            wireMessageBtn(idCible, messagesUrl);
                        } else {
                            acceptBtn.disabled = false;
                        }
                    });
            });
        }

        wireMessageBtn(idCible, messagesUrl);
    }

    function wireMessageBtn(idCible, messagesUrl) {
        const btn = document.getElementById("pfMessageBtn");
        if (!btn) return;

        btn.addEventListener("click", () => {
            const formData = new FormData();
            formData.append("action", "start_conversation");
            formData.append("id_utilisateur", idCible);

            fetch(messagesUrl, {
                method: "POST",
                headers: { "X-Requested-With": "XMLHttpRequest" },
                body: formData,
            })
                .then((r) => r.json())
                .then((res) => {
                    if (res.success && typeof window.msgOpenConversation === "function") {
                        window.msgOpenConversation(res.id_conversation);
                    }
                });
        });
    }

    function postToConnexions(url, payload) {
        const formData = new FormData();
        Object.keys(payload).forEach((key) => formData.append(key, payload[key]));
        return fetch(url, {
            method: "POST",
            headers: { "X-Requested-With": "XMLHttpRequest" },
            body: formData,
        }).then((r) => r.json());
    }

    // Si la page profil.php est déjà présente au chargement (retour navigateur), on l'initialise.
    document.addEventListener("DOMContentLoaded", initProfilPageBindings);
    if (document.readyState !== "loading") {
        initProfilPageBindings();
    }

})();