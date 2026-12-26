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

<link
    rel="stylesheet"
    href="<?= BASE_URL ?>assets/css/recruteur/candidatures.css"
>

<div
    class="cr-page"
    id="candidaturesRecruteurPage"

    data-action-url="<?= BASE_URL ?>pages/recruteur/actions/candidatures.php"

    data-messages-url="<?= BASE_URL ?>pages/recruteur/views/messages.php"
>

    <!-- ================================================================
         EN-TÊTE
    ================================================================= -->

    <div class="cr-header">

        <div class="cr-header-content">

            <h1>Candidatures</h1>

            <p>
                Suivez et gérez les candidatures reçues pour vos offres.
            </p>

        </div>

    </div>


    <!-- ================================================================
         STATISTIQUES
    ================================================================= -->

    <section
        class="cr-stats"
        id="crStats"
        aria-label="Statistiques des candidatures"
    >

        <!-- Toutes -->

        <button
            type="button"
            class="cr-stat"
            data-filter=""
        >

            <span
                class="cr-stat-value"
                id="crStatToutes"
            >
                0
            </span>

            <span class="cr-stat-label">
                Toutes
            </span>

        </button>


        <!-- Nouvelles -->

        <button
            type="button"
            class="cr-stat"
            data-filter="en_attente"
        >

            <span
                class="cr-stat-value"
                id="crStatNouvelles"
            >
                0
            </span>

            <span class="cr-stat-label">
                Nouvelles
            </span>

        </button>


        <!-- En cours -->

        <button
            type="button"
            class="cr-stat"
            data-filter="__en_cours__"
        >

            <span
                class="cr-stat-value"
                id="crStatEnCours"
            >
                0
            </span>

            <span class="cr-stat-label">
                En cours
            </span>

        </button>


        <!-- Acceptées -->

        <button
            type="button"
            class="cr-stat"
            data-filter="acceptee"
        >

            <span
                class="cr-stat-value"
                id="crStatAcceptees"
            >
                0
            </span>

            <span class="cr-stat-label">
                Acceptées
            </span>

        </button>


        <!-- Refusées -->

        <button
            type="button"
            class="cr-stat"
            data-filter="refusee"
        >

            <span
                class="cr-stat-value"
                id="crStatRejetees"
            >
                0
            </span>

            <span class="cr-stat-label">
                Rejetées
            </span>

        </button>

    </section>


    <!-- ================================================================
         BARRE DE RECHERCHE / FILTRES
    ================================================================= -->

    <div class="cr-toolbar">

        <!-- Recherche -->

        <div class="cr-search-bar">

            <i
                class="fa-solid fa-magnifying-glass"
                aria-hidden="true"
            ></i>

            <input
                type="search"
                id="crSearchInput"
                placeholder="Rechercher un candidat, une offre..."
                autocomplete="off"
            >

            <button
                type="button"
                class="cr-search-clear"
                id="crSearchClear"
                aria-label="Effacer la recherche"
                style="display:none;"
            >
                <i
                    class="fa-solid fa-xmark"
                    aria-hidden="true"
                ></i>
            </button>

        </div>


        <!-- Filtre statut -->

        <select
            id="crStatutFilter"
            class="cr-select"
            aria-label="Filtrer par statut"
        >

            <option value="">
                Tous les statuts
            </option>

        </select>


        <!-- Filtre offre -->

        <select
            id="crOffreFilter"
            class="cr-select"
            aria-label="Filtrer par offre"
        >

            <option value="">
                Toutes les offres
            </option>

        </select>

    </div>


    <!-- ================================================================
         BANDEAU FILTRE ACTIF
    ================================================================= -->

    <div
        class="cr-filter-banner"
        id="crFilterBanner"
        hidden
    >

        <span class="cr-filter-icon">
            <i class="fa-solid fa-filter"></i>
        </span>

        <span class="cr-filter-text">
            <span class="cr-filter-prefix">
                Filtré par
            </span>

            <strong id="crFilterLabel"></strong>
        </span>

        <button
            type="button"
            class="cr-filter-clear"
            id="crFilterClear"
            aria-label="Retirer le filtre"
        >
            <i class="fa-solid fa-xmark"></i>
            Retirer le filtre
        </button>

    </div>


    <!-- ================================================================
         CONTENU PRINCIPAL
    ================================================================= -->

    <div
        class="cr-main"
        id="crMain"
    >


        <!-- ============================================================
             COLONNE LISTE
        ============================================================= -->

        <div class="cr-col-list">

            <div class="cr-list-header">

                <div class="cr-list-title">

                    <span>
                        Candidatures
                    </span>

                    <span
                        class="cr-list-count"
                        id="crListCount"
                    >
                        0
                    </span>

                </div>

            </div>


            <div
                class="cr-list"
                id="crList"
                aria-live="polite"
            >

                <!-- Skeleton initial -->

                <div class="cr-skeleton-row">

                    <div class="cr-skeleton-avatar"></div>

                    <div class="cr-skeleton-lines">

                        <span></span>
                        <span></span>
                        <span></span>

                    </div>

                </div>


                <div class="cr-skeleton-row">

                    <div class="cr-skeleton-avatar"></div>

                    <div class="cr-skeleton-lines">

                        <span></span>
                        <span></span>
                        <span></span>

                    </div>

                </div>

            </div>

        </div>


        <!-- ============================================================
             COLONNE DÉTAIL
        ============================================================= -->



    </div>


    <!-- ================================================================
         TOASTS
    ================================================================= -->

    <div
        class="cr-toast-container"
        id="crToastContainer"
        aria-live="polite"
        aria-atomic="true"
    ></div>


    <!-- ================================================================
         OVERLAY MOBILE
    ================================================================= -->


</div>