<?php

session_start();

require_once 'classes/Database.php';
require_once 'classes/Badge.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$pdo = Database::getConnexion();
$userId = (int)$_SESSION['user_id'];

$messageSucces = null;
$messageErreur = null;
if (isset($_SESSION['message_succes'])) {
    $messageSucces = $_SESSION['message_succes'];
    unset($_SESSION['message_succes']);
}
if (isset($_SESSION['message_erreur'])) {
    $messageErreur = $_SESSION['message_erreur'];
    unset($_SESSION['message_erreur']);
}

// CSRF simple
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
}
$csrfToken = $_SESSION['csrf_token'];

// Traitement de la modification du pseudo
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'maj_pseudo') {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($csrfToken, $token)) {
        $_SESSION['message_erreur'] = "Action non autorisée";
        header('Location: profile.php');
        exit;
    }

    $nouveauPseudo = trim($_POST['nouveau_pseudo'] ?? '');

    // Validation basique
    if ($nouveauPseudo === '') {
        $_SESSION['message_erreur'] = 'Le pseudo ne peut pas être vide.';
        header('Location: profile.php');
        exit;
    }
    if (mb_strlen($nouveauPseudo) < 3 || mb_strlen($nouveauPseudo) > 30) {
        $_SESSION['message_erreur'] = 'Le pseudo doit contenir entre 3 et 30 caractères.';
        header('Location: profile.php');
        exit;
    }

    try {
        $check = $pdo->prepare('SELECT COUNT(*) FROM users WHERE pseudo = ? AND id <> ?');
        $check->execute([$nouveauPseudo, $userId]);
        $existe = (int)$check->fetchColumn();
        if ($existe > 0) {
            $_SESSION['message_erreur'] = 'Ce pseudo est déjà utilisé.';
            header('Location: profile.php');
            exit;
        }

        $upd = $pdo->prepare('UPDATE users SET pseudo = ? WHERE id = ?');
        $upd->execute([$nouveauPseudo, $userId]);

        $_SESSION['user_pseudo'] = $nouveauPseudo;
        $_SESSION['message_succes'] = 'Votre pseudo a été mis à jour.';
        header('Location: profile.php');
        exit;
    } catch (PDOException $e) {
        $_SESSION['message_erreur'] = "Une erreur est survenue lors de la mise à jour.";
        header('Location: profile.php');
        exit;
    }
}

$stmt = $pdo->prepare('SELECT id, pseudo, email, created_at FROM users WHERE id = ?');
$stmt->execute([$userId]);
$utilisateur = $stmt->fetch();

if (!$utilisateur) {
    header('Location: logout.php');
    exit;
}

$dateInscription = null;
if (!empty($utilisateur['created_at'])) {
    $dateInscription = $utilisateur['created_at'];
}

$stmt = $pdo->prepare('SELECT COUNT(*) FROM scores WHERE user_id = ?');
$stmt->execute([$userId]);
$totalParties = (int)$stmt->fetchColumn();

$sqlThemePref = "SELECT q.titre, q.emoji, q.id, COUNT(*) AS nb FROM scores s INNER JOIN questionnaires q ON q.id = s.questionnaire_id WHERE s.user_id = ? GROUP BY q.id, q.titre, q.emoji ORDER BY nb DESC LIMIT 1";
$prefStmt = $pdo->prepare($sqlThemePref);
$prefStmt->execute([$userId]);
$themePref = $prefStmt->fetch();

$badgesObtenus = Badge::getUserBadges($pdo, $userId);

$inscriptionAff = '-';
if ($dateInscription) {
    try {
        $d = new DateTime($dateInscription);
        $inscriptionAff = $d->format('d/m/Y à H:i');
    } catch (Exception $e) {
        $inscriptionAff = htmlspecialchars($dateInscription);
    }
}

?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mon profil - QuizMusic</title>
</head>
<body>
<div>

    <nav>
        <a href="index.php">Retour</a>
        <a href="logout.php">Déconnexion</a>
    </nav>

    <header>
        <h1>Mon profil</h1>
        <p>Gérez vos informations et consultez vos statistiques</p>
    </header>

    <?php if ($messageSucces): ?>
        <div>
            <?php echo htmlspecialchars($messageSucces); ?>
        </div>
    <?php endif; ?>
    <?php if ($messageErreur): ?>
        <div>
            <?php echo htmlspecialchars($messageErreur); ?>
        </div>
    <?php endif; ?>

    <section>
        <h2>Informations</h2>
        <div>
            <div><span>Pseudo :</span> <?php echo htmlspecialchars($utilisateur['pseudo']); ?></div>
            <div><span>Email :</span> <?php echo htmlspecialchars($utilisateur['email']); ?></div>
            <div><span>Date d'inscription :</span> <?php echo $inscriptionAff; ?></div>
        </div>
    </section>

    <section>
        <h2>Statistiques</h2>
        <div>
            <div>
                <div><?php echo $totalParties; ?></div>
                <div>Parties jouées</div>
            </div>
            <div>
                <div><?php echo $themePref ? htmlspecialchars($themePref['titre']) : 'Aucun thème préféré (pas encore de parties)'; ?></div>
                <div><?php echo $themePref ? ('Le plus joué (' . (int)$themePref['nb'] . ' fois)') : ''; ?></div>
            </div>
        </div>
    </section>

    <section>
        <h2>Mes badges</h2>
        <div>
            <?php if (!empty($badgesObtenus)): ?>
                <ul>
                    <?php foreach ($badgesObtenus as $b): ?>
                        <li>
                            <strong><?php echo htmlspecialchars($b['libelle']); ?></strong>
                            <span>- <?php echo htmlspecialchars($b['description']); ?></span>
                            <em>(<?php echo (new DateTime($b['earned_at']))->format('d/m/Y H:i'); ?>)</em>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p>Aucun badge obtenu pour le moment.</p>
            <?php endif; ?>
        </div>
    </section>

    <section>
        <h2>Modifier mon pseudo</h2>
        <form method="post">
            <input type="hidden" name="action" value="maj_pseudo">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">

            <div>
                <label for="nouveau_pseudo">Nouveau pseudo</label>
                <input id="nouveau_pseudo" name="nouveau_pseudo" type="text" required minlength="3" maxlength="30"
                       value="<?php echo htmlspecialchars($utilisateur['pseudo']); ?>">
            </div>

            <div>
                <button type="submit">
                    Enregistrer
                </button>
                <a href="index.php">Annuler</a>
            </div>
        </form>
    </section>

    <div>
        <a href="historique.php">Voir mon historique</a>
    </div>
</div>
</body>
</html>

