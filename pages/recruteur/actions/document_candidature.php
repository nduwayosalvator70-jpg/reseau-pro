<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| ACTIONS — DOCUMENTS D'UNE CANDIDATURE (RECRUTEUR)
|--------------------------------------------------------------------------
| Ce fichier gère exclusivement l'accès sécurisé aux fichiers physiques
| liés à une candidature : consultation, téléchargement, impression,
| ainsi que les actions groupées (tous les documents).
|
| Il ne retourne jamais de JSON : il stream soit un fichier binaire,
| soit une page HTML d'impression, soit une page d'erreur simple.
|--------------------------------------------------------------------------
*/

require_once __DIR__ . "/../../../config/config.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../config/check_auth.php";

$user = checkAuth(['recruteur']);
$pdo  = Database::connect();

$idUtilisateur = (int) ($user['id_utilisateur'] ?? $user['id'] ?? 0);


/*
|--------------------------------------------------------------------------
| ERREUR SIMPLE (pas de JSON, cette page est ouverte en navigation directe)
|--------------------------------------------------------------------------
*/

function denyAccess(string $message, int $status = 403): void
{
    http_response_code($status);

    header('Content-Type: text/html; charset=utf-8');

    echo '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8">'
        . '<title>Accès refusé</title></head><body style="font-family:sans-serif;padding:40px;text-align:center;">'
        . '<h2 style="color:#b42318;">Accès refusé</h2>'
        . '<p style="color:#475467;">' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>'
        . '</body></html>';

    exit;
}


if ($idUtilisateur <= 0) {
    denyAccess('Utilisateur introuvable.');
}


/*
|--------------------------------------------------------------------------
| ENTREPRISE DU RECRUTEUR
|--------------------------------------------------------------------------
*/

function getIdEntreprise(PDO $pdo, int $idUtilisateur): ?int
{
    $stmt = $pdo->prepare("SELECT id_entreprise FROM entreprises WHERE id_utilisateur = ? LIMIT 1");
    $stmt->execute([$idUtilisateur]);
    $id = $stmt->fetchColumn();
    return $id !== false ? (int) $id : null;
}

$idEntreprise = getIdEntreprise($pdo, $idUtilisateur);

if (!$idEntreprise) {
    denyAccess('Aucune entreprise associée à ce compte.');
}


/*
|--------------------------------------------------------------------------
| VÉRIFICATION CANDIDATURE (appartient bien à l'entreprise)
|--------------------------------------------------------------------------
*/

function getCandidatureBase(PDO $pdo, int $idCandidature, int $idEntreprise): ?array
{
    $stmt = $pdo->prepare("
        SELECT
            c.id_candidature,
            u.nom,
            u.prenom
        FROM candidatures c
        INNER JOIN offres_emploi o ON o.id_offre = c.id_offre
        INNER JOIN utilisateurs u ON u.id_utilisateur = c.id_utilisateur
        WHERE c.id_candidature = ?
          AND o.id_entreprise = ?
        LIMIT 1
    ");

    $stmt->execute([$idCandidature, $idEntreprise]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return $row ?: null;
}


/*
|--------------------------------------------------------------------------
| VÉRIFICATION D'UN DOCUMENT PRÉCIS
|--------------------------------------------------------------------------
*/

function getDocumentAutorise(PDO $pdo, int $idCandidature, int $idDocument, int $idEntreprise): ?array
{
    $stmt = $pdo->prepare("
        SELECT
            cd.type_document,
            d.id_document,
            d.nom_fichier,
            d.chemin_fichier,
            d.extension_fichier,
            d.statut

        FROM candidature_documents cd

        INNER JOIN documents_utilisateur d ON d.id_document = cd.id_document
        INNER JOIN candidatures c ON c.id_candidature = cd.id_candidature
        INNER JOIN offres_emploi o ON o.id_offre = c.id_offre

        WHERE cd.id_candidature = ?
          AND cd.id_document = ?
          AND o.id_entreprise = ?
          AND d.statut = 'actif'

        LIMIT 1
    ");

    $stmt->execute([$idCandidature, $idDocument, $idEntreprise]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return $row ?: null;
}


/*
|--------------------------------------------------------------------------
| TOUS LES DOCUMENTS ACTIFS D'UNE CANDIDATURE
|--------------------------------------------------------------------------
*/

function getDocumentsCandidature(PDO $pdo, int $idCandidature, int $idEntreprise): array
{
    $stmt = $pdo->prepare("
        SELECT
            cd.type_document,
            d.id_document,
            d.nom_fichier,
            d.chemin_fichier,
            d.extension_fichier

        FROM candidature_documents cd

        INNER JOIN documents_utilisateur d ON d.id_document = cd.id_document
        INNER JOIN candidatures c ON c.id_candidature = cd.id_candidature
        INNER JOIN offres_emploi o ON o.id_offre = c.id_offre

        WHERE cd.id_candidature = ?
          AND o.id_entreprise = ?
          AND d.statut = 'actif'

        ORDER BY
            CASE cd.type_document
                WHEN 'cv' THEN 1
                WHEN 'diplome' THEN 2
                WHEN 'certificat_travail' THEN 3
                WHEN 'attestation_stage' THEN 4
                WHEN 'lettre_recommandation' THEN 5
                WHEN 'carte_identite' THEN 6
                ELSE 7
            END
    ");

    $stmt->execute([$idCandidature, $idEntreprise]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}


/*
|--------------------------------------------------------------------------
| RÉSOLUTION SÉCURISÉE DU CHEMIN PHYSIQUE
|--------------------------------------------------------------------------
*/

function resolveSecurePath(string $cheminFichier): ?string
{
    $projectRoot = realpath(__DIR__ . '/../../../');

    if ($projectRoot === false) {
        return null;
    }

    $fullPath = realpath($projectRoot . '/' . ltrim($cheminFichier, '/'));

    if ($fullPath === false) {
        return null;
    }

    // Empêche toute sortie du dossier projet (traversée de répertoire)
    if (strpos($fullPath, $projectRoot) !== 0) {
        return null;
    }

    if (!is_file($fullPath)) {
        return null;
    }

    return $fullPath;
}


/*
|--------------------------------------------------------------------------
| TYPE MIME
|--------------------------------------------------------------------------
*/

function mimeTypeFromExtension(string $extension): string
{
    $extension = strtolower(ltrim($extension, '.'));

    $map = [
        'pdf'  => 'application/pdf',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'gif'  => 'image/gif',
        'webp' => 'image/webp',
        'doc'  => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls'  => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'txt'  => 'text/plain',
    ];

    return $map[$extension] ?? 'application/octet-stream';
}

function isEmbeddable(string $extension): bool
{
    return in_array(strtolower(ltrim($extension, '.')), ['pdf', 'jpg', 'jpeg', 'png', 'gif', 'webp'], true);
}

function isImage(string $extension): bool
{
    return in_array(strtolower(ltrim($extension, '.')), ['jpg', 'jpeg', 'png', 'gif', 'webp'], true);
}


/*
|--------------------------------------------------------------------------
| NOMS DE FICHIERS PROPRES
|--------------------------------------------------------------------------
*/

function cleanFileName(string $value): string
{
    $value = preg_replace('/[^A-Za-z0-9_\- ]+/', '', $value) ?? 'document';
    $value = trim($value);
    return $value !== '' ? $value : 'document';
}


/*
|--------------------------------------------------------------------------
| STREAM D'UN FICHIER (view / download)
|--------------------------------------------------------------------------
*/

function streamFile(string $fullPath, string $downloadName, string $mimeType, bool $inline): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: ' . $mimeType);
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $downloadName . '"');
    header('Content-Length: ' . filesize($fullPath));
    header('Cache-Control: private, max-age=0, must-revalidate');
    header('X-Content-Type-Options: nosniff');

    readfile($fullPath);
    exit;
}


/*
|--------------------------------------------------------------------------
| DISPATCH
|--------------------------------------------------------------------------
*/

$action        = $_GET['action'] ?? '';
$idCandidature = (int) ($_GET['id_candidature'] ?? 0);

if ($idCandidature <= 0) {
    denyAccess('Candidature invalide.', 400);
}

$candidature = getCandidatureBase($pdo, $idCandidature, $idEntreprise);

if (!$candidature) {
    denyAccess('Candidature introuvable ou non autorisée.', 404);
}

$nomCandidat = cleanFileName(trim(($candidature['prenom'] ?? '') . '_' . ($candidature['nom'] ?? '')));


/*
|--------------------------------------------------------------------------
| CONSULTER / TÉLÉCHARGER
|--------------------------------------------------------------------------
*/

if ($action === 'view' || $action === 'download') {

    $idDocument = (int) ($_GET['id_document'] ?? 0);

    if ($idDocument <= 0) {
        denyAccess('Document invalide.', 400);
    }

    $document = getDocumentAutorise($pdo, $idCandidature, $idDocument, $idEntreprise);

    if (!$document) {
        denyAccess('Document introuvable ou non autorisé.', 404);
    }

    $fullPath = resolveSecurePath($document['chemin_fichier']);

    if (!$fullPath) {
        denyAccess('Le fichier est introuvable sur le serveur.', 404);
    }

    $extension  = $document['extension_fichier'] ?: pathinfo($fullPath, PATHINFO_EXTENSION);
    $mimeType   = mimeTypeFromExtension($extension);
    $downloadName = cleanFileName(pathinfo($document['nom_fichier'], PATHINFO_FILENAME)) . '.' . strtolower(ltrim($extension, '.'));

    streamFile($fullPath, $downloadName, $mimeType, $action === 'view');
}


/*
|--------------------------------------------------------------------------
| IMPRIMER UN DOCUMENT
|--------------------------------------------------------------------------
*/

if ($action === 'print') {

    $idDocument = (int) ($_GET['id_document'] ?? 0);

    if ($idDocument <= 0) {
        denyAccess('Document invalide.', 400);
    }

    $document = getDocumentAutorise($pdo, $idCandidature, $idDocument, $idEntreprise);

    if (!$document) {
        denyAccess('Document introuvable ou non autorisé.', 404);
    }

    $fullPath = resolveSecurePath($document['chemin_fichier']);

    if (!$fullPath) {
        denyAccess('Le fichier est introuvable sur le serveur.', 404);
    }

    $extension = $document['extension_fichier'] ?: pathinfo($fullPath, PATHINFO_EXTENSION);

    if (!isEmbeddable($extension)) {

        // Format non affichable directement : on propose le téléchargement plutôt qu'une impression silencieuse.
        $downloadUrl = '?action=download&id_candidature=' . $idCandidature . '&id_document=' . $idDocument;

        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><title>Impression indisponible</title></head>'
            . '<body style="font-family:sans-serif;padding:40px;text-align:center;">'
            . '<h2 style="color:#344054;">Impression directe indisponible</h2>'
            . '<p style="color:#667085;">Ce format de fichier ne peut pas être affiché pour impression directe dans le navigateur.</p>'
            . '<p><a href="' . htmlspecialchars($downloadUrl, ENT_QUOTES, 'UTF-8') . '" style="color:#2563eb;">Télécharger le document</a></p>'
            . '</body></html>';
        exit;
    }

    $viewUrl = '?action=view&id_candidature=' . $idCandidature . '&id_document=' . $idDocument;
    $mediaTag = isImage($extension)
        ? '<img src="' . htmlspecialchars($viewUrl, ENT_QUOTES, 'UTF-8') . '" style="width:100%;" onload="window.print();">'
        : '<embed src="' . htmlspecialchars($viewUrl, ENT_QUOTES, 'UTF-8') . '" type="application/pdf" style="width:100%;height:100vh;" onload="window.print();">';

    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><title>Impression</title>'
        . '<style>body{margin:0;} @media print { body { margin:0; } }</style></head>'
        . '<body>' . $mediaTag . '</body></html>';
    exit;
}


/*
|--------------------------------------------------------------------------
| TÉLÉCHARGER TOUS LES DOCUMENTS (ZIP)
|--------------------------------------------------------------------------
*/

if ($action === 'download_all') {

    $documents = getDocumentsCandidature($pdo, $idCandidature, $idEntreprise);

    if (empty($documents)) {
        denyAccess('Aucun document disponible pour cette candidature.', 404);
    }

    if (!class_exists('ZipArchive')) {
        denyAccess("L'extension PHP zip n'est pas activée sur le serveur.", 500);
    }

    $tmpZipPath = tempnam(sys_get_temp_dir(), 'docs_') . '.zip';

    $zip = new ZipArchive();

    if ($zip->open($tmpZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        denyAccess("Impossible de créer l'archive.", 500);
    }

    $usedNames = [];

    foreach ($documents as $document) {

        $fullPath = resolveSecurePath($document['chemin_fichier']);

        if (!$fullPath) {
            continue;
        }

        $extension = $document['extension_fichier'] ?: pathinfo($fullPath, PATHINFO_EXTENSION);
        $baseName  = cleanFileName(pathinfo($document['nom_fichier'], PATHINFO_FILENAME)) . '.' . strtolower(ltrim($extension, '.'));

        // Évite les collisions de noms dans le ZIP
        $entryName = $baseName;
        $counter = 1;

        while (in_array($entryName, $usedNames, true)) {
            $entryName = pathinfo($baseName, PATHINFO_FILENAME) . '_' . $counter . '.' . pathinfo($baseName, PATHINFO_EXTENSION);
            $counter++;
        }

        $usedNames[] = $entryName;

        $zip->addFile($fullPath, $entryName);
    }

    $zip->close();

    $downloadName = 'Documents_' . $nomCandidat . '.zip';

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $downloadName . '"');
    header('Content-Length: ' . filesize($tmpZipPath));

    readfile($tmpZipPath);

    unlink($tmpZipPath);
    exit;
}


/*
|--------------------------------------------------------------------------
| IMPRIMER TOUS LES DOCUMENTS
|--------------------------------------------------------------------------
*/

if ($action === 'print_all') {

    $documents = getDocumentsCandidature($pdo, $idCandidature, $idEntreprise);

    if (empty($documents)) {
        denyAccess('Aucun document disponible pour cette candidature.', 404);
    }

    $printableBlocks = [];
    $unprintable = [];

    foreach ($documents as $document) {

        $extension = $document['extension_fichier'] ?: '';
        $viewUrl = '?action=view&id_candidature=' . $idCandidature . '&id_document=' . (int) $document['id_document'];

        if (isEmbeddable($extension)) {

            if (isImage($extension)) {
                $printableBlocks[] = '<div class="print-block"><img src="' . htmlspecialchars($viewUrl, ENT_QUOTES, 'UTF-8') . '"></div>';
            } else {
                $printableBlocks[] = '<div class="print-block"><embed src="' . htmlspecialchars($viewUrl, ENT_QUOTES, 'UTF-8') . '" type="application/pdf"></div>';
            }

        } else {

            $downloadUrl = '?action=download&id_candidature=' . $idCandidature . '&id_document=' . (int) $document['id_document'];
            $unprintable[] = '<li><a href="' . htmlspecialchars($downloadUrl, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($document['nom_fichier'], ENT_QUOTES, 'UTF-8') . '</a></li>';
        }
    }

    $noticeBlock = '';

    if (!empty($unprintable)) {
        $noticeBlock = '<div class="print-notice">'
            . '<p>Les documents suivants ne peuvent pas être affichés pour impression directe et doivent être téléchargés séparément :</p>'
            . '<ul>' . implode('', $unprintable) . '</ul>'
            . '</div>';
    }

    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><title>Impression des documents</title>'
        . '<style>
            body { margin:0; font-family:sans-serif; }
            .print-block { page-break-after: always; }
            .print-block:last-child { page-break-after: auto; }
            .print-block img, .print-block embed { width:100%; height:100vh; }
            .print-notice { padding:20px; }
            @media print { .print-notice { display:none; } }
        </style></head>'
        . '<body>'
        . $noticeBlock
        . implode('', $printableBlocks)
        . '<script>
            window.addEventListener("load", function () {
                setTimeout(function () { window.print(); }, 400);
            });
        </script>'
        . '</body></html>';
    exit;
}


denyAccess('Action inconnue.', 400);