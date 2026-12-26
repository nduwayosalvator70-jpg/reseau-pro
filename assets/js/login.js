document.addEventListener("DOMContentLoaded", () => {

    const form = document.getElementById("loginForm");
    const msg = document.getElementById("msg");

    form.addEventListener("submit", async (e) => {
        e.preventDefault();

        const email = document.getElementById("email").value.trim();
        const mot_de_passe = document.getElementById("mot_de_passe").value;

        msg.innerHTML = "";
        msg.className = "";

        try {
            const response = await fetch(BASE_URL + "api/auth/login.php", {
                method: "POST",
                headers: {
                    "Content-Type": "application/json"
                },
                body: JSON.stringify({
                    email,
                    mot_de_passe
                })
            });

            const data = await response.json();

            if (data.success) {
                // 🔐 stockage tokens
                localStorage.setItem("access_token", data.data.access_token);
                localStorage.setItem("refresh_token", data.data.refresh_token);

                msg.className = "success";
                msg.innerHTML = "Connexion réussie..."; 

                // 🚀 REDIRECTION SELON RÔLE
                setTimeout(() => {
                    window.location.href = BASE_URL + data.data.redirect;
                }, 800);

            } else {
                msg.className = "error";
                msg.innerHTML = data.message;
            }

        } catch (error) {
            console.error(error);
            msg.className = "error";
            msg.innerHTML = "Erreur serveur";
        }
    });
});
