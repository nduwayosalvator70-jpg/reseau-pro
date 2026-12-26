<?php
declare(strict_types=1);

require_once __DIR__ . "/../../../config/config.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../config/check_auth.php";

$user = checkAuth(['admin']);
$pdo  = Database::connect();

$baseUrl = defined('BASE_URL') ? BASE_URL : '/reseau/';

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

function adminUserJson(array $data, int $status = 200): never
{
    http_response_code($status);

    header('Content-Type: application/json; charset=utf-8');

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );

    exit;
}

function cleanUserValue(?string $value): string
{
    return trim((string) $value);
}

function validUserType(string $type): bool
{
    return in_array(
        $type,
        ['admin', 'recruteur', 'candidat'],
        true
    );
}

function validUserStatus(string $status): bool
{
    return in_array(
        $status,
        ['actif', 'bloque', 'en_attente'],
        true
    );
}

function generateTemporaryPassword(int $length = 12): string
{
    $chars =
        'ABCDEFGHJKLMNPQRSTUVWXYZ' .
        'abcdefghijkmnopqrstuvwxyz' .
        '23456789' .
        '@#$%';

    $password = '';

    $max = strlen($chars) - 1;

    for ($i = 0; $i < $length; $i++) {
        $password .= $chars[random_int(0, $max)];
    }

    return $password;
}

/*
|--------------------------------------------------------------------------
| CSRF
|--------------------------------------------------------------------------
*/

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (empty($_SESSION['admin_users_csrf'])) {
    $_SESSION['admin_users_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['admin_users_csrf'];

/*
|--------------------------------------------------------------------------
| ACTIONS AJAX
|--------------------------------------------------------------------------
*/

$isAjax =
    isset($_SERVER['HTTP_X_REQUESTED_WITH']) &&
    strtolower((string) $_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

$action = $_POST['action'] ?? $_GET['action'] ?? null;

if ($action !== null) {

    try {

        /*
        |--------------------------------------------------------------------------
        | Vérification CSRF pour les actions qui modifient les données
        |--------------------------------------------------------------------------
        */

        $actionsWithCsrf = [
            'ajouter',
            'modifier',
            'changer_statut',
            'reinitialiser_mot_de_passe',
            'supprimer'
        ];

        if (in_array($action, $actionsWithCsrf, true)) {

            $receivedToken = (string) ($_POST['csrf_token'] ?? '');

            if (
                empty($receivedToken) ||
                empty($_SESSION['admin_users_csrf']) ||
                !hash_equals(
                    $_SESSION['admin_users_csrf'],
                    $receivedToken
                )
            ) {
                adminUserJson([
                    'success' => false,
                    'message' => 'Session de sécurité invalide. Veuillez actualiser la page.'
                ], 419);
            }
        }

        /*
        |--------------------------------------------------------------------------
        | LISTER
        |--------------------------------------------------------------------------
        */

        if ($action === 'lister') {

            $search  = cleanUserValue($_POST['search'] ?? '');
            $type    = cleanUserValue($_POST['type_utilisateur'] ?? '');
            $status  = cleanUserValue($_POST['statut_compte'] ?? '');

            $where = [];
            $params = [];

            if ($search !== '') {

                $where[] = "
                    (
                        u.nom LIKE :search
                        OR u.prenom LIKE :search
                        OR u.email LIKE :search
                        OR u.telephone LIKE :search
                        OR CONCAT(u.prenom, ' ', u.nom) LIKE :search
                    )
                ";

                $params['search'] = '%' . $search . '%';
            }

            if ($type !== '') {

                if (!validUserType($type)) {
                    adminUserJson([
                        'success' => false,
                        'message' => 'Type utilisateur invalide.'
                    ], 422);
                }

                $where[] = 'u.type_utilisateur = :type_utilisateur';
                $params['type_utilisateur'] = $type;
            }

            if ($status !== '') {

                if (!validUserStatus($status)) {
                    adminUserJson([
                        'success' => false,
                        'message' => 'Statut utilisateur invalide.'
                    ], 422);
                }

                $where[] = 'u.statut_compte = :statut_compte';
                $params['statut_compte'] = $status;
            }

            $whereSql = '';

            if (!empty($where)) {
                $whereSql = 'WHERE ' . implode(' AND ', $where);
            }

            /*
            |--------------------------------------------------------------------------
            | Statistiques
            |--------------------------------------------------------------------------
            */

            $statsStmt = $pdo->query("
                SELECT
                    COUNT(*) AS total,
                    SUM(statut_compte = 'actif') AS actifs,
                    SUM(statut_compte = 'bloque') AS bloques,
                    SUM(statut_compte = 'en_attente') AS attentes,
                    SUM(type_utilisateur = 'admin') AS admins,
                    SUM(type_utilisateur = 'recruteur') AS recruteurs,
                    SUM(type_utilisateur = 'candidat') AS candidats
                FROM utilisateurs
            ");

            $stats = $statsStmt->fetch(PDO::FETCH_ASSOC) ?: [];

            /*
            |--------------------------------------------------------------------------
            | Utilisateurs
            |--------------------------------------------------------------------------
            */

            $sql = "
                SELECT
                    u.id_utilisateur,
                    u.nom,
                    u.prenom,
                    u.email,
                    u.telephone,
                    u.type_utilisateur,
                    u.statut_compte,
                    u.created_at,
                    u.updated_at
                FROM utilisateurs u
                {$whereSql}
                ORDER BY u.created_at DESC, u.id_utilisateur DESC
            ";

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);

            $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($users as &$u) {

                $u['id_utilisateur'] = (int) $u['id_utilisateur'];

                $u['nom_complet'] =
                    trim(
                        ($u['prenom'] ?? '') .
                        ' ' .
                        ($u['nom'] ?? '')
                    );

           $prenomInitiale = trim($u['prenom'] ?? '');
$nomInitiale    = trim($u['nom'] ?? '');

if (function_exists('mb_substr')) {

    $prenomInitiale = $prenomInitiale !== ''
        ? mb_substr($prenomInitiale, 0, 1, 'UTF-8')
        : '';

    $nomInitiale = $nomInitiale !== ''
        ? mb_substr($nomInitiale, 0, 1, 'UTF-8')
        : '';

} else {

    $prenomInitiale = $prenomInitiale !== ''
        ? substr($prenomInitiale, 0, 1)
        : '';

    $nomInitiale = $nomInitiale !== ''
        ? substr($nomInitiale, 0, 1)
        : '';
}

if (function_exists('mb_strtoupper')) {

    $u['initiales'] =
        mb_strtoupper($prenomInitiale, 'UTF-8') .
        mb_strtoupper($nomInitiale, 'UTF-8');

} else {

    $u['initiales'] =
        strtoupper($prenomInitiale) .
        strtoupper($nomInitiale);
}

if ($u['initiales'] === '') {
    $u['initiales'] = 'U';
}
            }

            unset($u);

            adminUserJson([
                'success' => true,
                'users'   => $users,
                'stats'   => [
                    'total'       => (int) ($stats['total'] ?? 0),
                    'actifs'      => (int) ($stats['actifs'] ?? 0),
                    'bloques'     => (int) ($stats['bloques'] ?? 0),
                    'attentes'    => (int) ($stats['attentes'] ?? 0),
                    'admins'      => (int) ($stats['admins'] ?? 0),
                    'recruteurs'  => (int) ($stats['recruteurs'] ?? 0),
                    'candidats'   => (int) ($stats['candidats'] ?? 0)
                ]
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | OBTENIR UN UTILISATEUR
        |--------------------------------------------------------------------------
        */

        if ($action === 'obtenir') {

            $id = (int) ($_POST['id_utilisateur'] ?? 0);

            if ($id <= 0) {
                adminUserJson([
                    'success' => false,
                    'message' => 'Utilisateur invalide.'
                ], 422);
            }

            $stmt = $pdo->prepare("
                SELECT
                    id_utilisateur,
                    nom,
                    prenom,
                    email,
                    telephone,
                    type_utilisateur,
                    statut_compte,
                    created_at,
                    updated_at
                FROM utilisateurs
                WHERE id_utilisateur = ?
                LIMIT 1
            ");

            $stmt->execute([$id]);

            $target = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$target) {
                adminUserJson([
                    'success' => false,
                    'message' => 'Utilisateur introuvable.'
                ], 404);
            }

            $target['id_utilisateur'] = (int) $target['id_utilisateur'];

            $target['nom_complet'] =
                trim(
                    $target['prenom'] . ' ' .
                    $target['nom']
                );

            adminUserJson([
                'success' => true,
                'user' => $target
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | AJOUTER
        |--------------------------------------------------------------------------
        */

        if ($action === 'ajouter') {

            $nom       = cleanUserValue($_POST['nom'] ?? '');
            $prenom    = cleanUserValue($_POST['prenom'] ?? '');
            $email     = strtolower(cleanUserValue($_POST['email'] ?? ''));
            $telephone = cleanUserValue($_POST['telephone'] ?? '');
            $type      = cleanUserValue($_POST['type_utilisateur'] ?? 'candidat');
            $status    = cleanUserValue($_POST['statut_compte'] ?? 'actif');
            $password  = (string) ($_POST['mot_de_passe'] ?? '');

            if ($nom === '' || $prenom === '') {
                adminUserJson([
                    'success' => false,
                    'message' => 'Le nom et le prénom sont obligatoires.'
                ], 422);
            }

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                adminUserJson([
                    'success' => false,
                    'message' => 'Adresse e-mail invalide.'
                ], 422);
            }

            if (!validUserType($type)) {
                adminUserJson([
                    'success' => false,
                    'message' => 'Type utilisateur invalide.'
                ], 422);
            }

            if (!validUserStatus($status)) {
                adminUserJson([
                    'success' => false,
                    'message' => 'Statut utilisateur invalide.'
                ], 422);
            }

            if ($password === '') {
                $password = generateTemporaryPassword();
            }

            if (strlen($password) < 8) {
                adminUserJson([
                    'success' => false,
                    'message' => 'Le mot de passe doit contenir au moins 8 caractères.'
                ], 422);
            }

            /*
            |--------------------------------------------------------------------------
            | Vérification email
            |--------------------------------------------------------------------------
            */

            $stmt = $pdo->prepare("
                SELECT id_utilisateur
                FROM utilisateurs
                WHERE email = ?
                LIMIT 1
            ");

            $stmt->execute([$email]);

            if ($stmt->fetch()) {
                adminUserJson([
                    'success' => false,
                    'message' => 'Cette adresse e-mail est déjà utilisée.'
                ], 409);
            }

            /*
            |--------------------------------------------------------------------------
            | Téléphone
            |--------------------------------------------------------------------------
            */

            if ($telephone !== '') {

                $stmt = $pdo->prepare("
                    SELECT id_utilisateur
                    FROM utilisateurs
                    WHERE telephone = ?
                    LIMIT 1
                ");

                $stmt->execute([$telephone]);

                if ($stmt->fetch()) {
                    adminUserJson([
                        'success' => false,
                        'message' => 'Ce numéro de téléphone est déjà utilisé.'
                    ], 409);
                }
            } else {
                $telephone = null;
            }

            $hash = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            $stmt = $pdo->prepare("
                INSERT INTO utilisateurs
                (
                    nom,
                    prenom,
                    email,
                    telephone,
                    mot_de_passe,
                    type_utilisateur,
                    statut_compte
                )
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $nom,
                $prenom,
                $email,
                $telephone,
                $hash,
                $type,
                $status
            ]);

            $newId = (int) $pdo->lastInsertId();

            adminUserJson([
                'success' => true,
                'message' => 'Utilisateur créé avec succès.',
                'id_utilisateur' => $newId,
                'temporary_password' => $password
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | MODIFIER
        |--------------------------------------------------------------------------
        */

        if ($action === 'modifier') {

            $id        = (int) ($_POST['id_utilisateur'] ?? 0);
            $nom       = cleanUserValue($_POST['nom'] ?? '');
            $prenom    = cleanUserValue($_POST['prenom'] ?? '');
            $email     = strtolower(cleanUserValue($_POST['email'] ?? ''));
            $telephone = cleanUserValue($_POST['telephone'] ?? '');
            $type      = cleanUserValue($_POST['type_utilisateur'] ?? '');
            $status    = cleanUserValue($_POST['statut_compte'] ?? '');

            if ($id <= 0) {
                adminUserJson([
                    'success' => false,
                    'message' => 'Utilisateur invalide.'
                ], 422);
            }

            if ($nom === '' || $prenom === '') {
                adminUserJson([
                    'success' => false,
                    'message' => 'Le nom et le prénom sont obligatoires.'
                ], 422);
            }

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                adminUserJson([
                    'success' => false,
                    'message' => 'Adresse e-mail invalide.'
                ], 422);
            }

            if (!validUserType($type) || !validUserStatus($status)) {
                adminUserJson([
                    'success' => false,
                    'message' => 'Type ou statut invalide.'
                ], 422);
            }

            /*
            |--------------------------------------------------------------------------
            | L'utilisateur existe ?
            |--------------------------------------------------------------------------
            */

            $stmt = $pdo->prepare("
                SELECT id_utilisateur
                FROM utilisateurs
                WHERE id_utilisateur = ?
                LIMIT 1
            ");

            $stmt->execute([$id]);

            if (!$stmt->fetch()) {
                adminUserJson([
                    'success' => false,
                    'message' => 'Utilisateur introuvable.'
                ], 404);
            }

            /*
            |--------------------------------------------------------------------------
            | Email déjà utilisé
            |--------------------------------------------------------------------------
            */

            $stmt = $pdo->prepare("
                SELECT id_utilisateur
                FROM utilisateurs
                WHERE email = ?
                  AND id_utilisateur <> ?
                LIMIT 1
            ");

            $stmt->execute([$email, $id]);

            if ($stmt->fetch()) {
                adminUserJson([
                    'success' => false,
                    'message' => 'Cette adresse e-mail est déjà utilisée.'
                ], 409);
            }

            /*
            |--------------------------------------------------------------------------
            | Téléphone déjà utilisé
            |--------------------------------------------------------------------------
            */

            if ($telephone !== '') {

                $stmt = $pdo->prepare("
                    SELECT id_utilisateur
                    FROM utilisateurs
                    WHERE telephone = ?
                      AND id_utilisateur <> ?
                    LIMIT 1
                ");

                $stmt->execute([$telephone, $id]);

                if ($stmt->fetch()) {
                    adminUserJson([
                        'success' => false,
                        'message' => 'Ce numéro de téléphone est déjà utilisé.'
                    ], 409);
                }

            } else {
                $telephone = null;
            }

            /*
            |--------------------------------------------------------------------------
            | Protection du compte administrateur connecté
            |--------------------------------------------------------------------------
            */

            $currentUserId = (int) (
                $user['id_utilisateur'] ??
                $user['id'] ??
                0
            );

            if ($id === $currentUserId && $status === 'bloque') {
                adminUserJson([
                    'success' => false,
                    'message' => 'Vous ne pouvez pas bloquer votre propre compte administrateur.'
                ], 403);
            }

            if ($id === $currentUserId && $type !== 'admin') {
                adminUserJson([
                    'success' => false,
                    'message' => 'Vous ne pouvez pas retirer votre propre rôle administrateur.'
                ], 403);
            }

            $stmt = $pdo->prepare("
                UPDATE utilisateurs
                SET
                    nom = ?,
                    prenom = ?,
                    email = ?,
                    telephone = ?,
                    type_utilisateur = ?,
                    statut_compte = ?
                WHERE id_utilisateur = ?
            ");

            $stmt->execute([
                $nom,
                $prenom,
                $email,
                $telephone,
                $type,
                $status,
                $id
            ]);

            adminUserJson([
                'success' => true,
                'message' => 'Utilisateur modifié avec succès.'
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | CHANGER STATUT
        |--------------------------------------------------------------------------
        */

        if ($action === 'changer_statut') {

            $id = (int) ($_POST['id_utilisateur'] ?? 0);
            $status = cleanUserValue($_POST['statut_compte'] ?? '');

            if ($id <= 0 || !validUserStatus($status)) {
                adminUserJson([
                    'success' => false,
                    'message' => 'Paramètres invalides.'
                ], 422);
            }

            $currentUserId = (int) (
                $user['id_utilisateur'] ??
                $user['id'] ??
                0
            );

            if (
                $id === $currentUserId &&
                $status === 'bloque'
            ) {
                adminUserJson([
                    'success' => false,
                    'message' => 'Vous ne pouvez pas bloquer votre propre compte.'
                ], 403);
            }

            $stmt = $pdo->prepare("
                SELECT id_utilisateur
                FROM utilisateurs
                WHERE id_utilisateur = ?
                LIMIT 1
            ");

            $stmt->execute([$id]);

            if (!$stmt->fetch()) {
                adminUserJson([
                    'success' => false,
                    'message' => 'Utilisateur introuvable.'
                ], 404);
            }

            $stmt = $pdo->prepare("
                UPDATE utilisateurs
                SET statut_compte = ?
                WHERE id_utilisateur = ?
            ");

            $stmt->execute([
                $status,
                $id
            ]);

            adminUserJson([
                'success' => true,
                'message' => 'Statut mis à jour avec succès.',
                'statut_compte' => $status
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | RÉINITIALISER MOT DE PASSE
        |--------------------------------------------------------------------------
        */

        if ($action === 'reinitialiser_mot_de_passe') {

            $id = (int) ($_POST['id_utilisateur'] ?? 0);

            if ($id <= 0) {
                adminUserJson([
                    'success' => false,
                    'message' => 'Utilisateur invalide.'
                ], 422);
            }

            $stmt = $pdo->prepare("
                SELECT id_utilisateur
                FROM utilisateurs
                WHERE id_utilisateur = ?
                LIMIT 1
            ");

            $stmt->execute([$id]);

            if (!$stmt->fetch()) {
                adminUserJson([
                    'success' => false,
                    'message' => 'Utilisateur introuvable.'
                ], 404);
            }

            $newPassword = generateTemporaryPassword();

            $hash = password_hash(
                $newPassword,
                PASSWORD_DEFAULT
            );

            $stmt = $pdo->prepare("
                UPDATE utilisateurs
                SET mot_de_passe = ?
                WHERE id_utilisateur = ?
            ");

            $stmt->execute([
                $hash,
                $id
            ]);

            adminUserJson([
                'success' => true,
                'message' => 'Mot de passe réinitialisé.',
                'temporary_password' => $newPassword
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | SUPPRIMER
        |--------------------------------------------------------------------------
        */

        if ($action === 'supprimer') {

            $id = (int) ($_POST['id_utilisateur'] ?? 0);

            if ($id <= 0) {
                adminUserJson([
                    'success' => false,
                    'message' => 'Utilisateur invalide.'
                ], 422);
            }

            $currentUserId = (int) (
                $user['id_utilisateur'] ??
                $user['id'] ??
                0
            );

            if ($id === $currentUserId) {
                adminUserJson([
                    'success' => false,
                    'message' => 'Vous ne pouvez pas supprimer votre propre compte.'
                ], 403);
            }

            /*
            |--------------------------------------------------------------------------
            | Vérifier l'existence
            |--------------------------------------------------------------------------
            */

            $stmt = $pdo->prepare("
                SELECT
                    id_utilisateur,
                    type_utilisateur
                FROM utilisateurs
                WHERE id_utilisateur = ?
                LIMIT 1
            ");

            $stmt->execute([$id]);

            $target = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$target) {
                adminUserJson([
                    'success' => false,
                    'message' => 'Utilisateur introuvable.'
                ], 404);
            }

            /*
            |--------------------------------------------------------------------------
            | Empêcher la suppression du dernier administrateur
            |--------------------------------------------------------------------------
            */

            if ($target['type_utilisateur'] === 'admin') {

                $stmt = $pdo->query("
                    SELECT COUNT(*)
                    FROM utilisateurs
                    WHERE type_utilisateur = 'admin'
                ");

                $adminCount = (int) $stmt->fetchColumn();

                if ($adminCount <= 1) {
                    adminUserJson([
                        'success' => false,
                        'message' => 'Impossible de supprimer le dernier administrateur de la plateforme.'
                    ], 403);
                }
            }

            $stmt = $pdo->prepare("
                DELETE FROM utilisateurs
                WHERE id_utilisateur = ?
            ");

            $stmt->execute([$id]);

            adminUserJson([
                'success' => true,
                'message' => 'Utilisateur supprimé avec succès.'
            ]);
        }

        adminUserJson([
            'success' => false,
            'message' => 'Action inconnue.'
        ], 400);
} catch (Throwable $e) {

    adminUserJson([
        'success' => false,
        'message' => $e->getMessage(),
        'file' => basename($e->getFile()),
        'line' => $e->getLine()
    ], 500);
}
}
?>

<link rel="stylesheet"
      href="<?= htmlspecialchars($baseUrl) ?>assets/css/admin/utilisateurs.css">

<div
    class="users-page"
    id="adminUtilisateursPage"
    data-current-user-id="<?= (int) ($user['id_utilisateur'] ?? $user['id'] ?? 0) ?>"
    data-csrf-token="<?= htmlspecialchars($csrfToken) ?>"
    data-action-url="<?= htmlspecialchars($baseUrl) ?>pages/admin/views/utilisateurs.php"
>

    <!-- =========================================================
         HEADER
    ========================================================== -->

    <section class="users-header">

        <div class="users-header-content">

            <div>
                <div class="users-title-line">

                    <div class="users-title-icon">
                        <i class="fa-solid fa-users"></i>
                    </div>

                    <div>
                        <h1>Utilisateurs</h1>

                        <p>
                            Gérez les comptes administrateurs,
                            recruteurs et candidats de la plateforme.
                        </p>
                    </div>

                </div>
            </div>

            <div class="users-header-actions">

                <button
                    type="button"
                    class="users-btn users-btn-light"
                    id="users-refresh-btn"
                    title="Actualiser"
                >
                    <i class="fa-solid fa-rotate"></i>
                    <span>Actualiser</span>
                </button>

                <button
                    type="button"
                    class="users-btn users-btn-primary"
                    id="users-add-btn"
                >
                    <i class="fa-solid fa-user-plus"></i>
                    <span>Ajouter un utilisateur</span>
                </button>

            </div>

        </div>

    </section>


    <!-- =========================================================
         STATISTIQUES
    ========================================================== -->

    <section class="users-stats">

        <div class="users-stat-card">

            <div class="users-stat-icon total">
                <i class="fa-solid fa-users"></i>
            </div>

            <div>
                <span>Total utilisateurs</span>
                <strong id="stat-total">0</strong>
            </div>

        </div>


        <div class="users-stat-card">

            <div class="users-stat-icon success">
                <i class="fa-solid fa-circle-check"></i>
            </div>

            <div>
                <span>Actifs</span>
                <strong id="stat-actifs">0</strong>
            </div>

        </div>


        <div class="users-stat-card">

            <div class="users-stat-icon danger">
                <i class="fa-solid fa-user-lock"></i>
            </div>

            <div>
                <span>Bloqués</span>
                <strong id="stat-bloques">0</strong>
            </div>

        </div>


        <div class="users-stat-card">

            <div class="users-stat-icon warning">
                <i class="fa-solid fa-clock"></i>
            </div>

            <div>
                <span>En attente</span>
                <strong id="stat-attentes">0</strong>
            </div>

        </div>

    </section>


    <!-- =========================================================
         RÉPARTITION
    ========================================================== -->

    <section class="users-distribution">

        <div class="distribution-item">
            <span class="distribution-dot admin"></span>
            <span>Administrateurs</span>
            <strong id="stat-admins">0</strong>
        </div>

        <div class="distribution-item">
            <span class="distribution-dot recruteur"></span>
            <span>Recruteurs</span>
            <strong id="stat-recruteurs">0</strong>
        </div>

        <div class="distribution-item">
            <span class="distribution-dot candidat"></span>
            <span>Candidats</span>
            <strong id="stat-candidats">0</strong>
        </div>

    </section>


    <!-- =========================================================
         TOOLBAR
    ========================================================== -->

    <section class="users-toolbar">

        <div class="users-search">

            <i class="fa-solid fa-magnifying-glass"></i>

            <input
                type="search"
                id="user-search"
                placeholder="Rechercher par nom, email ou téléphone..."
                autocomplete="off"
            >

            <button
                type="button"
                id="user-search-clear"
                class="users-search-clear"
                title="Effacer"
                hidden
            >
                <i class="fa-solid fa-xmark"></i>
            </button>

        </div>


        <div class="users-filter">

            <select id="filter-type">

                <option value="">
                    Tous les profils
                </option>

                <option value="admin">
                    Administrateurs
                </option>

                <option value="recruteur">
                    Recruteurs
                </option>

                <option value="candidat">
                    Candidats
                </option>

            </select>

        </div>


        <div class="users-filter">

            <select id="filter-statut">

                <option value="">
                    Tous les statuts
                </option>

                <option value="actif">
                    Actifs
                </option>

                <option value="bloque">
                    Bloqués
                </option>

                <option value="en_attente">
                    En attente
                </option>

            </select>

        </div>


        <button
            type="button"
            class="users-btn users-btn-filter-reset"
            id="users-reset-filters"
        >
            <i class="fa-solid fa-filter-circle-xmark"></i>
            Réinitialiser
        </button>

    </section>


    <!-- =========================================================
         TABLE DESKTOP
    ========================================================== -->

    <section class="users-table-card">

        <div class="users-table-wrapper">

            <table class="users-table" id="users-table">

                <thead>

                    <tr>

                        <th>Utilisateur</th>
                        <th>Contact</th>
                        <th>Profil</th>
                        <th>Statut</th>
                        <th>Inscription</th>
                        <th class="users-actions-column">Actions</th>

                    </tr>

                </thead>

                <tbody id="users-table-body"></tbody>

            </table>

        </div>

        <div
            id="users-loading"
            class="users-state"
            hidden
        >
            <div class="users-spinner"></div>
            <p>Chargement des utilisateurs...</p>
        </div>

        <div
            id="users-empty"
            class="users-state users-empty"
            hidden
        >
            <div class="users-empty-icon">
                <i class="fa-solid fa-user-slash"></i>
            </div>

            <h3>Aucun utilisateur trouvé</h3>

            <p>
                Aucun compte ne correspond à votre recherche.
            </p>
        </div>

    </section>


    <!-- =========================================================
         CARTES MOBILE
    ========================================================== -->

    <section
        class="users-cards"
        id="users-cards"
    ></section>


    <!-- =========================================================
         OVERLAY
    ========================================================== -->

    <div
        class="users-panel-overlay"
        id="panel-overlay"
        hidden
    ></div>


    <!-- =========================================================
         PANEL AJOUT
    ========================================================== -->

    <aside
        class="users-side-panel"
        id="panel-add-user"
        aria-hidden="true"
    >

        <div class="users-panel-header">

            <div>
                <span class="users-panel-eyebrow">
                    Administration
                </span>

                <h2>
                    Ajouter un utilisateur
                </h2>

                <p>
                    Créez un nouveau compte sur la plateforme.
                </p>
            </div>

            <button
                type="button"
                class="users-panel-close"
                data-close-panel
            >
                <i class="fa-solid fa-xmark"></i>
            </button>

        </div>


        <form id="form-add-user" class="users-form">

            <div class="users-form-avatar">
                <div class="users-avatar-preview">
                    <i class="fa-solid fa-user"></i>
                </div>
            </div>


            <div class="users-form-grid">

                <div class="users-field">

                    <label for="add-prenom">
                        Prénom <span>*</span>
                    </label>

                    <input
                        type="text"
                        id="add-prenom"
                        name="prenom"
                        required
                        maxlength="100"
                    >

                </div>


                <div class="users-field">

                    <label for="add-nom">
                        Nom <span>*</span>
                    </label>

                    <input
                        type="text"
                        id="add-nom"
                        name="nom"
                        required
                        maxlength="100"
                    >

                </div>


                <div class="users-field users-field-full">

                    <label for="add-email">
                        Adresse e-mail <span>*</span>
                    </label>

                    <input
                        type="email"
                        id="add-email"
                        name="email"
                        required
                        maxlength="150"
                    >

                </div>


                <div class="users-field">

                    <label for="add-telephone">
                        Téléphone
                    </label>

                    <input
                        type="text"
                        id="add-telephone"
                        name="telephone"
                        maxlength="30"
                    >

                </div>


                <div class="users-field">

                    <label for="add-type">
                        Profil <span>*</span>
                    </label>

                    <select
                        id="add-type"
                        name="type_utilisateur"
                        required
                    >
                        <option value="candidat">
                            Candidat
                        </option>

                        <option value="recruteur">
                            Recruteur
                        </option>

                        <option value="admin">
                            Administrateur
                        </option>
                    </select>

                </div>


                <div class="users-field">

                    <label for="add-statut">
                        Statut <span>*</span>
                    </label>

                    <select
                        id="add-statut"
                        name="statut_compte"
                        required
                    >
                        <option value="actif">
                            Actif
                        </option>

                        <option value="en_attente">
                            En attente
                        </option>

                        <option value="bloque">
                            Bloqué
                        </option>
                    </select>

                </div>


                <div class="users-field users-field-full">

                    <label for="add-password">
                        Mot de passe
                    </label>

                    <div class="users-password-input">

                        <input
                            type="password"
                            id="add-password"
                            name="mot_de_passe"
                            minlength="8"
                            placeholder="Laisser vide pour générer automatiquement"
                        >

                        <button
                            type="button"
                            class="users-password-toggle"
                            data-password-toggle="add-password"
                        >
                            <i class="fa-solid fa-eye"></i>
                        </button>

                    </div>

                    <small>
                        Si vide, un mot de passe temporaire sécurisé sera généré.
                    </small>

                </div>

            </div>


            <div class="users-panel-footer">

                <button
                    type="button"
                    class="users-btn users-btn-light"
                    data-close-panel
                >
                    Annuler
                </button>

                <button
                    type="submit"
                    class="users-btn users-btn-primary"
                >
                    <i class="fa-solid fa-user-plus"></i>
                    Créer le compte
                </button>

            </div>

        </form>

    </aside>


    <!-- =========================================================
         PANEL MODIFICATION
    ========================================================== -->

    <aside
        class="users-side-panel"
        id="panel-edit-user"
        aria-hidden="true"
    >

        <div class="users-panel-header">

            <div>
                <span class="users-panel-eyebrow">
                    Administration
                </span>

                <h2>
                    Modifier l'utilisateur
                </h2>

                <p>
                    Mettez à jour les informations du compte.
                </p>
            </div>

            <button
                type="button"
                class="users-panel-close"
                data-close-panel
            >
                <i class="fa-solid fa-xmark"></i>
            </button>

        </div>


        <form id="form-edit-user" class="users-form">

            <input
                type="hidden"
                name="id_utilisateur"
                id="edit-id"
            >


            <div class="users-form-avatar">

                <div
                    class="users-avatar-preview"
                    id="edit-avatar"
                >
                    U
                </div>

                <div>
                    <strong id="edit-user-name-preview">
                        Utilisateur
                    </strong>

                    <span id="edit-user-email-preview">
                        —
                    </span>
                </div>

            </div>


            <div class="users-form-grid">

                <div class="users-field">

                    <label for="edit-prenom">
                        Prénom <span>*</span>
                    </label>

                    <input
                        type="text"
                        id="edit-prenom"
                        name="prenom"
                        required
                        maxlength="100"
                    >

                </div>


                <div class="users-field">

                    <label for="edit-nom">
                        Nom <span>*</span>
                    </label>

                    <input
                        type="text"
                        id="edit-nom"
                        name="nom"
                        required
                        maxlength="100"
                    >

                </div>


                <div class="users-field users-field-full">

                    <label for="edit-email">
                        Adresse e-mail <span>*</span>
                    </label>

                    <input
                        type="email"
                        id="edit-email"
                        name="email"
                        required
                        maxlength="150"
                    >

                </div>


                <div class="users-field">

                    <label for="edit-telephone">
                        Téléphone
                    </label>

                    <input
                        type="text"
                        id="edit-telephone"
                        name="telephone"
                        maxlength="30"
                    >

                </div>


                <div class="users-field">

                    <label for="edit-type">
                        Profil <span>*</span>
                    </label>

                    <select
                        id="edit-type"
                        name="type_utilisateur"
                        required
                    >
                        <option value="candidat">
                            Candidat
                        </option>

                        <option value="recruteur">
                            Recruteur
                        </option>

                        <option value="admin">
                            Administrateur
                        </option>
                    </select>

                </div>


                <div class="users-field">

                    <label for="edit-statut">
                        Statut <span>*</span>
                    </label>

                    <select
                        id="edit-statut"
                        name="statut_compte"
                        required
                    >
                        <option value="actif">
                            Actif
                        </option>

                        <option value="en_attente">
                            En attente
                        </option>

                        <option value="bloque">
                            Bloqué
                        </option>
                    </select>

                </div>

            </div>


            <div class="users-panel-footer">

                <button
                    type="button"
                    class="users-btn users-btn-light"
                    data-close-panel
                >
                    Annuler
                </button>

                <button
                    type="submit"
                    class="users-btn users-btn-primary"
                >
                    <i class="fa-solid fa-floppy-disk"></i>
                    Enregistrer
                </button>

            </div>

        </form>

    </aside>


    <!-- =========================================================
         PANEL VOIR
    ========================================================== -->

    <aside
        class="users-side-panel users-view-panel"
        id="panel-view-user"
        aria-hidden="true"
    >

        <div class="users-panel-header">

            <div>
                <span class="users-panel-eyebrow">
                    Profil utilisateur
                </span>

                <h2>
                    Détails du compte
                </h2>
            </div>

            <button
                type="button"
                class="users-panel-close"
                data-close-panel
            >
                <i class="fa-solid fa-xmark"></i>
            </button>

        </div>


        <div class="users-view-body">

            <div class="users-view-profile">

                <div
                    class="users-view-avatar"
                    id="view-avatar"
                >
                    U
                </div>

                <h3 id="view-name">
                    —
                </h3>

                <p id="view-email">
                    —
                </p>

                <div id="view-status"></div>

            </div>


            <div class="users-details-list">

                <div class="users-detail">

                    <span>
                        <i class="fa-solid fa-id-card"></i>
                        Identifiant
                    </span>

                    <strong id="view-id">
                        —
                    </strong>

                </div>


                <div class="users-detail">

                    <span>
                        <i class="fa-solid fa-user-tag"></i>
                        Profil
                    </span>

                    <strong id="view-type">
                        —
                    </strong>

                </div>


                <div class="users-detail">

                    <span>
                        <i class="fa-solid fa-phone"></i>
                        Téléphone
                    </span>

                    <strong id="view-phone">
                        —
                    </strong>

                </div>


                <div class="users-detail">

                    <span>
                        <i class="fa-solid fa-calendar-plus"></i>
                        Date d'inscription
                    </span>

                    <strong id="view-created">
                        —
                    </strong>

                </div>


                <div class="users-detail">

                    <span>
                        <i class="fa-solid fa-clock-rotate-left"></i>
                        Dernière modification
                    </span>

                    <strong id="view-updated">
                        —
                    </strong>

                </div>

            </div>


            <div class="users-view-actions">

                <button
                    type="button"
                    class="users-btn users-btn-primary"
                    id="view-edit-btn"
                >
                    <i class="fa-solid fa-pen"></i>
                    Modifier
                </button>

                <button
                    type="button"
                    class="users-btn users-btn-light"
                    id="view-reset-password-btn"
                >
                    <i class="fa-solid fa-key"></i>
                    Réinitialiser le mot de passe
                </button>

            </div>

        </div>

    </aside>


    <!-- =========================================================
         TOAST
    ========================================================== -->

    <div
        class="users-toast"
        id="users-toast"
        aria-live="polite"
    >

        <div class="users-toast-icon">
            <i class="fa-solid fa-check"></i>
        </div>

        <div>
            <strong id="users-toast-title">
                Succès
            </strong>

            <span id="users-toast-message">
                Opération effectuée.
            </span>
        </div>

        <button
            type="button"
            id="users-toast-close"
        >
            <i class="fa-solid fa-xmark"></i>
        </button>

    </div>


    <!-- =========================================================
         CONFIRMATION
    ========================================================== -->

    <div
        class="users-confirmation-modal"
        id="users-confirmation-modal"
        hidden
    >

        <div class="users-confirmation-backdrop"></div>

        <div class="users-confirmation-dialog">

            <div
                class="users-confirmation-icon"
                id="confirmation-icon"
            >
                <i class="fa-solid fa-triangle-exclamation"></i>
            </div>

            <h3 id="confirmation-title">
                Confirmation
            </h3>

            <p id="confirmation-message">
                Êtes-vous sûr de vouloir continuer ?
            </p>

            <div class="users-confirmation-actions">

                <button
                    type="button"
                    class="users-btn users-btn-light"
                    id="confirmation-cancel"
                >
                    Annuler
                </button>

                <button
                    type="button"
                    class="users-btn users-btn-danger"
                    id="confirmation-submit"
                >
                    Confirmer
                </button>

            </div>

        </div>

    </div>

</div>

<script>
    if (typeof window.initUtilisateursAdminPage !== 'function') {
        const script = document.createElement('script');
        script.src = "<?= htmlspecialchars($baseUrl) ?>assets/js/admin/utilisateurs.js";
        script.onload = function () {
            if (typeof window.initUtilisateursAdminPage === 'function') {
                window.initUtilisateursAdminPage();
            }
        };
        document.head.appendChild(script);
    }
</script>
