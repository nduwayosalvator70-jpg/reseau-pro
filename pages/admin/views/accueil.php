<?php
require_once __DIR__ . "/../../../config/config.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../config/check_auth.php";

$user = checkAuth(['admin']);
$pdo  = Database::connect();


/* =========================================================
   VALEURS PAR DÉFAUT
   ========================================================= */

$totalUtilisateurs = 0;
$totalRecruteurs = 0;
$totalEntreprises = 0;
$totalOffres = 0;
$totalCandidatures = 0;

$demandesEnAttente = 0;
$demandesApprouvees = 0;
$demandesRejetees = 0;

$activitesRecentes = [];
$entreprisesAControler = 0;


/* =========================================================
   RÉCUPÉRATION DES STATISTIQUES
   ========================================================= */
try {

    /* =====================================================
       UTILISATEURS
       ===================================================== */

    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM utilisateurs
    ");

    $totalUtilisateurs = (int) $stmt->fetchColumn();


    /* =====================================================
       RECRUTEURS
       ===================================================== */

    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM utilisateurs
        WHERE type_utilisateur = 'recruteur'
    ");

    $totalRecruteurs = (int) $stmt->fetchColumn();


    /* =====================================================
       ENTREPRISES
       ===================================================== */

    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM entreprises
    ");

    $totalEntreprises = (int) $stmt->fetchColumn();


    /* =====================================================
       OFFRES
       ===================================================== */

    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM offres_emploi
    ");

    $totalOffres = (int) $stmt->fetchColumn();


    /* =====================================================
       CANDIDATURES
       ===================================================== */

    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM candidatures
    ");

    $totalCandidatures = (int) $stmt->fetchColumn();


    /* =====================================================
       DEMANDES RECRUTEUR
       ===================================================== */

    $stmt = $pdo->query("
        SELECT
            COALESCE(SUM(statut = 'en_attente'), 0),
            COALESCE(SUM(statut = 'approuvee'), 0),
            COALESCE(SUM(statut = 'rejetee'), 0)
        FROM demande_recruteur
    ");

    $demandeStats = $stmt->fetch(PDO::FETCH_NUM);

    if ($demandeStats) {

        $demandesEnAttente = (int) $demandeStats[0];
        $demandesApprouvees = (int) $demandeStats[1];
        $demandesRejetees = (int) $demandeStats[2];
    }


    /* =====================================================
       ENTREPRISES À CONTRÔLER
       ===================================================== */

    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM entreprises
        WHERE statut_verification IN ('non_verifie', 'en_cours')
    ");

    $entreprisesAControler = (int) $stmt->fetchColumn();


} catch (PDOException $e) {

    error_log(
        'Erreur accueil admin : ' . $e->getMessage()
    );
}


/* =========================================================
   FONCTION DATE RELATIVE
   ========================================================= */

function adminTempsRelatif($date)
{
    if (!$date) {
        return '';
    }

    $timestamp = strtotime($date);

    if (!$timestamp) {
        return '';
    }

    $difference = time() - $timestamp;

    if ($difference < 60) {
        return "À l'instant";
    }

    if ($difference < 3600) {
        $minutes = floor($difference / 60);
        return "Il y a " . $minutes . " min";
    }

    if ($difference < 86400) {
        $heures = floor($difference / 3600);
        return "Il y a " . $heures . " h";
    }

    if ($difference < 604800) {
        $jours = floor($difference / 86400);
        return "Il y a " . $jours . " j";
    }

    return date('d/m/Y', $timestamp);
}

?>

<section class="admin-home">

    <!-- =====================================================
         BIENVENUE
         ===================================================== -->

    <div class="admin-home-hero">

        <div>
            <span class="admin-home-kicker">
                TABLEAU DE BORD
            </span>

            <h1>
                Bonjour, Administrateur 👋
            </h1>

            <p>
                Voici un aperçu de l'activité et des éléments
                nécessitant votre attention sur RéseauPro.
            </p>
        </div>

        <div class="admin-home-hero-icon">
            <i class="fa-solid fa-chart-line"></i>
        </div>

    </div>


    <!-- =====================================================
         STATISTIQUES
         ===================================================== -->

    <div class="admin-stats-grid">

        <!-- UTILISATEURS -->

        <article class="admin-stat-card">

            <div class="admin-stat-icon">
                <i class="fa-solid fa-users"></i>
            </div>

            <div class="admin-stat-content">

                <span class="admin-stat-label">
                    Utilisateurs
                </span>

                <strong class="admin-stat-value">
                    <?= number_format($totalUtilisateurs, 0, ',', ' ') ?>
                </strong>

                <span class="admin-stat-description">
                    Utilisateurs inscrits
                </span>

            </div>

        </article>


        <!-- RECRUTEURS -->

        <article class="admin-stat-card">

            <div class="admin-stat-icon">
                <i class="fa-solid fa-user-tie"></i>
            </div>

            <div class="admin-stat-content">

                <span class="admin-stat-label">
                    Recruteurs
                </span>

                <strong class="admin-stat-value">
                    <?= number_format($totalRecruteurs, 0, ',', ' ') ?>
                </strong>

                <span class="admin-stat-description">
                    Recruteurs enregistrés
                </span>

            </div>

        </article>


        <!-- ENTREPRISES -->

        <article class="admin-stat-card">

            <div class="admin-stat-icon">
                <i class="fa-solid fa-building"></i>
            </div>

            <div class="admin-stat-content">

                <span class="admin-stat-label">
                    Entreprises
                </span>

                <strong class="admin-stat-value">
                    <?= number_format($totalEntreprises, 0, ',', ' ') ?>
                </strong>

                <span class="admin-stat-description">
                    Entreprises enregistrées
                </span>

            </div>

        </article>


        <!-- OFFRES -->

        <article class="admin-stat-card">

            <div class="admin-stat-icon">
                <i class="fa-solid fa-briefcase"></i>
            </div>

            <div class="admin-stat-content">

                <span class="admin-stat-label">
                    Offres publiées
                </span>

                <strong class="admin-stat-value">
                    <?= number_format($totalOffres, 0, ',', ' ') ?>
                </strong>

                <span class="admin-stat-description">
                    Offres d'emploi
                </span>

            </div>

        </article>


        <!-- CANDIDATURES -->

        <article class="admin-stat-card">

            <div class="admin-stat-icon">
                <i class="fa-solid fa-file-signature"></i>
            </div>

            <div class="admin-stat-content">

                <span class="admin-stat-label">
                    Candidatures
                </span>

                <strong class="admin-stat-value">
                    <?= number_format($totalCandidatures, 0, ',', ' ') ?>
                </strong>

                <span class="admin-stat-description">
                    Candidatures reçues
                </span>

            </div>

        </article>


        <!-- DEMANDES -->

        <article
            class="admin-stat-card admin-stat-card-attention"
            data-route="demandes_recruteur"
            role="button"
            tabindex="0"
        >

            <div class="admin-stat-icon">
                <i class="fa-solid fa-user-clock"></i>
            </div>

            <div class="admin-stat-content">

                <span class="admin-stat-label">
                    Demandes recruteur
                </span>

                <strong class="admin-stat-value">
                    <?= number_format($demandesEnAttente, 0, ',', ' ') ?>
                </strong>

                <span class="admin-stat-description">
                    En attente de validation
                </span>

            </div>

            <?php if ($demandesEnAttente > 0): ?>

                <span class="admin-stat-badge">
                    À traiter
                </span>

            <?php endif; ?>

        </article>

    </div>


    <!-- =====================================================
         COLONNES PRINCIPALES
         ===================================================== -->

    <div class="admin-home-columns">


        <!-- =================================================
             DEMANDES RECRUTEUR
             ================================================= -->

        <section class="admin-panel recruiter-requests-panel">

            <div class="admin-panel-header">

                <div>

                    <span class="admin-panel-kicker">
                        MODÉRATION
                    </span>

                    <h2>
                        Demandes recruteur
                    </h2>

                </div>

                <div class="admin-panel-header-icon">
                    <i class="fa-solid fa-user-tie"></i>
                </div>

            </div>


            <div class="request-summary">

                <div class="request-summary-item pending">

                    <span class="request-number">
                        <?= $demandesEnAttente ?>
                    </span>

                    <span class="request-label">
                        En attente
                    </span>

                </div>


                <div class="request-summary-item approved">

                    <span class="request-number">
                        <?= $demandesApprouvees ?>
                    </span>

                    <span class="request-label">
                        Approuvées
                    </span>

                </div>


                <div class="request-summary-item rejected">

                    <span class="request-number">
                        <?= $demandesRejetees ?>
                    </span>

                    <span class="request-label">
                        Rejetées
                    </span>

                </div>

            </div>


            <div class="admin-panel-action">

                <button
                    type="button"
                    class="admin-primary-btn"
                    data-route="demandes_recruteur"
                >
                    <span>
                        Examiner les demandes
                    </span>

                    <i class="fa-solid fa-arrow-right"></i>

                </button>

            </div>

        </section>



        <!-- =================================================
             À TRAITER
             ================================================= -->

        <section class="admin-panel attention-panel">

            <div class="admin-panel-header">

                <div>

                    <span class="admin-panel-kicker">
                        PRIORITÉS
                    </span>

                    <h2>
                        À traiter
                    </h2>

                </div>

                <div class="admin-panel-header-icon warning">
                    <i class="fa-solid fa-bell"></i>
                </div>

            </div>


            <div class="attention-list">


                <!-- DEMANDES -->

                <button
                    type="button"
                    class="attention-item"
                    data-route="demandes_recruteur"
                >

                    <span class="attention-item-icon warning">
                        <i class="fa-solid fa-user-clock"></i>
                    </span>

                    <span class="attention-item-content">

                        <strong>
                            <?= $demandesEnAttente ?>
                            demande<?= $demandesEnAttente > 1 ? 's' : '' ?>
                            recruteur
                        </strong>

                        <small>
                            En attente de validation
                        </small>

                    </span>

                    <i class="fa-solid fa-chevron-right"></i>

                </button>


                <!-- ENTREPRISES -->

                <button
                    type="button"
                    class="attention-item"
                    data-route="entreprises"
                >

                    <span class="attention-item-icon">
                        <i class="fa-solid fa-building-circle-check"></i>
                    </span>

                    <span class="attention-item-content">

                        <strong>
                            <?= $entreprisesAControler ?>
                            entreprise<?= $entreprisesAControler > 1 ? 's' : '' ?>
                        </strong>

                        <small>
                            À contrôler
                        </small>

                    </span>

                    <i class="fa-solid fa-chevron-right"></i>

                </button>


                <!-- SI RIEN À FAIRE -->

                <?php if (
                    $demandesEnAttente === 0 &&
                    $entreprisesAControler === 0
                ): ?>

                    <div class="attention-empty">

                        <div class="attention-empty-icon">
                            <i class="fa-solid fa-circle-check"></i>
                        </div>

                        <strong>
                            Tout est à jour
                        </strong>

                        <p>
                            Aucune action urgente pour le moment.
                        </p>

                    </div>

                <?php endif; ?>

            </div>

        </section>

    </div>


    <!-- =====================================================
         ACTIVITÉ RÉCENTE
         ===================================================== -->

    <section class="admin-panel activity-panel">

        <div class="admin-panel-header">

            <div>

                <span class="admin-panel-kicker">
                    PLATEFORME
                </span>

                <h2>
                    Activité récente
                </h2>

            </div>

            <div class="admin-panel-header-icon">
                <i class="fa-solid fa-clock-rotate-left"></i>
            </div>

        </div>


        <?php if (!empty($activitesRecentes)): ?>

            <div class="activity-list">

                <?php foreach ($activitesRecentes as $activite): ?>

                    <div class="activity-item">

                        <div class="activity-icon">

                            <i class="fa-solid <?= htmlspecialchars($activite['icon']) ?>"></i>

                        </div>


                        <div class="activity-content">

                            <strong>
                                <?= htmlspecialchars($activite['title']) ?>
                            </strong>

                            <span>
                                <?= htmlspecialchars($activite['description']) ?>
                            </span>

                        </div>


                        <time datetime="<?= htmlspecialchars($activite['date']) ?>">

                            <?= htmlspecialchars(
                                adminTempsRelatif($activite['date'])
                            ) ?>

                        </time>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <div class="activity-empty">

                <div class="activity-empty-icon">
                    <i class="fa-solid fa-clock"></i>
                </div>

                <strong>
                    Aucune activité récente
                </strong>

                <p>
                    Les nouvelles activités de la plateforme
                    apparaîtront ici.
                </p>

            </div>

        <?php endif; ?>

    </section>

</section>