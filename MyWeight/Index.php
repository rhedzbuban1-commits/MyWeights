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
    exit('Database connection failed. Check the database credentials in index.php.');
}

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];

// Stores one upcoming weigh-in reminder per user, separately from actual weight logs.
$pdo->exec("CREATE TABLE IF NOT EXISTS weight_check_reminders (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    check_date DATE NOT NULL,
    note VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_user_next_check (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
function e($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$errorMessage = '';
$successMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
        $errorMessage = 'Session expired. Refresh the page and try again.';
    } else {
        $action = $_POST['action'] ?? '';
        if ($action === 'schedule_next_weight_check') {
            $checkDate = (string)($_POST['check_date'] ?? '');
            $reminderNote = trim((string)($_POST['reminder_note'] ?? ''));
            $dateObject = DateTimeImmutable::createFromFormat('!Y-m-d', $checkDate);
            $validCheckDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $checkDate) === 1
                && $dateObject !== false && $dateObject->format('Y-m-d') === $checkDate;
            if (!$validCheckDate || $checkDate <= date('Y-m-d')) {
                $errorMessage = 'Choose a future date for your next weight check.';
            } elseif (mb_strlen($reminderNote) > 255) {
                $errorMessage = 'Your reminder note must be 255 characters or fewer.';
            } else {
                $schedule = $pdo->prepare('INSERT INTO weight_check_reminders (user_id, check_date, note) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE check_date = VALUES(check_date), note = VALUES(note)');
                $schedule->execute([$userId, $checkDate, $reminderNote !== '' ? $reminderNote : null]);
                $_SESSION['flash_success'] = 'Your next weight check has been scheduled and marked on the calendar.';
                header('Location: index.php?calendar_month=' . rawurlencode(substr($checkDate, 0, 7)) . '#weight-calendar');
                exit;
            }
        } elseif ($action === 'clear_next_weight_check') {
            $clear = $pdo->prepare('DELETE FROM weight_check_reminders WHERE user_id = ?');
            $clear->execute([$userId]);
            $_SESSION['flash_success'] = 'Your upcoming weight check reminder has been removed.';
            header('Location: index.php#weight-calendar');
            exit;
        } elseif ($action === 'save_calendar_weight') {
            $weight = filter_var($_POST['weight_kg'] ?? null, FILTER_VALIDATE_FLOAT);
            $note = trim((string)($_POST['note'] ?? ''));
            $weightDate = (string)($_POST['weight_date'] ?? '');
            $weightLogId = filter_var($_POST['weight_log_id'] ?? 0, FILTER_VALIDATE_INT);
            $dateParts = explode('-', $weightDate);
            $validDate = count($dateParts) === 3 && ctype_digit($dateParts[0]) && ctype_digit($dateParts[1]) && ctype_digit($dateParts[2]) && checkdate((int)$dateParts[1], (int)$dateParts[2], (int)$dateParts[0]);
            $todayDate = date('Y-m-d');

            if ($weight === false || $weight < 20 || $weight > 500) {
                $errorMessage = 'Enter a valid weight between 20 kg and 500 kg.';
            } elseif (!$validDate || $weightDate > $todayDate) {
                $errorMessage = 'Choose a valid date that is not in the future.';
            } elseif ($weightLogId === false || $weightLogId < 0) {
                $errorMessage = 'Invalid weight entry selected.';
            } else {
                try {
                    $pdo->beginTransaction();
                    if ($weightLogId > 0) {
                        $stmt = $pdo->prepare('UPDATE weight_logs SET weight_kg = ?, note = ?, logged_at = ? WHERE id = ? AND user_id = ?');
                        $stmt->execute([round((float)$weight, 2), $note !== '' ? mb_substr($note, 0, 255) : null, $weightDate . ' 12:00:00', $weightLogId, $userId]);
                        if ($stmt->rowCount() === 0) {
                            $check = $pdo->prepare('SELECT id FROM weight_logs WHERE id = ? AND user_id = ? LIMIT 1');
                            $check->execute([$weightLogId, $userId]);
                            if (!$check->fetch()) throw new RuntimeException('Weight entry not found.');
                        }
                    } else {
                        $stmt = $pdo->prepare('INSERT INTO weight_logs (user_id, weight_kg, note, logged_at) VALUES (?, ?, ?, ?)');
                        $stmt->execute([$userId, round((float)$weight, 2), $note !== '' ? mb_substr($note, 0, 255) : null, $weightDate . ' 12:00:00']);
                    }
                    $latestStmt = $pdo->prepare('SELECT weight_kg FROM weight_logs WHERE user_id = ? ORDER BY logged_at DESC, id DESC LIMIT 1');
                    $latestStmt->execute([$userId]);
                    $latestWeight = $latestStmt->fetchColumn();
                    $updateUser = $pdo->prepare('UPDATE users SET current_weight_kg = ? WHERE id = ?');
                    $updateUser->execute([$latestWeight !== false ? (float)$latestWeight : null, $userId]);
                    $clearDueReminder = $pdo->prepare('DELETE FROM weight_check_reminders WHERE user_id = ? AND check_date <= ?');
                    $clearDueReminder->execute([$userId, $weightDate]);
                    $pdo->commit();
                    $_SESSION['flash_success'] = $weightLogId > 0 ? 'Your weight entry has been updated.' : 'Your weight entry has been added to the calendar.';
                    header('Location: index.php?calendar_month=' . rawurlencode(substr($weightDate, 0, 7)) . '&weight_date=' . rawurlencode($weightDate) . '#weight-calendar');
                    exit;
                } catch (Throwable $ex) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    $errorMessage = 'Could not save your calendar weight entry. Please try again.';
                }
            }
        } elseif ($action === 'add_weight') {
            $weight = filter_var($_POST['weight_kg'] ?? null, FILTER_VALIDATE_FLOAT);
            $note = trim((string)($_POST['note'] ?? ''));
            if ($weight === false || $weight < 20 || $weight > 500) {
                $errorMessage = 'Enter a valid weight between 20 kg and 500 kg.';
            } else {
                try {
                    $pdo->beginTransaction();
                    $stmt = $pdo->prepare('INSERT INTO weight_logs (user_id, weight_kg, note) VALUES (?, ?, ?)');
                    $stmt->execute([$userId, round((float)$weight, 2), $note !== '' ? mb_substr($note, 0, 255) : null]);
                    $stmt = $pdo->prepare('UPDATE users SET current_weight_kg = ? WHERE id = ?');
                    $stmt->execute([round((float)$weight, 2), $userId]);
                    $pdo->commit();
                    $_SESSION['flash_success'] = 'Your weight entry has been saved. Keep going!';
                    header('Location: index.php');
                    exit;
                } catch (Throwable $ex) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    $errorMessage = 'Could not save your weight. Please try again.';
                }
            }
        } elseif ($action === 'update_meal') {
            $mealId = filter_var($_POST['meal_id'] ?? null, FILTER_VALIDATE_INT);
            $foodName = trim((string)($_POST['food_name'] ?? ''));
            $category = (string)($_POST['category'] ?? '');
            $portion = filter_var($_POST['portion_g'] ?? null, FILTER_VALIDATE_FLOAT);
            $calories = filter_var($_POST['calories'] ?? null, FILTER_VALIDATE_FLOAT);
            $allowed = ['Pork','Chicken','Beef','Fish','Vegetable','Egg','Rice','Other'];
            if (!$mealId || $mealId < 1) {
                $errorMessage = 'Invalid meal selected.';
            } elseif ($foodName === '' || mb_strlen($foodName) > 80) {
                $errorMessage = 'Enter a food name (maximum 80 characters).';
            } elseif (!in_array($category, $allowed, true)) {
                $errorMessage = 'Choose a valid food category.';
            } elseif ($portion === false || $portion <= 0 || $portion > 10000) {
                $errorMessage = 'Enter a valid portion weight in grams.';
            } elseif ($calories === false || $calories < 0 || $calories > 20000) {
                $errorMessage = 'Enter a valid calorie estimate.';
            } else {
                $stmt = $pdo->prepare('UPDATE meal_logs SET food_name = ?, category = ?, portion_g = ?, calories = ? WHERE id = ? AND user_id = ?');
                $stmt->execute([$foodName, $category, round((float)$portion, 2), round((float)$calories, 2), $mealId, $userId]);
                $_SESSION['flash_success'] = $stmt->rowCount() ? 'Your meal has been updated.' : 'No changes were made to that meal.';
                header('Location: index.php#latest-meals');
                exit;
            }
        } elseif ($action === 'delete_meal') {
            $mealId = filter_var($_POST['meal_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$mealId || $mealId < 1) {
                $errorMessage = 'Invalid meal selected.';
            } else {
                $stmt = $pdo->prepare('DELETE FROM meal_logs WHERE id = ? AND user_id = ?');
                $stmt->execute([$mealId, $userId]);
                $_SESSION['flash_success'] = $stmt->rowCount() ? 'Your meal has been deleted.' : 'That meal could not be found.';
                header('Location: index.php#latest-meals');
                exit;
            }
        } elseif ($action === 'add_meal') {
            $foodName = trim((string)($_POST['food_name'] ?? ''));
            $category = (string)($_POST['category'] ?? '');
            $portion = filter_var($_POST['portion_g'] ?? null, FILTER_VALIDATE_FLOAT);
            $calories = filter_var($_POST['calories'] ?? null, FILTER_VALIDATE_FLOAT);
            $allowed = ['Pork','Chicken','Beef','Fish','Vegetable','Egg','Rice','Other'];
            if ($foodName === '' || mb_strlen($foodName) > 80) {
                $errorMessage = 'Enter a food name (maximum 80 characters).';
            } elseif (!in_array($category, $allowed, true)) {
                $errorMessage = 'Choose a valid food category.';
            } elseif ($portion === false || $portion <= 0 || $portion > 10000) {
                $errorMessage = 'Enter a valid portion weight in grams.';
            } elseif ($calories === false || $calories < 0 || $calories > 20000) {
                $errorMessage = 'Enter a valid calorie estimate.';
            } else {
                try {
                    $stmt = $pdo->prepare('INSERT INTO meal_logs (user_id, food_name, category, portion_g, calories) VALUES (?, ?, ?, ?, ?)');
                    $stmt->execute([$userId, $foodName, $category, round((float)$portion, 2), round((float)$calories, 2)]);
                    $_SESSION['flash_success'] = 'Meal saved to your food history.';
                    header('Location: index.php');
                    exit;
                } catch (Throwable $ex) {
                    $errorMessage = 'Could not save your meal. Please try again.';
                }
            }
        }
    }
}

$successMessage = (string)($_SESSION['flash_success'] ?? '');
unset($_SESSION['flash_success']);

$stmt = $pdo->prepare('SELECT id, name, email, sex, height_cm, current_weight_kg, goal_weight_kg FROM users WHERE id = ? LIMIT 1');
$stmt->execute([$userId]);
$user = $stmt->fetch();
if (!$user) {
    session_destroy();
    header('Location: login.php');
    exit;
}

$stmt = $pdo->prepare('SELECT id, weight_kg, note, logged_at FROM weight_logs WHERE user_id = ? ORDER BY logged_at DESC, id DESC LIMIT 12');
$stmt->execute([$userId]);
$weightRows = $stmt->fetchAll();
$weightChronological = array_reverse($weightRows);

/* Full weight calendar using the existing logged_at DATETIME column. */
$todayDate = date('Y-m-d');
$requestedMonth = (string)($_GET['calendar_month'] ?? date('Y-m'));
$monthObject = DateTimeImmutable::createFromFormat('!Y-m-d', $requestedMonth . '-01');
if (!$monthObject || $monthObject->format('Y-m') !== $requestedMonth) $monthObject = new DateTimeImmutable(date('Y-m-01'));
$calendarMonth = $monthObject->format('Y-m');
$monthStart = $monthObject->modify('first day of this month');
$monthEnd = $monthObject->modify('last day of this month');
$gridStart = $monthStart->modify('monday this week');
$gridEnd = $monthEnd->modify('sunday this week');
$previousMonth = $monthObject->modify('-1 month')->format('Y-m');
$nextMonth = $monthObject->modify('+1 month')->format('Y-m');

$requestedWeightDate = (string)($_GET['weight_date'] ?? '');
$dateObject = DateTimeImmutable::createFromFormat('!Y-m-d', $requestedWeightDate);
$dateIsValid = preg_match('/^\d{4}-\d{2}-\d{2}$/', $requestedWeightDate) === 1 && $dateObject !== false && $dateObject->format('Y-m-d') === $requestedWeightDate;
$selectedWeightDate = $dateIsValid ? $requestedWeightDate : null;
if ($selectedWeightDate === null && $calendarMonth === date('Y-m')) $selectedWeightDate = $todayDate;
if ($selectedWeightDate !== null && $selectedWeightDate > $todayDate) $selectedWeightDate = null;

$calendarEntries = [];
$calendarQuery = $pdo->prepare('SELECT id, weight_kg, note, logged_at FROM weight_logs WHERE user_id = ? AND logged_at >= ? AND logged_at < ? ORDER BY logged_at ASC, id ASC');
$calendarQuery->execute([$userId, $monthStart->format('Y-m-d 00:00:00'), $monthEnd->modify('+1 day')->format('Y-m-d 00:00:00')]);
foreach ($calendarQuery->fetchAll() as $calendarEntry) {
    $entryDate = date('Y-m-d', strtotime($calendarEntry['logged_at']));
    $calendarEntries[$entryDate][] = $calendarEntry;
}
$reminderQuery = $pdo->prepare('SELECT id, check_date, note FROM weight_check_reminders WHERE user_id = ? LIMIT 1');
$reminderQuery->execute([$userId]);
$nextWeightCheck = $reminderQuery->fetch() ?: null;
$scheduledCheckDate = $nextWeightCheck['check_date'] ?? null;
$selectedWeightEntries = [];
$selectedWeightEntry = null;
if ($selectedWeightDate !== null) {
    $selectedQuery = $pdo->prepare('SELECT id, weight_kg, note, logged_at FROM weight_logs WHERE user_id = ? AND DATE(logged_at) = ? ORDER BY logged_at DESC, id DESC');
    $selectedQuery->execute([$userId, $selectedWeightDate]);
    $selectedWeightEntries = $selectedQuery->fetchAll();
    $selectedWeightEntry = $selectedWeightEntries[0] ?? null;
}

$stmt = $pdo->prepare('SELECT id, food_name, category, portion_g, calories, eaten_at FROM meal_logs WHERE user_id = ? ORDER BY eaten_at DESC LIMIT 6');
$stmt->execute([$userId]);
$recentMeals = $stmt->fetchAll();

$editingMeal = null;
$editMealId = filter_input(INPUT_GET, 'edit_meal', FILTER_VALIDATE_INT);
if ($editMealId) {
    $editStmt = $pdo->prepare('SELECT id, food_name, category, portion_g, calories FROM meal_logs WHERE id = ? AND user_id = ? LIMIT 1');
    $editStmt->execute([$editMealId, $userId]);
    $editingMeal = $editStmt->fetch() ?: null;
}

$stmt = $pdo->prepare('SELECT DATE(eaten_at) AS log_date, COALESCE(SUM(calories),0) AS total_calories FROM meal_logs WHERE user_id = ? AND eaten_at >= DATE_SUB(CURDATE(), INTERVAL 365 DAY) GROUP BY DATE(eaten_at) ORDER BY log_date ASC');
$stmt->execute([$userId]);
$calorieRows = $stmt->fetchAll();
$calorieDates = [];
$calorieTotals = [];
foreach ($calorieRows as $row) {
    $calorieDates[] = $row['log_date'];
    $calorieTotals[] = (float)$row['total_calories'];
}

$stmt = $pdo->prepare('SELECT COALESCE(SUM(calories),0) AS total_calories, COUNT(*) AS meal_count FROM meal_logs WHERE user_id = ? AND DATE(eaten_at) = CURDATE()');
$stmt->execute([$userId]);
$today = $stmt->fetch();

$current = $user['current_weight_kg'] !== null ? (float)$user['current_weight_kg'] : null;
if ($current === null && $weightRows) $current = (float)$weightRows[0]['weight_kg'];
$goal = $user['goal_weight_kg'] !== null ? (float)$user['goal_weight_kg'] : null;
$height = $user['height_cm'] !== null ? (float)$user['height_cm'] : null;
$firstName = preg_split('/\s+/', trim((string)$user['name']))[0] ?? 'there';
$initial = strtoupper(mb_substr(trim((string)$user['name']), 0, 1));
$labels = [];
$values = [];
foreach ($weightChronological as $entry) {
    $labels[] = date('M j', strtotime($entry['logged_at']));
    $values[] = (float)$entry['weight_kg'];
}
$latestDate = $weightRows ? date('M j, Y', strtotime($weightRows[0]['logged_at'])) : 'No entries yet';
$distance = ($current !== null && $goal !== null) ? abs($current - $goal) : null;
$progress = null;
if ($current !== null && $goal !== null && $weightChronological) {
    $start = (float)$weightChronological[0]['weight_kg'];
    $total = abs($start - $goal);
    $progress = $total > 0 ? max(0, min(100, abs($start - $current) / $total * 100)) : 100;
}
$todayCalories = (float)($today['total_calories'] ?? 0);
$todayMeals = (int)($today['meal_count'] ?? 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="description" content="MyWeight personal health and wellness dashboard">
<title>Dashboard | MyWeight</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="Design.css">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>window.MyWeightChartData = <?php echo json_encode(['labels' => $labels, 'weights' => $values], JSON_NUMERIC_CHECK | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>; window.MyWeightCalorieData = <?php echo json_encode(['dates' => $calorieDates, 'totals' => $calorieTotals], JSON_NUMERIC_CHECK | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>;</script>
<script src="chart.js" defer></script>
</head>
<body>
<div class="layout">
<aside class="sidebar" id="sidebar">
    <a class="brand" href="index.php"><span class="brand-mark">M</span><span>My<span>Weight</span></span></a>
    <div class="side-label">WORKSPACE</div>
    <nav class="nav-links">
        <a class="nav-link active" href="index.php"><i>⌂</i> Dashboard</a>
        <a class="nav-link" href="#weight-history"><i>⚖</i> Weight history</a>
        <a class="nav-link" href="#weight-calendar"><i>▦</i> Weight calendar</a>
        <a class="nav-link" href="#food-diary"><i>♧</i> Food diary</a>
        <a class="nav-link" href="profile.php"><i>◎</i> My profile</a>
    </nav>
    <div class="sidebar-quote"><span>✦</span><strong>One step at a time.</strong><p>Consistency is built through small choices you make every day.</p></div>
    <div class="sidebar-bottom">
        <a class="nav-link" href="logout.php"><i>↪</i> Log out</a>
        <div class="sidebar-user"><div class="avatar"><?php echo e($initial); ?></div><div><strong><?php echo e($user['name']); ?></strong><small>MyWeight member</small></div><a href="profile.php">•••</a></div>
    </div>
</aside>

<main class="main">
<header class="topbar">
    <button class="mobile-menu" id="mobileMenu" aria-label="Toggle navigation">☰</button>
    <div class="crumb">Workspace <span>/</span> <b>Dashboard</b></div>
    <div class="top-right"><span><?php echo date('l, F j'); ?></span><a class="top-avatar" href="profile.php"><?php echo e($initial); ?></a></div>
</header>

<div class="content">
<section class="welcome">
    <div><div class="eyebrow"><span></span> YOUR HEALTH JOURNEY</div><h1>Hello, <?php echo e($firstName); ?> <b>✦</b></h1><p>Every small step counts. Here's how your journey is going.</p></div>
    <a class="edit-profile" href="profile.php">◎ &nbsp; Edit profile</a>
</section>

<?php if ($successMessage): ?><div class="alert success"><?php echo e($successMessage); ?></div><?php endif; ?>
<?php if ($errorMessage): ?><div class="alert error"><?php echo e($errorMessage); ?></div><?php endif; ?>

<section class="stats">
    <article class="stat stat-featured"><div class="stat-heading">Current weight <span>⚖</span></div><div class="stat-number"><?php echo $current !== null ? number_format($current,1) : '--'; ?><small>kg</small></div><div class="stat-note"><?php echo $current !== null ? 'Last recorded: '.e($latestDate) : 'Add your first weigh-in'; ?></div></article>
    <article class="stat"><div class="stat-heading">Goal weight <span class="icon-muted">◎</span></div><div class="stat-number"><?php echo $goal !== null ? number_format($goal,1) : '--'; ?><small>kg</small></div><div class="stat-note"><?php echo $distance !== null ? number_format($distance,1).' kg to your goal' : 'Set a goal in your profile'; ?></div></article>
    <article class="stat"><div class="stat-heading">Calories today <span class="icon-peach">✧</span></div><div class="stat-number"><?php echo number_format($todayCalories); ?><small>kcal</small></div><div class="stat-note"><?php echo $todayMeals; ?> meal entr<?php echo $todayMeals === 1 ? 'y' : 'ies'; ?> recorded today</div></article>
    <article class="stat"><div class="stat-heading">Your height <span class="icon-blue">↕</span></div><div class="stat-number"><?php echo $height !== null ? number_format($height,1) : '--'; ?><small>cm</small></div><div class="stat-note">Your profile measurement</div></article>
</section>

<section class="main-grid" id="weight-history">
    <article class="panel chart-panel">
        <div class="panel-title"><div><label>YOUR PROGRESS</label><h2>Weight history</h2><p>Follow your recorded weight over time.</p></div><span class="unit">Kilograms · kg</span></div>
        <?php if ($values): ?>
            <div class="chart-summary"><div><strong><?php echo number_format((float)end($values),1); ?> kg</strong><small>Latest entry</small></div>
            <?php if (count($values)>1): $change=(float)end($values)-(float)$values[0]; ?><span class="change"><?php echo $change>0?'+':''; ?><?php echo number_format($change,1); ?> kg <small>since first log</small></span><?php endif; ?></div>
            <div class="chart-box"><canvas id="weightChart"></canvas></div>
            <div class="chart-legend"><span><i></i> Recorded weight</span><span>Scale: kg</span></div>
        <?php else: ?>
            <div class="empty-chart"><span>⌁</span><strong>Your progress chart starts here</strong><p>Add your first weight entry and your history will appear here.</p></div>
        <?php endif; ?>
    </article>

    <article class="panel goal-panel">
        <div class="panel-title"><div><label>YOUR TARGET</label><h2>Weight goal</h2><p>A goal is a direction, not a deadline.</p></div><span class="goal-star">✦</span></div>
        <?php if ($goal !== null && $current !== null): ?>
            <div class="goal-number"><?php echo number_format($goal,1); ?><small>kg goal</small></div>
            <div class="progress-track"><span style="width:<?php echo number_format($progress ?? 0,1,'.',''); ?>%"></span></div>
            <div class="progress-label"><span><?php echo number_format($progress ?? 0,0); ?>% journey progress</span><span><?php echo number_format($distance,1); ?> kg away</span></div>
        <?php else: ?>
            <div class="goal-empty"><span>◎</span><strong>Set your personal goal</strong><p>Add your target weight in your profile to see your progress here.</p><a href="profile.php">Update my goal →</a></div>
        <?php endif; ?>
        <div class="quote">“You don't have to do it all today. Just take the next small step.”</div>
    </article>
</section>

<section class="panel weight-calendar-panel" id="weight-calendar">
    <div class="panel-title calendar-panel-heading">
        <div><label>WEIGHT TRACKER</label><h2>Your weight calendar</h2><p>Select any past or current date to add a weigh-in or update an existing entry.</p></div>
        <span class="unit">Full month view</span>
    </div>
    <div class="calendar-toolbar">
        <a class="calendar-nav" href="index.php?calendar_month=<?php echo e($previousMonth); ?>#weight-calendar" aria-label="Previous month">‹</a>
        <div class="calendar-month-title"><strong><?php echo e($monthObject->format('F Y')); ?></strong><a href="index.php?calendar_month=<?php echo e(date('Y-m')); ?>&weight_date=<?php echo e($todayDate); ?>#weight-calendar">Today</a></div>
        <a class="calendar-nav" href="index.php?calendar_month=<?php echo e($nextMonth); ?>#weight-calendar" aria-label="Next month">›</a>
    </div>
    <div class="weight-calendar-grid" role="grid" aria-label="<?php echo e($monthObject->format('F Y')); ?> weight calendar">
        <?php foreach (['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $weekday): ?><div class="calendar-weekday" role="columnheader"><?php echo $weekday; ?></div><?php endforeach; ?>
        <?php for ($day = $gridStart; $day <= $gridEnd; $day = $day->modify('+1 day')):
            $dayKey = $day->format('Y-m-d');
            $isCurrentMonth = $day->format('Y-m') === $calendarMonth;
            $isToday = $dayKey === $todayDate;
            $isSelected = $dayKey === $selectedWeightDate;
            $isFuture = $dayKey > $todayDate;
            $dayEntries = $calendarEntries[$dayKey] ?? [];
            $latestDayEntry = $dayEntries ? $dayEntries[count($dayEntries) - 1] : null;
            $dayClasses = 'calendar-day' . (!$isCurrentMonth ? ' outside-month' : '') . ($isToday ? ' is-today' : '') . ($isSelected ? ' is-selected' : '') . ($dayEntries ? ' has-weight' : '');
        ?>
            <?php if ($isFuture): ?>
                <div class="<?php echo e($dayClasses); ?> is-future<?php echo $dayKey === $scheduledCheckDate ? ' has-next-check' : ''; ?>" role="gridcell" aria-label="<?php echo e($day->format('F j, Y')); ?><?php echo $dayKey === $scheduledCheckDate ? ', scheduled next weight check' : ', future date'; ?>">
                    <span class="calendar-day-number"><?php echo $day->format('j'); ?></span>
                    <?php if ($dayKey === $scheduledCheckDate): ?><span class="calendar-next-check-badge">NEXT CHECK</span><?php else: ?><span class="calendar-future-label">—</span><?php endif; ?>
                </div>
            <?php else: ?>
                <a class="<?php echo e($dayClasses); ?>" role="gridcell" href="index.php?calendar_month=<?php echo e($calendarMonth); ?>&weight_date=<?php echo e($dayKey); ?>#weight-calendar" aria-label="<?php echo e($day->format('F j, Y')); ?><?php echo $latestDayEntry ? ', weight '.number_format((float)$latestDayEntry['weight_kg'], 2).' kilograms' : ', no weight logged'; ?>">
                    <span class="calendar-day-number"><?php echo $day->format('j'); ?></span>
                    <?php if ($latestDayEntry): ?><span class="calendar-weight-value"><?php echo number_format((float)$latestDayEntry['weight_kg'], 1); ?> kg</span><?php if (count($dayEntries) > 1): ?><span class="calendar-entry-count">+<?php echo count($dayEntries) - 1; ?> more</span><?php endif; ?>
                    <?php else: ?><span class="calendar-add-hint">+ Add weight</span><?php endif; ?>
                </a>
            <?php endif; ?>
        <?php endfor; ?>
    </div>
    <div class="calendar-legend"><span><i class="calendar-dot logged"></i> Weight recorded</span><span><i class="calendar-dot today"></i> Today</span><span><i class="calendar-dot next-check"></i> Next weight check</span><span><i class="calendar-dot empty"></i> No entry</span></div>

    <div class="next-check-card">
        <div class="next-check-card-copy">
            <span class="next-check-kicker">PLAN AHEAD</span>
            <h3>Schedule your next weight check</h3>
            <p>Choose a future date. It will be highlighted in your calendar, separately from your recorded weight.</p>
            <?php if ($nextWeightCheck): ?>
                <div class="next-check-current"><span class="next-check-pulse"></span><span>Next check: <strong><?php echo e(date('F j, Y', strtotime($nextWeightCheck['check_date']))); ?></strong></span><?php if (!empty($nextWeightCheck['note'])): ?><span class="next-check-note"><?php echo e($nextWeightCheck['note']); ?></span><?php endif; ?></div>
            <?php else: ?>
                <div class="next-check-current no-reminder">No upcoming weight check scheduled yet.</div>
            <?php endif; ?>
        </div>
        <form method="post" class="next-check-form">
            <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
            <input type="hidden" name="action" value="schedule_next_weight_check">
            <label for="next_check_date">Next check date</label>
            <input type="date" id="next_check_date" name="check_date" min="<?php echo e(date('Y-m-d', strtotime('+1 day'))); ?>" value="<?php echo e($scheduledCheckDate ?? date('Y-m-d', strtotime('+7 days'))); ?>" required>
            <label for="next_check_note">Reminder note <span>(optional)</span></label>
            <input type="text" id="next_check_note" name="reminder_note" maxlength="255" placeholder="e.g. Morning weigh-in before breakfast" value="<?php echo e($nextWeightCheck['note'] ?? ''); ?>">
            <button type="submit" class="calendar-save-button"><?php echo $nextWeightCheck ? 'Update next check' : 'Schedule weight check'; ?> <span>→</span></button>
        </form>
        <?php if ($nextWeightCheck): ?>
            <form method="post" class="next-check-clear-form" onsubmit="return confirm('Remove your scheduled weight check?');">
                <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                <input type="hidden" name="action" value="clear_next_weight_check">
                <button type="submit" class="next-check-clear">Remove reminder</button>
            </form>
        <?php endif; ?>
    </div>

    <?php if ($selectedWeightDate !== null): ?>
        <div class="calendar-entry-editor" id="calendarWeightEditor">
            <div class="calendar-editor-heading"><div><span class="calendar-editor-kicker"><?php echo $selectedWeightEntry ? 'UPDATE WEIGH-IN' : 'NEW WEIGH-IN'; ?></span><h3><?php echo e(date('l, F j, Y', strtotime($selectedWeightDate))); ?></h3><p><?php echo $selectedWeightEntry ? 'Edit the latest weight entry saved for this date.' : 'Add your weight measurement for this date.'; ?></p></div><span class="calendar-editor-icon">⚖</span></div>
            <?php if (count($selectedWeightEntries) > 1): ?><div class="calendar-multiple-note">There are <?php echo count($selectedWeightEntries); ?> entries on this date. This form edits the latest one.</div><?php endif; ?>
            <form method="post" class="calendar-weight-form">
                <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>"><input type="hidden" name="action" value="save_calendar_weight"><input type="hidden" name="weight_log_id" value="<?php echo $selectedWeightEntry ? (int)$selectedWeightEntry['id'] : 0; ?>">
                <div class="calendar-form-field"><label for="calendar_weight_date">Date</label><input type="date" id="calendar_weight_date" name="weight_date" value="<?php echo e($selectedWeightDate); ?>" max="<?php echo e($todayDate); ?>" required></div>
                <div class="calendar-form-field"><label for="calendar_weight_kg">Weight (kg)</label><input type="number" id="calendar_weight_kg" name="weight_kg" min="20" max="500" step="0.01" placeholder="e.g. 78.50" value="<?php echo $selectedWeightEntry ? e($selectedWeightEntry['weight_kg']) : ''; ?>" required></div>
                <div class="calendar-form-field calendar-note-field"><label for="calendar_weight_note">Note <span>(optional)</span></label><input type="text" id="calendar_weight_note" name="note" maxlength="255" placeholder="e.g. Morning weigh-in" value="<?php echo $selectedWeightEntry ? e($selectedWeightEntry['note']) : ''; ?>"></div>
                <button type="submit" class="calendar-save-button"><?php echo $selectedWeightEntry ? 'Update weight entry' : 'Save weight entry'; ?> <span>→</span></button>
            </form>
        </div>
    <?php else: ?><div class="calendar-future-message">You're viewing a future month. Choose today or an earlier date to record a weigh-in.</div><?php endif; ?>
</section>

<section class="panel calorie-panel" id="calorie-trends">
    <div class="panel-title calorie-heading">
        <div><label>CALORIE TRACKER</label><h2>Your calorie intake</h2><p>Review your daily totals and compare them with your personal limits.</p></div>
        <span class="unit">Kilocalories · kcal</span>
    </div>
    <div class="calorie-controls">
        <div class="period-control">
            <label for="caloriePeriod">View</label>
            <select id="caloriePeriod" aria-label="Calorie chart period">
                <option value="daily" selected>Daily · last 30 days</option>
                <option value="weekly" >Weekly · last 12 weeks</option>
                <option value="monthly">Monthly · last 12 months</option>
            </select>
        </div>
        <div class="threshold-controls">
            <span class="threshold-title">Customize chart colors</span>
            <label>Green up to <input type="number" id="greenLimit" min="1" max="20000" value="2000"> kcal</label>
            <label>Yellow up to <input type="number" id="yellowLimit" min="1" max="30000" value="3000"> kcal</label>
            <button type="button" id="saveCalorieLimits" class="save-limits">Apply limits</button>
        </div>
    </div>
    <div class="calorie-legend">
        <span><i class="legend-green"></i> Green · within green limit</span>
        <span><i class="legend-yellow"></i> Yellow · above green limit</span>
        <span><i class="legend-red"></i> Red · above yellow limit</span>
    </div>
    <div class="calorie-chart-box"><canvas id="calorieChart"></canvas></div>
    <p class="calorie-footnote" id="calorieChartMessage">No calorie entries yet. Add meals to see your chart.</p>
</section>

<section class="forms-grid">
    <article class="panel form-panel">
        <div class="panel-title"><div><label>WEIGH-IN</label><h2>Update your weight</h2><p>Record a new measurement from your scale.</p></div><span class="form-icon">⚖</span></div>
        <form method="post" class="form">
            <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
            <input type="hidden" name="action" value="add_weight">
            <label for="weight_kg">Weight <b>*</b></label>
            <div class="with-unit"><input type="number" id="weight_kg" name="weight_kg" min="20" max="500" step=".01" placeholder="e.g. 78.50" required><span>kg</span></div>
            <label for="note">Note <small>(optional)</small></label>
            <input type="text" id="note" name="note" maxlength="255" placeholder="e.g. Morning weigh-in">
            <button class="submit-button" type="submit">Save weight <span>→</span></button>
        </form>
    </article>

    <article class="panel form-panel" id="food-diary">
        <div class="panel-title"><div><label>FOOD DIARY</label><h2>Log a meal</h2><p>Record a food portion and its calorie estimate.</p></div><span class="form-icon meal-icon">♧</span></div>
        <form method="post" class="form">
            <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
            <input type="hidden" name="action" value="add_meal">
            <div class="two-col">
                <div><label for="category">Food category <b>*</b></label><select id="category" name="category" required><option value="">Choose food</option><option>Pork</option><option>Chicken</option><option>Beef</option><option>Fish</option><option>Vegetable</option><option>Egg</option><option>Rice</option><option>Other</option></select></div>
                <div><label for="food_name">Food name <b>*</b></label><input id="food_name" name="food_name" maxlength="80" placeholder="e.g. Boiled egg" required></div>
            </div>
            <div class="two-col">
                <div><label for="portion_g">Portion weight <b>*</b></label><div class="with-unit"><input type="number" id="portion_g" name="portion_g" min=".01" max="10000" step=".01" placeholder="150" required><span>g</span></div></div>
                <div><label for="calories">Calories <b>*</b></label><div class="with-unit"><input type="number" id="calories" name="calories" min="0" max="20000" step=".1" placeholder="e.g. 220" required><span>kcal</span></div></div>
            </div>
            <p class="hint">Use a food label or trusted nutrition source for the calorie estimate. Actual values vary by preparation and ingredients.</p>
            <button class="submit-button" type="submit">Save meal <span>→</span></button>
        </form>
    </article>
</section>

<section class="panel recent-panel" id="latest-meals">
    <div class="panel-title recent-title"><div><label>RECENT ACTIVITY</label><h2>Your latest meals</h2><p>Edit or remove entries from your food diary.</p></div><a href="#food-diary">Add a meal +</a></div>
    <?php if ($editingMeal): ?>
    <div class="meal-edit-box" id="mealEditor">
        <div class="edit-accent"><span>✎</span><div><strong>Editing your meal</strong><small>Update the details below, then save your changes.</small></div></div>
        <div class="panel-title"><div><label>EDIT ENTRY</label><h2>Update meal details</h2><p>Changes will update your calorie chart too.</p></div><a class="cancel-edit" href="index.php#latest-meals">Cancel</a></div>
        <form method="post" class="form meal-edit-form">
            <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
            <input type="hidden" name="action" value="update_meal">
            <input type="hidden" name="meal_id" value="<?php echo (int)$editingMeal['id']; ?>">
            <div class="two-col">
                <div><label for="edit_category">Food category</label><select id="edit_category" name="category" required><?php foreach (['Pork','Chicken','Beef','Fish','Vegetable','Egg','Rice','Other'] as $categoryOption): ?><option value="<?php echo e($categoryOption); ?>" <?php echo $editingMeal['category']===$categoryOption?'selected':''; ?>><?php echo e($categoryOption); ?></option><?php endforeach; ?></select></div>
                <div><label for="edit_food_name">Food name</label><input id="edit_food_name" name="food_name" maxlength="80" value="<?php echo e($editingMeal['food_name']); ?>" required></div>
            </div>
            <div class="two-col">
                <div><label for="edit_portion">Portion weight</label><div class="with-unit"><input type="number" id="edit_portion" name="portion_g" min=".01" max="10000" step=".01" value="<?php echo e($editingMeal['portion_g']); ?>" required><span>g</span></div></div>
                <div><label for="edit_calories">Calories</label><div class="with-unit"><input type="number" id="edit_calories" name="calories" min="0" max="20000" step=".1" value="<?php echo e($editingMeal['calories']); ?>" required><span>kcal</span></div></div>
            </div>
            <div class="edit-form-actions"><button class="submit-button" type="submit"><span class="button-label">Save meal changes</span><span>✓</span></button><a class="cancel-edit-button" href="index.php#latest-meals">Cancel</a></div>
        </form>
    </div>
    <?php endif; ?>
    <?php if ($recentMeals): ?>
    <div class="table-wrap"><table><thead><tr><th>FOOD</th><th>CATEGORY</th><th>PORTION</th><th>CALORIES</th><th>DATE</th><th>ACTIONS</th></tr></thead><tbody>
    <?php foreach ($recentMeals as $meal): ?>
    <tr class="meal-row <?php echo ($editingMeal && (int)$editingMeal['id'] === (int)$meal['id']) ? 'is-editing' : ''; ?>" data-meal-row="<?php echo (int)$meal['id']; ?>"><td><strong class="food-name"><?php echo e($meal['food_name']); ?></strong></td><td><span class="category"><?php echo e($meal['category']); ?></span></td><td><?php echo number_format((float)$meal['portion_g'],0); ?> g</td><td><b><?php echo number_format((float)$meal['calories']); ?> kcal</b></td><td><?php echo e(date('M j, g:i A',strtotime($meal['eaten_at']))); ?></td><td><div class="meal-actions"><a class="meal-edit-link" href="index.php?edit_meal=<?php echo (int)$meal['id']; ?>#latest-meals"><span class="action-icon">✎</span><span>Edit</span></a><form method="post" class="delete-meal-form" data-delete-meal-form><input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>"><input type="hidden" name="action" value="delete_meal"><input type="hidden" name="meal_id" value="<?php echo (int)$meal['id']; ?>"><button class="meal-delete-button" type="submit"><span class="action-icon">⌫</span><span>Delete</span></button></form></div></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <?php else: ?>
    <div class="empty-list"><span>♧</span><div><strong>No meals recorded yet</strong><p>Your saved meals will appear here after you add your first entry.</p></div></div>
    <?php endif; ?>
</section>

<footer class="footer"><span>© <?php echo date('Y'); ?> MyWeight</span><span>Progress over perfection <b>♥</b></span></footer>
</div>
</main>
</div>

<div class="confirm-overlay" id="deleteMealDialog" aria-hidden="true">
    <div class="confirm-dialog" role="dialog" aria-modal="true" aria-labelledby="deleteDialogTitle">
        <div class="confirm-icon">⌫</div>
        <h3 id="deleteDialogTitle">Delete this meal?</h3>
        <p>This entry will be permanently removed from your food diary and calorie chart.</p>
        <div class="confirm-actions"><button type="button" class="confirm-cancel" id="cancelMealDelete">Keep meal</button><button type="button" class="confirm-delete" id="confirmMealDelete">Yes, delete</button></div>
    </div>
</div>

<script>
document.getElementById('mobileMenu')?.addEventListener('click', () => {
    document.getElementById('sidebar').classList.toggle('open');
});

const deleteDialog = document.getElementById('deleteMealDialog');
const cancelDelete = document.getElementById('cancelMealDelete');
const confirmDelete = document.getElementById('confirmMealDelete');
let pendingDeleteForm = null;
let pendingDeleteRow = null;

document.querySelectorAll('[data-delete-meal-form]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        pendingDeleteForm = form;
        pendingDeleteRow = form.closest('[data-meal-row]');
        deleteDialog.classList.add('is-visible');
        deleteDialog.setAttribute('aria-hidden', 'false');
        document.body.classList.add('dialog-open');
        confirmDelete.focus();
    });
});

function closeDeleteDialog() {
    deleteDialog.classList.remove('is-visible');
    deleteDialog.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('dialog-open');
    pendingDeleteForm = null;
    pendingDeleteRow = null;
}

cancelDelete?.addEventListener('click', closeDeleteDialog);
deleteDialog?.addEventListener('click', (event) => {
    if (event.target === deleteDialog) closeDeleteDialog();
});
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && deleteDialog?.classList.contains('is-visible')) closeDeleteDialog();
});
confirmDelete?.addEventListener('click', () => {
    if (!pendingDeleteForm) return;
    const formToSubmit = pendingDeleteForm;
    if (pendingDeleteRow) pendingDeleteRow.classList.add('meal-row-removing');
    confirmDelete.disabled = true;
    confirmDelete.textContent = 'Deleting…';
    window.setTimeout(() => formToSubmit.submit(), 220);
});

const mealEditor = document.getElementById('mealEditor');
if (mealEditor) {
    requestAnimationFrame(() => mealEditor.classList.add('editor-ready'));
    if (window.location.hash === '#latest-meals') {
        window.setTimeout(() => mealEditor.scrollIntoView({ behavior: 'smooth', block: 'center' }), 120);
    }
}
</script>

</body>
</html>
