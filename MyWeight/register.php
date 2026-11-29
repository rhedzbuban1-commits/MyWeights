<?php
require_once __DIR__ . '/config.php';

if (!empty($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$error = '';
$values = ['name'=>'', 'email'=>'', 'sex'=>'prefer_not_to_say', 'birth_date'=>'', 'height_cm'=>'', 'weight_kg'=>'', 'goal_weight_kg'=>''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    foreach ($values as $key => $unused) {
        $values[$key] = trim((string)($_POST[$key] ?? $values[$key]));
    }
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    $sexOptions = ['male','female','other','prefer_not_to_say'];
    $numberFields = ['height_cm'=>'Height', 'weight_kg'=>'Current weight', 'goal_weight_kg'=>'Goal weight'];

    if ($values['name'] === '' || strlen($values['name']) > 100 || !filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter your name and a valid email address.';
    } elseif (!in_array($values['sex'], $sexOptions, true)) {
        $error = 'Please choose a valid gender option.';
    } elseif (strlen($password) < 8) {
        $error = 'Your password must contain at least 8 characters.';
    } elseif ($password !== $confirm) {
        $error = 'Your passwords do not match.';
    } else {
        foreach ($numberFields as $field => $label) {
            if ($values[$field] !== '' && (!is_numeric($values[$field]) || (float)$values[$field] <= 0)) {
                $error = $label . ' must be a positive number.';
                break;
            }
        }
        if ($error === '' && $values['birth_date'] !== '') {
            $date = DateTime::createFromFormat('Y-m-d', $values['birth_date']);
            if (!$date || $date->format('Y-m-d') !== $values['birth_date']) $error = 'Please enter a valid birth date.';
        }
    }

    if ($error === '') {
        try {
            $pdo = db();
            $pdo->beginTransaction();
            $email = strtolower($values['email']);
            $stmt = $pdo->prepare('INSERT INTO users (name,email,password_hash,sex,birth_date,height_cm,current_weight_kg,goal_weight_kg) VALUES (?,?,?,?,?,?,?,?)');
            $stmt->execute([
                $values['name'], $email, password_hash($password, PASSWORD_DEFAULT), $values['sex'],
                $values['birth_date'] !== '' ? $values['birth_date'] : null,
                $values['height_cm'] !== '' ? (float)$values['height_cm'] : null,
                $values['weight_kg'] !== '' ? (float)$values['weight_kg'] : null,
                $values['goal_weight_kg'] !== '' ? (float)$values['goal_weight_kg'] : null
            ]);
            $userId = (int)$pdo->lastInsertId();
            if ($values['weight_kg'] !== '') {
                $log = $pdo->prepare('INSERT INTO weight_logs (user_id, weight_kg, note) VALUES (?, ?, ?)');
                $log->execute([$userId, (float)$values['weight_kg'], 'Starting weight']);
            }
            $pdo->commit();
            session_regenerate_id(true);
            $_SESSION['user_id'] = $userId;
            header('Location: index.php?welcome=1');
            exit;
        } catch (PDOException $ex) {
            if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
            $error = $ex->getCode() === '23000' ? 'This email is already registered. Please log in instead.' : 'Registration could not be completed. Check your database and try again.';
        } catch (Throwable $ex) {
            if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
            $error = 'Something went wrong while creating your account.';
        }
    }
}
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Create account · MyWeight</title><link rel="stylesheet" href="assets/style.css"></head>
<body class="auth-page register-page">
<main class="register-shell">
  <header class="register-header"><a class="brand" href="login.php"><span class="brand-mark">◉</span> MyWeight</a><span>Already have an account? <a href="login.php">Log in</a></span></header>
  <section class="register-card">
    <div class="register-heading"><span class="eyebrow">START YOUR JOURNEY</span><h1>Create your account</h1><p>Set up your personal space to track your progress.</p></div>
    <?php if ($error): ?><div class="alert" role="alert"><?=e($error)?></div><?php endif; ?>
    <form method="post" action="register.php" class="register-form">
      <input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
      <div class="form-section-title"><span class="step-number">01</span><div><strong>Account details</strong><small>Your login information</small></div></div>
      <div class="form-grid"><div class="field"><label for="name">Full name</label><input id="name" name="name" maxlength="100" value="<?=e($values['name'])?>" placeholder="Your full name" autocomplete="name" required></div>
      <div class="field"><label for="email">Email address</label><input id="email" type="email" name="email" value="<?=e($values['email'])?>" placeholder="you@example.com" autocomplete="email" required></div>
      <div class="field"><label for="password">Password</label><input id="password" type="password" name="password" minlength="8" placeholder="At least 8 characters" autocomplete="new-password" required></div>
      <div class="field"><label for="confirm_password">Confirm password</label><input id="confirm_password" type="password" name="confirm_password" minlength="8" placeholder="Enter it again" autocomplete="new-password" required></div></div>
      <div class="form-section-title health-title"><span class="step-number">02</span><div><strong>About you</strong><small>These details help personalize your tracker. You can leave them blank.</small></div></div>
      <div class="form-grid"><div class="field"><label for="sex">Gender</label><select id="sex" name="sex"><option value="prefer_not_to_say" <?=$values['sex']==='prefer_not_to_say'?'selected':''?>>Prefer not to say</option><option value="male" <?=$values['sex']==='male'?'selected':''?>>Male</option><option value="female" <?=$values['sex']==='female'?'selected':''?>>Female</option><option value="other" <?=$values['sex']==='other'?'selected':''?>>Other</option></select></div>
      <div class="field"><label for="birth_date">Birth date <span class="optional">Optional</span></label><input id="birth_date" type="date" name="birth_date" value="<?=e($values['birth_date'])?>"></div>
      <div class="field"><label for="height_cm">Height (cm) <span class="optional">Optional</span></label><input id="height_cm" type="number" name="height_cm" min="1" max="300" step="0.1" value="<?=e($values['height_cm'])?>" placeholder="e.g. 170"></div>
      <div class="field"><label for="weight_kg">Current weight (kg) <span class="optional">Optional</span></label><input id="weight_kg" type="number" name="weight_kg" min="0.1" max="500" step="0.1" value="<?=e($values['weight_kg'])?>" placeholder="e.g. 80"></div>
      <div class="field"><label for="goal_weight_kg">Goal weight (kg) <span class="optional">Optional</span></label><input id="goal_weight_kg" type="number" name="goal_weight_kg" min="0.1" max="500" step="0.1" value="<?=e($values['goal_weight_kg'])?>" placeholder="e.g. 70"></div></div>
      <p class="form-tip">Your weight details are private to your account. You can update them later from your profile.</p>
      <button class="btn full auth-submit" type="submit">Create my account <span>→</span></button>
    </form>
    <p class="register-terms">By creating an account, you agree to use MyWeight as a personal tracking tool, not as a substitute for medical advice.</p>
  </section>
  <footer class="register-footer">© <?=date('Y')?> MyWeight · Your progress, your pace.</footer>
</main></body></html>
