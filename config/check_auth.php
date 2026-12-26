<?php

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/database.php';

/**
 * Vérifie si l'utilisateur est connecté et autorisé.
 *
 * @param array $rolesAutorises Ex: ['admin'] ou ['candidat'] ou ['admin','recruteur']
 * @return array Retourne les données utilisateur de la session
 */
function checkAuth(array $rolesAutorises = []): array
{
    // 1) Vérifier session utilisateur
    if (
        !isset($_SESSION['user']) ||
        !is_array($_SESSION['user']) ||
        empty($_SESSION['user']['id']) ||
        empty($_SESSION['user']['role']) ||
        empty($_SESSION['user']['statut']) ||
        empty($_SESSION['user']['access_token'])
    ) {
        redirectToLogin();
    }

    $user = $_SESSION['user'];

    // 2) Vérifier statut session
    if ($user['statut'] !== 'actif') {
        destroyAuthSession();
        redirectToLogin();
    }

    // 3) Vérifier rôle autorisé
    if (!empty($rolesAutorises) && !in_array($user['role'], $rolesAutorises, true)) {
        destroyAuthSession();
        redirectToLogin();
    }

    try {
        $pdo = Database::connect();

        // 4) Vérifier en base que la session/token est toujours active
        $stmt = $pdo->prepare("
            SELECT 
                s.id_session,
                s.id_utilisateur,
                s.token,
                s.refresh_token,
                s.statut,
                s.date_expiration,
                u.nom,
                u.prenom,
                u.email,
                u.type_utilisateur,
                u.statut_compte
            FROM sessions s
            INNER JOIN utilisateurs u ON u.id_utilisateur = s.id_utilisateur
            WHERE s.id_utilisateur = ?
              AND s.token = ?
              AND s.statut = 'active'
            LIMIT 1
        ");

        $stmt->execute([
            $user['id'],
            $user['access_token']
        ]);

        $sessionDb = $stmt->fetch(PDO::FETCH_ASSOC);

        // Session inexistante / révoquée
        if (!$sessionDb) {
            destroyAuthSession();
            redirectToLogin();
        }

        // Compte non actif
        if ($sessionDb['statut_compte'] !== 'actif') {
            revokeCurrentSession($user['id'], $user['access_token']);
            destroyAuthSession();
            redirectToLogin();
        }

        // Vérifier rôle réel en base
        if (!empty($rolesAutorises) && !in_array($sessionDb['type_utilisateur'], $rolesAutorises, true)) {
            destroyAuthSession();
            redirectToLogin();
        }

        // Vérifier expiration
        if (!empty($sessionDb['date_expiration']) && strtotime($sessionDb['date_expiration']) < time()) {
            revokeCurrentSession($user['id'], $user['access_token']);
            destroyAuthSession();
            redirectToLogin();
        }

        // Mise à jour activité
        $update = $pdo->prepare("
            UPDATE sessions
            SET last_activity = NOW()
            WHERE id_utilisateur = ? AND token = ?
        ");
        $update->execute([
            $user['id'],
            $user['access_token']
        ]);

        // Synchroniser la session avec les données réelles
        $_SESSION['user'] = [
            'id' => $sessionDb['id_utilisateur'],
            'nom' => $sessionDb['nom'],
            'prenom' => $sessionDb['prenom'],
            'email' => $sessionDb['email'],
            'role' => $sessionDb['type_utilisateur'],
            'statut' => $sessionDb['statut_compte'],
            'access_token' => $user['access_token'],
            'refresh_token' => $user['refresh_token'] ?? null
        ];

        return $_SESSION['user'];

  } catch (PDOException $e) {

    error_log(
        "CHECK_AUTH PDO ERROR : " .
        $e->getMessage() .
        " | CODE=" .
        $e->getCode()
    );

    die(
        "<pre>" .
        "ERREUR CHECK_AUTH\n\n" .
        htmlspecialchars($e->getMessage()) .
        "\n\nCODE : " .
        htmlspecialchars((string)$e->getCode()) .
        "</pre>"
    );
}
}

/**
 * Révoque la session active courante en base.
 */
function revokeCurrentSession(int $idUtilisateur, string $token): void
{
    try {
        $pdo = Database::connect();

        $stmt = $pdo->prepare("
            UPDATE sessions
            SET statut = 'revoquee'
            WHERE id_utilisateur = ? AND token = ?
        ");

        $stmt->execute([$idUtilisateur, $token]);

    } catch (Exception $e) {
        // on ignore l'erreur ici
    }
}

/**
 * Détruit la session PHP locale.
 */
function destroyAuthSession(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();

        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'] ?? '/',
            $params['domain'] ?? '',
            $params['secure'] ?? false,
            $params['httponly'] ?? true
        );
    }

    session_destroy();
}

/**
 * Redirection vers la page login.
 */
function redirectToLogin(): void
{
    header("Location: /reseau/pages/auth/login.php");
    exit;
}