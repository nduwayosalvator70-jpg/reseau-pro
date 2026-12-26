<?php
declare(strict_types=1);

require_once __DIR__ . "/../../../config/config.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../config/check_auth.php";

$user = checkAuth(['admin']);
$pdo  = Database::connect();

$baseUrl = defined('BASE_URL') ? BASE_URL : '/reseau/';
?>
<link rel="stylesheet" href="<?= $baseUrl ?>assets/css/admin/entreprises.css">

<div class="ent-page" id="entPage" data-base-url="<?= htmlspecialchars($baseUrl, ENT_QUOTES) ?>">

    <div class="ent-header">
        <div class="ent-header-title">
            <h1>🏢 Entreprises</h1>
            <p>Gérez les entreprises enregistrées sur RéseauPro.</p>
        </div>
    </div>

    <div class="ent-stats" id="entStats">
        <div class="ent-stat-card" data-stat="total">
            <span class="ent-stat-value" id="entStatTotal">–</span>
            <span class="ent-stat-label">Toutes les entreprises</span>
        </div>
        <div class="ent-stat-card ent-stat-card--verifie" data-stat="verifie">
            <span class="ent-stat-value" id="entStatVerifie">–</span>
            <span class="ent-stat-label">Vérifiées</span>
        </div>
        <div class="ent-stat-card ent-stat-card--en_cours" data-stat="en_cours">
            <span class="ent-stat-value" id="entStatEnCours">–</span>
            <span class="ent-stat-label">En cours</span>
        </div>
        <div class="ent-stat-card ent-stat-card--non_verifie" data-stat="non_verifie">
            <span class="ent-stat-value" id="entStatNonVerifie">–</span>
            <span class="ent-stat-label">Non vérifiées</span>
        </div>
    </div>

    <div class="ent-toolbar">
        <div class="ent-search">
            <i class="fa-solid fa-magnifying-glass"></i>
            <input type="text" id="entSearchInput" placeholder="Rechercher une entreprise...">
        </div>
        <select id="entFilterSelect" class="ent-filter-select">
            <option value="">Tous les statuts</option>
            <option value="non_verifie">Non vérifiées</option>
            <option value="en_cours">En cours</option>
            <option value="verifie">Vérifiées</option>
            <option value="rejete">Rejetées</option>
        </select>
    </div>

    <div class="ent-table-wrap">
        <table class="ent-table">
            <thead>
                <tr>
                    <th>Entreprise</th>
                    <th>Secteur</th>
                    <th>Responsable</th>
                    <th>Contact</th>
                    <th>Vérification</th>
                    <th>Créée le</th>
                    <th class="ent-th-actions">Actions</th>
                </tr>
            </thead>
            <tbody id="entTableBody">
                <tr>
                    <td colspan="7">
                        <div class="ent-loading"><div class="ent-spinner"></div></div>
                    </td>
                </tr>
            </tbody>
        </table>
        <div class="ent-empty-state" id="entEmptyState" style="display:none;">
            <i class="fa-solid fa-building"></i>
            <p>Aucune entreprise ne correspond à votre recherche.</p>
        </div>
        <div class="ent-error-state" id="entErrorState" style="display:none;">
            <i class="fa-solid fa-triangle-exclamation"></i>
            <p>Impossible de charger les entreprises. <button type="button" id="entRetryBtn" class="ent-link-btn">Réessayer</button></p>
        </div>
    </div>

</div>

<!-- Modal détails -->
<div class="ent-modal-overlay" id="entModalOverlay">
    <div class="ent-modal" role="dialog" aria-modal="true" aria-labelledby="entModalTitle">
        <div class="ent-modal-header">
            <h2 id="entModalTitle">Détails de l'entreprise</h2>
            <button type="button" class="ent-icon-btn" id="entModalCloseBtn" title="Fermer">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
        <div class="ent-modal-body" id="entModalBody">
            <div class="ent-loading"><div class="ent-spinner"></div></div>
        </div>
        <div class="ent-modal-footer">
            <button type="button" class="ent-btn ent-btn--secondary" id="entModalCloseBtn2">Fermer</button>
        </div>
    </div>
</div>

<!-- Confirmation générique -->
<div class="ent-confirm-overlay" id="entConfirmOverlay">
    <div class="ent-confirm" role="alertdialog" aria-modal="true" aria-labelledby="entConfirmTitle">
        <h3 id="entConfirmTitle">Confirmer l'action ?</h3>
        <p id="entConfirmText"></p>
        <div class="ent-confirm-actions">
            <button type="button" class="ent-btn ent-btn--secondary" id="entConfirmCancelBtn">Annuler</button>
            <button type="button" class="ent-btn ent-btn--primary" id="entConfirmOkBtn">Confirmer</button>
        </div>
    </div>
</div>

<!-- Notifications -->
<div class="ent-toast-stack" id="entToastStack"></div>