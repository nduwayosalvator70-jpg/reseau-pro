<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| ACTIONS — CANDIDATS PRÉSÉLECTIONNÉS (RECRUTEUR)
|--------------------------------------------------------------------------
| Actions JSON (POST) : get_stats, get_preselectionnes, get_offres_filtre,
| get_postes_filtre
|
| Actions de téléchargement (GET) : export_poste, export_offre, export_all,
| export_selection (POST, via formulaire)
|--------------------------------------------------------------------------
*/

require_once __DIR__ . "/../../../config/config.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../config/check_auth.php";

$user = checkAuth(['recruteur']);
$pdo  = Database::connect();

$idUtilisateur = (int) ($user['id_utilisateur'] ?? $user['id'] ?? 0);

if ($idUtilisateur <= 0) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Utilisateur introuvable.'], JSON_UNESCAPED_UNICODE);
    exit;
}


/*
|--------------------------------------------------------------------------
| HELPERS
|--------------------------------------------------------------------------
*/

function jsonResponse(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function getIdEntreprise(PDO $pdo, int $idUtilisateur): ?int
{
    $stmt = $pdo->prepare("SELECT id_entreprise FROM entreprises WHERE id_utilisateur = ? LIMIT 1");
    $stmt->execute([$idUtilisateur]);
    $id = $stmt->fetchColumn();
    return $id !== false ? (int) $id : null;
}

function fileUrl(?string $path): ?string
{
    if (empty($path)) {
        return null;
    }
    return rtrim(BASE_URL, '/') . '/' . ltrim($path, '/');
}

function profilePhotoUrl(?string $path): string
{
    if (!empty($path)) {
        return fileUrl($path) ?? rtrim(BASE_URL, '/') . '/assets/images/default-avatar.png';
    }
    return rtrim(BASE_URL, '/') . '/assets/images/default-avatar.png';
}

function slugify(string $value): string
{
    $value = strtolower(trim($value));
    $value = preg_replace('/[^a-z0-9]+/', '_', $value) ?? '';
    return trim($value, '_') ?: 'export';
}


/*
|--------------------------------------------------------------------------
| ENTREPRISE DU RECRUTEUR
|--------------------------------------------------------------------------
*/

$idEntreprise = getIdEntreprise($pdo, $idUtilisateur);

if (!$idEntreprise) {
    jsonResponse([
        'success' => false,
        'message' => 'Aucune entreprise associée à ce compte.',
        'no_entreprise' => true
    ]);
}


/*
|--------------------------------------------------------------------------
| REQUÊTE COMMUNE — CANDIDATS PRÉSÉLECTIONNÉS
|--------------------------------------------------------------------------
| Réutilisée par get_preselectionnes ET les exports, pour ne jamais
| dupliquer la logique de sécurité / filtrage.
|--------------------------------------------------------------------------
*/

function fetchPreselectionnes(
    PDO $pdo,
    int $idEntreprise,
    string $q = '',
    int $idOffre = 0,
    int $idPoste = 0
): array {

    $sql = "
        SELECT
            c.id_candidature,
            c.id_offre,
            c.id_poste,
            c.id_utilisateur AS id_candidat,
            c.date_candidature,

            o.titre AS offre_titre,
            p.titre_poste,

            u.nom,
            u.prenom,
            u.email,
            u.telephone,

            (
                SELECT mp.chemin_fichier
                FROM medias_profil mp
                WHERE mp.id_utilisateur = u.id_utilisateur
                  AND mp.type_media = 'photo_profil'
                  AND mp.est_actif = 1
                ORDER BY mp.id_media DESC
                LIMIT 1
            ) AS photo,

            (
                SELECT h.created_at
                FROM historique_statuts_candidatures h
                WHERE h.id_candidature = c.id_candidature
                  AND h.statut = 'preselection'
                ORDER BY h.created_at DESC
                LIMIT 1
            ) AS date_preselection

        FROM candidatures c

        INNER JOIN offres_emploi o ON o.id_offre = c.id_offre
        INNER JOIN postes_offre p ON p.id_poste = c.id_poste
        INNER JOIN utilisateurs u ON u.id_utilisateur = c.id_utilisateur

        WHERE o.id_entreprise = ?
          AND c.statut = 'preselection'
    ";

    $params = [$idEntreprise];

    if ($idOffre > 0) {
        $sql .= " AND c.id_offre = ? ";
        $params[] = $idOffre;
    }

    if ($idPoste > 0) {
        $sql .= " AND c.id_poste = ? ";
        $params[] = $idPoste;
    }

    if ($q !== '') {
        $sql .= "
            AND (
                u.nom LIKE ?
                OR u.prenom LIKE ?
                OR CONCAT(u.prenom, ' ', u.nom) LIKE ?
                OR u.email LIKE ?
                OR o.titre LIKE ?
                OR p.titre_poste LIKE ?
            )
        ";
        $search = '%' . $q . '%';
        array_push($params, $search, $search, $search, $search, $search, $search);
    }

    $sql .= " ORDER BY o.titre ASC, p.titre_poste ASC, u.nom ASC ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}


/*
|--------------------------------------------------------------------------
| EXPORT PHPSPREADSHEET
|--------------------------------------------------------------------------
*/

function exportCandidatsExcel(array $rows, string $filename): void
{
    require_once __DIR__ . '/../../../vendor/autoload.php';

    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Candidats présélectionnés');

    $headers = [
        'Nom', 'Prénom', 'Email', 'Téléphone',
        'Offre', 'Poste', 'Date de candidature',
        'Date de présélection', 'Statut'
    ];

    $sheet->fromArray($headers, null, 'A1');

    $headerStyle = $sheet->getStyle('A1:I1');
    $headerStyle->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
    $headerStyle->getFill()
        ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
        ->getStartColor()->setRGB('10233B');

    $rowIndex = 2;

    foreach ($rows as $row) {

        $dateCandidature = $row['date_candidature']
            ? date('d/m/Y H:i', strtotime($row['date_candidature']))
            : '';

        $datePreselection = $row['date_preselection']
            ? date('d/m/Y H:i', strtotime($row['date_preselection']))
            : '';

        $sheet->fromArray([
            $row['nom'],
            $row['prenom'],
            $row['email'],
            $row['telephone'] ?? '',
            $row['offre_titre'],
            $row['titre_poste'],
            $dateCandidature,
            $datePreselection,
            'Présélectionné'
        ], null, 'A' . $rowIndex);

        $rowIndex++;
    }

    foreach (range('A', 'I') as $col) {
        $sheet->getColumnDimension($col)->setAutoSize(true);
    }

    $sheet->getStyle('A1:I1')->getAlignment()->setVertical(
        \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER
    );

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment;filename="' . $filename . '"');
    header('Cache-Control: max-age=0');

    $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}


/*
|--------------------------------------------------------------------------
| DISPATCH
|--------------------------------------------------------------------------
*/

$action = $_REQUEST['action'] ?? '';


/*
|--------------------------------------------------------------------------
| EXPORTS (GET, téléchargement direct)
|--------------------------------------------------------------------------
*/

if ($action === 'export_poste') {

    $idPoste = (int) ($_GET['id_poste'] ?? 0);

    if ($idPoste <= 0) {
        http_response_code(400);
        exit('Poste invalide.');
    }

    // Vérification d'appartenance : le poste doit appartenir à une offre de l'entreprise
    $stmt = $pdo->prepare("
        SELECT p.titre_poste
        FROM postes_offre p
        INNER JOIN offres_emploi o ON o.id_offre = p.id_offre
        WHERE p.id_poste = ? AND o.id_entreprise = ?
        LIMIT 1
    ");
    $stmt->execute([$idPoste, $idEntreprise]);
    $poste = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$poste) {
        http_response_code(404);
        exit('Poste introuvable ou non autorisé.');
    }

    $rows = fetchPreselectionnes($pdo, $idEntreprise, '', 0, $idPoste);

    exportCandidatsExcel(
        $rows,
        'candidats_preselectionnes_' . slugify($poste['titre_poste']) . '.xlsx'
    );
}


if ($action === 'export_offre') {

    $idOffre = (int) ($_GET['id_offre'] ?? 0);

    if ($idOffre <= 0) {
        http_response_code(400);
        exit('Offre invalide.');
    }

    $stmt = $pdo->prepare("
        SELECT titre FROM offres_emploi WHERE id_offre = ? AND id_entreprise = ? LIMIT 1
    ");
    $stmt->execute([$idOffre, $idEntreprise]);
    $offre = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$offre) {
        http_response_code(404);
        exit('Offre introuvable ou non autorisée.');
    }

    $rows = fetchPreselectionnes($pdo, $idEntreprise, '', $idOffre, 0);

    exportCandidatsExcel(
        $rows,
        'candidats_preselectionnes_' . slugify($offre['titre']) . '.xlsx'
    );
}


if ($action === 'export_all') {

    $rows = fetchPreselectionnes($pdo, $idEntreprise);

    exportCandidatsExcel(
        $rows,
        'candidats_preselectionnes_tous.xlsx'
    );
}


if ($action === 'export_selection') {

    $ids = $_POST['ids'] ?? [];

    if (!is_array($ids) || empty($ids)) {
        http_response_code(400);
        exit('Aucun candidat sélectionné.');
    }

    $ids = array_values(array_unique(array_map('intval', $ids)));
    $ids = array_filter($ids, fn($id) => $id > 0);

    if (empty($ids)) {
        http_response_code(400);
        exit('Sélection invalide.');
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));

    $sql = "
        SELECT
            c.id_candidature, c.date_candidature,
            o.titre AS offre_titre,
            p.titre_poste,
            u.nom, u.prenom, u.email, u.telephone,
            (
                SELECT h.created_at
                FROM historique_statuts_candidatures h
                WHERE h.id_candidature = c.id_candidature
                  AND h.statut = 'preselection'
                ORDER BY h.created_at DESC
                LIMIT 1
            ) AS date_preselection
        FROM candidatures c
        INNER JOIN offres_emploi o ON o.id_offre = c.id_offre
        INNER JOIN postes_offre p ON p.id_poste = c.id_poste
        INNER JOIN utilisateurs u ON u.id_utilisateur = c.id_utilisateur
        WHERE o.id_entreprise = ?
          AND c.statut = 'preselection'
          AND c.id_candidature IN ($placeholders)
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute(array_merge([$idEntreprise], $ids));
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    exportCandidatsExcel($rows, 'candidats_preselectionnes_selection.xlsx');
}


/*
|--------------------------------------------------------------------------
| ACTIONS JSON (POST)
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Méthode HTTP non autorisée.'], 405);
}

try {

    if ($action === 'get_stats') {

        $stmt = $pdo->prepare("
            SELECT
                COUNT(*) AS total_candidats,
                COUNT(DISTINCT c.id_offre) AS total_offres,
                COUNT(DISTINCT c.id_poste) AS total_postes
            FROM candidatures c
            INNER JOIN offres_emploi o ON o.id_offre = c.id_offre
            WHERE o.id_entreprise = ?
              AND c.statut = 'preselection'
        ");
        $stmt->execute([$idEntreprise]);
        $stats = $stmt->fetch(PDO::FETCH_ASSOC);

        jsonResponse([
            'success' => true,
            'stats' => [
                'candidats' => (int) ($stats['total_candidats'] ?? 0),
                'offres'    => (int) ($stats['total_offres'] ?? 0),
                'postes'    => (int) ($stats['total_postes'] ?? 0),
            ]
        ]);
    }


    if ($action === 'get_preselectionnes') {

        $q = trim((string) ($_POST['q'] ?? ''));
        $idOffreFiltre = (int) ($_POST['id_offre'] ?? 0);
        $idPosteFiltre = (int) ($_POST['id_poste'] ?? 0);

        $rows = fetchPreselectionnes($pdo, $idEntreprise, $q, $idOffreFiltre, $idPosteFiltre);

        /*
        |--------------------------------------------------------------------------
        | REGROUPEMENT OFFRE -> POSTE -> CANDIDATS
        |--------------------------------------------------------------------------
        */

        $offres = [];

        foreach ($rows as $row) {

            $idOffre = (int) $row['id_offre'];
            $idPoste = (int) $row['id_poste'];

            if (!isset($offres[$idOffre])) {
                $offres[$idOffre] = [
                    'id_offre' => $idOffre,
                    'titre' => $row['offre_titre'],
                    'total' => 0,
                    'postes' => []
                ];
            }

            if (!isset($offres[$idOffre]['postes'][$idPoste])) {
                $offres[$idOffre]['postes'][$idPoste] = [
                    'id_poste' => $idPoste,
                    'titre_poste' => $row['titre_poste'],
                    'total' => 0,
                    'candidats' => []
                ];
            }

            $offres[$idOffre]['postes'][$idPoste]['candidats'][] = [
                'id_candidature' => (int) $row['id_candidature'],
                'id_candidat'    => (int) $row['id_candidat'],
                'nom'            => $row['nom'],
                'prenom'         => $row['prenom'],
                'nom_complet'    => trim($row['prenom'] . ' ' . $row['nom']),
                'email'          => $row['email'],
                'telephone'      => $row['telephone'],
                'photo'          => profilePhotoUrl($row['photo'] ?? null),
                'date_candidature'   => $row['date_candidature'],
                'date_preselection'  => $row['date_preselection'],
            ];

            $offres[$idOffre]['postes'][$idPoste]['total']++;
            $offres[$idOffre]['total']++;
        }

        // Réindexation des tableaux associatifs en tableaux séquentiels (pour JSON propre)
        $offresList = array_values(array_map(function ($offre) {
            $offre['postes'] = array_values($offre['postes']);
            return $offre;
        }, $offres));

        jsonResponse([
            'success' => true,
            'offres' => $offresList,
            'count' => count($rows)
        ]);
    }


    if ($action === 'get_offres_filtre') {

        $stmt = $pdo->prepare("
            SELECT DISTINCT o.id_offre, o.titre
            FROM candidatures c
            INNER JOIN offres_emploi o ON o.id_offre = c.id_offre
            WHERE o.id_entreprise = ?
              AND c.statut = 'preselection'
            ORDER BY o.titre ASC
        ");
        $stmt->execute([$idEntreprise]);

        jsonResponse([
            'success' => true,
            'offres' => $stmt->fetchAll(PDO::FETCH_ASSOC)
        ]);
    }


    if ($action === 'get_postes_filtre') {

        $idOffre = (int) ($_POST['id_offre'] ?? 0);

        $sql = "
            SELECT DISTINCT p.id_poste, p.titre_poste
            FROM candidatures c
            INNER JOIN offres_emploi o ON o.id_offre = c.id_offre
            INNER JOIN postes_offre p ON p.id_poste = c.id_poste
            WHERE o.id_entreprise = ?
              AND c.statut = 'preselection'
        ";
        $params = [$idEntreprise];

        if ($idOffre > 0) {
            $sql .= " AND c.id_offre = ? ";
            $params[] = $idOffre;
        }

        $sql .= " ORDER BY p.titre_poste ASC ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        jsonResponse([
            'success' => true,
            'postes' => $stmt->fetchAll(PDO::FETCH_ASSOC)
        ]);
    }


    jsonResponse(['success' => false, 'message' => 'Action inconnue : ' . $action], 400);


} catch (Throwable $e) {

    jsonResponse([
        'success' => false,
        'message' => 'Une erreur est survenue lors du traitement.'
    ], 500);
}