<?php

declare(strict_types=1);

require_once __DIR__ . "/../../../config/config.php";
require_once __DIR__ . "/../../../config/check_auth.php";

/*
|--------------------------------------------------------------------------
| Vérification d'accès
|--------------------------------------------------------------------------
|
| La logique métier / SQL se trouve dans :
| pages/recruteur/actions/candidatures.php
|
*/

$user = checkAuth(['recruteur']);

?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/recruteur/accueil.css">

<div
    class="rh-page"
    id="recruteurAccueilPage"
    data-action-url="<?= BASE_URL ?>pages/recruteur/actions/accueil.php"
>

    <!-- =========================================================
         INTRODUCTION
    ========================================================== -->
    <section class="rh-intro" id="recruteurAccueilIntro">
        <div class="rh-intro-content">

            <div class="rh-intro-text">
                <h1 id="rhIntroGreeting">
                    Bonjour 👋
                </h1>

                <p id="rhIntroMessage">
                    Bienvenue sur votre espace recruteur.
                </p>
            </div>

            <div class="rh-intro-action">
                <button
                    type="button"
                    class="rh-btn rh-btn-primary"
                    id="btnPublierOffre"
                >
                    <span class="rh-btn-icon">＋</span>
                    Publier une offre
                </button>
            </div>

        </div>
    </section>


    <!-- =========================================================
         CONTENU PRINCIPAL
    ========================================================== -->
    <div class="rh-layout">

        <!-- =====================================================
             COLONNE PRINCIPALE : FIL
        ====================================================== -->
        <main class="rh-main">

            <div class="rh-section-header">
                <div>
                    <h2>Actualités</h2>
                    <p>Découvrez les profils, publications et activités récentes.</p>
                </div>
            </div>

            <div
                class="rh-feed"
                id="recruteurFeed"
            >
                <!-- Le contenu sera chargé par JavaScript -->
                <div class="rh-loading" id="rhFeedLoading">
                    <div class="rh-spinner"></div>
                    <span>Chargement...</span>
                </div>
            </div>

            <div
                class="rh-feed-loader"
                id="rhFeedLoader"
                hidden
            >
                <div class="rh-spinner"></div>
                <span>Chargement...</span>
            </div>

            <div
                class="rh-feed-end"
                id="rhFeedEnd"
                hidden
            >
                <span>Vous avez atteint la fin du fil.</span>
            </div>

        </main>


        <!-- =====================================================
             SIDEBAR
        ====================================================== -->
        <aside class="rh-sidebar" id="recruteurSidebar">

            <!-- À FAIRE -->
            <section class="rh-sidebar-card">

                <div class="rh-sidebar-title">
                    <h3>À faire</h3>
                </div>

                <div
                    class="rh-sidebar-content"
                    id="rhTodoContent"
                >
                    <div class="rh-sidebar-loading">
                        <div class="rh-spinner"></div>
                    </div>
                </div>

            </section>


            <!-- ACTIVITÉ RÉCENTE -->
            <section class="rh-sidebar-card">

                <div class="rh-sidebar-title">
                    <h3>Activité récente</h3>
                </div>

                <div
                    class="rh-sidebar-content"
                    id="rhActivityContent"
                >
                    <div class="rh-sidebar-loading">
                        <div class="rh-spinner"></div>
                    </div>
                </div>

            </section>


            <!-- MON ENTREPRISE -->
            <section class="rh-sidebar-card">

                <div class="rh-sidebar-title">
                    <h3>Mon entreprise</h3>
                </div>

                <div
                    class="rh-sidebar-content"
                    id="rhCompanyContent"
                >
                    <div class="rh-sidebar-loading">
                        <div class="rh-spinner"></div>
                    </div>
                </div>

            </section>


            <!-- CONSEIL -->
            <section class="rh-sidebar-card rh-sidebar-advice">

                <div class="rh-sidebar-title">
                    <h3>💡 Conseil</h3>
                </div>

                <div
                    class="rh-sidebar-content"
                    id="rhAdviceContent"
                >
                    <p>
                        Complétez votre profil entreprise et publiez des offres
                        précises pour attirer de meilleurs candidats.
                    </p>
                </div>

            </section>

        </aside>

    </div>

</div>


<script src="<?= BASE_URL ?>assets/js/recruteur/accueil.js"></script>