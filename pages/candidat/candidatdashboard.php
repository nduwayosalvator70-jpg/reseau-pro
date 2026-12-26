<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/check_auth.php';

$user = checkAuth(['candidat']);
$pdo  = Database::connect();

$baseUrl = defined('BASE_URL') ? BASE_URL : '/reseau/';
$nomComplet = trim(($user['prenom'] ?? '') . ' ' . ($user['nom'] ?? ''));
$initiales = strtoupper(
    substr($user['prenom'] ?? 'U', 0, 1) .
    substr($user['nom'] ?? '', 0, 1)
);

/*
|--------------------------------------------------------------------------
| PHOTO DE PROFIL
|--------------------------------------------------------------------------
| Récupère la dernière photo de profil active de l'utilisateur.
|--------------------------------------------------------------------------
*/
$idUtilisateur = (int)($user['id_utilisateur'] ?? $user['id'] ?? 0);
$photoProfil = null;

if ($idUtilisateur > 0) {
    try {
        $stmtPhoto = $pdo->prepare("
            SELECT chemin_fichier
            FROM medias_profil
            WHERE id_utilisateur = ?
              AND type_media = 'photo_profil'
              AND est_actif = 1
            ORDER BY id_media DESC
            LIMIT 1
        ");
        $stmtPhoto->execute([$idUtilisateur]);
        $chemin = $stmtPhoto->fetchColumn();

        if ($chemin !== false && !empty($chemin)) {
            /* Si le chemin est déjà absolu (http) on le garde, sinon on préfixe */
            if (str_starts_with((string)$chemin, 'http')) {
                $photoProfil = $chemin;
            } else {
                $photoProfil = rtrim($baseUrl, '/') . '/' . ltrim((string)$chemin, '/');
            }
        }
    } catch (Throwable $e) {
        $photoProfil = null;
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Espace candidat</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <script>
    (function () {
        try {
            var theme = localStorage.getItem('rp_theme');
            if (theme !== 'light' && theme !== 'dark') {
                theme = (window.matchMedia &&
                         window.matchMedia('(prefers-color-scheme: dark)').matches)
                            ? 'dark'
                            : 'light';
            }
            if (theme === 'dark') {
                document.documentElement.classList.add('dark-mode');
            }
            document.documentElement.setAttribute('data-theme', theme);
            document.documentElement.style.colorScheme = theme;
        } catch (e) {
            document.documentElement.classList.remove('dark-mode');
        }
    })();
</script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/candidat/messages.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/candidat/notifications.css">
    <link rel="stylesheet" href="<?= $baseUrl ?>assets/css/shared/videos.css">
    <link rel="stylesheet" href="<?= $baseUrl ?>assets/css/candidat/recherche.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/candidat/profil.css">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Sora:wght@500;600;700;800&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
     <link rel="stylesheet" href="<?= $baseUrl ?>assets/css/shared/theme.css">
    <link rel="stylesheet" href="<?= $baseUrl ?>assets/css/candidat/candidatdashboard.css">
</head>
<body>

<div class="candidate-dashboard">

    <header class="candidate-header">
        <div class="header-left">
            <a href="javascript:void(0)" class="site-logo" data-route="accueil">
                <span class="logo-icon" aria-hidden="true"><i class="fa-solid fa-briefcase"></i></span>
                <span class="logo-text">RéseauPro</span>
            </a>
        </div>

        <div class="header-center">
    <div class="header-search" id="searchContainer">
        <!-- Bouton flèche retour (visible uniquement sur mobile quand la recherche est active) -->
        <button type="button" class="btn-search-back" id="closeSearchMobile">←</button>
        
        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
        
        <input
            type="text"
            id="globalSearch"
            placeholder="Rechercher une offre, un candidat, une publication..."
            aria-label="Rechercher"
        >
    </div>
</div>


        <div class="header-right">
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

            <button
                class="header-link"
                data-route="offres"
                data-tooltip="Offres"
                aria-label="Offres"
                type="button"
            >
                <i class="fa-solid fa-briefcase"></i>
            </button>

            <button
                class="header-link"
                data-route="reseau"
                data-tooltip="Connexions"
                aria-label="Connexions"
                type="button"
            >
                <i class="fa-solid fa-user-group"></i>
            </button>
                   <button
                class="header-link"
                data-route="candidatures"
                data-tooltip="Candidatures"
                aria-label="Candidatures"
                type="button"
            >
                <i class="fa-solid fa-user-group"></i>
            </button>

            <button
                class="header-link"
                data-route="messages"
                data-tooltip="Messages"
                aria-label="Messages"
                type="button"
            >
                <i class="fa-solid fa-envelope"></i>
            </button>

            <button
                class="header-link"
                data-route="notifications"
                data-tooltip="Notifications"
                aria-label="Notifications"
                type="button"
            >
                <i class="fa-solid fa-bell"></i>
            </button>
            <button
                type="button"
                class="theme-toggle-btn"
                data-theme-toggle
                aria-label="Activer le mode sombre"
                title="Mode sombre"
>
               <i class="fa-solid fa-moon"></i>
                </button>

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

                <div class="dropdown-menu apps-menu" id="appsMenu" role="menu" aria-label="Applications">
                    <button class="app-item" data-route="accueil" role="menuitem" type="button">
                        <i class="fa-solid fa-house"></i>
                        <span>Accueil</span>
                    </button>

                    <button class="app-item" data-route="profil" role="menuitem" type="button">
                        <i class="fa-solid fa-user"></i>
                        <span>Profil</span>
                    </button>

                    <button class="app-item" data-route="offres" role="menuitem" type="button">
                        <i class="fa-solid fa-briefcase"></i>
                        <span>Offres</span>
                    </button>

                    <button class="app-item" data-route="reseau" role="menuitem" type="button">
                        <i class="fa-solid fa-user-group"></i>
                        <span>Connexions</span>
                    </button>

                    <button class="app-item" data-route="messages" role="menuitem" type="button">
                        <i class="fa-solid fa-envelope"></i>
                        <span>Messages</span>
                    </button>

                    <button class="app-item" data-route="notifications" role="menuitem" type="button">
                        <i class="fa-solid fa-bell"></i>
                        <span>Notifications</span>
                    </button>

                    <button class="app-item" data-route="entreprises" role="menuitem" type="button">
                        <i class="fa-solid fa-building"></i>
                        <span>Entreprises</span>
                    </button>

                    <button class="app-item" data-route="projets" role="menuitem" type="button">
                        <i class="fa-solid fa-diagram-project"></i>
                        <span>Projets</span>
                    </button>
                    
                    <button class="app-item" data-route="devenir-recruteur" role="menuitem" type="button">
                    <i class="fa-solid fa-user-tie"></i>
                    <span>Devenir recruteur</span>
                    </button>
                    <button class="app-item" data-route="mes-documents" role="menuitem" type="button">
    <i class="fa-solid fa-file-lines"></i>
    <span>Mes documents</span>
</button>
                    <button class="app-item" data-route="parametres" role="menuitem" type="button">
                        <i class="fa-solid fa-gear"></i>
                        <span>Paramètres</span>
                    </button>
                </div>
            </div>

            <div class="header-dropdown-wrap">
<button
    class="profile-btn"
    id="profileToggle"
    title="Profil"
    aria-haspopup="true"
    aria-expanded="false"
    type="button"
>
    <span class="profile-avatar-wrapper">
        <?php if ($photoProfil): ?>
            <img
                src="<?= htmlspecialchars($photoProfil) ?>"
                alt="<?= htmlspecialchars($nomComplet) ?>"
                class="profile-avatar profile-avatar--image"
                loading="lazy"
                onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
            >
            <span class="profile-avatar" style="display:none;"><?= htmlspecialchars($initiales) ?></span>
        <?php else: ?>
            <span class="profile-avatar"><?= htmlspecialchars($initiales) ?></span>
        <?php endif; ?>

        <span class="profile-avatar-chevron" aria-hidden="true">
            <i class="fa-solid fa-chevron-down"></i>
        </span>
    </span>
</button>

                <div class="dropdown-menu profile-menu" id="profileMenu" role="menu" aria-label="Menu du profil">
                    <div class="profile-menu-head">
    <?php if ($photoProfil): ?>
        <img
            src="<?= htmlspecialchars($photoProfil) ?>"
            alt="<?= htmlspecialchars($nomComplet) ?>"
            class="profile-menu-avatar profile-menu-avatar--image"
            loading="lazy"
            onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
        >
        <div class="profile-menu-avatar" style="display:none;"><?= htmlspecialchars($initiales) ?></div>
    <?php else: ?>
        <div class="profile-menu-avatar"><?= htmlspecialchars($initiales) ?></div>
    <?php endif; ?>

    <div>
        <strong><?= htmlspecialchars($nomComplet ?: 'Candidat') ?></strong>
        <small><?= htmlspecialchars($user['email'] ?? '') ?></small>
    </div>
</div>

                    <button class="profile-menu-item" data-route="profil" role="menuitem" type="button">
                        <i class="fa-solid fa-user"></i>
                        <span>Mon profil</span>
                    </button>
                     
                    <button class="profile-menu-item" data-route="parametres" role="menuitem" type="button">
                        <i class="fa-solid fa-gear"></i>
                        <span>Paramètres</span>
                    </button>

                    <a class="profile-menu-item logout-item"
                     data-action="logout"
                     href="<?= $baseUrl ?>api/auth/logout.php"
                     role="menuitem">
                     <i class="fa-solid fa-right-from-bracket"></i>
                     <span>Déconnexion</span>
                    </a>
                    
                </div>
            </div>
        </div>
    </header>

    <main class="dashboard-main">
        <div id="mainContent" class="main-content">
            <div class="loading-box">
                <div class="spinner"></div>
                <p>Chargement...</p>
            </div>
        </div>
    </main>
</div>
<script>
    window.BASE_URL = <?= json_encode($baseUrl) ?>;
    window.USER_ID = <?= (int) ($user['id_utilisateur'] ?? $user['id'] ?? 0) ?>;
</script>
<script src="<?= $baseUrl ?>assets/js/logout.js"></script>
<script src="<?= $baseUrl ?>assets/js/candidat/candidatdashboard.js"></script>
<script src="<?= BASE_URL ?>assets/js/candidat/detail_candidature.js"></script>
<script src="<?= BASE_URL ?>assets/js/candidat/profil.js"></script>
<script src="<?= $baseUrl ?>assets/js/shared/videos.js"></script>
<script src="<?= $baseUrl ?>assets/js/shared/theme.js"></script>
<script src="<?= BASE_URL ?>assets/js/candidat/messages.js"></script>
<script src="<?= BASE_URL ?>assets/js/candidat/notifications.js"></script>
</body>
</html>