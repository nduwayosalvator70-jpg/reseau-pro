<?php
require_once __DIR__ . "/../../../config/config.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../config/check_auth.php";

$user = checkAuth(['candidat']);
$pdo  = Database::connect();

$idUtilisateur = $user['id_utilisateur'] ?? $user['id'] ?? 0;

if (!$idUtilisateur) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Utilisateur introuvable.']);
    exit;
}

/*==========================================================
DOSSIER UPLOAD DOCUMENTS JUSTIFICATIFS
==========================================================*/
$uploadDirFs  = __DIR__ . "/../../../uploads/demandes_recruteur/";
$uploadDirWeb = "uploads/demandes_recruteur/";
if (!is_dir($uploadDirFs)) mkdir($uploadDirFs, 0755, true);

$extensionsAutorisees = ['pdf', 'jpg', 'jpeg', 'png'];
$tailleMaxOctets = 10 * 1024 * 1024;

/*==========================================================
HELPERS
==========================================================*/

function jsonResponse(array $data): void
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}


/**
 * Retourne le nom affiché de l'utilisateur (pour les notifications).
 */
function nomUtilisateur(PDO $pdo, int $idUtilisateur): string
{
    try {
        $stmt = $pdo->prepare("
            SELECT prenom, nom
            FROM utilisateurs
            WHERE id_utilisateur = ?
            LIMIT 1
        ");
        $stmt->execute([$idUtilisateur]);
        $u = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$u) {
            return 'Un utilisateur';
        }

        $nom = trim(
            ($u['prenom'] ?? '') . ' ' . ($u['nom'] ?? '')
        );

        return $nom !== '' ? $nom : 'Un utilisateur';

    } catch (Throwable $e) {
        return 'Un utilisateur';
    }
}


/**
 * Insère une notification côté PHP.
 * Règles :
 *  - Ignorée si destinataire ou émetteur invalide.
 *  - Ignorée si l'on se notifie soi-même.
 *  - Titre tronqué à 150 caractères (contrainte BDD).
 *  - À appeler dans une transaction.
 */
function createNotification(
    PDO $pdo,
    int $idDestinataire,
    int $idEmetteur,
    string $titre,
    string $message,
    string $typeNotification,
    string $referenceType,
    int $referenceId,
    string $priorite = 'normale'
): void {
    if (
        $idDestinataire <= 0 ||
        $idEmetteur <= 0 ||
        $idDestinataire === $idEmetteur
    ) {
        return;
    }

    $titre = mb_substr($titre, 0, 150);

    $stmt = $pdo->prepare("
        INSERT INTO notifications
            (id_utilisateur, id_emetteur, titre, message,
             type_notification, reference_id, reference_type,
             priorite, lu, canal, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, 'app', NOW())
    ");

    $stmt->execute([
        $idDestinataire,
        $idEmetteur,
        $titre,
        $message,
        $typeNotification,
        $referenceId,
        $referenceType,
        $priorite,
    ]);
}


/**
 * Retourne la liste des IDs des administrateurs actifs.
 * Un admin = utilisateurs.type_utilisateur = 'admin'
 *         + statut_compte = 'actif'
 */
function getAdminIds(PDO $pdo): array
{
    try {
        $stmt = $pdo->query("
            SELECT id_utilisateur
            FROM utilisateurs
            WHERE type_utilisateur = 'admin'
              AND statut_compte = 'actif'
        ");

        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

    } catch (Throwable $e) {
        return [];
    }
}


/*==========================================================
POINT D'ENTRÉE POST — JSON uniquement
==========================================================*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';

    try {

        /*======================================================
        STATUT ACTUEL
        ======================================================*/
        if ($action === 'get_status') {

            $stmt = $pdo->prepare("SELECT type_utilisateur FROM utilisateurs WHERE id_utilisateur = ?");
            $stmt->execute([$idUtilisateur]);
            $typeUtilisateur = $stmt->fetchColumn();

            if ($typeUtilisateur === 'recruteur') {
                jsonResponse(['success' => true, 'etat' => 'deja_recruteur']);
            }

            $stmt = $pdo->prepare("
                SELECT id_demande, statut, nom_entreprise, secteur_activite, description_entreprise,
                       email_entreprise, telephone_entreprise, site_web, document_justificatif,
                       commentaire_admin, date_demande, date_traitement
                FROM demande_recruteur
                WHERE id_utilisateur = ?
                ORDER BY date_demande DESC
                LIMIT 1
            ");
            $stmt->execute([$idUtilisateur]);
            $demande = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$demande) {
                jsonResponse(['success' => true, 'etat' => 'aucune_demande']);
            }

            if ($demande['statut'] === 'en_attente') {
                jsonResponse([
                    'success' => true,
                    'etat' => 'en_attente',
                    'demande' => [
                        'nom_entreprise' => $demande['nom_entreprise'],
                        'date_demande'   => date('d/m/Y à H:i', strtotime($demande['date_demande'])),
                    ],
                ]);
            }

            if ($demande['statut'] === 'rejetee') {
                jsonResponse([
                    'success' => true,
                    'etat' => 'rejetee',
                    'demande' => [
                        'nom_entreprise'    => $demande['nom_entreprise'],
                        'commentaire_admin' => $demande['commentaire_admin'],
                        'date_traitement'   => $demande['date_traitement'] ? date('d/m/Y à H:i', strtotime($demande['date_traitement'])) : null,
                    ],
                ]);
            }

            // statut 'approuvee' mais type_utilisateur pas encore 'recruteur' (cas limite)
            jsonResponse(['success' => true, 'etat' => 'approuvee']);
        }

        /*======================================================
        SOUMISSION DE LA DEMANDE
        ======================================================*/
        elseif ($action === 'submit_demande') {

            $stmt = $pdo->prepare("SELECT type_utilisateur FROM utilisateurs WHERE id_utilisateur = ?");
            $stmt->execute([$idUtilisateur]);
            if ($stmt->fetchColumn() === 'recruteur') {
                throw new Exception("Vous êtes déjà recruteur.");
            }

            $stmt = $pdo->prepare("SELECT 1 FROM demande_recruteur WHERE id_utilisateur = ? AND statut = 'en_attente'");
            $stmt->execute([$idUtilisateur]);
            if ($stmt->fetch()) {
                throw new Exception("Vous avez déjà une demande en cours de traitement.");
            }

            $nomEntreprise = trim($_POST['nom_entreprise'] ?? '');
            $secteurActivite = trim($_POST['secteur_activite'] ?? '');
            $description = trim($_POST['description_entreprise'] ?? '');
            $email = trim($_POST['email_entreprise'] ?? '');
            $telephone = trim($_POST['telephone_entreprise'] ?? '');
            $siteWeb = trim($_POST['site_web'] ?? '');

            if ($nomEntreprise === '') {
                throw new Exception("Le nom de l'entreprise est obligatoire.");
            }

            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new Exception("L'adresse email de l'entreprise n'est pas valide.");
            }

            $cheminDocument = null;
            $cheminFsDocument = null;

            if (!empty($_FILES['document_justificatif']) && $_FILES['document_justificatif']['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES['document_justificatif'];
                $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

                if (!in_array($ext, $extensionsAutorisees, true)) {
                    throw new Exception("Le document justificatif doit être un PDF ou une image (jpg, png).");
                }
                if ($file['size'] > $tailleMaxOctets) {
                    throw new Exception("Le document justificatif dépasse la taille maximale de 10 Mo.");
                }

                $nomFichier = "justif_" . $idUtilisateur . "_" . uniqid() . "." . $ext;
                $cheminFs = $uploadDirFs . $nomFichier;

                if (!move_uploaded_file($file['tmp_name'], $cheminFs)) {
                    throw new Exception("Erreur lors de l'enregistrement du document.");
                }

                $cheminDocument = $uploadDirWeb . $nomFichier;
                $cheminFsDocument = $cheminFs;
            } else {
                throw new Exception("Le document justificatif est obligatoire.");
            }

            /*
            |------------------------------------------------------------------
            | Transaction : demande + notifications admins
            |------------------------------------------------------------------
            */

            $idDemande = null;

            try {

                $pdo->beginTransaction();

                /*
                |--------------------------------------------------------------
                | 1. Insertion de la demande
                |--------------------------------------------------------------
                */

                $pdo->prepare("
                    INSERT INTO demande_recruteur
                        (id_utilisateur, nom_entreprise, secteur_activite, description_entreprise,
                         email_entreprise, telephone_entreprise, site_web, document_justificatif, statut)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'en_attente')
                ")->execute([
                    $idUtilisateur, $nomEntreprise, $secteurActivite ?: null, $description ?: null,
                    $email ?: null, $telephone ?: null, $siteWeb ?: null, $cheminDocument,
                ]);

                $idDemande = (int) $pdo->lastInsertId();

                /*
                |--------------------------------------------------------------
                | 2. Notification(s) aux administrateurs actifs
                |
                | - Destinataire : chaque admin actif
                | - Émetteur     : le candidat
                | - Type         : verification_entreprise
                | - Référence    : profil / id_demande
                |--------------------------------------------------------------
                */

                $adminIds = getAdminIds($pdo);

                if (!empty($adminIds)) {

                    $nomCandidat = nomUtilisateur($pdo, $idUtilisateur);

                    $titre = 'Nouvelle demande pour devenir recruteur';

                    $message =
                        $nomCandidat
                        . ' (demande n°' . $idDemande . ') '
                        . 'souhaite devenir recruteur pour l\'entreprise "'
                        . $nomEntreprise . '".';

                    foreach ($adminIds as $idAdmin) {

                        createNotification(
                            $pdo,
                            (int) $idAdmin,
                            $idUtilisateur,
                            $titre,
                            $message,
                            'verification_entreprise',
                            'profil',
                            $idDemande,
                            'haute'
                        );
                    }
                }

                $pdo->commit();

            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                /*
                | Suppression du fichier orphelin en cas d'échec.
                */

                if ($cheminFsDocument && is_file($cheminFsDocument)) {
                    @unlink($cheminFsDocument);
                }

                throw $e;
            }

            jsonResponse([
                'success' => true,
                'message' => 'Votre demande a été envoyée avec succès. Elle sera examinée par un administrateur.',
            ]);
        }

        else {
            throw new Exception("Action inconnue : " . htmlspecialchars($action));
        }

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        jsonResponse(['success' => false, 'message' => $e->getMessage()]);
    }
}

?>
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/candidat/devenir_recruteur.css">

<div class="dr-page" id="devenirRecruteurPage" data-view-url="<?= BASE_URL ?>pages/candidat/views/devenir_recruteur.php">

    <div class="dr-container" id="drContainer">
        <div class="dr-loading">
            <div class="dr-spinner"></div>
        </div>
    </div>

    <div class="dr-toast-container" id="drToastContainer"></div>

</div>

<script src="<?= BASE_URL ?>assets/js/candidat/devenir_recruteur.js"></script>