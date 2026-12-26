/* =========================================================
   ACCUEIL ADMIN
   ========================================================= */

(function () {

    "use strict";


    function initAccueilAdmin() {

        /*
         * Les boutons possédant déjà data-route sont pris
         * en charge par admindashboard.js.
         *
         * On ne recrée donc pas ici un système complet
         * de navigation.
         */


        /*
         * Cartes statistiques cliquables
         *
         * Certaines cartes utilisent role="button".
         * On permet donc la navigation avec Entrée/Espace.
         */

        document
            .querySelectorAll(
                ".admin-stat-card[data-route]"
            )
            .forEach(function (card) {

                card.addEventListener(
                    "keydown",
                    function (event) {

                        if (
                            event.key === "Enter" ||
                            event.key === " "
                        ) {

                            event.preventDefault();

                            const route =
                                card.dataset.route;

                            if (
                                route &&
                                typeof window.loadPage === "function"
                            ) {
                                window.loadPage(route);
                            }
                        }

                    }
                );

            });

    }


    /*
     * Cette fonction sera appelée par
     * admindashboard.js après chargement dynamique.
     */

    window.initAccueilAdminPage =
        initAccueilAdmin;


})();