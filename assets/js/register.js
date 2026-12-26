document.addEventListener("DOMContentLoaded", () => {

    let currentStep = 0;
    const steps = document.querySelectorAll(".step");
    const msg = document.getElementById("msg");

    // ✔️ sécurité : éviter BASE_URL undefined
   const API = {
    register: "/reseau/api/auth/register.php"
};
    function showStep(index) {
        steps.forEach(step => step.classList.remove("active"));
        steps[index].classList.add("active");

        msg.innerText = "";
        msg.className = "";
    }

    window.nextStep = function () {
        if (!validateStep(currentStep)) return;

        if (currentStep < steps.length - 1) {
            currentStep++;
            showStep(currentStep);
        }
    };

    window.prevStep = function () {
        if (currentStep > 0) {
            currentStep--;
            showStep(currentStep);
        }
    };

    function validateStep(index) {

        if (index === 0) {

            const nom = document.querySelector("[name='nom']").value.trim();
            const prenom = document.querySelector("[name='prenom']").value.trim();
            const email = document.querySelector("[name='email']").value.trim();

            if (!nom || !prenom || !email) {
                showMsg("Veuillez remplir tous les champs obligatoires.", false);
                return false;
            }

            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

            if (!emailRegex.test(email)) {
                showMsg("Format d'email invalide.", false);
                return false;
            }

            const telephone = document.querySelector("[name='telephone']").value.trim();

            if (telephone && !/^\+?[0-9]{8,15}$/.test(telephone)) {
                showMsg("Format de téléphone invalide.", false);
                return false;
            }
        }

        return true;
    }

    function showMsg(text, success) {
        msg.innerText = text;
        msg.className = success ? "success" : "error";
    }

    window.submitForm = async function () {

        if (currentStep !== steps.length - 1) {
            showMsg("Veuillez compléter toutes les étapes.", false);
            return;
        }

        const pass = document.querySelector("[name='mot_de_passe']").value;
        const confirm = document.querySelector("[name='confirm_password']").value;

        if (pass.length < 8) {
            showMsg("Le mot de passe doit contenir au moins 8 caractères.", false);
            return;
        }

        if (pass !== confirm) {
            showMsg("Les mots de passe ne correspondent pas.", false);
            return;
        }

        const data = {
            nom: document.querySelector("[name='nom']").value.trim(),
            prenom: document.querySelector("[name='prenom']").value.trim(),
            email: document.querySelector("[name='email']").value.trim(),
            telephone: document.querySelector("[name='telephone']").value.trim(),
            date_naissance: document.querySelector("[name='date_naissance']").value || null,
            genre: document.querySelector("[name='genre']").value || null,
            mot_de_passe: pass
        };

        const submitBtn = document.querySelector(".step.active button[onclick='submitForm()']");

        try {
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.textContent = "Inscription en cours...";
            }

            showMsg("Inscription en cours...", true);

            console.log("API CALL =>", API.register);

            const response = await fetch(API.register, {
                method: "POST",
                headers: {
                    "Content-Type": "application/json"
                },
                body: JSON.stringify(data)
            });

            if (!response.ok) {
                throw new Error("HTTP Error " + response.status);
            }

          const result = await response.json();

showMsg(result.message, result.success);

if (result.success) {
    setTimeout(() => {
        window.location.href = "login.php";
    }, 1500);
} else {
    // ✅ Débloquer le bouton si l'inscription a échoué
    if (submitBtn) {
        submitBtn.disabled = false;
        submitBtn.innerHTML = '<span>S\'inscrire</span><i class="fa-solid fa-check"></i>';
    }
}
        } catch (error) {

            console.error("REGISTER ERROR:", error);

            showMsg("Erreur réseau ou serveur.", false);

            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.textContent = "S'inscrire";
            }
        }
    };

});