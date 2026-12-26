<?php

declare(strict_types=1);

require_once __DIR__ . "/../../../config/config.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../config/check_auth.php";

$user = checkAuth(['admin']);
$pdo  = Database::connect();

$idAdmin = (int) ($user['id_utilisateur'] ?? $user['id'] ?? 0);

if ($idAdmin <= 0) {
    http_response_code(403);
    exit('Administrateur introuvable.');
}

$baseUrl = defined('BASE_URL') ? BASE_URL : '/reseau/';

/*
|--------------------------------------------------------------------------
| HELPERS
|--------------------------------------------------------------------------
*/

function e(?string $value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function statutLabel(string $statut): string
{
    return match ($statut) {
        'en_attente' => 'En attente',
        'approuvee'  => 'Approuvée',
        'rejetee'    => 'Rejetée',
        default      => $statut
    };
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

/*
|--------------------------------------------------------------------------
| TRAITEMENT DES ACTIONS
|--------------------------------------------------------------------------
*/

$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';
    $idDemande = (int) ($_POST['id_demande'] ?? 0);

    if ($idDemande <= 0) {

        $message = "Demande invalide.";
        $messageType = "error";

    }

    /*
    |--------------------------------------------------------------------------
    | APPROUVER
    |--------------------------------------------------------------------------
    */
    elseif ($action === 'approuver') {

        try {

            $pdo->beginTransaction();

            /*
            |--------------------------------------------------------------------------
            | 1. Récupérer et verrouiller la demande
            |--------------------------------------------------------------------------
            */

            $stmt = $pdo->prepare("
                SELECT *
                FROM demande_recruteur
                WHERE id_demande = ?
                FOR UPDATE
            ");

            $stmt->execute([$idDemande]);

            $demande = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$demande) {
                throw new RuntimeException(
                    "Cette demande n'existe plus."
                );
            }

            if ($demande['statut'] !== 'en_attente') {
                throw new RuntimeException(
                    "Cette demande a déjà été traitée."
                );
            }

            $idUtilisateur = (int) $demande['id_utilisateur'];

            if ($idUtilisateur <= 0) {
                throw new RuntimeException(
                    "Utilisateur associé à la demande introuvable."
                );
            }

            /*
            |--------------------------------------------------------------------------
            | 2. Vérifier l'utilisateur
            |--------------------------------------------------------------------------
            */

            $stmtUser = $pdo->prepare("
                SELECT
                    id_utilisateur,
                    type_utilisateur
                FROM utilisateurs
                WHERE id_utilisateur = ?
                FOR UPDATE
            ");

            $stmtUser->execute([$idUtilisateur]);

            $utilisateur = $stmtUser->fetch(PDO::FETCH_ASSOC);

            if (!$utilisateur) {
                throw new RuntimeException(
                    "L'utilisateur associé à cette demande n'existe plus."
                );
            }

            /*
            |--------------------------------------------------------------------------
            | 3. Vérifier si l'utilisateur possède déjà une entreprise
            |--------------------------------------------------------------------------
            */

            $stmtEntreprise = $pdo->prepare("
                SELECT
                    id_entreprise,
                    nom,
                    email
                FROM entreprises
                WHERE id_utilisateur = ?
                LIMIT 1
            ");

            $stmtEntreprise->execute([
                $idUtilisateur
            ]);

            $entrepriseExistante = $stmtEntreprise->fetch(PDO::FETCH_ASSOC);

            if ($entrepriseExistante) {

                throw new RuntimeException(
                    "Cet utilisateur possède déjà une entreprise : "
                    . $entrepriseExistante['nom']
                );
            }

            /*
            |--------------------------------------------------------------------------
            | 4. Vérifier si la demande est déjà liée à une entreprise
            |--------------------------------------------------------------------------
            */

            $stmtDemandeEntreprise = $pdo->prepare("
                SELECT id_entreprise
                FROM entreprises
                WHERE id_demande = ?
                LIMIT 1
            ");

            $stmtDemandeEntreprise->execute([
                $idDemande
            ]);

            if ($stmtDemandeEntreprise->fetch()) {

                throw new RuntimeException(
                    "Cette demande est déjà liée à une entreprise."
                );
            }

            /*
            |--------------------------------------------------------------------------
            | 5. Récupérer les données de la demande
            |--------------------------------------------------------------------------
            */

            $nomEntreprise = trim(
                (string) ($demande['nom_entreprise'] ?? '')
            );

            $secteur = trim(
                (string) ($demande['secteur_activite'] ?? '')
            );

            $description = trim(
                (string) ($demande['description_entreprise'] ?? '')
            );

            $emailEntreprise = trim(
                (string) ($demande['email_entreprise'] ?? '')
            );

            $telephone = trim(
                (string) ($demande['telephone_entreprise'] ?? '')
            );

            $siteWeb = trim(
                (string) ($demande['site_web'] ?? '')
            );

            if ($nomEntreprise === '') {
                throw new RuntimeException(
                    "Le nom de l'entreprise est obligatoire."
                );
            }

            /*
            |--------------------------------------------------------------------------
            | 6. Vérifier que l'email entreprise n'est pas déjà utilisé
            |--------------------------------------------------------------------------
            */

            if ($emailEntreprise !== '') {

                $stmtEmail = $pdo->prepare("
                    SELECT id_entreprise
                    FROM entreprises
                    WHERE email = ?
                    LIMIT 1
                ");

                $stmtEmail->execute([
                    $emailEntreprise
                ]);

                if ($stmtEmail->fetch()) {

                    throw new RuntimeException(
                        "L'email entreprise "
                        . $emailEntreprise
                        . " est déjà utilisé par une autre entreprise."
                    );
                }
            }

            /*
            |--------------------------------------------------------------------------
            | 7. CRÉER L'ENTREPRISE
            |--------------------------------------------------------------------------
            |
            | IMPORTANT :
            | l'email vient de :
            |
            | demande_recruteur.email_entreprise
            |
            | et NON de l'administrateur connecté.
            |
            */

            $insertEntreprise = $pdo->prepare("
                INSERT INTO entreprises (
                    id_utilisateur,
                    nom,
                    secteur,
                    adresse,
                    telephone,
                    email,
                    logo,
                    description,
                    site_web,
                    annee_creation,
                    statut_verification,
                    id_demande
                )
                VALUES (
                    :id_utilisateur,
                    :nom,
                    :secteur,
                    NULL,
                    :telephone,
                    :email,
                    NULL,
                    :description,
                    :site_web,
                    NULL,
                    'verifie',
                    :id_demande
                )
            ");

            $insertEntreprise->execute([

                ':id_utilisateur' =>
                    $idUtilisateur,

                ':nom' =>
                    $nomEntreprise,

                ':secteur' =>
                    $secteur !== '' ? $secteur : null,

                ':telephone' =>
                    $telephone !== '' ? $telephone : null,

                ':email' =>
                    $emailEntreprise !== ''
                        ? $emailEntreprise
                        : null,

                ':description' =>
                    $description !== ''
                        ? $description
                        : null,

                ':site_web' =>
                    $siteWeb !== ''
                        ? $siteWeb
                        : null,

                ':id_demande' =>
                    $idDemande
            ]);

            $idEntreprise = (int) $pdo->lastInsertId();

            if ($idEntreprise <= 0) {
                throw new RuntimeException(
                    "Impossible de récupérer l'identifiant de l'entreprise créée."
                );
            }

            /*
            |--------------------------------------------------------------------------
            | 8. TRANSFORMER L'UTILISATEUR EN RECRUTEUR
            |--------------------------------------------------------------------------
            */

            $updateUtilisateur = $pdo->prepare("
                UPDATE utilisateurs
                SET type_utilisateur = 'recruteur'
                WHERE id_utilisateur = ?
            ");

            $updateUtilisateur->execute([
                $idUtilisateur
            ]);

            /*
            |--------------------------------------------------------------------------
            | 9. Vérification du changement de type
            |--------------------------------------------------------------------------
            |
            | rowCount() peut être 0 si la valeur était déjà 'recruteur'.
            | On vérifie donc directement la valeur en base.
            |
            */

            $stmtType = $pdo->prepare("
                SELECT type_utilisateur
                FROM utilisateurs
                WHERE id_utilisateur = ?
            ");

            $stmtType->execute([
                $idUtilisateur
            ]);

            $nouveauType = $stmtType->fetchColumn();

            if ($nouveauType !== 'recruteur') {

                throw new RuntimeException(
                    "Impossible de transformer l'utilisateur en recruteur."
                );
            }

            /*
            |--------------------------------------------------------------------------
            | 10. METTRE À JOUR LA DEMANDE
            |--------------------------------------------------------------------------
            */

            $updateDemande = $pdo->prepare("
                UPDATE demande_recruteur
                SET
                    statut = 'approuvee',
                    commentaire_admin = NULL,
                    id_admin_validation = ?,
                    date_traitement = NOW()
                WHERE id_demande = ?
                  AND statut = 'en_attente'
            ");

            $updateDemande->execute([
                $idAdmin,
                $idDemande
            ]);

            if ($updateDemande->rowCount() !== 1) {

                throw new RuntimeException(
                    "Impossible de mettre à jour la demande."
                );
            }

            /*
            |--------------------------------------------------------------------------
            | 11. NOTIFICATION — Demande approuvée
            |--------------------------------------------------------------------------
            */

            createNotification(
                $pdo,
                $idUtilisateur,
                $idAdmin,
                'Votre demande a été approuvée',
                'Félicitations ! Votre demande a été approuvée. '
                    . 'L\'entreprise "'
                    . $nomEntreprise
                    . '" a été créée. '
                    . 'Vous êtes désormais recruteur.',
                'verification_entreprise',
                'entreprise',
                $idEntreprise,
                'haute'
            );

            /*
            |--------------------------------------------------------------------------
            | 12. VALIDER LA TRANSACTION
            |--------------------------------------------------------------------------
            */

            $pdo->commit();

            $message =
                "La demande a été approuvée. "
                . "L'entreprise a été créée et l'utilisateur est maintenant recruteur.";

            $messageType = "success";

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $message = $e->getMessage();
            $messageType = "error";
        }
    }

    /*
    |--------------------------------------------------------------------------
    | REJETER
    |--------------------------------------------------------------------------
    */
    elseif ($action === 'rejeter') {

        $commentaire = trim(
            $_POST['commentaire_admin'] ?? ''
        );

        if ($commentaire === '') {

            $message =
                "Veuillez indiquer la raison du rejet.";

            $messageType = "error";

        } else {

            try {

                $pdo->beginTransaction();

                /*
                |--------------------------------------------------------------------------
                | Vérifier et verrouiller la demande
                |--------------------------------------------------------------------------
                */

                $stmt = $pdo->prepare("
                    SELECT
                        id_demande,
                        id_utilisateur,
                        nom_entreprise,
                        statut
                    FROM demande_recruteur
                    WHERE id_demande = ?
                    FOR UPDATE
                ");

                $stmt->execute([
                    $idDemande
                ]);

                $demande = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$demande) {

                    throw new RuntimeException(
                        "Demande introuvable."
                    );
                }

                if ($demande['statut'] !== 'en_attente') {

                    throw new RuntimeException(
                        "Cette demande a déjà été traitée."
                    );
                }

                $idUtilisateurCible = (int) $demande['id_utilisateur'];

                if ($idUtilisateurCible <= 0) {

                    throw new RuntimeException(
                        "Utilisateur associé à cette demande introuvable."
                    );
                }

                /*
                |--------------------------------------------------------------------------
                | Rejeter
                |--------------------------------------------------------------------------
                */

                $update = $pdo->prepare("
                    UPDATE demande_recruteur
                    SET
                        statut = 'rejetee',
                        commentaire_admin = ?,
                        id_admin_validation = ?,
                        date_traitement = NOW()
                    WHERE id_demande = ?
                      AND statut = 'en_attente'
                ");

                $update->execute([
                    $commentaire,
                    $idAdmin,
                    $idDemande
                ]);

                if ($update->rowCount() !== 1) {

                    throw new RuntimeException(
                        "Impossible de rejeter cette demande."
                    );
                }

                /*
                |--------------------------------------------------------------------------
                | NOTIFICATION — Demande refusée
                |--------------------------------------------------------------------------
                */

                createNotification(
                    $pdo,
                    $idUtilisateurCible,
                    $idAdmin,
                    'Votre demande a été refusée',
                    'Votre demande pour devenir recruteur a été refusée. '
                        . 'Raison : '
                        . $commentaire,
                    'verification_entreprise',
                    'entreprise',
                    $idDemande,
                    'normale'
                );

                $pdo->commit();

                $message =
                    "La demande a été rejetée.";

                $messageType = "success";

            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $message = $e->getMessage();
                $messageType = "error";
            }
        }
    }
}

/*
|--------------------------------------------------------------------------
| FILTRE PAR STATUT
|--------------------------------------------------------------------------
*/

$statut = $_GET['statut'] ?? 'toutes';

$statutsAutorises = [
    'toutes',
    'en_attente',
    'approuvee',
    'rejetee'
];

if (!in_array($statut, $statutsAutorises, true)) {
    $statut = 'toutes';
}

/*
|--------------------------------------------------------------------------
| STATISTIQUES
|--------------------------------------------------------------------------
*/

$stats = [
    'toutes'     => 0,
    'en_attente' => 0,
    'approuvee'  => 0,
    'rejetee'    => 0
];

$stmtStats = $pdo->query("
    SELECT
        statut,
        COUNT(*) AS total
    FROM demande_recruteur
    GROUP BY statut
");

while ($row = $stmtStats->fetch(PDO::FETCH_ASSOC)) {

    if (isset($stats[$row['statut']])) {
        $stats[$row['statut']] =
            (int) $row['total'];
    }
}

$stats['toutes'] =
    $stats['en_attente']
    + $stats['approuvee']
    + $stats['rejetee'];

/*
|--------------------------------------------------------------------------
| RÉCUPÉRATION DES DEMANDES
|--------------------------------------------------------------------------
*/

$sql = "
    SELECT
        d.*,

        u.nom AS utilisateur_nom,
        u.prenom AS utilisateur_prenom,
        u.email AS utilisateur_email,
        u.type_utilisateur

    FROM demande_recruteur d

    INNER JOIN utilisateurs u
        ON u.id_utilisateur = d.id_utilisateur
";

$params = [];

if ($statut !== 'toutes') {

    $sql .= "
        WHERE d.statut = ?
    ";

    $params[] = $statut;
}

$sql .= "
    ORDER BY
        CASE d.statut
            WHEN 'en_attente' THEN 1
            WHEN 'rejetee' THEN 2
            WHEN 'approuvee' THEN 3
        END,
        d.date_demande DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$demandes = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<div class="admin-demandes">

    <!-- =========================================================
         HEADER
    ========================================================== -->

    <div class="demandes-page-header">

        <div>

            <span class="page-eyebrow">
                ADMINISTRATION
            </span>

            <h1>
                Demandes recruteur
            </h1>

            <p>
                Examinez les demandes des utilisateurs souhaitant
                devenir recruteurs et gérer leur entreprise.
            </p>

        </div>

    </div>

    <!-- =========================================================
         MESSAGE
    ========================================================== -->

    <?php if ($message !== ''): ?>

        <div class="admin-alert <?= e($messageType) ?>">

            <i class="
                fa-solid
                <?= $messageType === 'success'
                    ? 'fa-circle-check'
                    : 'fa-circle-exclamation'
                ?>
            "></i>

            <span>
                <?= e($message) ?>
            </span>

        </div>

    <?php endif; ?>

    <!-- =========================================================
         STATISTIQUES
    ========================================================== -->

    <div class="demande-stats">

        <button
            class="demande-stat-card <?= $statut === 'toutes' ? 'active' : '' ?>"
            data-statut="toutes"
            type="button"
        >

            <span class="stat-icon all">
                <i class="fa-solid fa-layer-group"></i>
            </span>

            <div>

                <strong>
                    <?= $stats['toutes'] ?>
                </strong>

                <span>
                    Toutes
                </span>

            </div>

        </button>


        <button
            class="demande-stat-card <?= $statut === 'en_attente' ? 'active' : '' ?>"
            data-statut="en_attente"
            type="button"
        >

            <span class="stat-icon pending">
                <i class="fa-solid fa-clock"></i>
            </span>

            <div>

                <strong>
                    <?= $stats['en_attente'] ?>
                </strong>

                <span>
                    En attente
                </span>

            </div>

        </button>


        <button
            class="demande-stat-card <?= $statut === 'approuvee' ? 'active' : '' ?>"
            data-statut="approuvee"
            type="button"
        >

            <span class="stat-icon approved">
                <i class="fa-solid fa-circle-check"></i>
            </span>

            <div>

                <strong>
                    <?= $stats['approuvee'] ?>
                </strong>

                <span>
                    Approuvées
                </span>

            </div>

        </button>


        <button
            class="demande-stat-card <?= $statut === 'rejetee' ? 'active' : '' ?>"
            data-statut="rejetee"
            type="button"
        >

            <span class="stat-icon rejected">
                <i class="fa-solid fa-circle-xmark"></i>
            </span>

            <div>

                <strong>
                    <?= $stats['rejetee'] ?>
                </strong>

                <span>
                    Rejetées
                </span>

            </div>

        </button>

    </div>

    <!-- =========================================================
         FILTRES
    ========================================================== -->

    <div class="demandes-toolbar">

        <div class="toolbar-left">

            <div class="demandes-search">

                <i class="fa-solid fa-magnifying-glass"></i>

                <input
                    type="search"
                    id="searchDemandes"
                    placeholder="Rechercher une entreprise ou un utilisateur..."
                >

            </div>

        </div>


        <div class="toolbar-right">

            <select
                id="statutFilter"
                aria-label="Filtrer par statut"
            >

                <option
                    value="toutes"
                    <?= $statut === 'toutes' ? 'selected' : '' ?>
                >
                    Toutes les demandes
                </option>

                <option
                    value="en_attente"
                    <?= $statut === 'en_attente' ? 'selected' : '' ?>
                >
                    En attente
                </option>

                <option
                    value="approuvee"
                    <?= $statut === 'approuvee' ? 'selected' : '' ?>
                >
                    Approuvées
                </option>

                <option
                    value="rejetee"
                    <?= $statut === 'rejetee' ? 'selected' : '' ?>
                >
                    Rejetées
                </option>

            </select>

        </div>

    </div>

    <!-- =========================================================
         LISTE
    ========================================================== -->

    <div class="demandes-list">

        <?php if (empty($demandes)): ?>

            <div class="empty-state">

                <div class="empty-icon">
                    <i class="fa-solid fa-folder-open"></i>
                </div>

                <h3>
                    Aucune demande trouvée
                </h3>

                <p>
                    Il n'y a actuellement aucune demande correspondant
                    à ce filtre.
                </p>

            </div>

        <?php else: ?>

            <?php foreach ($demandes as $demande): ?>

                <?php

                $nomUtilisateur = trim(
                    ($demande['utilisateur_prenom'] ?? '')
                    . ' '
                    . ($demande['utilisateur_nom'] ?? '')
                );

                $initiales = '';

                if (!empty($demande['utilisateur_prenom'])) {

                    $initiales .= mb_strtoupper(
                        mb_substr(
                            $demande['utilisateur_prenom'],
                            0,
                            1
                        )
                    );
                }

                if (!empty($demande['utilisateur_nom'])) {

                    $initiales .= mb_strtoupper(
                        mb_substr(
                            $demande['utilisateur_nom'],
                            0,
                            1
                        )
                    );
                }

                $searchText = strtolower(
                    implode(' ', [
                        $demande['nom_entreprise'] ?? '',
                        $nomUtilisateur,
                        $demande['utilisateur_email'] ?? '',
                        $demande['email_entreprise'] ?? '',
                        $demande['secteur_activite'] ?? '',
                        $demande['telephone_entreprise'] ?? ''
                    ])
                );

                ?>

                <article
                    class="demande-card"
                    data-statut="<?= e($demande['statut']) ?>"
                    data-search="<?= e($searchText) ?>"
                >

                    <div class="demande-card-main">

                        <!-- UTILISATEUR -->

                        <div class="demande-user">

                            <div class="demande-avatar">
                                <?= e($initiales ?: 'U') ?>
                            </div>

                            <div>

                                <strong>
                                    <?= e(
                                        $nomUtilisateur
                                        ?: 'Utilisateur'
                                    ) ?>
                                </strong>

                                <span>
                                    <?= e(
                                        $demande['utilisateur_email']
                                    ) ?>
                                </span>

                            </div>

                        </div>

                        <!-- ENTREPRISE -->

                        <div class="demande-company">

                            <div class="company-icon">
                                <i class="fa-solid fa-building"></i>
                            </div>

                            <div>

                                <strong>
                                    <?= e(
                                        $demande['nom_entreprise']
                                    ) ?>
                                </strong>

                                <span>
                                    <?= e(
                                        $demande['secteur_activite']
                                        ?: 'Secteur non renseigné'
                                    ) ?>
                                </span>

                            </div>

                        </div>

                        <!-- DATE -->

                        <div class="demande-date">

                            <span>
                                <i class="fa-regular fa-calendar"></i>
                            </span>

                            <div>

                                <small>
                                    Demande envoyée
                                </small>

                                <strong>
                                    <?= date(
                                        'd/m/Y H:i',
                                        strtotime(
                                            $demande['date_demande']
                                        )
                                    ) ?>
                                </strong>

                            </div>

                        </div>

                        <!-- STATUT -->

                        <div>

                            <span
                                class="status-badge <?= e(
                                    $demande['statut']
                                ) ?>"
                            >
                                <?= e(
                                    statutLabel(
                                        $demande['statut']
                                    )
                                ) ?>
                            </span>

                        </div>

                        <!-- EXAMINER -->

                        <button
                            type="button"
                            class="btn-view-demande"

                            data-id="<?= e(
                                (string) $demande['id_demande']
                            ) ?>"

                            data-user="<?= e(
                                $nomUtilisateur
                            ) ?>"

                            data-user-email="<?= e(
                                $demande['utilisateur_email'] ?? ''
                            ) ?>"

                            data-company="<?= e(
                                $demande['nom_entreprise'] ?? ''
                            ) ?>"

                            data-sector="<?= e(
                                $demande['secteur_activite'] ?? ''
                            ) ?>"

                            data-description="<?= e(
                                $demande['description_entreprise'] ?? ''
                            ) ?>"

                            data-email="<?= e(
                                $demande['email_entreprise'] ?? ''
                            ) ?>"

                            data-phone="<?= e(
                                $demande['telephone_entreprise'] ?? ''
                            ) ?>"

                            data-site="<?= e(
                                $demande['site_web'] ?? ''
                            ) ?>"

                            data-document="<?= e(
                                $demande['document_justificatif'] ?? ''
                            ) ?>"

                            data-status="<?= e(
                                $demande['statut'] ?? ''
                            ) ?>"

                            data-comment="<?= e(
                                $demande['commentaire_admin'] ?? ''
                            ) ?>"
                        >

                            <i class="fa-regular fa-eye"></i>

                            Examiner

                        </button>

                    </div>

                </article>

            <?php endforeach; ?>

        <?php endif; ?>

    </div>

</div>


<!-- =========================================================
     MODAL
========================================================= -->

<div
    class="admin-modal"
    id="demandeModal"
    aria-hidden="true"
>

    <div class="admin-modal-backdrop"></div>

    <div
        class="admin-modal-box demande-modal-box"
        role="dialog"
        aria-modal="true"
        aria-labelledby="demandeModalTitle"
    >

        <div class="modal-header">

            <div>

                <span class="modal-eyebrow">
                    DEMANDE RECRUTEUR
                </span>

                <h2 id="demandeModalTitle">
                    Examiner la demande
                </h2>

            </div>

            <button
                type="button"
                class="modal-close"
                id="closeDemandeModal"
                aria-label="Fermer"
            >

                <i class="fa-solid fa-xmark"></i>

            </button>

        </div>


        <div class="modal-body">

            <!-- UTILISATEUR -->

            <section class="detail-section">

                <h3>

                    <i class="fa-solid fa-user"></i>

                    Utilisateur

                </h3>

                <div class="detail-grid">

                    <div class="detail-item">

                        <span>
                            Nom complet
                        </span>

                        <strong id="modalUserName"></strong>

                    </div>

                    <div class="detail-item">

                        <span>
                            Email
                        </span>

                        <strong id="modalUserEmail"></strong>

                    </div>

                </div>

            </section>


            <!-- ENTREPRISE -->

            <section class="detail-section">

                <h3>

                    <i class="fa-solid fa-building"></i>

                    Entreprise demandée

                </h3>

                <div class="detail-grid">

                    <div class="detail-item">

                        <span>
                            Nom
                        </span>

                        <strong id="modalCompany"></strong>

                    </div>

                    <div class="detail-item">

                        <span>
                            Secteur
                        </span>

                        <strong id="modalSector"></strong>

                    </div>

                    <div class="detail-item">

                        <span>
                            Email entreprise
                        </span>

                        <strong id="modalEmail"></strong>

                    </div>

                    <div class="detail-item">

                        <span>
                            Téléphone
                        </span>

                        <strong id="modalPhone"></strong>

                    </div>

                    <div class="detail-item detail-full">

                        <span>
                            Site web
                        </span>

                        <a
                            href="#"
                            id="modalSite"
                            target="_blank"
                            rel="noopener"
                        ></a>

                    </div>

                </div>

            </section>


            <!-- DESCRIPTION -->

            <section class="detail-section">

                <h3>

                    <i class="fa-solid fa-align-left"></i>

                    Description

                </h3>

                <p
                    class="company-description"
                    id="modalDescription"
                ></p>

            </section>


            <!-- DOCUMENT -->

            <section class="detail-section">

                <h3>

                    <i class="fa-solid fa-file-shield"></i>

                    Document justificatif

                </h3>

                <a
                    href="#"
                    target="_blank"
                    id="modalDocument"
                    class="document-link"
                >

                    <i class="fa-solid fa-file-arrow-up"></i>

                    Voir le document justificatif

                </a>

            </section>


            <!-- COMMENTAIRE -->

            <section
                class="detail-section admin-comment-section"
                id="adminCommentSection"
            >

                <h3>

                    <i class="fa-solid fa-message"></i>

                    Commentaire de l'administrateur

                </h3>

                <p id="modalAdminComment"></p>

            </section>

        </div>


        <!-- ACTIONS -->

        <div
            class="modal-footer"
            id="demandeActions"
        >

            <form
                method="POST"
                id="approveForm"
            >

                <input
                    type="hidden"
                    name="action"
                    value="approuver"
                >

                <input
                    type="hidden"
                    name="id_demande"
                    id="approveDemandeId"
                >

                <button
                    type="submit"
                    class="btn-approve"
                >

                    <i class="fa-solid fa-check"></i>

                    Approuver et créer l'entreprise

                </button>

            </form>


            <button
                type="button"
                class="btn-reject"
                id="openRejectBox"
            >

                <i class="fa-solid fa-xmark"></i>

                Rejeter

            </button>

        </div>


        <!-- FORMULAIRE REJET -->

        <form
            method="POST"
            class="reject-form"
            id="rejectForm"
        >

            <input
                type="hidden"
                name="action"
                value="rejeter"
            >

            <input
                type="hidden"
                name="id_demande"
                id="rejectDemandeId"
            >

            <label for="adminComment">
                Raison du rejet
            </label>

            <textarea
                name="commentaire_admin"
                id="adminComment"
                rows="4"
                placeholder="Expliquez la raison du rejet..."
                required
            ></textarea>

            <div class="reject-actions">

                <button
                    type="button"
                    class="btn-cancel-reject"
                    id="cancelReject"
                >
                    Annuler
                </button>

                <button
                    type="submit"
                    class="btn-confirm-reject"
                >
                    Confirmer le rejet
                </button>

            </div>

        </form>

    </div>

</div>