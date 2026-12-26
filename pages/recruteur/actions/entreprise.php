<?php

declare(strict_types=1);

require_once __DIR__ . "/../../../config/config.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../config/check_auth.php";

header('Content-Type: application/json; charset=utf-8');

try {

    $user = checkAuth(['recruteur']);
    $pdo  = Database::connect();

    $idUtilisateur = (int) (
        $user['id_utilisateur']
        ?? $user['id']
        ?? 0
    );

    if ($idUtilisateur <= 0) {
        throw new RuntimeException(
            "Utilisateur introuvable."
        );
    }

    /*
    |--------------------------------------------------------------------------
    | RÉCUPÉRER L'ENTREPRISE DU RECRUTEUR
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        SELECT *
        FROM entreprises
        WHERE id_utilisateur = ?
        LIMIT 1
    ");

    $stmt->execute([$idUtilisateur]);

    $entreprise = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$entreprise) {
        throw new RuntimeException(
            "Aucune entreprise n'est associée à votre compte."
        );
    }

    $action = $_POST['action'] ?? '';

    /*
    |--------------------------------------------------------------------------
    | MODIFIER L'ENTREPRISE
    |--------------------------------------------------------------------------
    */

    if ($action === 'update') {

        $nom = trim(
            (string) ($_POST['nom'] ?? '')
        );

        $secteur = trim(
            (string) ($_POST['secteur'] ?? '')
        );

        $adresse = trim(
            (string) ($_POST['adresse'] ?? '')
        );

        $telephone = trim(
            (string) ($_POST['telephone'] ?? '')
        );

        $email = trim(
            (string) ($_POST['email'] ?? '')
        );

        $siteWeb = trim(
            (string) ($_POST['site_web'] ?? '')
        );

        $description = trim(
            (string) ($_POST['description'] ?? '')
        );

        $anneeCreation = trim(
            (string) ($_POST['annee_creation'] ?? '')
        );

        /*
        |--------------------------------------------------------------------------
        | VALIDATIONS
        |--------------------------------------------------------------------------
        */

        if ($nom === '') {
            throw new RuntimeException(
                "Le nom de l'entreprise est obligatoire."
            );
        }

        if (mb_strlen($nom) > 150) {
            throw new RuntimeException(
                "Le nom de l'entreprise est trop long."
            );
        }

        if ($secteur !== '' && mb_strlen($secteur) > 100) {
            throw new RuntimeException(
                "Le secteur d'activité est trop long."
            );
        }

        if ($adresse !== '' && mb_strlen($adresse) > 255) {
            throw new RuntimeException(
                "L'adresse est trop longue."
            );
        }

        if ($telephone !== '' && mb_strlen($telephone) > 30) {
            throw new RuntimeException(
                "Le numéro de téléphone est trop long."
            );
        }

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException(
                "L'adresse email de l'entreprise est invalide."
            );
        }

        if ($siteWeb !== '') {

            if (
                !filter_var(
                    $siteWeb,
                    FILTER_VALIDATE_URL
                )
            ) {
                throw new RuntimeException(
                    "L'adresse du site web est invalide."
                );
            }
        }

        if ($anneeCreation !== '') {

            $annee = (int) $anneeCreation;
            $anneeActuelle = (int) date('Y');

            if (
                $annee < 1800
                || $annee > $anneeActuelle
            ) {
                throw new RuntimeException(
                    "L'année de création est invalide."
                );
            }
        }

        if (mb_strlen($description) > 5000) {
            throw new RuntimeException(
                "La description est trop longue."
            );
        }

        /*
        |--------------------------------------------------------------------------
        | VÉRIFIER L'EMAIL
        |--------------------------------------------------------------------------
        */

        if ($email !== '') {

            $stmtEmail = $pdo->prepare("
                SELECT id_entreprise
                FROM entreprises
                WHERE email = ?
                  AND id_entreprise <> ?
                LIMIT 1
            ");

            $stmtEmail->execute([
                $email,
                (int) $entreprise['id_entreprise']
            ]);

            if ($stmtEmail->fetch()) {
                throw new RuntimeException(
                    "Cet email est déjà utilisé par une autre entreprise."
                );
            }
        }

        /*
        |--------------------------------------------------------------------------
        | UPDATE
        |--------------------------------------------------------------------------
        */

        $stmtUpdate = $pdo->prepare("
            UPDATE entreprises
            SET
                nom = :nom,
                secteur = :secteur,
                adresse = :adresse,
                telephone = :telephone,
                email = :email,
                description = :description,
                site_web = :site_web,
                annee_creation = :annee_creation
            WHERE id_entreprise = :id_entreprise
              AND id_utilisateur = :id_utilisateur
        ");

        $stmtUpdate->execute([

            ':nom' =>
                $nom,

            ':secteur' =>
                $secteur !== ''
                    ? $secteur
                    : null,

            ':adresse' =>
                $adresse !== ''
                    ? $adresse
                    : null,

            ':telephone' =>
                $telephone !== ''
                    ? $telephone
                    : null,

            ':email' =>
                $email !== ''
                    ? $email
                    : null,

            ':description' =>
                $description !== ''
                    ? $description
                    : null,

            ':site_web' =>
                $siteWeb !== ''
                    ? $siteWeb
                    : null,

            ':annee_creation' =>
                $anneeCreation !== ''
                    ? (int) $anneeCreation
                    : null,

            ':id_entreprise' =>
                (int) $entreprise['id_entreprise'],

            ':id_utilisateur' =>
                $idUtilisateur
        ]);

        echo json_encode([
            'success' => true,
            'message' =>
                "Les informations de l'entreprise ont été mises à jour."
        ]);

        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | UPLOAD LOGO
    |--------------------------------------------------------------------------
    */

    if ($action === 'upload_logo') {

        if (
            !isset($_FILES['logo'])
            || $_FILES['logo']['error'] !== UPLOAD_ERR_OK
        ) {
            throw new RuntimeException(
                "Aucun logo valide n'a été envoyé."
            );
        }

        $file = $_FILES['logo'];

        /*
        |--------------------------------------------------------------------------
        | LIMITE
        |--------------------------------------------------------------------------
        */

        if ($file['size'] > 5 * 1024 * 1024) {
            throw new RuntimeException(
                "Le logo ne doit pas dépasser 5 Mo."
            );
        }

        /*
        |--------------------------------------------------------------------------
        | TYPE MIME
        |--------------------------------------------------------------------------
        */

        $finfo = new finfo(FILEINFO_MIME_TYPE);

        $mime = $finfo->file(
            $file['tmp_name']
        );

        $typesAutorises = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp'
        ];

        if (!isset($typesAutorises[$mime])) {
            throw new RuntimeException(
                "Format de logo non autorisé. Utilisez JPG, PNG ou WEBP."
            );
        }

        /*
        |--------------------------------------------------------------------------
        | DOSSIER
        |--------------------------------------------------------------------------
        */

        $uploadDir =
            __DIR__
            . "/../../../uploads/entreprises/";

        if (!is_dir($uploadDir)) {

            if (!mkdir($uploadDir, 0755, true)) {
                throw new RuntimeException(
                    "Impossible de créer le dossier des logos."
                );
            }
        }

        /*
        |--------------------------------------------------------------------------
        | NOM DU FICHIER
        |--------------------------------------------------------------------------
        */

        $extension =
            $typesAutorises[$mime];

        $filename =
            'entreprise_'
            . (int) $entreprise['id_entreprise']
            . '_'
            . bin2hex(random_bytes(8))
            . '.'
            . $extension;

        $destination =
            $uploadDir . $filename;

        /*
        |--------------------------------------------------------------------------
        | DÉPLACEMENT
        |--------------------------------------------------------------------------
        */

        if (
            !move_uploaded_file(
                $file['tmp_name'],
                $destination
            )
        ) {
            throw new RuntimeException(
                "Impossible d'enregistrer le logo."
            );
        }

        /*
        |--------------------------------------------------------------------------
        | SUPPRIMER L'ANCIEN LOGO
        |--------------------------------------------------------------------------
        */

        if (!empty($entreprise['logo'])) {

            $ancienNom =
                basename(
                    (string) $entreprise['logo']
                );

            $ancienFichier =
                $uploadDir . $ancienNom;

            if (
                is_file($ancienFichier)
                && realpath($ancienFichier) !== realpath($destination)
            ) {
                @unlink($ancienFichier);
            }
        }

        /*
        |--------------------------------------------------------------------------
        | BASE DE DONNÉES
        |--------------------------------------------------------------------------
        */

        $stmtLogo = $pdo->prepare("
            UPDATE entreprises
            SET logo = ?
            WHERE id_entreprise = ?
              AND id_utilisateur = ?
        ");

        $stmtLogo->execute([
            $filename,
            (int) $entreprise['id_entreprise'],
            $idUtilisateur
        ]);

        $baseUrl = defined('BASE_URL')
            ? BASE_URL
            : '/reseau/';

        echo json_encode([
            'success' => true,
            'message' => "Logo de l'entreprise mis à jour.",
            'logo_url' =>
                $baseUrl
                . 'uploads/entreprises/'
                . $filename
        ]);

        exit;
    }

    throw new RuntimeException(
        "Action inconnue."
    );

} catch (Throwable $e) {

    http_response_code(400);

    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);

    exit;
}