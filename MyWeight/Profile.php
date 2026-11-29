<?php
declare(strict_types=1);
session_start();

$dbHost = 'localhost';
$dbName = 'myweight';
$dbUser = 'root';
$dbPass = '';

try {
    $pdo = new PDO(
        "mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4",
        $dbUser,
        $dbPass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );
} catch (PDOException $e) {
    http_response_code(500);
    exit('Database connection failed. Check your MySQL settings.');
}

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
function e($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$errorMessage = '';
$successMessage = (string)($_SESSION['profile_success'] ?? '');
unset($_SESSION['profile_success']);

$stmt = $pdo->prepare('SELECT id, name, email, sex, birth_date, height_cm, current_weight_kg, goal_weight_kg, created_at FROM users WHERE id = ? LIMIT 1');
$stmt->execute([$userId]);
$user = $stmt->fetch();

if (!$user) {
    session_destroy();
    header('Location: login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
        $errorMessage = 'Your session expired. Please refresh and try again.';
    } else {
        $action = (string)($_POST['action'] ?? 'update_profile');
        if ($action === 'change_password') {
            $currentPassword = (string)($_POST['current_password'] ?? '');
            $newPassword = (string)($_POST['new_password'] ?? '');
            $confirmPassword = (string)($_POST['confirm_password'] ?? '');
            $passwordStmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
            $passwordStmt->execute([$userId]);
            $passwordHash = (string)$passwordStmt->fetchColumn();
            if ($currentPassword === '' || !password_verify($currentPassword, $passwordHash)) {
                $errorMessage = 'Your current password is incorrect.';
            } elseif (strlen($newPassword) < 8) {
                $errorMessage = 'Your new password must be at least 8 characters long.';
            } elseif ($newPassword !== $confirmPassword) {
                $errorMessage = 'The new password and confirmation do not match.';
            } elseif ($currentPassword === $newPassword) {
                $errorMessage = 'Your new password must be different from your current password.';
            } else {
                $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
                $updatePassword = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
                $updatePassword->execute([$newHash, $userId]);
                $_SESSION['profile_success'] = 'Your password has been changed successfully.';
                header('Location: profile.php');
                exit;
            }
        } elseif ($action === 'update_profile') {
        $name = trim((string)($_POST['name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $sex = (string)($_POST['sex'] ?? 'prefer_not_to_say');
        $birthDate = trim((string)($_POST['birth_date'] ?? ''));
        $height = trim((string)($_POST['height_cm'] ?? ''));
        $goal = trim((string)($_POST['goal_weight_kg'] ?? ''));

        $validSex = ['male', 'female', 'other', 'prefer_not_to_say'];
        $birthValue = null;
        $heightValue = null;
        $goalValue = null;

        if ($name === '' || mb_strlen($name) > 100) {
            $errorMessage = 'Please enter your name (maximum 100 characters).';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
            $errorMessage = 'Please enter a valid email address.';
        } elseif (!in_array($sex, $validSex, true)) {
            $errorMessage = 'Please choose a valid option for sex.';
        } elseif ($birthDate !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $birthDate) || strtotime($birthDate) === false || $birthDate > date('Y-m-d'))) {
            $errorMessage = 'Please enter a valid birth date that is not in the future.';
        } elseif ($height !== '' && (!is_numeric($height) || (float)$height < 80 || (float)$height > 250)) {
            $errorMessage = 'Height must be between 80 and 250 cm.';
        } elseif ($goal !== '' && (!is_numeric($goal) || (float)$goal < 20 || (float)$goal > 500)) {
            $errorMessage = 'Goal weight must be between 20 and 500 kg.';
        } else {
            $birthValue = $birthDate !== '' ? $birthDate : null;
            $heightValue = $height !== '' ? round((float)$height, 1) : null;
            $goalValue = $goal !== '' ? round((float)$goal, 2) : null;
            try {
                $stmt = $pdo->prepare('UPDATE users SET name = ?, email = ?, sex = ?, birth_date = ?, height_cm = ?, goal_weight_kg = ? WHERE id = ?');
                $stmt->execute([$name, $email, $sex, $birthValue, $heightValue, $goalValue, $userId]);
                $_SESSION['profile_success'] = 'Your profile has been updated successfully.';
                header('Location: profile.php');
                exit;
            } catch (PDOException $ex) {
                if ($ex->getCode() === '23000') {
                    $errorMessage = 'That email address is already registered to another account.';
                } else {
                    $errorMessage = 'We could not update your profile. Please try again.';
                }
            }
        }
        } else {
            $errorMessage = 'Invalid profile action.';
        }
    }
}

$stmt = $pdo->prepare('SELECT id, name, email, sex, birth_date, height_cm, current_weight_kg, goal_weight_kg, created_at FROM users WHERE id = ? LIMIT 1');
$stmt->execute([$userId]);
$user = $stmt->fetch();
$initial = strtoupper(mb_substr(trim((string)$user['name']), 0, 1));
$firstName = preg_split('/\s+/', trim((string)$user['name']))[0] ?? 'Member';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Profile | MyWeight</title>
<link rel="stylesheet" href="Design.css">
</head>
<body>
<div class="layout">
<aside class="sidebar" id="sidebar">
    <a class="brand" href="index.php"><span class="brand-mark">M</span><span>My<span>Weight</span></span></a>
    <div class="side-label">WORKSPACE</div>
    <nav class="nav-links">
        <a class="nav-link" href="index.php"><i>⌂</i> Dashboard</a>
        <a class="nav-link" href="index.php#weight-history"><i>⚖</i> Weight history</a>
        <a class="nav-link" href="index.php#food-diary"><i>♧</i> Food diary</a>
        <a class="nav-link active" href="profile.php"><i>◎</i> My profile</a>
    </nav>
    <div class="sidebar-quote"><span>✦</span><strong>One step at a time.</strong><p>Your health journey is personal. Keep showing up for yourself.</p></div>
    <div class="sidebar-bottom">
        <a class="nav-link" href="logout.php"><i>↪</i> Log out</a>
        <div class="sidebar-user"><div class="avatar"><?php echo e($initial); ?></div><div><strong><?php echo e($user['name']); ?></strong><small>MyWeight member</small></div></div>
    </div>
</aside>
<main class="main">
<header class="topbar">
    <button class="mobile-menu" id="mobileMenu" aria-label="Toggle navigation">☰</button>
    <div class="crumb">Workspace <span>/</span> <b>My profile</b></div>
    <div class="top-right"><span>Account settings</span><a class="top-avatar" href="profile.php"><?php echo e($initial); ?></a></div>
</header>
<div class="content">
<section class="welcome">
    <div><div class="eyebrow"><span></span> YOUR ACCOUNT</div><h1>My profile <b>✦</b></h1><p>Hi <?php echo e($firstName); ?>, keep your personal information and goals up to date.</p></div>
    <a class="edit-profile" href="index.php">← &nbsp; Back to dashboard</a>
</section>

<?php if ($successMessage): ?><div class="alert success"><?php echo e($successMessage); ?></div><?php endif; ?>
<?php if ($errorMessage): ?><div class="alert error"><?php echo e($errorMessage); ?></div><?php endif; ?>

<div class="profile-layout">
    <section class="panel profile-card">
        <div class="profile-avatar"><?php echo e($initial); ?></div>
        <h2><?php echo e($user['name']); ?></h2>
        <p><?php echo e($user['email']); ?></p>
        <span class="member-pill">MyWeight member</span>
        <div class="profile-divider"></div>
        <div class="profile-fact"><span>Current weight</span><strong><?php echo $user['current_weight_kg'] !== null ? number_format((float)$user['current_weight_kg'], 1).' kg' : 'Not recorded'; ?></strong></div>
        <div class="profile-fact"><span>Member since</span><strong><?php echo e(date('M Y', strtotime($user['created_at']))); ?></strong></div>
        <p class="profile-tip">Your weigh-ins are saved in your weight history. Add a new measurement from the dashboard to keep your chart up to date.</p>
    </section>

    <section class="panel profile-form-panel">
        <div class="panel-title"><div><label>PERSONAL INFORMATION</label><h2>Account details</h2><p>Update the information connected to your MyWeight account.</p></div><span class="form-icon">◎</span></div>
        <form method="post" class="form profile-form">
            <input type="hidden" name="action" value="update_profile">
            <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
            <label for="name">Full name <b>*</b></label>
            <input type="text" id="name" name="name" maxlength="100" value="<?php echo e($user['name']); ?>" required>
            <label for="email">Email address <b>*</b></label>
            <input type="email" id="email" name="email" maxlength="190" value="<?php echo e($user['email']); ?>" required>
            <div class="two-col">
                <div><label for="sex">Sex</label><select id="sex" name="sex">
                    <option value="male" <?php echo $user['sex']==='male'?'selected':''; ?>>Male</option>
                    <option value="female" <?php echo $user['sex']==='female'?'selected':''; ?>>Female</option>
                    <option value="other" <?php echo $user['sex']==='other'?'selected':''; ?>>Other</option>
                    <option value="prefer_not_to_say" <?php echo $user['sex']==='prefer_not_to_say'?'selected':''; ?>>Prefer not to say</option>
                </select></div>
                <div><label for="birth_date">Date of birth</label><input type="date" id="birth_date" name="birth_date" max="<?php echo date('Y-m-d'); ?>" value="<?php echo e($user['birth_date']); ?>"></div>
            </div>
            <div class="two-col">
                <div><label for="height_cm">Height</label><div class="with-unit"><input type="number" id="height_cm" name="height_cm" min="80" max="250" step=".1" placeholder="e.g. 168" value="<?php echo e($user['height_cm']); ?>"><span>cm</span></div></div>
                <div><label for="goal_weight_kg">Goal weight</label><div class="with-unit"><input type="number" id="goal_weight_kg" name="goal_weight_kg" min="20" max="500" step=".1" placeholder="e.g. 70" value="<?php echo e($user['goal_weight_kg']); ?>"><span>kg</span></div></div>
            </div>
            <button class="submit-button" type="submit">Save changes <span>→</span></button>
        </form>
    </section>

    <section class="panel password-panel">
        <div class="panel-title"><div><label>SECURITY</label><h2>Change password</h2><p>Use your current password to set a new one.</p></div><span class="form-icon">⌑</span></div>
        <form method="post" class="form profile-form password-form" autocomplete="off">
            <input type="hidden" name="action" value="change_password">
            <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
            <div class="password-fields">
                <div class="password-field"><label for="current_password">Current password <b>*</b></label><input type="password" id="current_password" name="current_password" autocomplete="current-password" placeholder="Enter current password" required></div>
                <div class="password-field"><label for="new_password">New password <b>*</b></label><input type="password" id="new_password" name="new_password" minlength="8" autocomplete="new-password" placeholder="At least 8 characters" required></div>
                <div class="password-field"><label for="confirm_password">Confirm new password <b>*</b></label><input type="password" id="confirm_password" name="confirm_password" minlength="8" autocomplete="new-password" placeholder="Re-enter new password" required></div>
            </div>
            <div class="password-form-bottom"><p class="hint"><span>ⓘ</span> Use at least 8 characters. Your password is securely hashed before it is saved.</p><button class="submit-button" type="submit">Update password <span>→</span></button></div>
        </form>
    </section>
</div>
<footer class="footer"><span>© <?php echo date('Y'); ?> MyWeight</span><span>Progress over perfection <b>♥</b></span></footer>
</div>
</main>
</div>
<script>
document.getElementById('mobileMenu')?.addEventListener('click', () => {
    document.getElementById('sidebar').classList.toggle('open');
});
</script>
</body>
</html>
