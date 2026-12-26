<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Réinitialisation — RéseauPro</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Sora:wght@600;700;800&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">

    <style>
        :root {
            --navy: #10233B;
            --navy-2: #16324F;
            --gold: #E4A83B;
            --gold-dark: #C98A1F;
            --cream: #F7F5F1;
            --ink: #1B2430;
            --slate: #5B6472;
            --line: #E4E1DA;
            --success: #1F7A5C;
            --danger: #C24C3F;
            --font-display: 'Sora', 'Arial', sans-serif;
            --font-body: 'Inter', 'Arial', sans-serif;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: var(--font-body);
            background: var(--cream);
            color: var(--ink);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        body::before {
            content: "";
            position: fixed;
            inset: 0;
            background:
                radial-gradient(circle at 15% 20%, rgba(228, 168, 59, 0.10), transparent 45%),
                radial-gradient(circle at 85% 80%, rgba(16, 35, 59, 0.08), transparent 45%);
            z-index: -1;
        }

        .auth-card {
            width: 100%;
            max-width: 420px;
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 20px;
            box-shadow: 0 24px 60px rgba(16, 35, 59, 0.12);
            padding: 40px 34px;
            animation: cardIn 0.35s ease;
        }

        @keyframes cardIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .auth-icon {
            width: 54px;
            height: 54px;
            border-radius: 14px;
            background: linear-gradient(160deg, var(--navy) 45%, var(--gold) 100%);
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.3rem;
            margin-bottom: 18px;
            box-shadow: 0 10px 20px rgba(16, 35, 59, 0.2);
        }

        .auth-card h2 {
            font-family: var(--font-display);
            font-size: 1.35rem;
            font-weight: 700;
            color: var(--navy);
            margin-bottom: 6px;
        }

        .auth-subtitle {
            font-size: 0.88rem;
            color: var(--slate);
            margin-bottom: 26px;
            line-height: 1.5;
        }

        .form-group {
            margin-bottom: 18px;
        }

        .form-group label {
            display: block;
            font-size: 0.8rem;
            font-weight: 600;
            color: var(--navy);
            margin-bottom: 6px;
        }

        .input-wrap {
            position: relative;
        }

        /* FIX : ">" restreint la règle à l'icône directement enfant de .input-wrap
           (fa-key), et ne touche plus l'icône fa-eye nichée dans le bouton
           togglePassword. C'est ce qui rendait le bouton non cliquable. */
        .input-wrap > i {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--slate);
            font-size: 0.9rem;
            pointer-events: none;
        }

        .input-wrap input {
            width: 100%;
            height: 46px;
            border-radius: 12px;
            border: 1px solid var(--line);
            background: var(--cream);
            padding: 0 16px 0 42px;
            font: inherit;
            color: var(--ink);
            outline: none;
            transition: all 0.2s ease;
        }

        .input-wrap input:focus {
            border-color: var(--gold-dark);
            background: #fff;
            box-shadow: 0 0 0 4px rgba(228, 168, 59, 0.18);
        }

        /* Champ OTP : espacé, centré, pensé pour 6 chiffres */
        #otp {
            padding-left: 16px;
            text-align: center;
            letter-spacing: 0.5em;
            font-family: var(--font-display);
            font-weight: 700;
            font-size: 1.1rem;
        }

        #otp::placeholder {
            letter-spacing: normal;
            font-family: var(--font-body);
            font-weight: 400;
            font-size: 0.85rem;
        }

        /* Bouton afficher/masquer le mot de passe */
        .toggle-password {
            position: absolute;
            right: 14px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: var(--slate);
            cursor: pointer;
            font-size: 0.9rem;
            padding: 4px;
        }

        .toggle-password:hover {
            color: var(--navy);
        }

        .btn-submit {
            width: 100%;
            height: 46px;
            border: none;
            border-radius: 12px;
            background: var(--navy);
            color: #fff;
            font: inherit;
            font-weight: 600;
            font-size: 0.92rem;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            transition: all 0.2s ease;
        }

        .btn-submit:hover:not(:disabled) {
            background: var(--navy-2);
            transform: translateY(-1px);
            box-shadow: 0 10px 22px rgba(16, 35, 59, 0.22);
        }

        .btn-submit:disabled {
            opacity: 0.7;
            cursor: not-allowed;
        }

        .btn-submit .spinner {
            width: 16px;
            height: 16px;
            border-radius: 50%;
            border: 2px solid rgba(255,255,255,0.4);
            border-top-color: #fff;
            animation: spin 0.7s linear infinite;
            display: none;
        }

        .btn-submit.loading .spinner {
            display: inline-block;
        }

        .btn-submit.loading .btn-label {
            display: none;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        #msg {
            margin-top: 18px;
            font-size: 0.85rem;
            line-height: 1.6;
            display: none;
        }

        #msg.show {
            display: block;
            animation: cardIn 0.25s ease;
        }

        #msg.success {
            background: #E9F6F0;
            color: var(--success);
            border: 1px solid #BFE3D2;
            border-radius: 12px;
            padding: 14px 16px;
        }

        #msg.error {
            background: #FBEEEC;
            color: var(--danger);
            border: 1px solid #F0C7C0;
            border-radius: 12px;
            padding: 14px 16px;
        }

        .back-link {
            display: block;
            text-align: center;
            margin-top: 22px;
            font-size: 0.85rem;
            color: var(--slate);
            text-decoration: none;
            font-weight: 600;
        }

        .back-link:hover {
            color: var(--navy);
        }

        @media (max-width: 480px) {
            .auth-card {
                padding: 30px 22px;
            }
        }
    </style>
</head>
<body>

<div class="auth-card">

    <div class="auth-icon">
        <i class="fa-solid fa-lock"></i>
    </div>

    <h2>Réinitialisation</h2>
    <p class="auth-subtitle">
        Entrez le code à 6 chiffres reçu, puis choisissez votre nouveau mot de passe.
    </p>

    <div class="form-group">
        <label for="otp">Code de vérification</label>
        <div class="input-wrap">
            <input type="text" id="otp" placeholder="000000" maxlength="6" inputmode="numeric">
        </div>
    </div>

    <div class="form-group">
        <label for="password">Nouveau mot de passe</label>
        <div class="input-wrap">
            <i class="fa-solid fa-key"></i>
            <input type="password" id="password" placeholder="••••••••">
            <button type="button" class="toggle-password" id="togglePassword">
                <i class="fa-solid fa-eye"></i>
            </button>
        </div>
    </div>

    <button class="btn-submit" id="submitBtn" onclick="reset()">
        <span class="btn-label">Valider</span>
        <span class="spinner"></span>
    </button>

    <div id="msg"></div>

    <a href="login.php" class="back-link">
        <i class="fa-solid fa-arrow-left"></i>
        Retour à la connexion
    </a>

</div>

<script>
// Afficher / masquer le mot de passe
document.getElementById("togglePassword").addEventListener("click", function () {
    const input = document.getElementById("password");
    const icon = this.querySelector("i");

    if (input.type === "password") {
        input.type = "text";
        icon.classList.replace("fa-eye", "fa-eye-slash");
    } else {
        input.type = "password";
        icon.classList.replace("fa-eye-slash", "fa-eye");
    }
});

async function reset() {

    const otp = document.getElementById("otp").value;
    const password = document.getElementById("password").value;
    const msg = document.getElementById("msg");
    const btn = document.getElementById("submitBtn");

    if (!otp || !password) {
        msg.className = "show error";
        msg.textContent = "Merci de remplir le code et le nouveau mot de passe.";
        return;
    }

    btn.classList.add("loading");
    btn.disabled = true;
    msg.className = "";
    msg.innerHTML = "";

    try {
        const res = await fetch("/reseau/api/auth/reset_password.php", {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({
                token: otp,
                password: password
            })
        });

        const data = await res.json();

        msg.className = data.success ? "show success" : "show error";
        msg.textContent = data.message;

        if (data.success) {
            setTimeout(() => {
                window.location.href = "/reseau/pages/auth/login.php";
            }, 1500);
        } else {
            btn.classList.remove("loading");
            btn.disabled = false;
        }

    } catch (err) {
        msg.className = "show error";
        msg.textContent = "Une erreur est survenue. Réessayez.";
        btn.classList.remove("loading");
        btn.disabled = false;
    }
}
</script>

</body>
</html>