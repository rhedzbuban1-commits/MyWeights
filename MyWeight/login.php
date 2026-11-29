<?php
require_once __DIR__ . '/config.php';

if (!empty($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$loginError = '';
$signupError = '';
$registrationSuccess = false;
$registeredEmail = '';
$signupValues = [
    'name' => '', 'email' => '', 'sex' => 'prefer_not_to_say',
    'birth_date' => '', 'height_cm' => '', 'weight_kg' => '', 'goal_weight_kg' => ''
];
$showSignup = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? 'login';

    if ($action === 'register') {
        $showSignup = true;
        foreach ($signupValues as $key => $value) {
            $signupValues[$key] = trim((string)($_POST[$key] ?? $value));
        }
        $name = $signupValues['name'];
        $email = strtolower($signupValues['email']);
        $password = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');
        $sex = $signupValues['sex'];
        $birth = $signupValues['birth_date'] !== '' ? $signupValues['birth_date'] : null;
        $height = $signupValues['height_cm'] !== '' ? (float)$signupValues['height_cm'] : null;
        $weight = $signupValues['weight_kg'] !== '' ? (float)$signupValues['weight_kg'] : null;
        $goal = $signupValues['goal_weight_kg'] !== '' ? (float)$signupValues['goal_weight_kg'] : null;

        if ($name === '' || mb_strlen($name) > 100) {
            $signupError = 'Please enter your name (up to 100 characters).';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $signupError = 'Please enter a valid email address.';
        } elseif (strlen($password) < 8) {
            $signupError = 'Your password must contain at least 8 characters.';
        } elseif ($password !== $confirm) {
            $signupError = 'Your passwords do not match.';
        } elseif (!in_array($sex, ['male', 'female', 'other', 'prefer_not_to_say'], true)) {
            $signupError = 'Please choose a valid gender option.';
        } elseif (($height !== null && ($height < 50 || $height > 250)) ||
                  ($weight !== null && ($weight < 20 || $weight > 500)) ||
                  ($goal !== null && ($goal < 20 || $goal > 500))) {
            $signupError = 'Please check your height and weight values.';
        } else {
            try {
                $pdo = db();
                $pdo->beginTransaction();

                $stmt = $pdo->prepare(
                    'INSERT INTO users (name, email, password_hash, sex, birth_date, height_cm, current_weight_kg, goal_weight_kg)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([
                    $name, $email, password_hash($password, PASSWORD_DEFAULT),
                    $sex, $birth, $height, $weight, $goal
                ]);

                $newUserId = (int)$pdo->lastInsertId();
                if ($weight !== null) {
                    $pdo->prepare('INSERT INTO weight_logs (user_id, weight_kg, note) VALUES (?, ?, ?)')
                        ->execute([$newUserId, $weight, 'Starting weight']);
                }

                $pdo->commit();
                // Do not sign the user in automatically. Show confirmation, then return to login.
                $registrationSuccess = true;
                $registeredEmail = $email;
                $showSignup = false;
            } catch (PDOException $exception) {
                if (isset($pdo) && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($exception->getCode() === '23000') {
                    $signupError = 'This email is already registered. Try logging in instead.';
                } else {
                    $signupError = 'We could not create your account right now. Please try again.';
                }
            }
        }
    } else {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $password = (string)($_POST['password'] ?? '');
        $stmt = db()->prepare('SELECT id, password_hash FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$user['id'];
            header('Location: index.php');
            exit;
        }
        $loginError = 'The email or password you entered is incorrect.';
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#D1F2EB">
    <title>Log in · MyWeight</title>
    <link rel="stylesheet" href="auth.css">
</head>
<body class="auth-page">
    <main class="auth-shell">
        <section class="welcome-panel">
            <a class="brand" href="homepage.php" aria-label="MyWeight home">
                <span class="brand-mark"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12h4l3-8 4 16 3-8h4"/></svg></span>
                <span>MyWeight</span>
            </a>

            <div class="welcome-copy">
                <span class="eyebrow"><span class="eyebrow-dot"></span> YOUR HEALTH JOURNEY, MADE SIMPLE</span>
                <h1>Small steps.<br><span>Real progress.</span></h1>
                <p>Build healthy habits, keep track of your meals, and celebrate every step forward.</p>
                <div class="welcome-points">
                    <div><span class="point-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3v18h18"/><path d="m19 9-5 5-4-4-5 5"/><path d="M15 9h4v4"/></svg></span><span><strong>See your progress</strong><small>Keep your weight history in one place.</small></span></div>
                    <div><span class="point-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 2v7a4 4 0 0 0 4 4h1"/><path d="M7 2v20"/><path d="M11 2v7a4 4 0 0 1-4 4"/><path d="M17 2v8a3 3 0 0 0 3 3v9"/><path d="M17 2h3"/></svg></span><span><strong>Know what you eat</strong><small>Record meals and estimated calories.</small></span></div>
                    <div><span class="point-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1"/></svg></span><span><strong>Stay focused</strong><small>Set a goal that works for you.</small></span></div>
                </div>
            </div>
            <div class="welcome-footer"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8l1.1 1.1L12 21l7.8-7.5 1.1-1.1a5.5 5.5 0 0 0-.1-7.8Z"/></svg> Progress over perfection. Always.</div>
        </section>

        <section class="login-panel">
            <div class="login-card">
                <div class="mobile-brand">
                    <span class="brand-mark"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12h4l3-8 4 16 3-8h4"/></svg></span> MyWeight
                </div>
                <div class="login-heading">
                    <span class="heading-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 12V5a2 2 0 0 1 4 0v6-8a2 2 0 0 1 4 0v9-6a2 2 0 0 1 4 0v8a7 7 0 0 1-7 7h-1a7 7 0 0 1-5-2l-3-3a2 2 0 0 1 3-3l2 2"/></svg></span>
                    <p class="eyebrow">WELCOME BACK</p>
                    <h2>Good to see you.</h2>
                    <p>Log in to continue your journey.</p>
                </div>

                <?php if (isset($_GET['registered']) && $_GET['registered'] === '1'): ?>
                    <div class="success-inline" role="status">Your account is ready. Please log in with your new email and password.</div>
                <?php endif; ?>

                <?php if ($loginError !== ''): ?>
                    <div class="form-alert" role="alert"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 8v4"/><path d="M12 16h.01"/></svg><?= e($loginError) ?></div>
                <?php endif; ?>

                <form method="post" class="login-form" autocomplete="on">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="login">
                    <label for="login-email">Email address</label>
                    <div class="input-wrap">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
                        <input id="login-email" type="email" name="email" placeholder="you@example.com" autocomplete="email" required>
                    </div>
                    <div class="password-label">
                        <label for="login-password">Password</label>
                    </div>
                    <div class="input-wrap">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 1 1 8 0v3"/><circle cx="12" cy="15" r="1"/></svg>
                        <input id="login-password" type="password" name="password" placeholder="Enter your password" autocomplete="current-password" required>
                        <button class="password-toggle" type="button" data-toggle-password="login-password" aria-label="Show password"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg></button>
                    </div>
                    <button class="primary-button" type="submit">Log in <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg></button>
                </form>

                <div class="signup-prompt">
                    <span>New to MyWeight?</span>
                    <button type="button" class="text-button" data-open-signup>Create an account</button>
                </div>
                <div class="secure-note"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/></svg> Your account is private and protected.</div>
            </div>
            <p class="page-copyright">© <?= date('Y') ?> MyWeight <span>·</span> One day at a time.</p>
        </section>
    </main>

    <div class="modal-backdrop <?= $showSignup ? 'is-visible' : '' ?>" id="signup-modal" aria-hidden="<?= $showSignup ? 'false' : 'true' ?>">
        <section class="signup-modal" role="dialog" aria-modal="true" aria-labelledby="signup-title">
            <button type="button" class="modal-close" data-close-signup aria-label="Close registration"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m18 6-12 12M6 6l12 12"/></svg></button>
            <div class="signup-intro">
                <span class="signup-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="M19 8v6M22 11h-6"/></svg></span>
                <p class="eyebrow">START YOUR JOURNEY</p>
                <h2 id="signup-title">Create your account.</h2>
                <p>A few details are all you need to get started. You can update your profile later.</p>
                <div class="signup-benefit"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="m8 12 3 3 5-6"/></svg> Track your weight and meal history</div>
                <div class="signup-benefit"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="m8 12 3 3 5-6"/></svg> Set a personal goal</div>
                <div class="signup-benefit"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="m8 12 3 3 5-6"/></svg> View your progress over time</div>
            </div>

            <div class="signup-form-area">
                <?php if ($signupError !== ''): ?>
                    <div class="form-alert signup-alert" role="alert"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 8v4"/><path d="M12 16h.01"/></svg><?= e($signupError) ?></div>
                <?php endif; ?>
                <form method="post" class="signup-form" autocomplete="on">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="register">
                    <div class="form-grid">
                        <div class="field full-field">
                            <label for="signup-name">Full name <span>*</span></label>
                            <div class="input-wrap"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M5 21a7 7 0 0 1 14 0"/></svg><input id="signup-name" name="name" maxlength="100" placeholder="Your name" autocomplete="name" required value="<?= e($signupValues['name']) ?>"></div>
                        </div>
                        <div class="field full-field">
                            <label for="signup-email">Email address <span>*</span></label>
                            <div class="input-wrap"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg><input id="signup-email" type="email" name="email" placeholder="you@example.com" autocomplete="email" required value="<?= e($signupValues['email']) ?>"></div>
                        </div>
                        <div class="field">
                            <label for="signup-password">Password <span>*</span></label>
                            <div class="input-wrap"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 1 1 8 0v3"/><circle cx="12" cy="15" r="1"/></svg><input id="signup-password" type="password" name="password" minlength="8" placeholder="At least 8 characters" autocomplete="new-password" required></div>
                        </div>
                        <div class="field">
                            <label for="signup-confirm">Confirm password <span>*</span></label>
                            <div class="input-wrap"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 1 1 8 0v3"/></svg><input id="signup-confirm" type="password" name="confirm_password" minlength="8" placeholder="Repeat password" autocomplete="new-password" required></div>
                        </div>
                        <div class="field">
                            <label for="signup-sex">Gender</label>
                            <select id="signup-sex" name="sex">
                                <option value="prefer_not_to_say" <?= $signupValues['sex']==='prefer_not_to_say'?'selected':'' ?>>Prefer not to say</option>
                                <option value="male" <?= $signupValues['sex']==='male'?'selected':'' ?>>Male</option>
                                <option value="female" <?= $signupValues['sex']==='female'?'selected':'' ?>>Female</option>
                                <option value="other" <?= $signupValues['sex']==='other'?'selected':'' ?>>Other</option>
                            </select>
                        </div>
                        <div class="field">
                            <label for="signup-birth">Birth date</label>
                            <input id="signup-birth" type="date" name="birth_date" value="<?= e($signupValues['birth_date']) ?>">
                        </div>
                        <div class="field">
                            <label for="signup-height">Height <small>(cm)</small></label>
                            <input id="signup-height" type="number" name="height_cm" min="50" max="250" step="0.1" placeholder="e.g. 170" value="<?= e($signupValues['height_cm']) ?>">
                        </div>
                        <div class="field">
                            <label for="signup-weight">Current weight <small>(kg)</small></label>
                            <input id="signup-weight" type="number" name="weight_kg" min="20" max="500" step="0.1" placeholder="e.g. 75" value="<?= e($signupValues['weight_kg']) ?>">
                        </div>
                        <div class="field full-field">
                            <label for="signup-goal">Goal weight <small>(kg, optional)</small></label>
                            <input id="signup-goal" type="number" name="goal_weight_kg" min="20" max="500" step="0.1" placeholder="e.g. 68" value="<?= e($signupValues['goal_weight_kg']) ?>">
                        </div>
                    </div>
                    <p class="form-hint"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 11v5M12 8h.01"/></svg> Height and weight details are optional. You can add them later.</p>
                    <button class="primary-button create-button" type="submit">Create my account <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg></button>
                    <p class="modal-login">Already have an account? <button type="button" class="text-button" data-close-signup>Log in</button></p>
                </form>
            </div>
        </section>
    </div>

    <?php if ($registrationSuccess): ?>
    <div class="registration-success-backdrop" id="registration-success" role="dialog" aria-modal="true" aria-labelledby="registration-success-title">
        <section class="registration-success-card">
            <div class="registration-success-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 4 4L19 6"/></svg>
            </div>
            <p class="eyebrow">WELCOME TO MYWEIGHT</p>
            <h2 id="registration-success-title">Registration complete!</h2>
            <p>Your account has been created successfully. You can now log in using your registered email and password.</p>
            <div class="registered-email"><?php echo e($registeredEmail); ?></div>
            <a class="primary-button success-login-button" href="login.php?registered=1">Continue to login <span aria-hidden="true">→</span></a>
            <p class="redirect-countdown">Taking you to the login page in <strong id="redirect-seconds">4</strong> seconds…</p>
        </section>
    </div>
    <style>
        .registration-success-backdrop{position:fixed;inset:0;z-index:9999;display:grid;place-items:center;padding:20px;background:rgba(24,39,52,.62);backdrop-filter:blur(7px);animation:successFade .25s ease}
        .registration-success-card{width:min(100%,440px);padding:38px 32px 30px;text-align:center;background:#fff;border:1px solid rgba(118,215,196,.45);border-radius:24px;box-shadow:0 24px 80px rgba(20,40,50,.24);animation:successPop .35s cubic-bezier(.2,.8,.2,1)}
        .registration-success-icon{width:72px;height:72px;margin:0 auto 20px;display:grid;place-items:center;border-radius:50%;color:#16865c;background:#e4f8ef;box-shadow:0 0 0 9px #f1fbf6}
        .registration-success-icon svg{width:34px;height:34px}
        .registration-success-card .eyebrow{margin:0 0 9px;color:#399b83;font-size:11px;font-weight:800;letter-spacing:1.7px}
        .registration-success-card h2{margin:0 0 10px;color:#34495e;font-size:27px;line-height:1.2}
        .registration-success-card>p:not(.eyebrow):not(.redirect-countdown){margin:0 auto 18px;max-width:340px;color:#718096;font-size:14px;line-height:1.65}
        .registered-email{margin:0 auto 22px;padding:11px 14px;max-width:100%;overflow-wrap:anywhere;border-radius:12px;background:#f2faf8;color:#34495e;font-size:14px;font-weight:700}
        .success-login-button{display:flex;align-items:center;justify-content:center;gap:12px;width:100%;text-decoration:none;box-sizing:border-box}
        .success-login-button span{font-size:20px;line-height:1}
        .registration-success-card .redirect-countdown{margin:16px 0 0;color:#8a98a5;font-size:12px}
        .success-inline{margin:0 0 18px;padding:12px 14px;border:1px solid #bcebd5;border-radius:12px;background:#effbf5;color:#237b55;font-size:13px;line-height:1.5}
        @keyframes successFade{from{opacity:0}to{opacity:1}}
        @keyframes successPop{from{opacity:0;transform:translateY(12px) scale(.97)}to{opacity:1;transform:translateY(0) scale(1)}}
        @media(max-width:480px){.registration-success-card{padding:30px 22px 24px;border-radius:20px}.registration-success-card h2{font-size:24px}}
        @media(prefers-reduced-motion:reduce){.registration-success-backdrop,.registration-success-card{animation:none}}
    </style>
    <script>
        (function () {
            let seconds = 4;
            const counter = document.getElementById('redirect-seconds');
            const timer = window.setInterval(function () {
                seconds -= 1;
                if (counter) counter.textContent = String(seconds);
                if (seconds <= 0) {
                    window.clearInterval(timer);
                    window.location.href = 'login.php?registered=1';
                }
            }, 1000);
        })();
    </script>
    <?php endif; ?>

    <script src="auth.js"></script>
</body>
</html>
        