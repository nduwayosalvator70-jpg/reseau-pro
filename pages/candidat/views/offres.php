<?php

declare(strict_types=1);

require_once __DIR__ . "/../../../config/config.php";
require_once __DIR__ . "/../../../config/check_auth.php";

$user = checkAuth(['candidat']);

$baseUrl = defined('BASE_URL')
    ? BASE_URL
    : '/reseau/';

$actionUrl =
    $baseUrl
    . 'pages/candidat/actions/offres.php';

?>

<div
    id="offresPage"
    class="of-page"
    data-action-url="<?= htmlspecialchars($actionUrl, ENT_QUOTES, 'UTF-8') ?>"
>

<!-- ============================================================
     EN-TÊTE
============================================================= -->

<section class="of-hero">

    <div class="of-hero-text">

        <span class="of-hero-eyebrow">
            <i class="fas fa-briefcase"></i>
            Opportunités professionnelles
        </span>

        <h1>
            Trouvez votre prochaine
            <span>opportunité</span>
        </h1>

        <p>
            Découvrez les offres d'emploi qui correspondent
            à votre profil, vos compétences et vos objectifs
            professionnels.
        </p>

    </div>

</section>


<!-- ============================================================
     STATISTIQUES
============================================================= -->

<section class="of-stats">

    <div class="of-stat-card">
        <div class="of-stat-icon"><i class="fas fa-briefcase"></i></div>
        <div class="of-stat-body">
            <span id="statDisponibles" class="of-stat-value">0</span>
            <span class="of-stat-label">Offres disponibles</span>
        </div>
    </div>

    <div class="of-stat-card">
        <div class="of-stat-icon"><i class="fas fa-bolt"></i></div>
        <div class="of-stat-body">
            <span id="statNouvelles" class="of-stat-value">0</span>
            <span class="of-stat-label">Nouvelles cette semaine</span>
        </div>
    </div>

    <div class="of-stat-card">
        <div class="of-stat-icon"><i class="fas fa-file-alt"></i></div>
        <div class="of-stat-body">
            <span id="statCandidatures" class="of-stat-value">0</span>
            <span class="of-stat-label">Mes candidatures</span>
        </div>
    </div>

    <div class="of-stat-card">
        <div class="of-stat-icon"><i class="fas fa-bookmark"></i></div>
        <div class="of-stat-body">
            <span id="statSauvegardees" class="of-stat-value">0</span>
            <span class="of-stat-label">Offres sauvegardées</span>
        </div>
    </div>

</section>


<!-- ============================================================
     BARRE D'OUTILS
============================================================= -->

<section class="of-toolbar">

    <div class="of-search">

        <i class="fas fa-search"></i>

        <input
            type="search"
            id="ofSearchInput"
            name="q"
            placeholder="Rechercher un métier, une compétence, une entreprise..."
            autocomplete="off"
        >

        <button
            type="button"
            id="ofSearchClear"
            class="of-search-clear"
            aria-label="Effacer la recherche"
        >
            <i class="fas fa-times"></i>
        </button>

    </div>

    <button
        type="button"
        id="ofFiltersBtn"
        class="of-toolbar-btn"
    >
        <i class="fas fa-sliders-h"></i>
        <span>Filtres</span>
        <span id="ofFilterCount" class="of-filter-badge">0</span>
    </button>

    <select id="ofSortSelect" class="of-sort" aria-label="Trier les offres">
        <option value="pertinence">Pertinence</option>
        <option value="date">Plus récentes</option>
        <option value="limite">Date limite</option>
    </select>

</section>

<div class="of-results-bar">
    <span id="ofResultCount">Recherche en cours...</span>
</div>


<!-- ============================================================
     CONTENU PRINCIPAL
============================================================= -->

<section id="ofMain" class="of-main">

    <div class="of-list-panel">
        <div id="ofOffersList" class="of-offers-list"></div>
    </div>

    <aside class="of-detail-panel">

        <div id="ofDetailEmpty" class="of-detail-empty">

            <div class="of-detail-empty-icon">
                <i class="fas fa-briefcase"></i>
            </div>

            <h3>Sélectionnez une offre</h3>

            <p>
                Cliquez sur une offre pour consulter
                tous ses détails et les postes disponibles.
            </p>

        </div>

        <div id="ofDetailContent" class="of-detail-content" style="display:none;"></div>

    </aside>

</section>


<!-- ============================================================
     TIROIR DES FILTRES
============================================================= -->

<div id="ofFiltersOverlay" class="of-filters-overlay">

    <aside class="of-filters-drawer">

        <div class="of-filters-header">

            <div>
                <span class="of-filters-title">
                    <i class="fas fa-sliders-h"></i>
                    Filtres
                </span>
                <span class="of-filters-subtitle">Affinez votre recherche</span>
            </div>

            <button
                type="button"
                id="ofFiltersCloseBtn"
                class="of-filters-close"
                aria-label="Fermer les filtres"
            >
                <i class="fas fa-times"></i>
            </button>

        </div>

        <div class="of-filters-body">

            <div class="of-filter-group">
                <label for="filterProvince">Province</label>
                <input type="text" id="filterProvince" placeholder="Ex. Bujumbura">
            </div>

            <div class="of-filter-group">
                <label for="filterCommune">Commune</label>
                <input type="text" id="filterCommune" placeholder="Ex. Mukaza">
            </div>

            <div class="of-filter-group">
                <label for="filterEntreprise">Entreprise</label>
                <input type="text" id="filterEntreprise" placeholder="Nom de l'entreprise">
            </div>

            <div class="of-filter-group">
                <label for="filterSecteur">Secteur d'activité</label>
                <input type="text" id="filterSecteur" placeholder="Ex. Informatique">
            </div>

            <div class="of-filter-group">
                <label for="filterTypeContrat">Type de contrat</label>
                <select id="filterTypeContrat">
                    <option value="">Tous les contrats</option>
                    <option value="cdi">CDI</option>
                    <option value="cdd">CDD</option>
                    <option value="stage">Stage</option>
                    <option value="freelance">Freelance</option>
                    <option value="temps_partiel">Temps partiel</option>
                </select>
            </div>

            <div class="of-filter-group">
                <label for="filterNiveau">Niveau d'expérience</label>
                <select id="filterNiveau">
                    <option value="">Tous les niveaux</option>
                    <option value="debutant">Débutant</option>
                    <option value="junior">Junior</option>
                    <option value="intermediaire">Intermédiaire</option>
                    <option value="senior">Senior</option>
                    <option value="expert">Expert</option>
                </select>
            </div>

            <label class="of-filter-check">
                <input type="checkbox" id="filterTeletravail" value="1">
                <span class="of-checkbox"></span>
                <span>Offres avec télétravail</span>
            </label>

        </div>

        <div class="of-filters-footer">
            <button type="button" id="ofFiltersResetBtn" class="of-btn-light">Réinitialiser</button>
            <button type="button" id="ofFiltersApplyBtn" class="of-btn-primary">
                <i class="fas fa-check"></i>
                Appliquer
            </button>
        </div>

    </aside>

</div>


<!-- ============================================================
     MODALE CANDIDATURE
============================================================= -->

<div id="ofApplyModal" class="of-modal" aria-hidden="true">

    <div class="of-modal-dialog of-modal-dialog-large">

        <div class="of-modal-header">

            <div>
                <span class="of-modal-kicker">Candidature</span>
                <h2 id="ofApplyModalTitle">Postuler à cette offre</h2>
            </div>

            <button type="button" class="of-modal-close of-closeModal" aria-label="Fermer">
                <i class="fas fa-times"></i>
            </button>

        </div>

        <div class="of-progress">

            <div class="of-progress-step active" data-step="1">
                <span>1</span>
                <small>Documents</small>
            </div>

            <div class="of-progress-line"></div>

            <div class="of-progress-step" data-step="2">
                <span>2</span>
                <small>Motivation</small>
            </div>

            <div class="of-progress-line"></div>

            <div class="of-progress-step" data-step="3">
                <span>3</span>
                <small>Confirmation</small>
            </div>

        </div>

        <div id="ofApplyModalBody" class="of-modal-body">
            <!-- Le JS injecte les étapes ici -->
        </div>

    </div>

</div>


<!-- ============================================================
     MODALE PARTAGE
============================================================= -->

<div id="ofShareModal" class="of-modal" aria-hidden="true">

    <div class="of-modal-dialog of-modal-dialog-small">

        <div class="of-modal-header">

            <div>
                <span class="of-modal-kicker">Partager</span>
                <h2>Partager cette offre</h2>
            </div>

            <button type="button" class="of-modal-close of-closeModal" aria-label="Fermer">
                <i class="fas fa-times"></i>
            </button>

        </div>

        <div class="of-modal-body">

            <div class="of-share-content">

                <div class="of-share-icon">
                    <i class="fas fa-share-alt"></i>
                </div>

                <p>
                    Partagez cette opportunité avec
                    une personne qui pourrait être intéressée.
                </p>

                <div class="of-share-actions">

                    <button type="button" id="ofCopyLinkBtn" class="of-share-action">
                        <i class="fas fa-link"></i>
                        Copier le lien
                    </button>

                    <button type="button" id="ofShareMessageBtn" class="of-share-action">
                        <i class="fas fa-comment"></i>
                        Partager par message
                    </button>

                </div>

            </div>

        </div>

    </div>

</div>


<!-- ============================================================
     MODALE SIGNALEMENT
============================================================= -->

<div id="ofReportModal" class="of-modal" aria-hidden="true">

    <div class="of-modal-dialog of-modal-dialog-small">

        <div class="of-modal-header">

            <div>
                <span class="of-modal-kicker">Signalement</span>
                <h2>Signaler cette offre</h2>
            </div>

            <button type="button" class="of-modal-close of-closeModal" aria-label="Fermer">
                <i class="fas fa-times"></i>
            </button>

        </div>

        <div class="of-modal-body">

            <p class="of-report-intro">
                Pourquoi souhaitez-vous signaler cette offre ?
            </p>

            <div class="of-report-options">

                <label class="of-report-option">
                    <input type="radio" name="motif" value="Offre frauduleuse ou trompeuse">
                    <span class="of-radio"></span>
                    <span>Offre frauduleuse ou trompeuse</span>
                </label>

                <label class="of-report-option">
                    <input type="radio" name="motif" value="Poste déjà pourvu">
                    <span class="of-radio"></span>
                    <span>Poste déjà pourvu</span>
                </label>

                <label class="of-report-option">
                    <input type="radio" name="motif" value="Informations incorrectes">
                    <span class="of-radio"></span>
                    <span>Informations incorrectes</span>
                </label>

                <label class="of-report-option">
                    <input type="radio" name="motif" value="Contenu inapproprié">
                    <span class="of-radio"></span>
                    <span>Contenu inapproprié</span>
                </label>

                <label class="of-report-option">
                    <input type="radio" name="motif" value="Autre raison">
                    <span class="of-radio"></span>
                    <span>Autre raison</span>
                </label>

            </div>

            <div class="of-modal-footer">
                <button type="button" class="of-btn-light of-closeModal">Annuler</button>
                <button type="button" id="ofReportConfirmBtn" class="of-btn-danger">
                    <i class="fas fa-flag"></i>
                    Signaler
                </button>
            </div>

        </div>

    </div>

</div>


<!-- ============================================================
     TOASTS
============================================================= -->

<div id="ofToastContainer" class="of-toast-container" aria-live="polite"></div>


</div>
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/candidat/offres.css">
<script src="<?= BASE_URL ?>assets/js/candidat/offres.js"></script>