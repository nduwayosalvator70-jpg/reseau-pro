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
| pages/recruteur/actions/preselectionnes.php
|--------------------------------------------------------------------------
*/

$user = checkAuth(['recruteur']);

?>

<link
    rel="stylesheet"
    href="<?= BASE_URL ?>assets/css/recruteur/preselectionnes.css"
>

<div
    class="pcr-page"
    id="preselectionnesRecruteurPage"

    data-action-url="<?= BASE_URL ?>pages/recruteur/actions/preselectionnes.php"
>

    <!-- ================================================================
         EN-TÊTE
    ================================================================= -->

    <div class="pcr-header">

        <div class="pcr-header-content">

            <h1>Candidats présélectionnés</h1>

            <p>
                Retrouvez et gérez les candidats retenus à l'étape de présélection.
            </p>

        </div>

        <button
            type="button"
            class="pcr-btn pcr-btn-primary"
            id="pcrExportAll"
        >
            <i class="fa-solid fa-file-excel"></i>
            Exporter tous les candidats
        </button>

    </div>


    <!-- ================================================================
         STATISTIQUES
    ================================================================= -->

    <section class="pcr-stats" aria-label="Statistiques">

        <div class="pcr-stat">
            <span class="pcr-stat-value" id="pcrStatCandidats">0</span>
            <span class="pcr-stat-label">Candidats</span>
        </div>

        <div class="pcr-stat">
            <span class="pcr-stat-value" id="pcrStatOffres">0</span>
            <span class="pcr-stat-label">Offres</span>
        </div>

        <div class="pcr-stat">
            <span class="pcr-stat-value" id="pcrStatPostes">0</span>
            <span class="pcr-stat-label">Postes</span>
        </div>

    </section>


    <!-- ================================================================
         BARRE D'OUTILS
    ================================================================= -->

    <div class="pcr-toolbar">

        <div class="pcr-search-bar">

            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>

            <input
                type="search"
                id="pcrSearchInput"
                placeholder="Rechercher un candidat, une offre, un poste..."
                autocomplete="off"
            >

            <button
                type="button"
                class="pcr-search-clear"
                id="pcrSearchClear"
                aria-label="Effacer la recherche"
                style="display:none;"
            >
                <i class="fa-solid fa-xmark"></i>
            </button>

        </div>

        <select id="pcrOffreFilter" class="pcr-select" aria-label="Filtrer par offre">
            <option value="">Toutes les offres</option>
        </select>

        <select id="pcrPosteFilter" class="pcr-select" aria-label="Filtrer par poste">
            <option value="">Tous les postes</option>
        </select>

    </div>


    <!-- ================================================================
         BARRE DE SÉLECTION (masquée par défaut)
    ================================================================= -->

    <div class="pcr-selection-bar" id="pcrSelectionBar" style="display:none;">

        <label class="pcr-checkbox">
            <input type="checkbox" id="pcrSelectAll">
            <span id="pcrSelectionCount">0 sélectionné(s)</span>
        </label>

        <button type="button" class="pcr-btn pcr-btn-secondary" id="pcrExportSelection">
            <i class="fa-solid fa-file-excel"></i>
            Exporter la sélection
        </button>

    </div>


    <!-- ================================================================
         CONTENU PRINCIPAL
    ================================================================= -->

    <div class="pcr-content" id="pcrContent" aria-live="polite">

        <div class="pcr-loading-box">
            <div class="pcr-spinner"></div>
            <p>Chargement...</p>
        </div>

    </div>


    <!-- ================================================================
         TOASTS
    ================================================================= -->

    <div
        class="pcr-toast-container"
        id="pcrToastContainer"
        aria-live="polite"
        aria-atomic="true"
    ></div>

</div>