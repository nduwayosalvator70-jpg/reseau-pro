<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/database.php';
require_once __DIR__ . '/../../../config/check_auth.php';

$user = checkAuth(['candidat']);
$pdo  = Database::connect();

$baseUrl = defined('BASE_URL') ? BASE_URL : '/reseau/';

$idUtilisateur = (int) (
    $user['id_utilisateur']
    ?? $user['id']
    ?? 0
);

if ($idUtilisateur <= 0) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => 'Utilisateur non authentifié.'
    ]);
    exit;
}

/*
|--------------------------------------------------------------------------
| CSRF
|--------------------------------------------------------------------------
*/

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (empty($_SESSION['csrf_mes_documents'])) {
    $_SESSION['csrf_mes_documents'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_mes_documents'];

/*
|--------------------------------------------------------------------------
| Configuration upload
|--------------------------------------------------------------------------
*/

$uploadRelativeDir = 'uploads/documents_utilisateur/' . $idUtilisateur . '/';
$uploadAbsoluteDir = dirname(__DIR__, 3) . '/' . $uploadRelativeDir;

$maxFileSize = 5 * 1024 * 1024; // 5 Mo

$allowedExtensions = [
    'pdf',
    'doc',
    'docx'
];

$allowedMimeTypes = [
    'application/pdf',
    'application/msword',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
];

$documentTypes = [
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
| Helpers
|--------------------------------------------------------------------------
*/

function jsonResponse(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );

    exit;
}

function getDocuments(PDO $pdo, int $idUtilisateur): array
{
    $sql = "
        SELECT
            id_document,
            type_document,
            nom_fichier,
            chemin_fichier,
            taille_fichier,
            extension_fichier,
            est_principal,
            statut,
            created_at,
            updated_at
        FROM documents_utilisateur
        WHERE id_utilisateur = ?
          AND statut = 'actif'
        ORDER BY
            est_principal DESC,
            created_at DESC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$idUtilisateur]);

    $documents = [];

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $document) {

        $extension = strtolower((string) ($document['extension_fichier'] ?? ''));

        $documents[] = [
            'id_document' => (int) $document['id_document'],
            'type_document' => $document['type_document'],
            'nom_fichier' => $document['nom_fichier'],
            'chemin_fichier' => $document['chemin_fichier'],
            'url' => BASE_URL . ltrim($document['chemin_fichier'], '/'),
            'taille_fichier' => $document['taille_fichier'] !== null
                ? (int) $document['taille_fichier']
                : 0,
            'extension_fichier' => $extension,
            'est_principal' => (bool) $document['est_principal'],
            'statut' => $document['statut'],
            'created_at' => $document['created_at'],
            'updated_at' => $document['updated_at'],
            'previewable' => $extension === 'pdf'
        ];
    }

    return $documents;
}

function validateCsrf(string $token): void
{
    if (
        empty($_SESSION['csrf_mes_documents']) ||
        !hash_equals($_SESSION['csrf_mes_documents'], $token)
    ) {
        jsonResponse([
            'success' => false,
            'message' => 'Session de sécurité invalide. Veuillez actualiser la page.'
        ], 403);
    }
}

/*
|--------------------------------------------------------------------------
| API interne de Mes documents
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';

    if ($action !== 'list_documents') {

        $postedCsrf = $_POST['csrf_token'] ?? '';

        validateCsrf((string) $postedCsrf);
    }

    /*
    |--------------------------------------------------------------------------
    | Liste
    |--------------------------------------------------------------------------
    */

    if ($action === 'list_documents') {

        $documents = getDocuments($pdo, $idUtilisateur);

        $total = count($documents);

        $totalCv = 0;

        foreach ($documents as $document) {
            if ($document['type_document'] === 'cv') {
                $totalCv++;
            }
        }

        jsonResponse([
            'success' => true,
            'documents' => $documents,
            'stats' => [
                'total' => $total,
                'cv' => $totalCv,
                'autres' => $total - $totalCv
            ]
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Upload
    |--------------------------------------------------------------------------
    */

    if ($action === 'upload_document') {

        global $allowedExtensions;
        global $allowedMimeTypes;
        global $maxFileSize;
        global $documentTypes;
        global $uploadAbsoluteDir;
        global $uploadRelativeDir;

        $typeDocument = trim((string) ($_POST['type_document'] ?? ''));

        if (!array_key_exists($typeDocument, $documentTypes)) {

            jsonResponse([
                'success' => false,
                'message' => 'Type de document invalide.'
            ], 422);
        }

        if (
            !isset($_FILES['document']) ||
            !is_array($_FILES['document'])
        ) {

            jsonResponse([
                'success' => false,
                'message' => 'Veuillez sélectionner un fichier.'
            ], 422);
        }

        $file = $_FILES['document'];

        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {

            $uploadErrors = [
                UPLOAD_ERR_INI_SIZE => 'Le fichier dépasse la taille autorisée par le serveur.',
                UPLOAD_ERR_FORM_SIZE => 'Le fichier est trop volumineux.',
                UPLOAD_ERR_PARTIAL => 'Le fichier a été envoyé partiellement.',
                UPLOAD_ERR_NO_FILE => 'Aucun fichier sélectionné.',
                UPLOAD_ERR_NO_TMP_DIR => 'Dossier temporaire manquant.',
                UPLOAD_ERR_CANT_WRITE => 'Impossible d’écrire le fichier.',
                UPLOAD_ERR_EXTENSION => 'L’upload a été bloqué par une extension serveur.'
            ];

            $errorCode = (int) $file['error'];

            jsonResponse([
                'success' => false,
                'message' => $uploadErrors[$errorCode]
                    ?? 'Erreur lors de l’envoi du fichier.'
            ], 422);
        }

        $fileSize = (int) ($file['size'] ?? 0);

        if ($fileSize <= 0) {

            jsonResponse([
                'success' => false,
                'message' => 'Le fichier est vide.'
            ], 422);
        }

        if ($fileSize > $maxFileSize) {

            jsonResponse([
                'success' => false,
                'message' => 'Le fichier ne doit pas dépasser 5 Mo.'
            ], 422);
        }

        $originalName = basename(
            (string) ($file['name'] ?? 'document')
        );

        $extension = strtolower(
            pathinfo($originalName, PATHINFO_EXTENSION)
        );

        if (!in_array($extension, $allowedExtensions, true)) {

            jsonResponse([
                'success' => false,
                'message' => 'Format non autorisé. Utilisez PDF, DOC ou DOCX.'
            ], 422);
        }

        /*
        |--------------------------------------------------------------------------
        | Vérification MIME
        |--------------------------------------------------------------------------
        */

        if (!class_exists('finfo')) {

            jsonResponse([
                'success' => false,
                'message' => 'La vérification du fichier n’est pas disponible sur ce serveur.'
            ], 500);
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);

        $mimeType = $finfo->file(
            (string) $file['tmp_name']
        );

        if (!in_array($mimeType, $allowedMimeTypes, true)) {

            jsonResponse([
                'success' => false,
                'message' => 'Le contenu du fichier ne correspond pas à un document autorisé.'
            ], 422);
        }

        /*
        |--------------------------------------------------------------------------
        | Création du dossier utilisateur
        |--------------------------------------------------------------------------
        */

        if (!is_dir($uploadAbsoluteDir)) {

            if (!mkdir($uploadAbsoluteDir, 0755, true)) {

                jsonResponse([
                    'success' => false,
                    'message' => 'Impossible de créer le dossier de stockage.'
                ], 500);
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Nom sécurisé
        |--------------------------------------------------------------------------
        */

        try {
            $randomPart = bin2hex(random_bytes(12));
        } catch (Throwable $e) {
            $randomPart = uniqid('', true);
        }

        $safeFilename =
            'document_' .
            $idUtilisateur .
            '_' .
            $randomPart .
            '.' .
            $extension;

        $destination = $uploadAbsoluteDir . $safeFilename;

        if (!move_uploaded_file(
            (string) $file['tmp_name'],
            $destination
        )) {

            jsonResponse([
                'success' => false,
                'message' => 'Impossible d’enregistrer le fichier.'
            ], 500);
        }

        /*
        |--------------------------------------------------------------------------
        | CV principal
        |--------------------------------------------------------------------------
        */

        $setPrincipal = (
            $typeDocument === 'cv' &&
            isset($_POST['est_principal']) &&
            $_POST['est_principal'] === '1'
        );

        /*
        | Si c'est le premier CV, il devient automatiquement principal.
        */

        if ($typeDocument === 'cv' && !$setPrincipal) {

            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM documents_utilisateur
                WHERE id_utilisateur = ?
                  AND type_document = 'cv'
                  AND statut = 'actif'
            ");

            $stmt->execute([$idUtilisateur]);

            $existingCvCount = (int) $stmt->fetchColumn();

            if ($existingCvCount === 0) {
                $setPrincipal = true;
            }
        }

        try {

            $pdo->beginTransaction();

            if ($setPrincipal && $typeDocument === 'cv') {

                $stmt = $pdo->prepare("
                    UPDATE documents_utilisateur
                    SET est_principal = 0
                    WHERE id_utilisateur = ?
                      AND type_document = 'cv'
                      AND statut = 'actif'
                ");

                $stmt->execute([$idUtilisateur]);
            }

            $cheminFichier = $uploadRelativeDir . $safeFilename;

            $stmt = $pdo->prepare("
                INSERT INTO documents_utilisateur (
                    id_utilisateur,
                    type_document,
                    nom_fichier,
                    chemin_fichier,
                    taille_fichier,
                    extension_fichier,
                    est_principal,
                    statut
                )
                VALUES (
                    ?, ?, ?, ?, ?, ?, ?, 'actif'
                )
            ");

            $stmt->execute([
                $idUtilisateur,
                $typeDocument,
                $originalName,
                $cheminFichier,
                $fileSize,
                $extension,
                $setPrincipal ? 1 : 0
            ]);

            $pdo->commit();

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            if (is_file($destination)) {
                @unlink($destination);
            }

            error_log(
                'Erreur upload document : ' . $e->getMessage()
            );

            jsonResponse([
                'success' => false,
                'message' => 'Une erreur est survenue lors de l’enregistrement du document.'
            ], 500);
        }

        jsonResponse([
            'success' => true,
            'message' => $typeDocument === 'cv' && $setPrincipal
                ? 'CV ajouté et défini comme CV principal.'
                : 'Document ajouté avec succès.',
            'documents' => getDocuments($pdo, $idUtilisateur)
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Définir comme CV principal
    |--------------------------------------------------------------------------
    */

    if ($action === 'set_principal') {

        $idDocument = (int) ($_POST['id_document'] ?? 0);

        if ($idDocument <= 0) {

            jsonResponse([
                'success' => false,
                'message' => 'Document invalide.'
            ], 422);
        }

        $stmt = $pdo->prepare("
            SELECT id_document
            FROM documents_utilisateur
            WHERE id_document = ?
              AND id_utilisateur = ?
              AND type_document = 'cv'
              AND statut = 'actif'
            LIMIT 1
        ");

        $stmt->execute([
            $idDocument,
            $idUtilisateur
        ]);

        if (!$stmt->fetchColumn()) {

            jsonResponse([
                'success' => false,
                'message' => 'Ce document ne peut pas être défini comme CV principal.'
            ], 404);
        }

        try {

            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                UPDATE documents_utilisateur
                SET est_principal = 0
                WHERE id_utilisateur = ?
                  AND type_document = 'cv'
                  AND statut = 'actif'
            ");

            $stmt->execute([$idUtilisateur]);

            $stmt = $pdo->prepare("
                UPDATE documents_utilisateur
                SET est_principal = 1
                WHERE id_document = ?
                  AND id_utilisateur = ?
                  AND type_document = 'cv'
                  AND statut = 'actif'
            ");

            $stmt->execute([
                $idDocument,
                $idUtilisateur
            ]);

            $pdo->commit();

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log(
                'Erreur CV principal : ' . $e->getMessage()
            );

            jsonResponse([
                'success' => false,
                'message' => 'Impossible de définir le CV principal.'
            ], 500);
        }

        jsonResponse([
            'success' => true,
            'message' => 'CV principal mis à jour.',
            'documents' => getDocuments($pdo, $idUtilisateur)
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Suppression logique
    |--------------------------------------------------------------------------
    |
    | IMPORTANT :
    | On ne fait PAS DELETE FROM documents_utilisateur.
    |
    | Parce que candidatures.id_document_cv possède une FK avec
    | ON DELETE CASCADE.
    |
    */

    if ($action === 'delete_document') {

        $idDocument = (int) ($_POST['id_document'] ?? 0);

        if ($idDocument <= 0) {

            jsonResponse([
                'success' => false,
                'message' => 'Document invalide.'
            ], 422);
        }

        $stmt = $pdo->prepare("
            SELECT
                id_document,
                type_document,
                est_principal
            FROM documents_utilisateur
            WHERE id_document = ?
              AND id_utilisateur = ?
              AND statut = 'actif'
            LIMIT 1
        ");

        $stmt->execute([
            $idDocument,
            $idUtilisateur
        ]);

        $document = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$document) {

            jsonResponse([
                'success' => false,
                'message' => 'Document introuvable.'
            ], 404);
        }

        /*
        | Empêcher de supprimer le seul CV disponible.
        */

        if ($document['type_document'] === 'cv') {

            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM documents_utilisateur
                WHERE id_utilisateur = ?
                  AND type_document = 'cv'
                  AND statut = 'actif'
            ");

            $stmt->execute([$idUtilisateur]);

            $cvCount = (int) $stmt->fetchColumn();

            if ($cvCount <= 1) {

                jsonResponse([
                    'success' => false,
                    'message' => 'Vous devez conserver au moins un CV pour pouvoir postuler aux offres.'
                ], 422);
            }
        }

        $stmt = $pdo->prepare("
            UPDATE documents_utilisateur
            SET
                statut = 'supprime',
                est_principal = 0
            WHERE id_document = ?
              AND id_utilisateur = ?
              AND statut = 'actif'
        ");

        $stmt->execute([
            $idDocument,
            $idUtilisateur
        ]);

        jsonResponse([
            'success' => true,
            'message' => 'Document supprimé.',
            'documents' => getDocuments($pdo, $idUtilisateur)
        ]);
    }

    jsonResponse([
        'success' => false,
        'message' => 'Action inconnue.'
    ], 400);
}

?>
<link rel="stylesheet" href="<?= htmlspecialchars($baseUrl) ?>assets/css/candidat/mes_documents.css">

<div
    class="md-page"
    id="mesDocumentsPage"
    data-url="<?= htmlspecialchars($_SERVER['REQUEST_URI'], ENT_QUOTES, 'UTF-8') ?>"
    data-csrf="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"
>

    <!-- HEADER -->
    <section class="md-header">

        <div class="md-header-content">

            <div class="md-title-block">

                <div class="md-title-icon">
                    <i class="fa-solid fa-folder-open"></i>
                </div>

                <div>
                    <h1>Mes documents</h1>

                    <p>
                        Gérez les documents que vous utiliserez dans vos candidatures.
                    </p>
                </div>

            </div>

            <button
                type="button"
                class="md-primary-btn"
                id="mdOpenUpload"
            >
                <i class="fa-solid fa-plus"></i>
                Ajouter un document
            </button>

        </div>

    </section>


    <!-- STATISTIQUES -->
    <section class="md-stats">

        <div class="md-stat-card">

            <div class="md-stat-icon">
                <i class="fa-solid fa-folder"></i>
            </div>

            <div>
                <span>Total</span>
                <strong id="mdTotalDocuments">0</strong>
            </div>

        </div>


        <div class="md-stat-card">

            <div class="md-stat-icon cv-icon">
                <i class="fa-solid fa-file-user"></i>
            </div>

            <div>
                <span>CV</span>
                <strong id="mdTotalCv">0</strong>
            </div>

        </div>


        <div class="md-stat-card">

            <div class="md-stat-icon other-icon">
                <i class="fa-solid fa-file-lines"></i>
            </div>

            <div>
                <span>Autres documents</span>
                <strong id="mdTotalOthers">0</strong>
            </div>

        </div>

    </section>


    <!-- OUTILS -->
    <section class="md-toolbar">

        <div class="md-search-box">

            <i class="fa-solid fa-magnifying-glass"></i>

            <input
                type="search"
                id="mdSearch"
                placeholder="Rechercher un document..."
                autocomplete="off"
            >

        </div>


        <div class="md-filters" id="mdFilters">

            <button
                type="button"
                class="md-filter active"
                data-filter="all"
            >
                Tous
            </button>

            <button
                type="button"
                class="md-filter"
                data-filter="cv"
            >
                CV
            </button>

            <button
                type="button"
                class="md-filter"
                data-filter="diplome"
            >
                Diplômes
            </button>

            <button
                type="button"
                class="md-filter"
                data-filter="certificat_travail"
            >
                Certificats
            </button>

            <button
                type="button"
                class="md-filter"
                data-filter="attestation_stage"
            >
                Attestations
            </button>

            <button
                type="button"
                class="md-filter"
                data-filter="lettre_recommandation"
            >
                Recommandations
            </button>

            <button
                type="button"
                class="md-filter"
                data-filter="carte_identite"
            >
                Identité
            </button>

            <button
                type="button"
                class="md-filter"
                data-filter="autre"
            >
                Autres
            </button>

        </div>

    </section>


    <!-- LISTE -->
    <section class="md-content">

        <div id="mdDocumentsGrid" class="md-documents-grid"></div>

        <div
            id="mdEmptyState"
            class="md-empty-state"
            hidden
        >

            <div class="md-empty-icon">
                <i class="fa-regular fa-folder-open"></i>
            </div>

            <h2>Aucun document</h2>

            <p>
                Ajoutez votre CV, vos diplômes et vos autres documents
                pour pouvoir les utiliser dans vos candidatures.
            </p>

            <button
                type="button"
                class="md-primary-btn"
                id="mdEmptyUpload"
            >
                <i class="fa-solid fa-plus"></i>
                Ajouter mon premier document
            </button>

        </div>

    </section>


    <!-- MODAL UPLOAD -->
    <div
        class="md-modal"
        id="mdUploadModal"
        aria-hidden="true"
    >

        <div class="md-modal-overlay"></div>

        <div
            class="md-modal-dialog"
            role="dialog"
            aria-modal="true"
            aria-labelledby="mdUploadTitle"
        >

            <div class="md-modal-header">

                <div>
                    <span class="md-modal-kicker">Nouveau document</span>

                    <h2 id="mdUploadTitle">
                        Ajouter un document
                    </h2>
                </div>

                <button
                    type="button"
                    class="md-close-btn"
                    id="mdCloseUpload"
                    aria-label="Fermer"
                >
                    <i class="fa-solid fa-xmark"></i>
                </button>

            </div>


            <form
                id="mdUploadForm"
                enctype="multipart/form-data"
            >

                <div class="md-form-group">

                    <label for="mdDocumentType">
                        Type de document
                    </label>

                    <select
                        id="mdDocumentType"
                        name="type_document"
                        required
                    >

                        <option value="">
                            Sélectionner un type
                        </option>

                        <option value="cv">CV</option>
                        <option value="diplome">Diplôme</option>
                        <option value="certificat_travail">
                            Certificat de travail
                        </option>
                        <option value="attestation_stage">
                            Attestation de stage
                        </option>
                        <option value="lettre_recommandation">
                            Lettre de recommandation
                        </option>
                        <option value="carte_identite">
                            Carte d’identité
                        </option>
                        <option value="autre">
                            Autre
                        </option>

                    </select>

                </div>


                <div
                    class="md-principal-option"
                    id="mdPrincipalOption"
                    hidden
                >

                    <label>

                        <input
                            type="checkbox"
                            name="est_principal"
                            value="1"
                        >

                        <span>
                            Définir comme <strong>CV principal</strong>
                        </span>

                    </label>

                </div>


                <div class="md-file-zone" id="mdFileZone">

                    <input
                        type="file"
                        id="mdDocumentFile"
                        name="document"
                        accept=".pdf,.doc,.docx"
                        required
                    >

                    <div class="md-file-zone-icon">
                        <i class="fa-solid fa-cloud-arrow-up"></i>
                    </div>

                    <strong>
                        Sélectionner votre fichier
                    </strong>

                    <span>
                        PDF, DOC ou DOCX — maximum 5 Mo
                    </span>

                    <small id="mdSelectedFile">
                        Aucun fichier sélectionné
                    </small>

                </div>


                <div class="md-upload-progress" id="mdUploadProgress" hidden>

                    <div class="md-progress-track">
                        <div
                            class="md-progress-bar"
                            id="mdProgressBar"
                        ></div>
                    </div>

                    <span id="mdProgressText">
                        Envoi du document...
                    </span>

                </div>


                <div class="md-modal-footer">

                    <button
                        type="button"
                        class="md-secondary-btn"
                        id="mdCancelUpload"
                    >
                        Annuler
                    </button>

                    <button
                        type="submit"
                        class="md-primary-btn"
                        id="mdSubmitUpload"
                    >
                        <i class="fa-solid fa-cloud-arrow-up"></i>
                        Ajouter
                    </button>

                </div>

            </form>

        </div>

    </div>


    <!-- MODAL APERÇU -->
    <div
        class="md-modal"
        id="mdPreviewModal"
        aria-hidden="true"
    >

        <div class="md-modal-overlay"></div>

        <div class="md-preview-dialog">

            <div class="md-modal-header">

                <div>
                    <span class="md-modal-kicker">
                        Aperçu
                    </span>

                    <h2 id="mdPreviewTitle">
                        Document
                    </h2>
                </div>

                <button
                    type="button"
                    class="md-close-btn"
                    id="mdClosePreview"
                    aria-label="Fermer"
                >
                    <i class="fa-solid fa-xmark"></i>
                </button>

            </div>

            <div class="md-preview-content">

                <iframe
                    id="mdPreviewFrame"
                    title="Aperçu du document"
                ></iframe>

            </div>

        </div>

    </div>


    <!-- MODAL CONFIRMATION -->
    <div
        class="md-modal"
        id="mdConfirmModal"
        aria-hidden="true"
    >

        <div class="md-modal-overlay"></div>

        <div class="md-confirm-dialog">

            <div class="md-confirm-icon">
                <i class="fa-solid fa-trash"></i>
            </div>

            <h2>Supprimer ce document ?</h2>

            <p>
                Le document sera retiré de votre espace.
                Cette action ne pourra pas être annulée depuis cette interface.
            </p>

            <div class="md-confirm-actions">

                <button
                    type="button"
                    class="md-secondary-btn"
                    id="mdCancelDelete"
                >
                    Annuler
                </button>

                <button
                    type="button"
                    class="md-danger-btn"
                    id="mdConfirmDelete"
                >
                    Supprimer
                </button>

            </div>

        </div>

    </div>


    <!-- TOASTS -->
    <div
        class="md-toast-container"
        id="mdToastContainer"
        aria-live="polite"
        aria-atomic="true"
    ></div>

</div>
<script src="<?= BASE_URL ?>assets/js/candidat/mes_documents.js"></script>