<?php

require_once __DIR__ . "/database.php";
require_once __DIR__ . "/helpers.php";

/**
 * Récupère le token Bearer
 */
function getBearerToken() {
    $headers = getallheaders();

    if (!isset($headers['Authorization'])) {
        return null;
    }

    if (preg_match('/Bearer\s(\S+)/', $headers['Authorization'], $matches)) {
        return $matches[1];
    }

    return null;
}

/**
 * Middleware principal d'authentification
 */
function auth($pdo) {
    $token = getBearerToken();

    if (!$token) {
        sendResponse(false, "Token manquant");
        exit;
    }

    $stmt = $pdo->prepare("
        SELECT s.*, u.id_utilisateur, u.nom, u.prenom, u.email
        FROM sessions s
        JOIN utilisateurs u ON u.id_utilisateur = s.id_utilisateur
        WHERE s.token = ?
        AND s.statut = 'active'
        AND s.date_expiration > NOW()
    ");

    $stmt->execute([$token]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        sendResponse(false, "Token invalide ou expiré");
        exit;
    }

    // 🔥 update activité
    $pdo->prepare("
        UPDATE sessions
        SET last_activity = NOW()
        WHERE token = ?
    ")->execute([$token]);

    return $user;
}