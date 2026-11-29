<?php
// MyWeight public homepage. Update these URLs if your login/register filenames differ.
$loginUrl = 'login.php';
$registerUrl = 'Login.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="MyWeight helps you track your weight, meals, calories, and healthy journey.">
    <title>MyWeight — Your journey, your progress</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="homepage_modal.css">
</head>
<body>
<header class="site-header">
    <div class="container navbar">
        <a class="logo" href="homepage.php"><span class="logo-mark">◉</span>MyWeight</a>
        <nav class="nav-links" aria-label="Main navigation">
            <a href="#features">Features</a>
            <a href="#" id="howItWorksButton">How it works</a>
        </nav>
        <div class="nav-actions">
            <a class="button button-outline" href="<?= htmlspecialchars($loginUrl, ENT_QUOTES, 'UTF-8') ?>">Log in</a>
            <a class="button button-primary" href="<?= htmlspecialchars($registerUrl, ENT_QUOTES, 'UTF-8') ?>">Get started</a>
        </div>
    </div>
</header>

<main>
    <section class="hero" id="how-it-works">
        <div class="container hero-grid">
            <div>
                <div class="eyebrow">A healthier you, one step at a time</div>
                <h1>Your journey.<br>Your progress.</h1>
                <p class="hero-copy">Make healthy habits easier to follow. Track your weight, record your meals, understand your calories, and celebrate every milestone along the way.</p>
                <div class="hero-buttons">
                    <a class="button button-primary" href="<?= htmlspecialchars($registerUrl, ENT_QUOTES, 'UTF-8') ?>">Start your journey&nbsp; →</a>
                    <a class="button button-outline" href="#features">Explore features</a>
                </div>
                <div class="hero-note">Free personal tracking · Your progress in one place</div>
            </div>

            <div class="dashboard-preview" aria-label="Illustrative MyWeight dashboard preview">
                <div class="preview-top">
                    <div class="preview-title">◉ MyWeight overview</div>
                    <div class="preview-tag">YOUR JOURNEY</div>
                </div>
                <div class="preview-stats">
                    <div class="preview-stat"><span>Current weight</span><strong>78.5 <small>kg</small></strong></div>
                    <div class="preview-stat"><span>Goal weight</span><strong>70 <small>kg</small></strong></div>
                    <div class="preview-stat"><span>Calories today</span><strong>1,450</strong></div>
                    <div class="preview-stat"><span>Milestones</span><strong>🏆 3</strong></div>
                </div>
                <div class="chart-card">
                    <div class="chart-head"><span>WEIGHT PROGRESS</span><span>Sample preview</span></div>
                    <div class="chart">
                        <svg viewBox="0 0 440 110" role="img" aria-label="Illustrative downward-trending weight chart">
                            <defs><linearGradient id="area" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="#76D7C4" stop-opacity=".35"/><stop offset="1" stop-color="#76D7C4" stop-opacity="0"/></linearGradient></defs>
                            <path d="M8 20 H432 M8 55 H432 M8 90 H432" stroke="#e8f0ee" stroke-dasharray="4 5" fill="none"/>
                            <path d="M8 24 C55 28 65 38 105 36 S165 45 205 51 S270 48 305 67 S375 70 432 86 L432 105 L8 105 Z" fill="url(#area)"/>
                            <path d="M8 24 C55 28 65 38 105 36 S165 45 205 51 S270 48 305 67 S375 70 432 86" stroke="#39ad99" stroke-width="3.5" stroke-linecap="round" fill="none"/>
                            <circle cx="432" cy="86" r="5" fill="#34495E" stroke="white" stroke-width="2"/>
                        </svg>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="features" id="features">
        <div class="container">
            <div class="section-heading">
                <div class="eyebrow">Everything in one place</div>
                <h2>Build habits. Track progress. Celebrate wins.</h2>
                <p>Simple tools to help you stay aware of your daily choices and long-term progress.</p>
            </div>
            <div class="feature-grid">
                <article class="feature-card">
                    <div class="feature-icon">⚖️</div>
                    <h3>Weight tracking</h3>
                    <p>Save your weigh-ins, follow your history, and view your progress in a clear chart.</p>
                </article>
                <article class="feature-card">
                    <div class="feature-icon">🥗</div>
                    <h3>Meal and calorie log</h3>
                    <p>Record food portions by weight and get an estimated calorie total for each meal.</p>
                </article>
                <article class="feature-card">
                    <div class="feature-icon">🎯</div>
                    <h3>Personal goals</h3>
                    <p>Set a goal weight and keep your personal target visible as you move forward.</p>
                </article>
                <article class="feature-card">
                    <div class="feature-icon">📈</div>
                    <h3>Progress history</h3>
                    <p>Keep your weight and meal records together so you can look back at your journey.</p>
                </article>
                <article class="feature-card">
                    <div class="feature-icon">🏆</div>
                    <h3>Celebrate milestones</h3>
                    <p>Get encouraging messages when you reach meaningful steps in your journey.</p>
                </article>
                <article class="feature-card">
                    <div class="feature-icon">👤</div>
                    <h3>Your personal profile</h3>
                    <p>Manage your details, height, and goal in your own account.</p>
                </article>
            </div>
        </div>
    </section>

    <section class="container">
        <div class="cta">
            <h2>Ready to start your journey?</h2>
            <p>Create your account and make MyWeight your home for tracking healthy habits and progress.</p>
            <a class="button" href="<?= htmlspecialchars($registerUrl, ENT_QUOTES, 'UTF-8') ?>">Create your free account&nbsp; →</a>
        </div>
    </section>

    <div class="modal-overlay" id="howItWorksModal" aria-hidden="true">
        <div class="how-modal" role="dialog" aria-modal="true" aria-labelledby="howModalTitle">
            <button class="modal-close" id="closeHowModal" aria-label="Close">&times;</button>
            <div class="modal-icon">🌱</div>
            <div class="eyebrow">WELCOME TO MYWEIGHT</div>
            <h2 id="howModalTitle">Your health journey starts with small steps.</h2>
            <p>MyWeight is a personal health and fitness tracking website designed to help you become more aware of your daily habits, monitor your progress, and work toward your personal weight goals.</p>

            <div class="modal-features">
                <div class="modal-feature">
                    <span>⚖️</span>
                    <div>
                        <strong>Track Your Weight</strong>
                        <p>Record your weight and monitor changes through progress charts.</p>
                    </div>
                </div>
                <div class="modal-feature">
                    <span>🥗</span>
                    <div>
                        <strong>Monitor Your Calories</strong>
                        <p>Record your meals, food portions, and daily calorie intake.</p>
                    </div>
                </div>
                <div class="modal-feature">
                    <span>🎯</span>
                    <div>
                        <strong>Reach Your Goals</strong>
                        <p>Set personal targets and stay motivated as you make progress.</p>
                    </div>
                </div>
            </div>

            <div class="modal-message">Remember, progress takes time. Every small step counts!</div>
            <a class="button button-primary modal-start" href="<?= htmlspecialchars($registerUrl, ENT_QUOTES, 'UTF-8') ?>">Start Your Journey →</a>
        </div>
    </div>
</main>

<footer>
    <div class="container footer-inner">
        <span>© <?= date('Y') ?> MyWeight. Every small step counts.</span>
        <span>Created by <strong>Rhedz E. Buban</strong></span>
    </div>
</footer>

<script src="Myhomepage.js" defer></script>
</body>
</html>
