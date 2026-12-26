# RéseauPro

**Plateforme sociale professionnelle pour l'emploi et le réseautage au Burundi.**

## Présentation du projet

RéseauPro est un site web conçu pour faciliter la mise en relation entre les étudiants, les diplômés, les chercheurs d'emploi et les recruteurs au Burundi.

La plateforme permet aux candidats de valoriser leurs compétences et leur parcours professionnel, de consulter des offres d'emploi et de postuler. Elle offre également aux recruteurs des outils pour gérer leurs entreprises, publier des offres et suivre les candidatures.

## Fonctionnalités principales

### Candidats
- Création et gestion de compte.
- Gestion du profil professionnel.
- Ajout de compétences et de documents professionnels.
- Consultation des offres d'emploi.
- Soumission et suivi des candidatures.
- Messagerie et notifications.

### Recruteurs
- Gestion des informations de l'entreprise.
- Publication et gestion des offres d'emploi.
- Consultation et gestion des candidatures.
- Accès aux profils des candidats.

### Administrateur
- Gestion des utilisateurs.
- Suivi des comptes et de leur statut.
- Administration de la plateforme.

## Technologies utilisées

- **Backend :** PHP natif.
- **Base de données :** MySQL / MariaDB.
- **Frontend :** HTML, CSS et JavaScript.
- **Communication :** API REST avec réponses JSON.
- **Accès aux données :** PDO.
- **Environnement de développement :** XAMPP.
- **Gestion de versions :** Git et GitHub.

## Installation locale

1. Cloner le dépôt :

   ```bash
   git clone https://github.com/nduwayosalvator70-jpg/reseau-pro.git
   ```

2. Entrer dans le dossier du projet :

   ```bash
   cd reseau-pro
   ```

3. Installer les dépendances Composer :

   ```bash
   composer install
   ```

4. Copier `.env.example` vers `.env`, puis configurer les paramètres de connexion à la base de données et la clé de chiffrement.

5. Copier `config/config.example.php` vers `config/config.php`, puis adapter la configuration locale si nécessaire.

6. Créer la base de données MySQL/MariaDB et y importer le schéma SQL du projet.

7. Placer le dossier du projet dans le répertoire `htdocs` de XAMPP, démarrer Apache et MySQL, puis ouvrir :

   `http://localhost/reseau/`

**Remarque :** Le schéma SQL de la base de données doit être fourni séparément ; il n'est pas inclus dans ce dépôt pour le moment.

## Sécurité

Les fichiers contenant des informations sensibles, notamment `.env`, `config/config.php` et les fichiers personnels des utilisateurs, ne doivent pas être publiés sur GitHub.

## Auteur

**Salvator**

Projet réalisé dans le cadre d'un travail académique.

---

*RéseauPro — Connecter les talents aux opportunités professionnelles au Burundi.*