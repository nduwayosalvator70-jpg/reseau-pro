const mainContent = document.getElementById("mainContent");

const routes = {
    accueil: "views/accueil.php",
    
    profil: "views/profil.php",
    reseau: "views/reseau.php",
    messages: "views/messages.php",
    notifications: "views/notifications.php",
    offres: "views/offres.php",
    entreprises: "views/entreprises.php",
    parametres: "views/parametres.php",
    projets: "views/projets.php"
};

function loadPage(route)
{
    if (!routes[route]) {
        mainContent.innerHTML = `
            <div class="welcome-card">
                <h1>Page introuvable</h1>
                <p>La vue demandée n'existe pas encore.</p>
            </div>
        `;
        closeMenus();
        return;
    }

    mainContent.innerHTML = `
        <div class="welcome-card">
            <h1>Chargement...</h1>
            <p>Veuillez patienter.</p>
        </div>
    `;

    fetch(routes[route])
        .then(response => {
            if (!response.ok) {
                throw new Error("Impossible de charger la vue.");
            }
            return response.text();
        })
        .then(html => {
            mainContent.innerHTML = html;
            closeMenus();
        })
        .catch(error => {
            mainContent.innerHTML = `
                <div class="welcome-card">
                    <h1>Erreur</h1>
                    <p>${error.message}</p>
                </div>
            `;
            closeMenus();
        });
}

/* ===== menus ===== */
const appsToggle = document.getElementById("appsToggle");
const appsMenu = document.getElementById("appsMenu");

const profileToggle = document.getElementById("profileToggle");
const profileMenu = document.getElementById("profileMenu");

function closeMenus()
{
    appsMenu.classList.remove("show");
    profileMenu.classList.remove("show");
}

appsToggle.addEventListener("click", function(e){
    e.stopPropagation();
    profileMenu.classList.remove("show");
    appsMenu.classList.toggle("show");
});

profileToggle.addEventListener("click", function(e){
    e.stopPropagation();
    appsMenu.classList.remove("show");
    profileMenu.classList.toggle("show");
});

document.addEventListener("click", function(e){
    if (!appsMenu.contains(e.target) && !appsToggle.contains(e.target)) {
        appsMenu.classList.remove("show");
    }

    if (!profileMenu.contains(e.target) && !profileToggle.contains(e.target)) {
        profileMenu.classList.remove("show");
    }
});

window.addEventListener("DOMContentLoaded", function(){
    loadPage("accueil");
});

