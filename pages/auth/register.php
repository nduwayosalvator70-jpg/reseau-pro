<?php
include '../../config/config.php';
?>

<!DOCTYPE html>
<html lang="fr">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Inscription — RéseauPro</title>

    <link rel="stylesheet" href="<?php echo ASSETS_URL; ?>css/register.css">

    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"
    >

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Sora:wght@500;600;700;800&family=Inter:wght@400;500;600&display=swap"
        rel="stylesheet"
    >

</head>

<body>

<div class="container">

    <!-- =========================================================
         EN-TÊTE
         ========================================================= -->

    <div class="register-header">

        <div class="register-logo" aria-hidden="true">
            <i class="fa-solid fa-user-plus"></i>
        </div>

        <h2>Créer un compte</h2>

        <p class="register-subtitle">
            Rejoignez RéseauPro en 3 étapes rapides
        </p>

    </div>


    <!-- =========================================================
         INDICATEUR DE PROGRESSION
         ========================================================= -->

    <div class="steps-indicator" aria-label="Progression de l'inscription">

        <div class="steps-progress">
            <div class="steps-progress-bar" id="stepsProgressBar"></div>
        </div>

        <div class="steps-dots">

            <div class="step-dot active" data-step="1">
                <span class="step-dot-number">1</span>
                <span class="step-dot-label">Identité</span>
            </div>

            <div class="step-dot" data-step="2">
                <span class="step-dot-number">2</span>
                <span class="step-dot-label">Profil</span>
            </div>

            <div class="step-dot" data-step="3">
                <span class="step-dot-number">3</span>
                <span class="step-dot-label">Sécurité</span>
            </div>

        </div>

    </div>


    <!-- =========================================================
         FORMULAIRE
         ========================================================= -->

    <form id="registerForm" onsubmit="return false;">


        <!-- =====================================================
             ÉTAPE 1 — Informations personnelles
             ===================================================== -->

        <div class="step active">

            <h3 class="step-title">
                <i class="fa-solid fa-id-card"></i>
                Informations personnelles
            </h3>


            <div class="input-row">

                <div class="input-group">

                    <label class="input-label" for="reg_nom">
                        Nom
                    </label>

                    <div class="input-wrapper">

                        <span class="input-icon" aria-hidden="true">
                            <i class="fa-solid fa-user"></i>
                        </span>

                        <input
                            type="text"
                            id="reg_nom"
                            name="nom"
                            placeholder="Dupont"
                            autocomplete="family-name"
                            required
                        >

                    </div>

                </div>


                <div class="input-group">

                    <label class="input-label" for="reg_prenom">
                        Prénom
                    </label>

                    <div class="input-wrapper">

                        <span class="input-icon" aria-hidden="true">
                            <i class="fa-solid fa-user"></i>
                        </span>

                        <input
                            type="text"
                            id="reg_prenom"
                            name="prenom"
                            placeholder="Jean"
                            autocomplete="given-name"
                            required
                        >

                    </div>

                </div>

            </div>


            <div class="input-group">

                <label class="input-label" for="reg_email">
                    Adresse email
                </label>

                <div class="input-wrapper">

                    <span class="input-icon" aria-hidden="true">
                        <i class="fa-solid fa-envelope"></i>
                    </span>

                    <input
                        type="email"
                        id="reg_email"
                        name="email"
                        placeholder="vous@exemple.com"
                        autocomplete="email"
                        required
                    >

                </div>

            </div>


            <div class="input-group">

                <label class="input-label" for="reg_telephone">
                    Téléphone
                    <span class="input-optional">(optionnel)</span>
                </label>

                <div class="input-wrapper">

                    <span class="input-icon" aria-hidden="true">
                        <i class="fa-solid fa-phone"></i>
                    </span>

                    <input
                        type="tel"
                        id="reg_telephone"
                        name="telephone"
                        placeholder="+257 79 123 456"
                        autocomplete="tel"
                    >

                </div>

            </div>


            <div class="step-actions single">

                <button
                    type="button"
                    class="btn-next"
                    onclick="nextStep()"
                >
                    <span>Suivant</span>
                    <i class="fa-solid fa-arrow-right"></i>
                </button>

            </div>

        </div>


        <!-- =====================================================
             ÉTAPE 2 — Profil
             ===================================================== -->

        <div class="step">

            <h3 class="step-title">
                <i class="fa-solid fa-user-circle"></i>
                Profil
            </h3>


            <div class="input-group">

                <label class="input-label" for="reg_date">
                    Date de naissance
                    <span class="input-optional">(optionnel)</span>
                </label>

                <div class="input-wrapper">

                    <span class="input-icon" aria-hidden="true">
                        <i class="fa-solid fa-calendar"></i>
                    </span>

                    <input
                        type="date"
                        id="reg_date"
                        name="date_naissance"
                        autocomplete="bday"
                    >

                </div>

            </div>


            <div class="input-group">

                <label class="input-label" for="reg_genre">
                    Genre
                    <span class="input-optional">(optionnel)</span>
                </label>

                <div class="input-wrapper">

                    <span class="input-icon" aria-hidden="true">
                        <i class="fa-solid fa-venus-mars"></i>
                    </span>

                    <select
                        id="reg_genre"
                        name="genre"
                    >
                        <option value="">Non précisé</option>
                        <option value="M">Homme</option>
                        <option value="F">Femme</option>
                        <option value="Autre">Autre</option>
                    </select>

                </div>

            </div>


            <div class="step-actions">

                <button
                    type="button"
                    class="btn-prev"
                    onclick="prevStep()"
                >
                    <i class="fa-solid fa-arrow-left"></i>
                    <span>Retour</span>
                </button>

                <button
                    type="button"
                    class="btn-next"
                    onclick="nextStep()"
                >
                    <span>Suivant</span>
                    <i class="fa-solid fa-arrow-right"></i>
                </button>

            </div>

        </div>


        <!-- =====================================================
             ÉTAPE 3 — Sécurité
             ===================================================== -->

        <div class="step">

            <h3 class="step-title">
                <i class="fa-solid fa-lock"></i>
                Sécurité
            </h3>


            <div class="input-group">

                <label class="input-label" for="reg_password">
                    Mot de passe
                </label>

                <div class="input-wrapper">

                    <span class="input-icon" aria-hidden="true">
                        <i class="fa-solid fa-key"></i>
                    </span>

                    <input
                        type="password"
                        id="reg_password"
                        name="mot_de_passe"
                        placeholder="8 caractères minimum"
                        autocomplete="new-password"
                        minlength="8"
                        required
                    >

                    <button
                        type="button"
                        class="toggle-password-btn"
                        data-toggle-password="reg_password"
                        aria-label="Afficher le mot de passe"
                    >
                        <i class="fa-solid fa-eye"></i>
                    </button>

                </div>

            </div>


            <div class="input-group">

                <label class="input-label" for="reg_confirm">
                    Confirmer le mot de passe
                </label>

                <div class="input-wrapper">

                    <span class="input-icon" aria-hidden="true">
                        <i class="fa-solid fa-key"></i>
                    </span>

                    <input
                        type="password"
                        id="reg_confirm"
                        name="confirm_password"
                        placeholder="••••••••"
                        autocomplete="new-password"
                        minlength="8"
                        required
                    >

                    <button
                        type="button"
                        class="toggle-password-btn"
                        data-toggle-password="reg_confirm"
                        aria-label="Afficher le mot de passe"
                    >
                        <i class="fa-solid fa-eye"></i>
                    </button>

                </div>

            </div>


            <div class="step-actions">

                <button
                    type="button"
                    class="btn-prev"
                    onclick="prevStep()"
                >
                    <i class="fa-solid fa-arrow-left"></i>
                    <span>Retour</span>
                </button>

                <button
                    type="button"
                    class="btn-submit"
                    onclick="submitForm()"
                >
                    <span>S'inscrire</span>
                    <i class="fa-solid fa-check"></i>
                </button>

            </div>

        </div>


        <!-- =====================================================
             MESSAGE
             ===================================================== -->

        <p id="msg" class="auth-msg" role="alert" aria-live="polite"></p>

    </form>


    <!-- =========================================================
         FOOTER
         ========================================================= -->

    <div class="register-footer">

        <p>
            Vous avez déjà un compte ?
            <a href="login.php">Se connecter</a>
        </p>

    </div>

</div>


<!-- =============================================================
     CONFIG JS
     ============================================================= -->

<script>
    const BASE_URL = "<?php echo BASE_URL; ?>";

    const API = {
        register: BASE_URL + "api/auth/register.php",
        login:    BASE_URL + "api/auth/login.php",
        logout:   BASE_URL + "api/auth/logout.php"
    };

    console.log("REGISTER API:", API.register);
</script>


<!-- =============================================================
     TOGGLE PASSWORD
     ============================================================= -->

<script>
    (function () {

        document.querySelectorAll("[data-toggle-password]")
            .forEach(function (btn) {

                const targetId = btn.dataset.togglePassword;
                const input = document.getElementById(targetId);

                if (!input) {
                    return;
                }

                btn.addEventListener("click", function () {

                    const isPassword = input.type === "password";

                    input.type = isPassword ? "text" : "password";

                    btn.innerHTML = isPassword
                        ? '<i class="fa-solid fa-eye-slash"></i>'
                        : '<i class="fa-solid fa-eye"></i>';

                    btn.setAttribute(
                        "aria-label",
                        isPassword
                            ? "Masquer le mot de passe"
                            : "Afficher le mot de passe"
                    );
                });
            });

    })();
</script>


<!-- =============================================================
     INDICATEUR DE PROGRESSION
     ============================================================= -->

<script>
    (function () {

        const dots = document.querySelectorAll(".step-dot");
        const progressBar = document.getElementById("stepsProgressBar");

        function updateProgress() {

            const activeStep = document.querySelector(".step.active");
            if (!activeStep) return;

            const allSteps = Array.from(
                document.querySelectorAll(".step")
            );

            const index = allSteps.indexOf(activeStep);

            if (index === -1) return;

            dots.forEach(function (dot, i) {
                dot.classList.toggle("active", i <= index);
                dot.classList.toggle("current", i === index);
            });

            if (progressBar) {
                const percent = (index / (allSteps.length - 1)) * 100;
                progressBar.style.width = percent + "%";
            }
        }

        const observer = new MutationObserver(updateProgress);

        document.querySelectorAll(".step").forEach(function (step) {
            observer.observe(step, {
                attributes: true,
                attributeFilter: ["class"]
            });
        });

        updateProgress();

    })();
</script>


<!-- =============================================================
     JS REGISTER EXISTANT
     ============================================================= -->

<script src="<?php echo ASSETS_URL; ?>js/register.js"></script>

</body>
</html>