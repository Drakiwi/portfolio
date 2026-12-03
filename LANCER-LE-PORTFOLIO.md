# Lancer et administrer le portfolio

Le portfolio utilise PHP pour afficher et enregistrer les projets. L’ouverture directe de `index.html` (`file://`) ne permet donc pas de charger les projets ni d’utiliser l’administration.

## En local

1. Installez PHP 8.1 ou une version plus récente.
2. Ouvrez PowerShell dans le dossier `portfolio-developpement` et lancez :

   ```powershell
   php -S 127.0.0.1:8000 -t .
   ```

3. Ouvrez `http://127.0.0.1:8000/` pour le portfolio ou `http://127.0.0.1:8000/admin.php` pour l’administration.
4. Lors de la première visite locale à l’administration, créez un compte avec un mot de passe d’au moins 12 caractères.

Les projets et le hash du mot de passe sont stockés dans `data/`, protégé contre l’accès HTTP direct. Les images téléversées sont limitées aux formats JPEG, PNG et WebP (4 Mo maximum).

## Hébergement

Utilisez un hébergement PHP avec HTTPS et autorisez le serveur à écrire dans le dossier de données et dans `uploads/`. La création initiale du compte est volontairement réservée à l’accès local : configurez `PORTFOLIO_ADMIN_USER` et `PORTFOLIO_ADMIN_PASSWORD` dans l’environnement du serveur pour vous connecter en production. Pour conserver les données hors du répertoire public, définissez également `PORTFOLIO_DATA_DIR` vers un dossier privé accessible en écriture par PHP.