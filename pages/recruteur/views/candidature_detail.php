<?php

declare(strict_types=1);

require_once __DIR__ . "/../../../config/config.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../config/check_auth.php";

$user = checkAuth(['recruteur']);

$idCandidature = filter_input(
    INPUT_GET,
    'id_candidature',
    FILTER_VALIDATE_INT
);

if (!$idCandidature || $idCandidature <= 0) {
    ?>

    <div class="cr-detail-error">
        <div class="cr-detail-error-icon">!</div>

        <h2>Candidature introuvable</h2>

        <p>
            L'identifiant de la candidature est invalide
            ou manquant.
        </p>

        <button
            type="button"
            class="cr-detail-back"
            id="crBackToCandidatures"
        >
            ← Retour aux candidatures
        </button>
    </div>

    <?php
    exit;
}

$baseUrl = defined('BASE_URL') ? BASE_URL : '/reseau/';
?>

<link
    rel="stylesheet"
    href="<?= htmlspecialchars(
        $baseUrl . 'assets/css/recruteur/candidature_detail.css',
        ENT_QUOTES,
        'UTF-8'
    ) ?>"
>

<div
    class="cr-detail-page"
    id="candidatureDetailPage"

    data-candidature-id="<?= (int) $idCandidature ?>"

    data-action-url="<?= htmlspecialchars(
        $baseUrl . 'pages/recruteur/actions/candidatures.php',
        ENT_QUOTES,
        'UTF-8'
    ) ?>"

    data-documents-action-url="<?= htmlspecialchars(
        $baseUrl . 'pages/recruteur/actions/document_candidature.php',
        ENT_QUOTES,
        'UTF-8'
    ) ?>"

    data-messages-url="<?= htmlspecialchars(
        $baseUrl . 'pages/recruteur/views/messages.php',
        ENT_QUOTES,
        'UTF-8'
    ) ?>"
>

    <!--
    |--------------------------------------------------------------------------
    | En-tête
    |--------------------------------------------------------------------------
    -->

    <div class="cr-detail-topbar">

        <button
            type="button"
            class="cr-detail-back"
            id="crBackToCandidatures"
        >
            <span class="cr-back-icon">←</span>
            <span>Retour aux candidatures</span>
        </button>

        <div class="cr-detail-page-title">
            <span class="cr-detail-page-title-icon">👤</span>
            <div>
                <h1>Détail de la candidature</h1>
                <p>Consultation du profil du candidat</p>
            </div>
        </div>

    </div>


    <!--
    |--------------------------------------------------------------------------
    | Zone principale
    |--------------------------------------------------------------------------
    -->

    <!-- Skeleton loader -->
    <div
        class="cr-detail-skeleton"
        id="crDetailLoading"
    >
        <div class="cr-skel-header">
            <div class="cr-skel cr-skel-avatar"></div>
            <div class="cr-skel-lines">
                <div class="cr-skel cr-skel-line lg"></div>
                <div class="cr-skel cr-skel-line md"></div>
                <div class="cr-skel cr-skel-line sm"></div>
            </div>
        </div>

        <div class="cr-skel-grid">
            <div class="cr-skel-card">
                <div class="cr-skel cr-skel-line md"></div>
                <div class="cr-skel cr-skel-block"></div>
                <div class="cr-skel cr-skel-block"></div>
            </div>
            <div class="cr-skel-card">
                <div class="cr-skel cr-skel-line md"></div>
                <div class="cr-skel cr-skel-block"></div>
                <div class="cr-skel cr-skel-block"></div>
            </div>
        </div>
    </div>


    <div
        class="cr-detail-error"
        id="crDetailError"
        style="display:none;"
    >
        <div class="cr-detail-error-icon">!</div>

        <h2>Impossible de charger la candidature</h2>

        <p id="crDetailErrorMessage">Une erreur est survenue.</p>

        <button
            type="button"
            class="cr-detail-back"
            id="crDetailRetry"
        >
            Réessayer
        </button>
    </div>


    <div
        class="cr-detail-content"
        id="crDetailContent"
        style="display:none;"
    ></div>


    <!--
    |--------------------------------------------------------------------------
    | Modale aperçu document
    |--------------------------------------------------------------------------
    -->

    <div
        class="cr-modal"
        id="crDocModal"
        style="display:none;"
        role="dialog"
        aria-modal="true"
        aria-label="Aperçu du document"
    >
        <div
            class="cr-modal-backdrop"
            data-close-modal
        ></div>

        <div class="cr-modal-content">
            <button
                type="button"
                class="cr-modal-close"
                data-close-modal
                aria-label="Fermer l'aperçu"
            >
                ✕
            </button>

            <iframe
                id="crDocFrame"
                src=""
                title="Aperçu du document"
            ></iframe>
        </div>
    </div>


    <!--
    |--------------------------------------------------------------------------
    | Toasts
    |--------------------------------------------------------------------------
    -->

    <div
        class="crd-toast-container"
        id="crdToastContainer"
        aria-live="polite"
        aria-atomic="true"
    ></div>

</div>