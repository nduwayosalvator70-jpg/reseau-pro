<?php
require_once __DIR__ . "/../../../config/config.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../config/check_auth.php";

$user = checkAuth(['recruteur']);
$pdo  = Database::connect();

$idUtilisateur = (int) ($user['id_utilisateur'] ?? $user['id'] ?? 0);

if ($idUtilisateur <= 0) {
    http_response_code(403);
    exit('Utilisateur introuvable.');
}

$baseUrl = defined('BASE_URL') ? BASE_URL : '/reseau/';

function e(?string $v): string {
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

function photoCandidat(?string $chemin): string {
    return !empty($chemin)
        ? BASE_URL . $chemin
        : BASE_URL . "assets/images/default-avatar.png";
}

function logoEntreprise(?string $logo): string {
    return !empty($logo)
        ? BASE_URL . "uploads/entreprises/" . $logo
        : BASE_URL . "assets/images/default-company.png";
}

function searchOffres(PDO $pdo, string $like, int $limit, int $idUtilisateur): array {
    $stmt = $pdo->prepare("
        SELECT o.id_offre, o.titre, o.lieu, o.type_contrat, o.id_createur,
               e.nom AS entreprise_nom, e.logo AS entreprise_logo
        FROM offres_emploi o
        INNER JOIN entreprises e ON e.id_entreprise = o.id_entreprise
        WHERE o.statut = 'active'
          AND o.date_limite >= CURDATE()
          AND (o.titre LIKE ? OR o.lieu LIKE ? OR e.nom LIKE ?)
        ORDER BY
            CASE WHEN o.id_createur = ? THEN 0 ELSE 1 END,
            o.date_publication DESC
        LIMIT {$limit}
    ");
    $stmt->execute([$like, $like, $like, $idUtilisateur]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function searchPersonnes(PDO $pdo, string $like, int $limit, int $excludeId): array {
    $stmt = $pdo->prepare("
        SELECT u.id_utilisateur, u.nom, u.prenom, u.type_utilisateur,
               p.titre_professionnel,
               a.province,
               (
                   SELECT mp.chemin_fichier FROM medias_profil mp
                   WHERE mp.id_utilisateur = u.id_utilisateur
                     AND mp.type_media = 'photo_profil'
                     AND mp.est_actif = 1
                   ORDER BY mp.id_media DESC LIMIT 1
               ) AS photo
        FROM utilisateurs u
        LEFT JOIN profils p  ON p.id_utilisateur = u.id_utilisateur
        LEFT JOIN adresses a ON a.id_utilisateur = u.id_utilisateur
        WHERE u.id_utilisateur != ?
          AND u.statut_compte = 'actif'
          AND u.type_utilisateur IN ('candidat','recruteur')
          AND (
              u.nom LIKE ?
              OR u.prenom LIKE ?
              OR CONCAT(u.prenom, ' ', u.nom) LIKE ?
              OR p.titre_professionnel LIKE ?
              OR a.province LIKE ?
          )
        ORDER BY
            CASE WHEN u.type_utilisateur = 'candidat' THEN 0 ELSE 1 END,
            u.id_utilisateur DESC
        LIMIT {$limit}
    ");
    $stmt->execute([$excludeId, $like, $like, $like, $like, $like]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function searchEntreprises(PDO $pdo, string $like, int $limit): array {
    $stmt = $pdo->prepare("
        SELECT e.id_entreprise, e.nom, e.secteur, e.logo, e.statut_verification
        FROM entreprises e
        WHERE e.nom LIKE ? OR e.secteur LIKE ?
        ORDER BY e.nom ASC
        LIMIT {$limit}
    ");
    $stmt->execute([$like, $like]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'global_search') {

    header('Content-Type: text/html; charset=utf-8');

    $q = trim((string) ($_POST['q'] ?? ''));

    if (mb_strlen($q) < 2) {
        exit;
    }

    $like = '%' . $q . '%';

    $offres      = searchOffres($pdo, $like, 3, $idUtilisateur);
    $personnes   = searchPersonnes($pdo, $like, 3, $idUtilisateur);
    $entreprises = searchEntreprises($pdo, $like, 3);

    if (empty($offres) && empty($personnes) && empty($entreprises)) {
        ?>
        <div class="search-empty">
            <i class="fa-solid fa-magnifying-glass"></i>
            <p>Aucun résultat pour « <?= e($q) ?> »</p>
        </div>
        <?php
        exit;
    }
    ?>

    <?php if (!empty($offres)): ?>
        <div class="search-category">
            <h4 class="search-category-title">
                <i class="fa-solid fa-briefcase"></i> Offres
            </h4>
            <?php foreach ($offres as $o): ?>
                <a href="#"
                   class="search-item"
                   data-search-link
                   data-search-route="offres"
                   data-search-id="<?= (int) $o['id_offre'] ?>">
                    <div class="search-item-icon search-item-icon--offre">
                        <img src="<?= e(logoEntreprise($o['entreprise_logo'])) ?>" alt="">
                    </div>
                    <div class="search-item-body">
                        <strong>
                            <?= e($o['titre']) ?>
                            <?php if ((int) $o['id_createur'] === $idUtilisateur): ?>
                                <span class="search-badge-mine">Ma offre</span>
                            <?php endif; ?>
                        </strong>
                        <span><?= e($o['entreprise_nom']) ?> • <?= e($o['lieu']) ?></span>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($personnes)): ?>
        <div class="search-category">
            <h4 class="search-category-title">
                <i class="fa-solid fa-user"></i> Personnes
            </h4>
            <?php foreach ($personnes as $p): ?>
                <a href="#"
                   class="search-item"
                   data-search-link
                   data-search-route="profil"
                   data-search-id="<?= (int) $p['id_utilisateur'] ?>">
                    <div class="search-item-icon search-item-icon--user">
                        <img src="<?= e(photoCandidat($p['photo'] ?? null)) ?>" alt="">
                    </div>
                    <div class="search-item-body">
                        <strong><?= e(trim($p['prenom'] . ' ' . $p['nom'])) ?></strong>
                        <span>
                            <?= e($p['titre_professionnel'] ?: ucfirst($p['type_utilisateur'])) ?>
                            <?php if (!empty($p['province'])): ?>
                                • <?= e($p['province']) ?>
                            <?php endif; ?>
                        </span>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($entreprises)): ?>
        <div class="search-category">
            <h4 class="search-category-title">
                <i class="fa-solid fa-building"></i> Entreprises
            </h4>
            <?php foreach ($entreprises as $ent): ?>
                <a href="#"
                   class="search-item"
                   data-search-link
                   data-search-route="entreprise"
                   data-search-id="<?= (int) $ent['id_entreprise'] ?>">
                    <div class="search-item-icon search-item-icon--entreprise">
                        <img src="<?= e(logoEntreprise($ent['logo'])) ?>" alt="">
                    </div>
                    <div class="search-item-body">
                        <strong><?= e($ent['nom']) ?></strong>
                        <span><?= e($ent['secteur'] ?: 'Secteur non précisé') ?></span>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="search-see-all" data-see-all>
        <span>Voir tous les résultats pour « <strong><?= e($q) ?></strong> »</span>
        <i class="fa-solid fa-arrow-right"></i>
    </div>

    <?php
    exit;
}

$q = trim((string) ($_GET['q'] ?? $_POST['q'] ?? ''));
$like = $q !== '' ? '%' . $q . '%' : '';

$offres      = $q !== '' ? searchOffres($pdo, $like, 30, $idUtilisateur) : [];
$personnes   = $q !== '' ? searchPersonnes($pdo, $like, 30, $idUtilisateur) : [];
$entreprises = $q !== '' ? searchEntreprises($pdo, $like, 30) : [];

$total = count($offres) + count($personnes) + count($entreprises);
?>

<link rel="stylesheet" href="<?= $baseUrl ?>assets/css/shared/recherche.css">

<div class="recherche-page">

    <div class="recherche-header">
        <h1>
            <i class="fa-solid fa-magnifying-glass"></i>
            Résultats de recherche
        </h1>
        <p class="recherche-query">
            <?php if ($q !== ''): ?>
                <?= $total ?> résultat<?= $total > 1 ? 's' : '' ?> pour
                « <strong><?= e($q) ?></strong> »
            <?php else: ?>
                Saisissez un terme pour lancer une recherche
            <?php endif; ?>
        </p>
    </div>

    <?php if ($q === ''): ?>

        <div class="recherche-empty">
            <i class="fa-solid fa-magnifying-glass"></i>
            <h3>Aucun terme de recherche</h3>
            <p>Utilisez le champ de recherche en haut pour trouver des offres, des personnes ou des entreprises.</p>
        </div>

    <?php elseif ($total === 0): ?>

        <div class="recherche-empty">
            <i class="fa-solid fa-face-frown"></i>
            <h3>Aucun résultat trouvé</h3>
            <p>Aucun élément ne correspond à « <?= e($q) ?> ».</p>
        </div>

    <?php else: ?>

        <div class="recherche-sections">

            <section class="recherche-section">
                <header class="recherche-section-header">
                    <h2><i class="fa-solid fa-briefcase"></i> Offres</h2>
                    <span class="recherche-count"><?= count($offres) ?></span>
                </header>
                <div class="recherche-list">
                    <?php if (empty($offres)): ?>
                        <p class="recherche-section-empty">Aucune offre trouvée.</p>
                    <?php else: ?>
                        <?php foreach ($offres as $o): ?>
                            <a href="#" class="recherche-card"
                               data-search-link
                               data-search-route="offres"
                               data-search-id="<?= (int) $o['id_offre'] ?>">
                                <div class="recherche-card-icon">
                                    <img src="<?= e(logoEntreprise($o['entreprise_logo'])) ?>" alt="">
                                </div>
                                <div class="recherche-card-body">
                                    <strong>
                                        <?= e($o['titre']) ?>
                                        <?php if ((int) $o['id_createur'] === $idUtilisateur): ?>
                                            <span class="search-badge-mine">Ma offre</span>
                                        <?php endif; ?>
                                    </strong>
                                    <span><?= e($o['entreprise_nom']) ?> • <?= e($o['lieu']) ?></span>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>

            <section class="recherche-section">
                <header class="recherche-section-header">
                    <h2><i class="fa-solid fa-user"></i> Personnes</h2>
                    <span class="recherche-count"><?= count($personnes) ?></span>
                </header>
                <div class="recherche-list">
                    <?php if (empty($personnes)): ?>
                        <p class="recherche-section-empty">Aucune personne trouvée.</p>
                    <?php else: ?>
                        <?php foreach ($personnes as $p): ?>
                            <a href="#" class="recherche-card"
                               data-search-link
                               data-search-route="profil"
                               data-search-id="<?= (int) $p['id_utilisateur'] ?>">
                                <div class="recherche-card-icon">
                                    <img src="<?= e(photoCandidat($p['photo'] ?? null)) ?>" alt="">
                                </div>
                                <div class="recherche-card-body">
                                    <strong><?= e(trim($p['prenom'] . ' ' . $p['nom'])) ?></strong>
                                    <span>
                                        <?= e($p['titre_professionnel'] ?: ucfirst($p['type_utilisateur'])) ?>
                                        <?php if (!empty($p['province'])): ?> • <?= e($p['province']) ?><?php endif; ?>
                                    </span>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>

            <section class="recherche-section">
                <header class="recherche-section-header">
                    <h2><i class="fa-solid fa-building"></i> Entreprises</h2>
                    <span class="recherche-count"><?= count($entreprises) ?></span>
                </header>
                <div class="recherche-list">
                    <?php if (empty($entreprises)): ?>
                        <p class="recherche-section-empty">Aucune entreprise trouvée.</p>
                    <?php else: ?>
                        <?php foreach ($entreprises as $ent): ?>
                            <a href="#" class="recherche-card"
                               data-search-link
                               data-search-route="entreprise"
                               data-search-id="<?= (int) $ent['id_entreprise'] ?>">
                                <div class="recherche-card-icon">
                                    <img src="<?= e(logoEntreprise($ent['logo'])) ?>" alt="">
                                </div>
                                <div class="recherche-card-body">
                                    <strong><?= e($ent['nom']) ?></strong>
                                    <span><?= e($ent['secteur'] ?: 'Secteur non précisé') ?></span>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>

        </div>

    <?php endif; ?>

</div>

<script>
(function () {
    function bind() {
        document.querySelectorAll(".recherche-page [data-search-link]").forEach(el => {
            el.addEventListener("click", function (e) {
                e.preventDefault();
                const route = this.dataset.searchRoute;
                const id = this.dataset.searchId;
                if (route === "profil" && id && typeof window.openProfilePage === "function") {
                    window.openProfilePage(id);
                } else if (route === "offres" && id && typeof window.loadPage === "function") {
                    window.loadPage("offres", true, { id_offre: id });
                } else if (route === "entreprise" && typeof window.loadPage === "function") {
                    window.loadPage("entreprise");
                } else if (route && typeof window.loadPage === "function") {
                    window.loadPage(route, true);
                }
            });
        });
    }
    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", bind);
    } else {
        bind();
    }
})();
</script>