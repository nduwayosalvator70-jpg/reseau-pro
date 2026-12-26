<?php
require_once "../../../config/check_auth.php";
require_once "../../../config/config.php";

$user = checkAuth(['candidat']);
?>

<div class="accueil-page">

    <!-- 10% vide -->
    <aside class="accueil-left-space"></aside>

    <!-- 50% contenu -->
    <section class="accueil-feed-section">
        <div class="accueil-feed-header">
            <div>
                <h1>Accueil</h1>
                <p>Offres, publications et connexions suggérées pour vous.</p>
            </div>
        </div>

        <div id="accueilFeed" class="accueil-feed">
            <!-- Les groupes seront injectés ici -->
        </div>

        <div id="feedLoader" class="feed-loader">Chargement...</div>
        <div id="feedEnd" class="feed-end" style="display:none;">Plus aucun contenu à afficher.</div>
    </section>

    <!-- 40% partie fixe -->
    <aside class="accueil-right-panel">
        <div class="right-panel-sticky">

            <div class="right-card profile-card">
                <div class="profile-card__top">
                    <div class="profile-avatar">
                        <?= strtoupper(substr($user['prenom'] ?? 'U', 0, 1)) ?>
                    </div>
                    <div>
                        <h3><?= htmlspecialchars(($user['prenom'] ?? '') . ' ' . ($user['nom'] ?? '')) ?></h3>
                        <p>Candidat</p>
                    </div>
                </div>

                <div class="profile-progress">
                    <div class="profile-progress__head">
                        <span>Profil complété</span>
                        <strong>72%</strong>
                    </div>
                    <div class="progress-bar">
                        <div class="progress-bar__fill" style="width:72%;"></div>
                    </div>
                </div>

                <div class="profile-actions">
                    <button type="button">Compléter le profil</button>
                    <button type="button" class="secondary-btn">Mettre à jour le CV</button>
                </div>
            </div>

            <div class="right-card">
                <h3>Résumé rapide</h3>
                <div class="stats-list">
                    <div class="stat-item">
                        <span>Candidatures envoyées</span>
                        <strong>12</strong>
                    </div>
                    <div class="stat-item">
                        <span>Offres sauvegardées</span>
                        <strong>7</strong>
                    </div>
                    <div class="stat-item">
                        <span>Connexions</span>
                        <strong>34</strong>
                    </div>
                    <div class="stat-item">
                        <span>Vues du profil</span>
                        <strong>19</strong>
                    </div>
                </div>
            </div>

            <div class="right-card">
                <h3>Conseils du jour</h3>
                <ul class="tips-list">
                    <li>Ajoute une photo de profil professionnelle.</li>
                    <li>Complète ton résumé pour attirer les recruteurs.</li>
                    <li>Postule aux offres les plus récentes.</li>
                    <li>Développe ton réseau avec des connexions ciblées.</li>
                </ul>
            </div>

            <div class="right-card">
                <h3>Espace fixe</h3>
                <p>
                    Tu peux utiliser cette zone plus tard pour :
                    notifications, rappels, agenda, suggestions, annonces, statistiques, etc.
                </p>
            </div>

        </div>
    </aside>

</div>

<style>
    .accueil-page{
        width:100%;
        display:flex;
        align-items:flex-start;
        gap:24px;
        padding:20px 0 40px;
        box-sizing:border-box;
        background:#f3f6fb;
        min-height:100vh;
    }

    /* 10% vide */
    .accueil-left-space{
        width:10%;
        min-height:100vh;
        flex-shrink:0;
    }

    /* 50% contenu */
    .accueil-feed-section{
        width:50%;
        min-width:50%;
        box-sizing:border-box;
    }

    .accueil-feed-header{
        background:#fff;
        border:1px solid #e3e8ef;
        border-radius:18px;
        padding:20px;
        margin-bottom:18px;
        box-shadow:0 6px 18px rgba(15, 23, 42, 0.05);
    }

    .accueil-feed-header h1{
        margin:0 0 6px;
        font-size:28px;
        color:#0f172a;
    }

    .accueil-feed-header p{
        margin:0;
        color:#64748b;
        font-size:14px;
    }

    .accueil-feed{
        display:flex;
        flex-direction:column;
        gap:18px;
    }

    .feed-group{
        display:flex;
        flex-direction:column;
        gap:18px;
    }

    .feed-block{
        background:#fff;
        border:1px solid #e3e8ef;
        border-radius:18px;
        padding:18px;
        box-shadow:0 6px 18px rgba(15, 23, 42, 0.05);
    }

    .feed-block__header{
        display:flex;
        align-items:center;
        justify-content:space-between;
        gap:12px;
        margin-bottom:16px;
    }

    .feed-block__title-wrap h2{
        margin:0;
        font-size:20px;
        color:#0f172a;
    }

    .feed-block__title-wrap p{
        margin:4px 0 0;
        font-size:13px;
        color:#64748b;
    }

    .feed-nav{
        display:flex;
        align-items:center;
        gap:8px;
    }

    .feed-counter{
        font-size:12px;
        color:#64748b;
        min-width:58px;
        text-align:right;
    }

    .feed-next-btn{
        width:40px;
        height:40px;
        border:none;
        border-radius:50%;
        background:#0f172a;
        color:#fff;
        cursor:pointer;
        font-size:18px;
        display:flex;
        align-items:center;
        justify-content:center;
        transition:0.25s ease;
    }

    .feed-next-btn:hover{
        transform:translateX(2px);
        background:#1e293b;
    }

    .feed-next-btn:disabled{
        background:#cbd5e1;
        cursor:not-allowed;
        transform:none;
    }

    /* OFFRE */
    .offre-card{
        display:flex;
        flex-direction:column;
        gap:14px;
    }

    .offre-top{
        display:flex;
        align-items:flex-start;
        justify-content:space-between;
        gap:16px;
    }

    .offre-badge{
        display:inline-block;
        background:#dbeafe;
        color:#1d4ed8;
        font-size:12px;
        font-weight:600;
        padding:6px 10px;
        border-radius:999px;
        margin-bottom:10px;
    }

    .offre-title{
        margin:0 0 8px;
        font-size:22px;
        color:#0f172a;
    }

    .offre-meta{
        display:flex;
        flex-wrap:wrap;
        gap:10px;
        margin-bottom:10px;
    }

    .meta-pill{
        background:#f8fafc;
        border:1px solid #e2e8f0;
        color:#334155;
        padding:7px 12px;
        border-radius:999px;
        font-size:13px;
    }

    .offre-desc{
        margin:0;
        color:#475569;
        line-height:1.7;
        font-size:14px;
    }

    .offre-salary{
        background:#f8fafc;
        border:1px solid #e2e8f0;
        border-radius:14px;
        padding:14px;
        min-width:170px;
        text-align:center;
    }

    .offre-salary strong{
        display:block;
        font-size:18px;
        color:#0f172a;
        margin-bottom:4px;
    }

    .offre-salary span{
        font-size:13px;
        color:#64748b;
    }

    .offre-footer{
        display:flex;
        align-items:center;
        justify-content:space-between;
        gap:12px;
        flex-wrap:wrap;
        margin-top:4px;
    }

    .offre-footer small{
        color:#64748b;
        font-size:13px;
    }

    .offre-actions{
        display:flex;
        gap:10px;
        flex-wrap:wrap;
    }

    .primary-btn,
    .secondary-btn{
        border:none;
        border-radius:12px;
        padding:10px 16px;
        cursor:pointer;
        font-weight:600;
        font-size:14px;
        transition:0.25s ease;
    }

    .primary-btn{
        background:#0f172a;
        color:#fff;
    }

    .primary-btn:hover{
        background:#1e293b;
    }

    .secondary-btn{
        background:#eef2ff;
        color:#3730a3;
    }

    .secondary-btn:hover{
        background:#e0e7ff;
    }

    /* PUBLICATION */
    .publication-card{
        display:flex;
        flex-direction:column;
        gap:16px;
    }

    .publication-author{
        display:flex;
        align-items:center;
        gap:14px;
    }

    .publication-avatar{
        width:52px;
        height:52px;
        border-radius:50%;
        background:linear-gradient(135deg,#1d4ed8,#7c3aed);
        color:#fff;
        font-weight:700;
        font-size:18px;
        display:flex;
        align-items:center;
        justify-content:center;
        flex-shrink:0;
    }

    .publication-author h4{
        margin:0;
        font-size:17px;
        color:#0f172a;
    }

    .publication-author p{
        margin:4px 0 0;
        font-size:13px;
        color:#64748b;
    }

    .publication-content{
        margin:0;
        color:#334155;
        line-height:1.8;
        font-size:15px;
        white-space:pre-line;
    }

    .publication-footer{
        display:flex;
        align-items:center;
        justify-content:space-between;
        gap:12px;
        flex-wrap:wrap;
        padding-top:6px;
        border-top:1px solid #edf2f7;
    }

    .publication-tags{
        display:flex;
        flex-wrap:wrap;
        gap:10px;
    }

    .publication-tag{
        background:#f8fafc;
        border:1px solid #e2e8f0;
        color:#475569;
        padding:7px 12px;
        border-radius:999px;
        font-size:13px;
    }

    /* CONNEXIONS */
    .connexions-grid{
        display:grid;
        grid-template-columns:repeat(3, 1fr);
        gap:16px;
    }

    .connexion-card{
        border:1px solid #e2e8f0;
        border-radius:16px;
        padding:16px;
        background:#f8fafc;
        display:flex;
        flex-direction:column;
        align-items:center;
        text-align:center;
        gap:10px;
        min-height:230px;
        justify-content:space-between;
    }

    .connexion-avatar{
        width:70px;
        height:70px;
        border-radius:50%;
        background:linear-gradient(135deg,#0ea5e9,#6366f1);
        color:#fff;
        font-size:24px;
        font-weight:700;
        display:flex;
        align-items:center;
        justify-content:center;
    }

    .connexion-card h4{
        margin:0;
        color:#0f172a;
        font-size:16px;
    }

    .connexion-card p{
        margin:0;
        font-size:13px;
        color:#64748b;
        line-height:1.5;
    }

    .connexion-card button{
        width:100%;
        border:none;
        border-radius:12px;
        padding:10px 12px;
        cursor:pointer;
        background:#0f172a;
        color:#fff;
        font-weight:600;
    }

    /* loader */
    .feed-loader,
    .feed-end{
        margin-top:20px;
        text-align:center;
        font-size:14px;
        color:#64748b;
        padding:12px;
    }

    /* 40% fixe */
    .accueil-right-panel{
        width:40%;
        min-width:40%;
        box-sizing:border-box;
        flex-shrink:0;
    }

    .right-panel-sticky{
        position:sticky;
        top:20px;
        display:flex;
        flex-direction:column;
        gap:18px;
    }

    .right-card{
        background:#fff;
        border:1px solid #e3e8ef;
        border-radius:18px;
        padding:18px;
        box-shadow:0 6px 18px rgba(15, 23, 42, 0.05);
    }

    .right-card h3{
        margin:0 0 14px;
        color:#0f172a;
        font-size:18px;
    }

    .profile-card__top{
        display:flex;
        align-items:center;
        gap:14px;
        margin-bottom:18px;
    }

    .profile-avatar{
        width:68px;
        height:68px;
        border-radius:50%;
        background:linear-gradient(135deg,#1d4ed8,#7c3aed);
        color:#fff;
        font-size:24px;
        font-weight:700;
        display:flex;
        align-items:center;
        justify-content:center;
        flex-shrink:0;
    }

    .profile-card__top h3{
        margin:0 0 4px;
    }

    .profile-card__top p{
        margin:0;
        color:#64748b;
        font-size:14px;
    }

    .profile-progress__head{
        display:flex;
        align-items:center;
        justify-content:space-between;
        margin-bottom:8px;
        font-size:14px;
        color:#334155;
    }

    .progress-bar{
        width:100%;
        height:10px;
        background:#e2e8f0;
        border-radius:999px;
        overflow:hidden;
        margin-bottom:16px;
    }

    .progress-bar__fill{
        height:100%;
        background:linear-gradient(90deg,#2563eb,#7c3aed);
        border-radius:999px;
    }

    .profile-actions{
        display:flex;
        flex-direction:column;
        gap:10px;
    }

    .profile-actions button{
        border:none;
        border-radius:12px;
        padding:12px 14px;
        font-weight:600;
        cursor:pointer;
    }

    .profile-actions button:first-child{
        background:#0f172a;
        color:#fff;
    }

    .profile-actions .secondary-btn{
        background:#eef2ff;
        color:#3730a3;
    }

    .stats-list{
        display:flex;
        flex-direction:column;
        gap:12px;
    }

    .stat-item{
        display:flex;
        align-items:center;
        justify-content:space-between;
        gap:10px;
        padding:12px 14px;
        border:1px solid #e2e8f0;
        border-radius:14px;
        background:#f8fafc;
    }

    .stat-item span{
        color:#475569;
        font-size:14px;
    }

    .stat-item strong{
        color:#0f172a;
        font-size:16px;
    }

    .tips-list{
        margin:0;
        padding-left:18px;
        color:#475569;
        line-height:1.8;
        font-size:14px;
    }

    /* responsive */
    @media (max-width: 1400px){
        .accueil-page{
            gap:18px;
        }

        .accueil-left-space{
            width:5%;
        }

        .accueil-feed-section{
            width:57%;
            min-width:57%;
        }

        .accueil-right-panel{
            width:38%;
            min-width:38%;
        }
    }

    @media (max-width: 1100px){
        .accueil-page{
            flex-direction:column;
        }

        .accueil-left-space{
            display:none;
        }

        .accueil-feed-section,
        .accueil-right-panel{
            width:100%;
            min-width:100%;
        }

        .right-panel-sticky{
            position:static;
        }

        .connexions-grid{
            grid-template-columns:repeat(2, 1fr);
        }
    }

    @media (max-width: 700px){
        .offre-top{
            flex-direction:column;
        }

        .connexions-grid{
            grid-template-columns:1fr;
        }

        .feed-block{
            padding:14px;
        }
    }
</style>

<script src="<?= ASSETS_URL ?>js/accueil.js"></script>