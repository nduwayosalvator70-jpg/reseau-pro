<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/check_auth.php';

/*
|--------------------------------------------------------------------------
| AUTHENTIFICATION
|--------------------------------------------------------------------------
| Seul un utilisateur ayant le rôle "admin" peut accéder au dashboard.
*/
$user = checkAuth(['admin']);

/*
|--------------------------------------------------------------------------
| BASE URL
|--------------------------------------------------------------------------
*/
$baseUrl = defined('BASE_URL') ? BASE_URL : '/reseau/';

/*
|--------------------------------------------------------------------------
| INFORMATIONS UTILISATEUR
|--------------------------------------------------------------------------
*/
$nomComplet = trim(
    ($user['prenom'] ?? '') . ' ' . ($user['nom'] ?? '')
);

if ($nomComplet === '') {
    $nomComplet = $user['nom_utilisateur']
        ?? $user['username']
        ?? 'Administrateur';
}

/*
|--------------------------------------------------------------------------
| INITIALES
|--------------------------------------------------------------------------
*/
$parts = preg_split('/\s+/', trim($nomComplet));

$initiales = '';

if (!empty($parts)) {
    foreach (array_slice($parts, 0, 2) as $part) {
        $initiales .= mb_strtoupper(mb_substr($part, 0, 1));
    }
}

if ($initiales === '') {
    $initiales = 'AD';
}

$email = $user['email'] ?? '';

?>
<!DOCTYPE html>
<html lang="fr">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Administration - RéseauPro</title>

    <!--
    |--------------------------------------------------------------------------
    | Font Awesome
    |--------------------------------------------------------------------------
    -->
    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"
    >

    <!--
    |--------------------------------------------------------------------------
    | Google Fonts
    |--------------------------------------------------------------------------
    -->
    <link rel="preconnect" href="https://fonts.googleapis.com">

    <link
        rel="preconnect"
        href="https://fonts.gstatic.com"
        crossorigin
    >

    <link
        href="https://fonts.googleapis.com/css2?family=Sora:wght@500;600;700;800&family=Inter:wght@400;500;600&display=swap"
        rel="stylesheet"
    >

    <!--
    |--------------------------------------------------------------------------
    | CSS ADMIN
    |--------------------------------------------------------------------------
    -->
<link rel="stylesheet"
      href="<?= $baseUrl ?>assets/css/admin/admindashboard.css">

<link rel="stylesheet"
      href="<?= $baseUrl ?>assets/css/admin/accueil.css">
      
<link rel="stylesheet"
      href="<?= $baseUrl ?>assets/css/admin/entreprises.css">
<link
    rel="stylesheet"
    href="<?= BASE_URL ?>assets/css/admin/demandes_recruteur.css"
>
<link rel="stylesheet" href="<?= $baseUrl ?>assets/css/shared/recherche.css">
<link rel="stylesheet" href="<?= $baseUrl ?>assets/css/admin/notifications.css">

<script
    src="<?= BASE_URL ?>assets/js/admin/demandes_recruteur.js"
    defer
></script>

<script
    src="<?= BASE_URL ?>assets/js/admin/entreprises.js"
    defer
></script>
</head>

<body>

<div class="admin-dashboard">

    <!-- =========================================================
         HEADER ADMIN
         ========================================================= -->

    <header class="admin-header">

        <!-- LOGO -->

        <div class="header-left">

            <a
                href="javascript:void(0)"
                class="site-logo"
                data-route="accueil"
            >

                <span
                    class="logo-icon"
                    aria-hidden="true"
                >
                    <i class="fa-solid fa-shield-halved"></i>
                </span>

                <span class="logo-text">
                    RéseauPro
                </span>

            </a>

        </div>


        <!-- RECHERCHE -->

        <div class="header-center">

            <div
                class="header-search"
                id="searchContainer"
            >

                <button
                    type="button"
                    class="btn-search-back"
                    id="closeSearchMobile"
                    aria-label="Fermer la recherche"
                >
                    ←
                </button>

                <i
                    class="fa-solid fa-magnifying-glass"
                    aria-hidden="true"
                ></i>

                <input
                    type="text"
                    id="globalSearch"
                    placeholder="Rechercher un utilisateur, une entreprise..."
                    aria-label="Recherche globale"
                    autocomplete="off"
                >

            </div>

        </div>


        <!-- ACTIONS HEADER -->

        <div class="header-right">

            <!-- ACCUEIL -->

            <button
                class="header-link active"
                data-route="accueil"
                data-tooltip="Accueil"
                aria-label="Accueil"
                aria-current="page"
                type="button"
            >
                <i class="fa-solid fa-house"></i>
            </button>


            <!-- UTILISATEURS -->

            <button
                class="header-link"
                data-route="utilisateurs"
                data-tooltip="Utilisateurs"
                aria-label="Utilisateurs"
                type="button"
            >
                <i class="fa-solid fa-users"></i>
            </button>


            <!-- DEMANDES RECRUTEUR -->

            <button
                class="header-link"
                data-route="demandes_recruteur"
                data-tooltip="Demandes recruteur"
                aria-label="Demandes recruteur"
                type="button"
            >
                <i class="fa-solid fa-user-check"></i>
            </button>


            <!-- ENTREPRISES -->

            <button
                class="header-link"
                data-route="entreprises"
                data-tooltip="Entreprises"
                aria-label="Entreprises"
                type="button"
            >
                <i class="fa-solid fa-building"></i>
            </button>


            <!-- NOTIFICATIONS -->

            <button
                class="header-link"
                data-route="notifications"
                data-tooltip="Notifications"
                aria-label="Notifications"
                type="button"
            >
                <i class="fa-solid fa-bell"></i>
            </button>


            <!-- =================================================
                 APPLICATIONS
                 ================================================= -->

            <div class="header-dropdown-wrap">

                <button
                    class="header-icon-btn"
                    id="appsToggle"
                    data-tooltip="Applications"
                    aria-label="Applications"
                    aria-haspopup="true"
                    aria-expanded="false"
                    type="button"
                >

                    <i class="fa-solid fa-grip"></i>

                </button>


                <div
                    class="dropdown-menu apps-menu"
                    id="appsMenu"
                    role="menu"
                    aria-label="Applications"
                >

                    <button
                        class="app-item"
                        data-route="accueil"
                        role="menuitem"
                        type="button"
                    >
                        <i class="fa-solid fa-house"></i>
                        <span>Accueil</span>
                    </button>


                    <button
                        class="app-item"
                        data-route="utilisateurs"
                        role="menuitem"
                        type="button"
                    >
                        <i class="fa-solid fa-users"></i>
                        <span>Utilisateurs</span>
                    </button>


                    <button
                        class="app-item"
                        data-route="demandes_recruteur"
                        role="menuitem"
                        type="button"
                    >
                        <i class="fa-solid fa-user-check"></i>
                        <span>Demandes recruteur</span>
                    </button>


                    <button
                        class="app-item"
                        data-route="entreprises"
                        role="menuitem"
                        type="button"
                    >
                        <i class="fa-solid fa-building"></i>
                        <span>Entreprises</span>
                    </button>


                    <button
                        class="app-item"
                        data-route="offres"
                        role="menuitem"
                        type="button"
                    >
                        <i class="fa-solid fa-briefcase"></i>
                        <span>Offres</span>
                    </button>


                    <button
                        class="app-item"
                        data-route="candidatures"
                        role="menuitem"
                        type="button"
                    >
                        <i class="fa-solid fa-file-signature"></i>
                        <span>Candidatures</span>
                    </button>


                    <button
                        class="app-item"
                        data-route="notifications"
                        role="menuitem"
                        type="button"
                    >
                        <i class="fa-solid fa-bell"></i>
                        <span>Notifications</span>
                    </button>


                    <button
                        class="app-item"
                        data-route="parametres"
                        role="menuitem"
                        type="button"
                    >
                        <i class="fa-solid fa-gear"></i>
                        <span>Paramètres</span>
                    </button>

                </div>

            </div>


            <!-- =================================================
                 PROFIL ADMIN
                 ================================================= -->

            <div class="header-dropdown-wrap">

                <button
                    class="profile-btn"
                    id="profileToggle"
                    title="Profil"
                    aria-haspopup="true"
                    aria-expanded="false"
                    type="button"
                >

                    <span class="profile-avatar">
                        <?= htmlspecialchars($initiales, ENT_QUOTES, 'UTF-8') ?>
                    </span>

                    <span class="profile-name">
                        <?= htmlspecialchars($nomComplet, ENT_QUOTES, 'UTF-8') ?>
                    </span>

                    <i
                        class="fa-solid fa-chevron-down"
                        aria-hidden="true"
                    ></i>

                </button>


                <div
                    class="dropdown-menu profile-menu"
                    id="profileMenu"
                    role="menu"
                    aria-label="Menu du profil"
                >

                    <div class="profile-menu-head">

                        <div class="profile-menu-avatar">

                            <?= htmlspecialchars(
                                $initiales,
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>

                        </div>


                        <div>

                            <strong>
                                <?= htmlspecialchars(
                                    $nomComplet,
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </strong>

                            <small>
                                <?= htmlspecialchars(
                                    $email,
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </small>

                        </div>

                    </div>


                    <button
                        class="profile-menu-item"
                        data-route="profil"
                        role="menuitem"
                        type="button"
                    >

                        <i class="fa-solid fa-user"></i>

                        <span>
                            Mon profil
                        </span>

                    </button>


                    <button
                        class="profile-menu-item"
                        data-route="parametres"
                        role="menuitem"
                        type="button"
                    >

                        <i class="fa-solid fa-gear"></i>

                        <span>
                            Paramètres
                        </span>

                    </button>


                <a class="profile-menu-item logout-item"
                data-action="logout"
                 href="<?= htmlspecialchars($baseUrl) ?>api/auth/logout.php"
                 role="menuitem">
                <i class="fa-solid fa-right-from-bracket"></i>
                <span>Déconnexion</span>
                 </a>

                </div>

            </div>

        </div>

    </header>


    <!-- =========================================================
         CONTENU PRINCIPAL
         ========================================================= -->

    <main class="dashboard-main">

        <div
            id="mainContent"
            class="main-content"
        >

            <div class="loading-box">

                <div class="spinner"></div>

                <p>
                    Chargement...
                </p>

            </div>

        </div>

    </main>

</div>


<!-- =============================================================
     CONFIGURATION JAVASCRIPT
     ============================================================= -->

<script>

    window.BASE_URL = <?= json_encode(
        $baseUrl,
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
    ) ?>;

    window.ADMIN_USER = <?= json_encode(
        [
            'id_utilisateur' => $user['id_utilisateur'] ?? null,
            'nom'            => $user['nom'] ?? '',
            'prenom'         => $user['prenom'] ?? '',
            'nomComplet'     => $nomComplet,
            'email'          => $email,
            'initiales'      => $initiales
        ],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    ) ?>;

</script>


<!-- =============================================================
     JAVASCRIPT DU DASHBOARD
     ============================================================= -->

<!-- Déconnexion (partagé entre tous les dashboards) -->
<script
    src="<?= htmlspecialchars($baseUrl) ?>assets/js/logout.js"
    defer
></script>

<!-- Dashboard admin -->
<script
    src="<?= htmlspecialchars($baseUrl) ?>assets/js/admin/admindashboard.js"
    defer
></script>
<script src="<?= $baseUrl ?>assets/js/admin/notifications.js" defer></script>

</body>

</html>