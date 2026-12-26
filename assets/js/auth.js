document.getElementById("registerForm").addEventListener("submit", function(e) {
    e.preventDefault(); // ❌ empêche le rechargement

    let formData = new FormData(this);

    fetch("../../api/auth.php", {
        method: "POST",
        body: formData
    })
    .then(res => res.json())
    .then(data => {

        document.getElementById("msg").innerText = data.message;

        if(data.success) {
            // 🔁 redirection SANS reload brutal
            setTimeout(() => {
                window.location.href = "../user/home.php";
            }, 1000);
        }
    });
});