<?php
session_start();

if (isset($_SESSION['access_token'])) {
    header("Location: ../dashboard.php");
    exit;
}

define("BASE_URL", "http://localhost/reseau/");
define("ASSETS_URL", BASE_URL . "assets/");
?>

<!DOCTYPE html>
<html lang="fr">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Connexion — RéseauPro</title>

    <link rel="stylesheet" href="<?= ASSETS_URL ?>css/login.css">

    <!-- Font Awesome -->
    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"
    >

    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Sora:wght@500;600;700;800&family=Inter:wght@400;500;600&display=swap"
        rel="stylesheet"
    >

</head>


<body>

<div class="auth-container">

    <div class="auth-box">

        <!-- =========================================================
             EN-TÊTE
             ========================================================= -->

        <div class="auth-header">

            <div class="auth-logo" aria-hidden="true">
                <i class="fa-solid fa-briefcase"></i>
            </div>

            <h1 class="auth-title">
                RéseauPro
            </h1>

            <p class="auth-subtitle">
                Connectez-vous à votre espace professionnel
            </p>

        </div>


        <!-- =========================================================
             FORMULAIRE
             ========================================================= -->

        <form id="loginForm" novalidate>

            <!-- ================= EMAIL ================= -->

            <div class="input-group">

                <label for="email" class="input-label">
                    Adresse email
                </label>

                <div class="input-wrapper">

                    <span class="input-icon" aria-hidden="true">
                        <i class="fa-solid fa-envelope"></i>
                    </span>

                    <input
                        type="email"
                        id="email"
                        name="email"
                        placeholder="vous@exemple.com"
                        autocomplete="email"
                        required
                    >

                </div>

            </div>


            <!-- ================= MOT DE PASSE ================= -->

            <div class="input-group">

                <label for="mot_de_passe" class="input-label">
                    Mot de passe
                </label>

                <div class="input-wrapper">

                    <span class="input-icon" aria-hidden="true">
                        <i class="fa-solid fa-key"></i>
                    </span>

                    <input
                        type="password"
                        id="mot_de_passe"
                        name="mot_de_passe"
                        placeholder="••••••••"
                        autocomplete="current-password"
                        required
                    >

                    <button
                        type="button"
                        id="togglePassword"
                        class="toggle-password-btn"
                        aria-label="Afficher le mot de passe"
                        aria-controls="mot_de_passe"
                    >
                        <i class="fa-solid fa-eye"></i>
                    </button>

                </div>

            </div>


            <!-- ================= OPTIONS ================= -->

            <div class="form-options">

                <label class="remember-me">

                    <input type="checkbox" name="remember">

                    <span>Se souvenir de moi</span>

                </label>

                <a href="forgot.php" class="forgot-link">
                    Mot de passe oublié ?
                </a>

            </div>


            <!-- ================= SUBMIT ================= -->

            <button type="submit" class="btn-submit">

                <span class="btn-text">
                    Se connecter
                </span>

                <i class="fa-solid fa-arrow-right btn-arrow" aria-hidden="true"></i>

            </button>

        </form>


        <!-- =========================================================
             MESSAGE
             ========================================================= -->

        <p id="msg" class="auth-msg" role="alert" aria-live="polite"></p>


        <!-- =========================================================
             FOOTER
             ========================================================= -->

        <div class="auth-footer">

            <p>
                Pas encore de compte ?
                <a href="register.php">Créer un compte</a>
            </p>

        </div>

    </div>

</div>


<script>
    const BASE_URL = <?= json_encode(BASE_URL) ?>;
</script>

<script>
    /*
    |--------------------------------------------------------------------------
    | Toggle mot de passe
    |--------------------------------------------------------------------------
    */

    (function () {

        const toggleBtn = document.getElementById("togglePassword");
        const passwordInput = document.getElementById("mot_de_passe");

        if (!toggleBtn || !passwordInput) {
            return;
        }

        toggleBtn.addEventListener("click", function () {

            if (passwordInput.type === "password") {

                passwordInput.type = "text";
                toggleBtn.innerHTML = '<i class="fa-solid fa-eye-slash"></i>';
                toggleBtn.setAttribute("aria-label", "Masquer le mot de passe");

            } else {

                passwordInput.type = "password";
                toggleBtn.innerHTML = '<i class="fa-solid fa-eye"></i>';
                toggleBtn.setAttribute("aria-label", "Afficher le mot de passe");
            }
        });

    })();
</script>

<script src="<?= ASSETS_URL ?>js/login.js"></script>

</body>
</html>