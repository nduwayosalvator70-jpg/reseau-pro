<?php
declare(strict_types=1);

require_once __DIR__ . "/../../../config/config.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../config/check_auth.php";

$user = checkAuth(['recruteur']);
$pdo  = Database::connect();

$baseUrl = defined('BASE_URL') ? BASE_URL : '/reseau/';

function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function getUserId(array $user): int
{
    return (int)($user['id_utilisateur'] ?? $user['id'] ?? 0);
}

$userId = getUserId($user);

/*
|--------------------------------------------------------------------------
| CSRF
|--------------------------------------------------------------------------
*/

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

/*
|--------------------------------------------------------------------------
| Entreprise du recruteur
|--------------------------------------------------------------------------
*/

$stmtEntreprise = $pdo->prepare("
    SELECT
        id_entreprise,
        id_utilisateur,
        nom,
        secteur,
        statut_verification
    FROM entreprises
    WHERE id_utilisateur = ?
    LIMIT 1
");

$stmtEntreprise->execute([$userId]);

$entreprise = $stmtEntreprise->fetch(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Compétences disponibles
|--------------------------------------------------------------------------
*/

$stmtCompetences = $pdo->query("
    SELECT
        id_competence,
        nom_competence,
        is_custom
    FROM competences
    ORDER BY nom_competence ASC
");

$competences = $stmtCompetences->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Types de documents
|--------------------------------------------------------------------------
*/

$typesDocuments = [
    'cv' => 'CV',
    'diplome' => 'Diplôme',
    'certificat_travail' => 'Certificat de travail',
    'attestation_stage' => 'Attestation de stage',
    'lettre_recommandation' => 'Lettre de recommandation',
    'carte_identite' => 'Carte d’identité',
    'autre' => 'Autre'
];

/*
|--------------------------------------------------------------------------
| Données JSON destinées au JavaScript
|--------------------------------------------------------------------------
*/

$competencesJson = json_encode(
    $competences,
    JSON_UNESCAPED_UNICODE |
    JSON_UNESCAPED_SLASHES |
    JSON_HEX_TAG |
    JSON_HEX_APOS |
    JSON_HEX_AMP |
    JSON_HEX_QUOT
);

if ($competencesJson === false) {
    $competencesJson = '[]';
}

$documentsJson = json_encode(
    $typesDocuments,
    JSON_UNESCAPED_UNICODE |
    JSON_UNESCAPED_SLASHES |
    JSON_HEX_TAG |
    JSON_HEX_APOS |
    JSON_HEX_AMP |
    JSON_HEX_QUOT
);

if ($documentsJson === false) {
    $documentsJson = '{}';
}
?>

<div
    class="publier-offre-page"
    id="publierOffrePage"
    data-csrf-token="<?= e($csrfToken) ?>"
    data-action-url="<?= e($baseUrl . 'pages/recruteur/actions/publier_offre.php') ?>"
    data-competences='<?= $competencesJson ?>'
    data-documents='<?= $documentsJson ?>'
>

    <!-- ================================================================
         HEADER
    ================================================================= -->

    <header class="publier-offre-header">

        <div class="publier-offre-header-inner">

            <div class="header-title-area">

                <span class="header-eyebrow">
                    RECRUTEMENT
                </span>

                <h1>
                    Publier une offre
                </h1>

                <p>
                    Créez une campagne de recrutement et ajoutez
                    les différents postes recherchés.
                </p>

            </div>

            <?php if ($entreprise): ?>

                <div class="company-badge">

                    <div class="company-icon">
                        🏢
                    </div>

                    <div class="company-info">

                        <strong>
                            <?= e($entreprise['nom']) ?>
                        </strong>

                        <?php if (!empty($entreprise['secteur'])): ?>

                            <span>
                                <?= e($entreprise['secteur']) ?>
                            </span>

                        <?php endif; ?>

                    </div>

                </div>

            <?php endif; ?>

        </div>

    </header>


    <!-- ================================================================
         TOAST
    ================================================================= -->

    <div
        class="publier-toast"
        id="publierToast"
        hidden
        role="status"
        aria-live="polite"
        aria-atomic="true"
    >

        <div
            class="publier-toast-icon"
            aria-hidden="true"
        ></div>

        <div class="publier-toast-content">

            <strong class="publier-toast-title"></strong>

            <span class="publier-toast-message"></span>

        </div>

        <button
            type="button"
            class="publier-toast-close"
            aria-label="Fermer"
        >
            ×
        </button>

    </div>


    <?php if (!$entreprise): ?>

        <!-- ============================================================
             ENTREPRISE MANQUANTE
        ============================================================= -->

        <section class="company-required">

            <div class="company-required-icon">
                ⚠
            </div>

            <div class="company-required-content">

                <span class="section-eyebrow">
                    ACTION REQUISE
                </span>

                <h2>
                    Votre entreprise est nécessaire
                </h2>

                <p>
                    Vous devez créer ou compléter votre entreprise
                    avant de pouvoir publier une offre d'emploi.
                </p>

                <button
                    type="button"
                    class="btn btn-primary"
                    data-route="entreprise"
                >
                    Gérer mon entreprise
                </button>

            </div>

        </section>

    <?php else: ?>


        <!-- ============================================================
             FORMULAIRE
        ============================================================= -->

        <form
            id="publierOffreForm"
            class="publier-offre-form"
            method="POST"
            novalidate
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($csrfToken) ?>"
            >


            <!-- ========================================================
                 ÉTAPE 1 — CAMPAGNE
            ========================================================= -->

            <section class="form-section campaign-section">

                <div class="section-heading">

                    <div class="section-number">
                        01
                    </div>

                    <div class="section-heading-text">

                        <span class="section-eyebrow">
                            CAMPAGNE
                        </span>

                        <h2>
                            Informations générales
                        </h2>

                        <p>
                            Ces informations concernent l'ensemble
                            de votre campagne de recrutement.
                        </p>

                    </div>

                </div>


                <div class="form-grid">


                    <!-- Titre -->

                    <div class="form-group full-width">

                        <label for="titre">

                            Titre de la campagne

                            <span class="required">
                                *
                            </span>

                        </label>

                        <input
                            type="text"
                            id="titre"
                            name="titre"
                            maxlength="150"
                            autocomplete="off"
                            placeholder="Ex. Campagne de recrutement IT 2026"
                        >

                        <div
                            class="field-help"
                            id="titreCounter"
                        >
                            0 / 150
                        </div>

                        <div
                            class="field-error"
                            data-error-for="titre"
                        ></div>

                    </div>


                    <!-- Description générale -->

                    <div class="form-group full-width">

                        <label for="description">

                            Description générale

                            <span class="required">
                                *
                            </span>

                        </label>

                        <textarea
                            id="description"
                            name="description"
                            rows="6"
                            maxlength="5000"
                            placeholder="Présentez brièvement la campagne, son contexte et les objectifs du recrutement..."
                        ></textarea>

                        <div
                            class="field-help"
                            id="descriptionCounter"
                        >
                            0 / 5000
                        </div>

                        <div
                            class="field-error"
                            data-error-for="description"
                        ></div>

                    </div>


                    <!-- Lieu -->

                    <div class="form-group">

                        <label for="lieu">

                            Lieu principal

                            <span class="required">
                                *
                            </span>

                        </label>

                        <input
                            type="text"
                            id="lieu"
                            name="lieu"
                            maxlength="150"
                            placeholder="Ex. Bujumbura"
                        >

                        <div
                            class="field-error"
                            data-error-for="lieu"
                        ></div>

                    </div>


                    <!-- Contrat -->

                    <div class="form-group">

                        <label for="type_contrat">

                            Type de contrat

                            <span class="required">
                                *
                            </span>

                        </label>

                        <select
                            id="type_contrat"
                            name="type_contrat"
                        >

                            <option value="">
                                Sélectionner
                            </option>

                            <option value="cdi">
                                CDI
                            </option>

                            <option value="cdd">
                                CDD
                            </option>

                            <option value="stage">
                                Stage
                            </option>

                            <option value="freelance">
                                Freelance
                            </option>

                            <option value="temps_partiel">
                                Temps partiel
                            </option>

                        </select>

                        <div
                            class="field-error"
                            data-error-for="type_contrat"
                        ></div>

                    </div>


                    <!-- Date limite -->

                    <div class="form-group">

                        <label for="date_limite">

                            Date limite

                            <span class="required">
                                *
                            </span>

                        </label>

                        <input
                            type="date"
                            id="date_limite"
                            name="date_limite"
                        >

                        <div
                            class="field-error"
                            data-error-for="date_limite"
                        ></div>

                    </div>


                    <!-- Télétravail -->

                    <div class="form-group">

                        <label class="label-static">
                            Organisation du travail
                        </label>

                        <label class="switch-field">

                            <input
                                type="checkbox"
                                id="teletravail"
                                name="teletravail"
                                value="1"
                            >

                            <span class="switch-ui"></span>

                            <span class="switch-label">

                                <strong>
                                    Télétravail possible
                                </strong>

                                <small>
                                    Les candidats peuvent travailler
                                    à distance.
                                </small>

                            </span>

                        </label>

                    </div>

                </div>

            </section>


            <!-- ========================================================
                 ÉTAPE 2 — POSTES
            ========================================================= -->

            <section class="form-section posts-section">

                <div class="section-heading posts-heading">

                    <div class="section-number">
                        02
                    </div>

                    <div class="section-heading-text">

                        <span class="section-eyebrow">
                            POSTES
                        </span>

                        <h2>
                            Postes recherchés
                        </h2>

                        <p>
                            Une campagne peut contenir plusieurs postes.
                            Chaque poste possède ses propres compétences
                            et documents requis.
                        </p>

                    </div>

                    <button
                        type="button"
                        class="btn btn-add-post"
                        id="addPost"
                    >
                        <span>
                            ＋
                        </span>

                        Ajouter un poste

                    </button>

                </div>


                <!-- Liste dynamique -->

                <div
                    id="postsContainer"
                    class="posts-container"
                >
                </div>


                <!-- Erreur globale -->

                <div
                    id="postsError"
                    class="form-global-error"
                    hidden
                ></div>

            </section>


            <!-- ========================================================
                 APERÇU
            ========================================================= -->

            <section class="publication-summary">

                <div class="summary-icon">
                    📢
                </div>

                <div class="summary-content">

                    <span class="summary-eyebrow">
                        PRÊT À PUBLIER ?
                    </span>

                    <h3>
                        Vérifiez votre campagne
                    </h3>

                    <p>
                        Votre campagne sera publiée avec tous les
                        postes que vous avez définis. Les candidats
                        pourront consulter chaque poste séparément.
                    </p>

                </div>

                <div
                    class="summary-post-count"
                    id="summaryPostCount"
                >
                    0 poste
                </div>

            </section>


            <!-- ========================================================
                 ACTIONS
            ========================================================= -->

            <div class="form-actions">

                <button
                    type="button"
                    class="btn btn-secondary"
                    data-route="accueil"
                >
                    Annuler
                </button>

                <button
                    type="submit"
                    id="publierOffreSubmit"
                    class="btn btn-primary"
                >

                    <span class="submit-text">
                        Publier la campagne
                    </span>

                    <span
                        class="submit-loading"
                        hidden
                    >

                        <span class="loading-spinner"></span>

                        Publication en cours...

                    </span>

                </button>

            </div>

        </form>

    <?php endif; ?>

</div>