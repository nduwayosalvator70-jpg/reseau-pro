<?php
require_once __DIR__ . "/../../../config/config.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../config/check_auth.php";

$user = checkAuth(['recruteur']);
$pdo  = Database::connect();

$idUtilisateur = $user['id_utilisateur'] ?? $user['id'] ?? 0;

if (!$idUtilisateur) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Utilisateur introuvable.']);
    exit;
}

/*==========================================================
HELPERS
==========================================================*/

function jsonResponse(array $data): void
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function getIdEntreprise(PDO $pdo, int $idUtilisateur): ?int
{
    $stmt = $pdo->prepare("SELECT id_entreprise FROM entreprises WHERE id_utilisateur = ?");
    $stmt->execute([$idUtilisateur]);
    $id = $stmt->fetchColumn();
    return $id ? (int) $id : null;
}

function timeAgoFr(string $datetime): string
{
    $ts = strtotime($datetime);
    if (!$ts) return '';
    $diff = time() - $ts;
    if ($diff < 60) return "À l'instant";
    if ($diff < 3600) return "Il y a " . floor($diff / 60) . " min";
    if ($diff < 86400) return "Il y a " . floor($diff / 3600) . " h";
    if ($diff < 7 * 86400) return "Il y a " . floor($diff / 86400) . " j";
    return date('d/m/Y', $ts);
}

const OD_STATUT_LABELS = [
    'active'    => 'Active',
    'fermee'    => 'Fermée',
    'expiree'   => 'Expirée',
    'brouillon' => 'Brouillon',
];

const OD_CONTRAT_LABELS = [
    'cdi'            => 'CDI',
    'cdd'            => 'CDD',
    'stage'          => 'Stage',
    'freelance'      => 'Freelance',
    'temps_partiel'  => 'Temps partiel',
];

const OD_NIVEAU_LABELS = [
    'debutant'      => 'Débutant',
    'junior'        => 'Junior',
    'intermediaire' => 'Intermédiaire',
    'senior'        => 'Senior',
    'expert'        => 'Expert',
];

const OD_DOC_LABELS = [
    'cv'                     => 'CV',
    'diplome'                => 'Diplôme',
    'certificat_travail'     => 'Certificat de travail',
    'attestation_stage'      => 'Attestation de stage',
    'lettre_recommandation'  => 'Lettre de recommandation',
    'carte_identite'         => 'Carte d\'identité',
    'autre'                  => 'Autre',
];

const OD_CANDIDATURE_STATUT_LABELS = [
    'en_attente'     => 'En attente',
    'consultee'      => 'Consultée',
    'en_etude'       => 'En étude',
    'preselection'   => 'Présélection',
    'entretien'      => 'Entretien',
    'test_technique' => 'Test technique',
    'negociation'    => 'Négociation',
    'acceptee'       => 'Acceptée',
    'refusee'        => 'Refusée',
    'retiree'        => 'Retirée',
];

/*==========================================================
CHARGEMENT COMPLET D'UNE OFFRE
==========================================================*/

/**
 * Retourne toutes les données de la fiche détail.
 * Vérifie que l'offre appartient bien à l'entreprise du recruteur connecté.
 */
function chargerFicheOffre(PDO $pdo, int $idOffre, int $idEntreprise): ?array
{
    /* 1. Offre + entreprise */
    $stmt = $pdo->prepare("
        SELECT o.*,
               e.nom AS entreprise_nom,
               e.logo AS entreprise_logo,
               e.secteur AS entreprise_secteur,
               e.adresse AS entreprise_adresse,
               e.email AS entreprise_email,
               e.telephone AS entreprise_telephone,
               e.site_web AS entreprise_site_web,
               e.description AS entreprise_description,
               e.statut_verification AS entreprise_statut,
               u.nom AS createur_nom,
               u.prenom AS createur_prenom,
               u.email AS createur_email
        FROM offres_emploi o
        INNER JOIN entreprises e ON e.id_entreprise = o.id_entreprise
        LEFT JOIN utilisateurs u ON u.id_utilisateur = o.id_createur
        WHERE o.id_offre = ? AND o.id_entreprise = ?
        LIMIT 1
    ");
    $stmt->execute([$idOffre, $idEntreprise]);
    $offre = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$offre) return null;

    /* 2. Postes + compétences + documents (batch) */
    $stmt = $pdo->prepare("
        SELECT id_poste, titre_poste, nombre_de_candidats_voulus,
               description, profil_recherche, niveau_experience
        FROM postes_offre
        WHERE id_offre = ?
        ORDER BY id_poste ASC
    ");
    $stmt->execute([$idOffre]);
    $postes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $postesFormates = [];

    if (!empty($postes)) {
        $idsPostes = array_map(fn($p) => (int)$p['id_poste'], $postes);
        $ph = implode(',', array_fill(0, count($idsPostes), '?'));

        /* Compétences par poste */
        $stmt = $pdo->prepare("
            SELECT oc.id_poste, c.id_competence, c.nom_competence
            FROM offre_competences oc
            INNER JOIN competences c ON c.id_competence = oc.id_competence
            WHERE oc.id_poste IN ($ph)
            ORDER BY c.nom_competence ASC
        ");
        $stmt->execute($idsPostes);
        $compsParPoste = [];
        while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $compsParPoste[(int)$r['id_poste']][] = [
                'id_competence'  => (int)$r['id_competence'],
                'nom_competence' => $r['nom_competence'],
            ];
        }

        /* Documents par poste */
        $stmt = $pdo->prepare("
            SELECT id_poste, type_document, obligatoire, ordre
            FROM offre_documents_requis
            WHERE id_poste IN ($ph)
            ORDER BY id_poste ASC, ordre ASC
        ");
        $stmt->execute($idsPostes);
        $docsParPoste = [];
        while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $docsParPoste[(int)$r['id_poste']][] = [
                'type_document' => $r['type_document'],
                'label'         => OD_DOC_LABELS[$r['type_document']] ?? ucfirst($r['type_document']),
                'obligatoire'   => (int)$r['obligatoire'],
            ];
        }

        /* Compteurs candidatures par poste */
        $stmt = $pdo->prepare("
            SELECT id_poste, statut, COUNT(*) AS nb
            FROM candidatures
            WHERE id_poste IN ($ph) AND archive = 0
            GROUP BY id_poste, statut
        ");
        $stmt->execute($idsPostes);
        $candsParPoste = [];
        while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $idP = (int)$r['id_poste'];
            $candsParPoste[$idP]['total'] = ($candsParPoste[$idP]['total'] ?? 0) + (int)$r['nb'];
            $candsParPoste[$idP]['repartition'][] = [
                'statut'       => $r['statut'],
                'statut_label' => OD_CANDIDATURE_STATUT_LABELS[$r['statut']] ?? $r['statut'],
                'nb'           => (int)$r['nb'],
            ];
        }

        foreach ($postes as $p) {
            $idP = (int)$p['id_poste'];
            $postesFormates[] = [
                'id_poste'                    => $idP,
                'titre_poste'                 => $p['titre_poste'],
                'nombre_de_candidats_voulus'  => (int)$p['nombre_de_candidats_voulus'],
                'description'                 => $p['description'],
                'profil_recherche'            => $p['profil_recherche'],
                'niveau_experience'           => $p['niveau_experience'],
                'niveau_experience_label'     => OD_NIVEAU_LABELS[$p['niveau_experience']] ?? $p['niveau_experience'],
                'competences'                 => $compsParPoste[$idP] ?? [],
                'documents'                   => $docsParPoste[$idP] ?? [],
                'nb_candidatures'             => $candsParPoste[$idP]['total'] ?? 0,
                'repartition_candidatures'    => $candsParPoste[$idP]['repartition'] ?? [],
            ];
        }
    }

    /* 3. Nombre total de candidatures (offre entière) */
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM candidatures WHERE id_offre = ? AND archive = 0");
    $stmt->execute([$idOffre]);
    $totalCandidatures = (int)$stmt->fetchColumn();

    /* 4. Dernières candidatures (5) */
    $stmt = $pdo->prepare("
        SELECT c.id_candidature, c.statut, c.date_candidature,
               u.nom, u.prenom, u.email,
               po.titre_poste
        FROM candidatures c
        INNER JOIN utilisateurs u ON u.id_utilisateur = c.id_utilisateur
        INNER JOIN postes_offre po ON po.id_poste = c.id_poste
        WHERE c.id_offre = ? AND c.archive = 0
        ORDER BY c.date_candidature DESC
        LIMIT 5
    ");
    $stmt->execute([$idOffre]);
    $dernieresCandidatures = [];
    while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $dernieresCandidatures[] = [
            'id_candidature' => (int)$r['id_candidature'],
            'candidat'       => trim(($r['prenom'] ?? '') . ' ' . ($r['nom'] ?? '')),
            'email'          => $r['email'],
            'poste'          => $r['titre_poste'],
            'statut'         => $r['statut'],
            'statut_label'   => OD_CANDIDATURE_STATUT_LABELS[$r['statut']] ?? $r['statut'],
            'date'           => timeAgoFr($r['date_candidature']),
        ];
    }

    /* 5. Expire bientôt ? */
    $expireBientot = false;
    if ($offre['statut'] === 'active') {
        $heuresAvantLimite = (strtotime($offre['date_limite'] . ' 23:59:59') - time()) / 3600;
        $expireBientot = $heuresAvantLimite > 0 && $heuresAvantLimite <= 48;
    }

    /* Assemblage final */
    return [
        'id_offre'         => (int)$offre['id_offre'],
        'titre'            => $offre['titre'],
        'description'      => $offre['description'],
        'missions'         => $offre['missions'],
        'profil_recherche' => $offre['profil_recherche'],
        'avantages'        => $offre['avantages'],
        'lieu'             => $offre['lieu'],
        'type_contrat'     => $offre['type_contrat'],
        'type_contrat_label' => OD_CONTRAT_LABELS[$offre['type_contrat']] ?? strtoupper($offre['type_contrat']),
        'date_publication' => date('d/m/Y', strtotime($offre['date_publication'])),
        'date_publication_ago' => timeAgoFr($offre['date_publication']),
        'date_limite'      => date('d/m/Y', strtotime($offre['date_limite'])),
        'statut'           => $offre['statut'],
        'statut_label'     => OD_STATUT_LABELS[$offre['statut']] ?? $offre['statut'],
        'teletravail'      => (int)$offre['teletravail'],
        'expire_bientot'   => $expireBientot,
        'nombre_postes'    => count($postesFormates),
        'total_candidatures' => $totalCandidatures,

        'entreprise' => [
            'id'          => (int)$offre['id_entreprise'],
            'nom'         => $offre['entreprise_nom'],
            'logo'        => $offre['entreprise_logo'],
            'secteur'     => $offre['entreprise_secteur'],
            'adresse'     => $offre['entreprise_adresse'],
            'email'       => $offre['entreprise_email'],
            'telephone'   => $offre['entreprise_telephone'],
            'site_web'    => $offre['entreprise_site_web'],
            'description' => $offre['entreprise_description'],
            'statut'      => $offre['entreprise_statut'],
        ],

        'createur' => $offre['createur_nom'] ? [
            'nom'   => trim(($offre['createur_prenom'] ?? '') . ' ' . $offre['createur_nom']),
            'email' => $offre['createur_email'],
        ] : null,

        'postes'              => $postesFormates,
        'dernieres_candidatures' => $dernieresCandidatures,
    ];
}

/*==========================================================
ROUTEUR POST
==========================================================*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';
    $idEntreprise = getIdEntreprise($pdo, $idUtilisateur);

    try {

        if (!$idEntreprise) {
            jsonResponse(['success' => false, 'message' => 'Aucune entreprise associée à ce compte.']);
        }

        /*======================================================
        DÉTAIL D'UNE OFFRE
        ======================================================*/
        if ($action === 'get_detail') {

            $idOffre = (int)($_POST['id_offre'] ?? 0);
            if ($idOffre <= 0) throw new Exception("Offre invalide.");

            $offre = chargerFicheOffre($pdo, $idOffre, $idEntreprise);
            if (!$offre) throw new Exception("Offre introuvable.");

            jsonResponse(['success' => true, 'offre' => $offre]);
        }

        /*======================================================
        FERMER UNE OFFRE
        ======================================================*/
        if ($action === 'close_offre') {

            $idOffre = (int)($_POST['id_offre'] ?? 0);
            if ($idOffre <= 0) throw new Exception("Offre invalide.");

            $stmt = $pdo->prepare("SELECT statut FROM offres_emploi WHERE id_offre = ? AND id_entreprise = ?");
            $stmt->execute([$idOffre, $idEntreprise]);
            $statut = $stmt->fetchColumn();

            if ($statut === false) throw new Exception("Offre introuvable.");
            if ($statut !== 'active') throw new Exception("Seule une offre active peut être fermée.");

            $pdo->prepare("UPDATE offres_emploi SET statut = 'fermee' WHERE id_offre = ? AND id_entreprise = ?")
                ->execute([$idOffre, $idEntreprise]);

            jsonResponse(['success' => true, 'message' => 'Offre fermée.', 'nouveau_statut' => 'fermee']);
        }

        /*======================================================
        RÉACTIVER UNE OFFRE
        ======================================================*/
        if ($action === 'reactivate_offre') {

            $idOffre = (int)($_POST['id_offre'] ?? 0);
            if ($idOffre <= 0) throw new Exception("Offre invalide.");

            $stmt = $pdo->prepare("SELECT statut, date_limite FROM offres_emploi WHERE id_offre = ? AND id_entreprise = ?");
            $stmt->execute([$idOffre, $idEntreprise]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row) throw new Exception("Offre introuvable.");
            if (!in_array($row['statut'], ['fermee', 'expiree'], true)) {
                throw new Exception("Seule une offre fermée ou expirée peut être réactivée.");
            }

            if ($row['date_limite'] < date('Y-m-d')) {
                throw new Exception("Impossible de réactiver : la date limite (" . date('d/m/Y', strtotime($row['date_limite'])) . ") est dépassée.");
            }

            $pdo->prepare("UPDATE offres_emploi SET statut = 'active' WHERE id_offre = ? AND id_entreprise = ?")
                ->execute([$idOffre, $idEntreprise]);

            jsonResponse(['success' => true, 'message' => 'Offre réactivée.', 'nouveau_statut' => 'active']);
        }

        /*======================================================
        SUPPRIMER UNE OFFRE
        ======================================================*/
        if ($action === 'delete_offre') {

            $idOffre = (int)($_POST['id_offre'] ?? 0);
            if ($idOffre <= 0) throw new Exception("Offre invalide.");

            $stmt = $pdo->prepare("SELECT id_offre FROM offres_emploi WHERE id_offre = ? AND id_entreprise = ?");
            $stmt->execute([$idOffre, $idEntreprise]);
            if (!$stmt->fetchColumn()) throw new Exception("Offre introuvable.");

            $pdo->prepare("DELETE FROM offres_emploi WHERE id_offre = ? AND id_entreprise = ?")
                ->execute([$idOffre, $idEntreprise]);

            jsonResponse(['success' => true, 'message' => 'Offre supprimée.']);
        }

        throw new Exception("Action inconnue.");

    } catch (Throwable $e) {
        jsonResponse(['success' => false, 'message' => $e->getMessage()]);
    }
}

/*==========================================================
RENDU HTML
==========================================================*/

$idOffre = (int)($_GET['id_offre'] ?? 0);
$idEntreprise = getIdEntreprise($pdo, $idUtilisateur);
?>
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/recruteur/offre_detail.css">

<div class="od-page"
     id="offreDetailPage"
     data-view-url="<?= BASE_URL ?>pages/recruteur/views/offre_detail.php"
     data-id-offre="<?= $idOffre ?>">

    <div class="od-header">
        <button type="button" class="od-back-btn" id="odBackBtn">
            <i class="fa-solid fa-arrow-left"></i>
            Retour aux offres
        </button>
    </div>

    <div class="od-content" id="odContent">
        <div class="od-skeleton-header"></div>
        <div class="od-skeleton-block"></div>
        <div class="od-skeleton-block"></div>
    </div>

    <!-- Modal confirmation -->
    <div class="od-modal" id="odConfirmModal" aria-hidden="true">
        <div class="od-modal-backdrop" data-close-modal></div>
        <div class="od-modal-content">
            <div class="od-modal-icon" id="odConfirmIcon">
                <i class="fa-solid fa-circle-question"></i>
            </div>
            <h3 id="odConfirmTitle">Confirmation</h3>
            <p id="odConfirmMessage">Êtes-vous sûr ?</p>
            <div class="od-modal-actions">
                <button type="button" class="secondary-action" data-close-modal>Annuler</button>
                <button type="button" class="od-btn-danger" id="odConfirmOk">Confirmer</button>
            </div>
        </div>
    </div>

    <div class="od-toast-container" id="odToastContainer"></div>
</div>

<script src="<?= BASE_URL ?>assets/js/recruteur/offre_detail.js"></script>