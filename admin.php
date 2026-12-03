<?php
declare(strict_types=1);

require_once __DIR__ . '/portfolio-store.php';

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_name('antoine_portfolio_admin');
session_set_cookie_params([
    'httponly' => true,
    'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'samesite' => 'Strict',
    'path' => '/',
]);
session_start();

header('Cache-Control: no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; style-src 'self'; img-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'");

$dataDirectory = portfolio_data_directory();
if (!is_dir($dataDirectory)) {
    @mkdir($dataDirectory, 0750, true);
}

$environmentUsername = getenv('PORTFOLIO_ADMIN_USER');
$environmentPassword = getenv('PORTFOLIO_ADMIN_PASSWORD');
$environmentConfigured = $environmentUsername !== false && $environmentUsername !== ''
    && $environmentPassword !== false && $environmentPassword !== '';
$storedAdmin = portfolio_read_json(portfolio_data_file('admin.php'));
$setupRequired = !$environmentConfigured && empty($storedAdmin['passwordHash']);
$isLocalRequest = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
$authenticated = !empty($_SESSION['admin_authenticated']);
$csrfToken = $_SESSION['admin_csrf'] ??= bin2hex(random_bytes(32));
$message = '';
$error = '';

function admin_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function admin_redirect(): never
{
    header('Location: admin.php', true, 303);
    exit;
}

function admin_valid_url(string $value): bool
{
    if ($value === '') {
        return true;
    }

    $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));
    return filter_var($value, FILTER_VALIDATE_URL) !== false
        && in_array($scheme, ['http', 'https'], true)
        && parse_url($value, PHP_URL_HOST) !== null;
}

function admin_length(string $value): int
{
    $length = preg_match_all('/./us', $value);
    return $length === false ? strlen($value) : $length;
}

function admin_truncate(string $value, int $length): string
{
    $characters = preg_split('//u', $value, -1, PREG_SPLIT_NO_EMPTY);
    if ($characters === false) {
        return substr($value, 0, $length);
    }

    return implode('', array_slice($characters, 0, $length));
}

if (isset($_SESSION['admin_last_activity']) && time() - (int) $_SESSION['admin_last_activity'] > 3600) {
    unset($_SESSION['admin_authenticated'], $_SESSION['admin_username']);
    $authenticated = false;
}
if ($authenticated) {
    $_SESSION['admin_last_activity'] = time();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = (string) ($_POST['csrf'] ?? '');
    if (!hash_equals($csrfToken, $submittedToken)) {
        http_response_code(403);
        $error = 'La session du formulaire a expiré. Rechargez la page et réessayez.';
    } else {
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'setup') {
            $storedAdmin = portfolio_read_json(portfolio_data_file('admin.php'));
            if ($environmentConfigured || !$isLocalRequest || !empty($storedAdmin['passwordHash'])) {
                http_response_code(403);
                $error = 'La création du premier compte est réservée à une première visite depuis la machine locale.';
            } else {
                $username = trim((string) ($_POST['username'] ?? ''));
                $password = (string) ($_POST['password'] ?? '');
                if (!preg_match('/^[A-Za-z0-9._-]{3,40}$/', $username)) {
                    $error = 'Le nom de compte doit contenir 3 à 40 lettres, chiffres, points, tirets ou soulignements.';
                } elseif (strlen($password) < 12) {
                    $error = 'Choisissez un mot de passe de 12 caractères minimum.';
                } else {
                    $created = portfolio_write_json(portfolio_data_file('admin.php'), [
                        'username' => $username,
                        'passwordHash' => password_hash($password, PASSWORD_DEFAULT),
                    ]);
                    if ($created) {
                        $_SESSION['admin_flash'] = 'Compte administrateur créé. Connectez-vous pour continuer.';
                        admin_redirect();
                    }
                    $error = 'Impossible d’enregistrer le compte. Vérifiez les droits d’écriture du dossier de données.';
                }
            }
        } elseif ($action === 'login') {
            $lockedUntil = (int) ($_SESSION['admin_locked_until'] ?? 0);
            if ($lockedUntil > time()) {
                $error = 'Trop de tentatives. Patientez quelques instants avant de réessayer.';
            } else {
                $username = trim((string) ($_POST['username'] ?? ''));
                $password = (string) ($_POST['password'] ?? '');
                $userIsValid = $environmentConfigured
                    ? hash_equals((string) $environmentUsername, $username)
                    : isset($storedAdmin['username']) && hash_equals((string) $storedAdmin['username'], $username);
                $passwordIsValid = false;
                if ($userIsValid) {
                    $passwordIsValid = $environmentConfigured
                        ? hash_equals((string) $environmentPassword, $password)
                        : password_verify($password, (string) ($storedAdmin['passwordHash'] ?? ''));
                }

                if ($userIsValid && $passwordIsValid) {
                    session_regenerate_id(true);
                    $_SESSION['admin_authenticated'] = true;
                    $_SESSION['admin_username'] = $username;
                    $_SESSION['admin_last_activity'] = time();
                    $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
                    unset($_SESSION['admin_login_failures'], $_SESSION['admin_locked_until']);
                    $_SESSION['admin_flash'] = 'Connexion établie.';
                    admin_redirect();
                }

                $failures = (int) ($_SESSION['admin_login_failures'] ?? 0) + 1;
                $_SESSION['admin_login_failures'] = $failures >= 5 ? 0 : $failures;
                if ($failures >= 5) {
                    $_SESSION['admin_locked_until'] = time() + 20;
                }
                $error = 'Identifiant ou mot de passe incorrect.';
            }
        } elseif (!$authenticated) {
            http_response_code(401);
            $error = 'Connectez-vous pour effectuer cette action.';
        } elseif ($action === 'logout') {
            $_SESSION = [];
            session_destroy();
            admin_redirect();
        } elseif ($action === 'add-project') {
            $name = trim((string) ($_POST['name'] ?? ''));
            $category = (string) ($_POST['category'] ?? '');
            $description = trim((string) ($_POST['description'] ?? ''));
            $rawTags = trim((string) ($_POST['tags'] ?? ''));
            $url = trim((string) ($_POST['url'] ?? ''));
            $allowedCategories = ['PHP', 'HTML', 'JavaScript', 'Flutter', 'Kotlin'];

            if ($name === '' || admin_length($name) > 60) {
                $error = 'Le nom du projet est obligatoire et limité à 60 caractères.';
            } elseif (!in_array($category, $allowedCategories, true)) {
                $error = 'Choisissez une technologie proposée dans la liste.';
            } elseif ($description === '' || admin_length($description) > 240) {
                $error = 'La description est obligatoire et limitée à 240 caractères.';
            } elseif (!admin_valid_url($url)) {
                $error = 'Le lien doit être une adresse complète en HTTP ou HTTPS.';
            } else {
                $tags = array_values(array_unique(array_filter(array_map(
                    static fn (string $tag): string => trim(strip_tags($tag)),
                    preg_split('/[,;\n]+/', $rawTags) ?: []
                ))));
                $tags = array_slice(array_map(static fn (string $tag): string => admin_truncate($tag, 24), $tags), 0, 5);
                if ($tags === []) {
                    $tags = $category === 'HTML' ? ['HTML', 'CSS'] : [$category];
                }

                $imagePath = '';
                $upload = $_FILES['image'] ?? null;
                if (is_array($upload) && (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    $uploadError = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
                    if ($uploadError !== UPLOAD_ERR_OK || (int) ($upload['size'] ?? 0) > 4 * 1024 * 1024) {
                        $error = 'L’image dépasse 4 Mo ou n’a pas pu être téléversée.';
                    } else {
                        $temporaryPath = (string) ($upload['tmp_name'] ?? '');
                        $imageInfo = @getimagesize($temporaryPath);
                        $imageTypes = [
                            IMAGETYPE_JPEG => ['image/jpeg', 'jpg'],
                            IMAGETYPE_PNG => ['image/png', 'png'],
                            IMAGETYPE_WEBP => ['image/webp', 'webp'],
                        ];
                        $imageType = is_array($imageInfo) ? (int) ($imageInfo[2] ?? 0) : 0;
                        if (!isset($imageTypes[$imageType]) || ($imageInfo['mime'] ?? '') !== $imageTypes[$imageType][0]) {
                            $error = 'Importez une image JPEG, PNG ou WebP valide.';
                        } else {
                            $uploadsDirectory = __DIR__ . DIRECTORY_SEPARATOR . 'uploads';
                            if (!is_dir($uploadsDirectory) && !@mkdir($uploadsDirectory, 0755, true) && !is_dir($uploadsDirectory)) {
                                $error = 'Le dossier des images ne peut pas être créé.';
                            } else {
                                $filename = bin2hex(random_bytes(16)) . '.' . $imageTypes[$imageType][1];
                                if (move_uploaded_file($temporaryPath, $uploadsDirectory . DIRECTORY_SEPARATOR . $filename)) {
                                    $imagePath = 'uploads/' . $filename;
                                } else {
                                    $error = 'Impossible d’enregistrer cette image.';
                                }
                            }
                        }
                    }
                }

                if ($error === '') {
                    $projects = portfolio_read_json(portfolio_data_file('projects.php'));
                    array_unshift($projects, [
                        'id' => bin2hex(random_bytes(12)),
                        'name' => $name,
                        'category' => $category,
                        'description' => $description,
                        'tags' => $tags,
                        'url' => $url,
                        'image' => $imagePath,
                    ]);
                    if (portfolio_write_json(portfolio_data_file('projects.php'), $projects)) {
                        $_SESSION['admin_flash'] = 'Projet ajouté au portfolio.';
                        admin_redirect();
                    }
                    if ($imagePath !== '') {
                        @unlink(__DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $imagePath));
                    }
                    $error = 'Impossible d’enregistrer le projet. Vérifiez les droits d’écriture du dossier de données.';
                }
            }
        } elseif ($action === 'delete-project') {
            $id = (string) ($_POST['id'] ?? '');
            $projects = portfolio_read_json(portfolio_data_file('projects.php'));
            $projectToDelete = null;
            $projects = array_values(array_filter($projects, static function (array $project) use ($id, &$projectToDelete): bool {
                if (($project['id'] ?? '') === $id) {
                    $projectToDelete = $project;
                    return false;
                }
                return true;
            }));

            if ($projectToDelete === null) {
                $error = 'Ce projet n’existe plus.';
            } elseif (portfolio_write_json(portfolio_data_file('projects.php'), $projects)) {
                $image = (string) ($projectToDelete['image'] ?? '');
                if (preg_match('#^uploads/[a-f0-9]{32}\.(?:jpg|png|webp)$#', $image)) {
                    @unlink(__DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $image));
                }
                $_SESSION['admin_flash'] = 'Projet retiré du portfolio.';
                admin_redirect();
            } else {
                $error = 'Impossible de mettre à jour le portfolio.';
            }
        }
    }
}

$message = (string) ($_SESSION['admin_flash'] ?? '');
unset($_SESSION['admin_flash']);
$projects = portfolio_read_json(portfolio_data_file('projects.php'));
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#0a0e0d">
  <title>Administration — Antoine Chavany</title>
  <link rel="stylesheet" href="admin.css">
</head>
<body>
  <div class="admin-shell">
    <header class="admin-header">
      <a class="admin-brand" href="./#accueil"><span class="admin-mark">A</span><span>Antoine Chavany<small>Administration du portfolio</small></span></a>
      <a class="back-link" href="./#projets">Retour au portfolio</a>
    </header>

    <main class="admin-main">
      <?php if ($message !== ''): ?><p class="notice notice-success" role="status"><?= admin_escape($message) ?></p><?php endif; ?>
      <?php if ($error !== ''): ?><p class="notice notice-error" role="alert"><?= admin_escape($error) ?></p><?php endif; ?>

      <?php if ($authenticated): ?>
        <section class="admin-intro">
          <p class="eyebrow">Espace privé · <?= admin_escape((string) ($_SESSION['admin_username'] ?? 'Administrateur')) ?></p>
          <h1>Gérer mes projets</h1>
          <p>Ajoutez vos réalisations au portfolio ou retirez celles qui ne sont plus d’actualité.</p>
          <form method="post" class="logout-form">
            <input type="hidden" name="csrf" value="<?= admin_escape($csrfToken) ?>">
            <button class="text-button" type="submit" name="action" value="logout">Se déconnecter</button>
          </form>
        </section>

        <section class="admin-panel" aria-labelledby="add-title">
          <div class="panel-heading"><div><p class="eyebrow">Nouvelle réalisation</p><h2 id="add-title">Ajouter un projet</h2></div><span class="panel-index">01</span></div>
          <form method="post" enctype="multipart/form-data" class="admin-form">
            <input type="hidden" name="csrf" value="<?= admin_escape($csrfToken) ?>">
            <input type="hidden" name="action" value="add-project">
            <label class="field"><span>Nom du projet</span><input name="name" maxlength="60" required placeholder="Ex. Application de gestion"></label>
            <label class="field"><span>Technologie principale</span><select name="category" required><option value="PHP">PHP</option><option value="HTML">HTML &amp; CSS</option><option value="JavaScript">JavaScript</option><option value="Flutter">Flutter</option><option value="Kotlin">Kotlin</option></select></label>
            <label class="field field-wide"><span>Description</span><textarea name="description" maxlength="240" required placeholder="Le besoin, votre approche et le résultat…"></textarea></label>
            <label class="field"><span>Technologies (séparées par des virgules)</span><input name="tags" maxlength="120" placeholder="PHP, MySQL, JavaScript"></label>
            <label class="field"><span>Lien du projet (facultatif)</span><input name="url" type="url" placeholder="https://exemple.fr"></label>
            <label class="field field-wide"><span>Image d’aperçu (facultatif, 4 Mo max.)</span><input name="image" type="file" accept="image/jpeg,image/png,image/webp"><small>Formats acceptés : JPEG, PNG ou WebP. L’image est vérifiée avant enregistrement.</small></label>
            <div class="form-submit field-wide"><button class="primary-button" type="submit">Ajouter au portfolio <span aria-hidden="true">↗</span></button></div>
          </form>
        </section>

        <section class="admin-panel project-management" aria-labelledby="projects-title">
          <div class="panel-heading"><div><p class="eyebrow">Contenu publié</p><h2 id="projects-title">Projets enregistrés</h2></div><span class="panel-index"><?= count($projects) ?></span></div>
          <?php if ($projects === []): ?>
            <p class="empty-admin">Aucun projet pour le moment. Ajoutez votre première réalisation ci-dessus.</p>
          <?php else: ?>
            <ul class="admin-project-list">
              <?php foreach ($projects as $project): ?>
                <li class="admin-project-row">
                  <div><span class="project-category"><?= admin_escape((string) ($project['category'] ?? '')) ?></span><h3><?= admin_escape((string) ($project['name'] ?? 'Projet')) ?></h3><p><?= admin_escape((string) ($project['description'] ?? '')) ?></p></div>
                  <form method="post">
                    <input type="hidden" name="csrf" value="<?= admin_escape($csrfToken) ?>">
                    <input type="hidden" name="action" value="delete-project">
                    <input type="hidden" name="id" value="<?= admin_escape((string) ($project['id'] ?? '')) ?>">
                    <button class="delete-button" type="submit">Retirer</button>
                  </form>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </section>
      <?php elseif ($setupRequired && $isLocalRequest): ?>
        <section class="auth-card">
          <p class="eyebrow">Première connexion · locale uniquement</p>
          <h1>Créer votre accès privé</h1>
          <p>Choisissez vos identifiants. Cette étape de création n’est possible que depuis la machine qui héberge le portfolio.</p>
          <form method="post" class="auth-form">
            <input type="hidden" name="csrf" value="<?= admin_escape($csrfToken) ?>">
            <input type="hidden" name="action" value="setup">
            <label class="field"><span>Nom de compte</span><input name="username" autocomplete="username" minlength="3" maxlength="40" pattern="[A-Za-z0-9._-]+" required></label>
            <label class="field"><span>Mot de passe (12 caractères minimum)</span><input name="password" type="password" autocomplete="new-password" minlength="12" required></label>
            <button class="primary-button" type="submit">Créer le compte administrateur <span aria-hidden="true">↗</span></button>
          </form>
          <p class="security-note">Le mot de passe est enregistré sous forme de hash et ne sera pas affiché à nouveau.</p>
        </section>
      <?php elseif ($setupRequired): ?>
        <section class="auth-card">
          <p class="eyebrow">Configuration requise</p>
          <h1>Accès administrateur non initialisé</h1>
          <p>Pour éviter qu’un visiteur crée le premier compte, l’initialisation est limitée à la machine locale. Configurez <code>PORTFOLIO_ADMIN_USER</code> et <code>PORTFOLIO_ADMIN_PASSWORD</code> dans l’environnement du serveur, puis rechargez cette page.</p>
        </section>
      <?php else: ?>
        <section class="auth-card">
          <p class="eyebrow">Espace réservé · Antoine Chavany</p>
          <h1>Connexion</h1>
          <p>Connectez-vous pour ajouter ou gérer les projets affichés sur le portfolio.</p>
          <form method="post" class="auth-form">
            <input type="hidden" name="csrf" value="<?= admin_escape($csrfToken) ?>">
            <input type="hidden" name="action" value="login">
            <label class="field"><span>Nom de compte</span><input name="username" autocomplete="username" required autofocus></label>
            <label class="field"><span>Mot de passe</span><input name="password" type="password" autocomplete="current-password" required></label>
            <button class="primary-button" type="submit">Se connecter <span aria-hidden="true">↗</span></button>
          </form>
          <p class="security-note">Les projets sont modifiables uniquement depuis cet espace protégé.</p>
        </section>
      <?php endif; ?>
    </main>
    <footer class="admin-footer"><span>Portfolio Antoine Chavany</span><span>Administration sécurisée</span></footer>
  </div>
</body>
</html>