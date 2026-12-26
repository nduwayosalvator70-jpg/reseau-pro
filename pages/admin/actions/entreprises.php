<?php
declare(strict_types=1);

require_once __DIR__ . "/../../../config/config.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../config/check_auth.php";

$user = checkAuth(['admin']);
$pdo  = Database::connect();

header('Content-Type: application/json; charset=utf-8');

/*==========================================================
HELPERS
==========================================================*/

function entJsonResponse(array $data, int $httpCode = 200): void
{
    http_response_code($httpCode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function entLogoUrl(?string $logo): ?string
{
    return !empty($logo) ? BASE_URL . $logo : null;
}

/**
 * Statuts de vérification valides — utilisé pour valider toute entrée
 * et éviter d'écrire une valeur arbitraire en base.
 */
const ENT_STATUTS_VALIDES = ['non_verifie', 'en_cours', 'verifie', 'rejete'];

/**
 * Récupère une entreprise (avec les infos du responsable) par son id.
 * Retourne null si introuvable.
 */
function entFetchOne(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare("
        SELECT
            e.id_entreprise, e.nom, e.secteur, e.adresse, e.telephone, e.email,
            e.logo, e.description, e.site_web, e.annee_creation,
            e.statut_verification, e.created_at, e.id_utilisateur,
            u.id_utilisateur AS uid, u.nom AS resp_nom, u.prenom AS resp_prenom,
            u.email AS user_email, u.telephone AS user_telephone
        FROM entreprises e
        INNER JOIN utilisateurs u ON u.id_utilisateur = e.id_utilisateur
        WHERE e.id_entreprise = ?
        LIMIT 1
    ");
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return $row ?: null;
}

/**
 * Met en forme une ligne brute (issue de entFetchOne ou d'une liste)
 * pour la réponse JSON envoyée au JS.
 */
function entFormatRow(array $e): array
{
    return [
        'id_entreprise'       => (int) $e['id_entreprise'],
        'nom'                 => $e['nom'],
        'secteur'             => $e['secteur'],
        'adresse'             => $e['adresse'],
        'site_web'            => $e['site_web'],
        'annee_creation'      => $e['annee_creation'],
        'description'         => $e['description'],
        'logo'                => entLogoUrl($e['logo']),
        'statut_verification' => $e['statut_verification'],
        'created_at'          => date('d/m/Y', strtotime($e['created_at'])),
        'responsable'         => trim($e['resp_prenom'] . ' ' . $e['resp_nom']),
        'email'               => $e['email'] ?: $e['user_email'],
        'telephone'           => $e['telephone'] ?: $e['user_telephone'],
    ];
}

/**
 * Insère une notification côté PHP.
 *
 * Règles :
 *  - Ignorée si destinataire ou émetteur invalide.
 *  - Ignorée si l'on se notifie soi-même.
 *  - Titre tronqué à 150 caractères (contrainte BDD).
 *  - À appeler dans une transaction pour rester cohérent.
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

/*==========================================================
ROUTAGE
==========================================================*/

$action = $_GET['action'] ?? $_POST['action'] ?? '';

try {

    /*======================================================
    LISTE DES ENTREPRISES + STATISTIQUES
    ======================================================*/
    if ($action === 'list') {

        $stmt = $pdo->query("
            SELECT
                e.id_entreprise, e.nom, e.secteur, e.adresse, e.telephone, e.email,
                e.logo, e.description, e.site_web, e.annee_creation,
                e.statut_verification, e.created_at,
                u.id_utilisateur, u.nom AS resp_nom, u.prenom AS resp_prenom,
                u.email AS user_email, u.telephone AS user_telephone
            FROM entreprises e
            INNER JOIN utilisateurs u ON u.id_utilisateur = e.id_utilisateur
            ORDER BY e.created_at DESC
        ");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $entreprises = array_map('entFormatRow', $rows);

        $stats = [
            'total'        => count($rows),
            'verifie'      => 0,
            'en_cours'     => 0,
            'non_verifie'  => 0,
            'rejete'       => 0,
        ];
        foreach ($rows as $r) {
            if (isset($stats[$r['statut_verification']])) {
                $stats[$r['statut_verification']]++;
            }
        }

        entJsonResponse([
            'success'     => true,
            'entreprises' => $entreprises,
            'stats'       => $stats,
            'total'       => count($entreprises),
        ]);
    }

    /*======================================================
    DÉTAIL D'UNE ENTREPRISE
    ======================================================*/
    elseif ($action === 'view') {

        $id = (int) ($_GET['id'] ?? 0);
        if ($id <= 0) {
            entJsonResponse(['success' => false, 'message' => 'Identifiant invalide.'], 400);
        }

        $row = entFetchOne($pdo, $id);
        if (!$row) {
            entJsonResponse(['success' => false, 'message' => 'Entreprise introuvable.'], 404);
        }

        entJsonResponse(['success' => true, 'entreprise' => entFormatRow($row)]);
    }

    /*======================================================
    VÉRIFIER / REJETER / ACTIVER / DÉSACTIVER
    (toutes des modifications -> POST obligatoire)
    ======================================================*/
    elseif (in_array($action, ['verify', 'reject', 'activate', 'deactivate'], true)) {

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            entJsonResponse(['success' => false, 'message' => 'Méthode non autorisée.'], 405);
        }

        $id = (int) ($_POST['id'] ?? 0);
        if ($id <= 0) {
            entJsonResponse(['success' => false, 'message' => 'Identifiant invalide.'], 400);
        }

        $row = entFetchOne($pdo, $id);
        if (!$row) {
            entJsonResponse(['success' => false, 'message' => 'Entreprise introuvable.'], 404);
        }

        // Correspondance action -> nouveau statut_verification.
        // IMPORTANT : ceci ne touche JAMAIS à utilisateurs.statut_compte.
        $nouveauStatut = match ($action) {
            'verify'     => 'verifie',
            'reject'     => 'rejete',
            'activate'   => 'verifie',
            'deactivate' => 'non_verifie',
        };

        if (!in_array($nouveauStatut, ENT_STATUTS_VALIDES, true)) {
            entJsonResponse(['success' => false, 'message' => 'Statut invalide.'], 400);
        }

        // Ancien statut conservé pour :
        //  - comparaison anti-doublon
        //  - décision d'envoyer ou non une notification
        $ancienStatut = (string) $row['statut_verification'];

        // Destinataire = recruteur propriétaire de l'entreprise
        $idRecruteur = (int) $row['id_utilisateur'];

        // Émetteur = admin connecté
        $idAdmin = (int) (
            $user['id_utilisateur']
            ?? $user['id']
            ?? 0
        );

        // Nom de l'entreprise (pour le message)
        $nomEntreprise = (string) $row['nom'];

        /*
        |------------------------------------------------------------------
        | Transaction : UPDATE + éventuelle notification
        |------------------------------------------------------------------
        */

        $pdo->beginTransaction();

        try {

            $stmtUpdate = $pdo->prepare("
                UPDATE entreprises
                SET statut_verification = ?
                WHERE id_entreprise = ?
            ");
            $stmtUpdate->execute([$nouveauStatut, $id]);

            /*
            |--------------------------------------------------------------
            | Notifications
            |
            |  - verify      : notifie si ancien statut ≠ 'verifie'
            |  - activate    : notifie si ancien statut ≠ 'verifie'
            |  - reject      : notifie si ancien statut ≠ 'rejete'
            |  - deactivate  : AUCUNE notification
            |--------------------------------------------------------------
            */

            if ($action === 'verify' || $action === 'activate') {

                if ($ancienStatut !== 'verifie') {

                    createNotification(
                        $pdo,
                        $idRecruteur,
                        $idAdmin,
                        'Votre entreprise a été vérifiée',
                        'Félicitations ! Votre entreprise "'
                            . $nomEntreprise
                            . '" a été vérifiée par notre équipe. '
                            . 'Vous pouvez désormais publier des offres.',
                        'verification_entreprise',
                        'entreprise',
                        $id,
                        'haute'
                    );
                }

            } elseif ($action === 'reject') {

                if ($ancienStatut !== 'rejete') {

                    createNotification(
                        $pdo,
                        $idRecruteur,
                        $idAdmin,
                        'Vérification de votre entreprise refusée',
                        'La vérification de votre entreprise "'
                            . $nomEntreprise
                            . '" n\'a pas été validée. '
                            . 'Vérifiez vos informations et resoumettez une demande.',
                        'verification_entreprise',
                        'entreprise',
                        $id,
                        'haute'
                    );
                }
            }

            // Cas 'deactivate' : aucune notification (choix produit)

            $pdo->commit();

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $e;
        }

        $messages = [
            'verify'     => 'Entreprise vérifiée avec succès.',
            'reject'     => 'Entreprise rejetée.',
            'activate'   => 'Entreprise activée avec succès.',
            'deactivate' => 'Entreprise désactivée.',
        ];

        $updated = entFetchOne($pdo, $id);

        entJsonResponse([
            'success'     => true,
            'message'     => $messages[$action],
            'entreprise'  => entFormatRow($updated),
        ]);
    }

    else {
        entJsonResponse(['success' => false, 'message' => 'Action inconnue.'], 400);
    }

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    entJsonResponse(['success' => false, 'message' => 'Une erreur est survenue.'], 500);
}