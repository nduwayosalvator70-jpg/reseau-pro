"use strict";

/*
|--------------------------------------------------------------------------
| LOGOUT — Déconnexion propre via API
|--------------------------------------------------------------------------
| Cible tous les éléments ayant :
|   - la classe  .logout-item
|   - OU          l'attribut  [data-action="logout"]
|
| Fonctionne sur les dashboards candidat / recruteur / admin.
|
| Envoie un POST à /api/auth/logout.php
| Puis redirige vers /pages/auth/login.php
|--------------------------------------------------------------------------
*/

(function () {

    document.addEventListener("DOMContentLoaded", function () {

        const logoutLinks = document.querySelectorAll(
            '.logout-item, [data-action="logout"]'
        );

        if (logoutLinks.length === 0) {
            return;
        }

        const baseUrl = window.BASE_URL
            || (window.location.origin + "/reseau/");

        const loginUrl = baseUrl + "pages/auth/login.php";
        const apiUrl   = baseUrl + "api/auth/logout.php";

        async function doLogout(event) {

            // Empêche le GET direct du href
            event.preventDefault();

            try {

                const response = await fetch(apiUrl, {
                    method: "POST",
                    credentials: "include",
                    headers: {
                        "X-Requested-With": "XMLHttpRequest",
                        "Accept": "application/json"
                    }
                });

                let data = null;

                try {
                    data = await response.json();
                } catch (parseError) {
                    // Si l'API ne renvoie pas du JSON valide,
                    // on continue quand même la redirection.
                    console.warn("Réponse logout non JSON :", parseError);
                }

                // Nettoyage local systématique
                try {
                    localStorage.removeItem("access_token");
                    localStorage.removeItem("refresh_token");
                } catch (storageError) {
                    // localStorage indisponible — on ignore
                }

                // Redirection dans tous les cas
                window.location.href = loginUrl;

            } catch (networkError) {

                console.error("Erreur logout réseau :", networkError);

                // Nettoyage local même si l'API est injoignable
                try {
                    localStorage.removeItem("access_token");
                    localStorage.removeItem("refresh_token");
                } catch (storageError) {
                    // ignore
                }

                // Redirection forcée
                window.location.href = loginUrl;
            }
        }

        logoutLinks.forEach(function (link) {
            link.addEventListener("click", doLogout);
        });

    });

})();