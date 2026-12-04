<?php
require_once __DIR__ . "/shared/includes/layout.php";

// The session is already started by layout.php. A logged-in visitor gets Dashboard / Log-out.
$loggedIn = !empty($_SESSION["user_id"]);
$dashboardUrl = (($_SESSION["role"] ?? "") === "administrator")
    ? "admin_dashboard/admin_dashboard.php"
    : "student_dashboard/student_dashboard.php";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Care - Home</title>
    <link rel="stylesheet" href="shared/assets/site.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        :root{--home-blue:#07613f;--home-deep:#06503a;--home-ink:#102a43;--home-muted:#53627a;--home-bg:#f5f7fb}
        body{margin:0;background:var(--home-bg);color:var(--home-ink);font-family:Arial,Helvetica,sans-serif}
        .site-chrome{box-shadow:none;border-bottom:1px solid #e4e9f1}
        .home-brand-row{display:flex;align-items:center;justify-content:space-between;gap:24px;width:100%; box-sizing:border-box; max-width:none; margin:0; padding:16px 40px 10px;}
        .home-brand{display:flex;align-items:center;gap:10px;color:#102a43;font-weight:800;letter-spacing:.3px;white-space:nowrap}
        .home-brand-mark{width:34px;height:30px;object-fit:contain;display:inline-block;border-radius:5px}
        .home-brand-name{font-size:15px}
        .home-nav{display:flex;align-items:center;gap:26px;margin-left:auto;color:#334155;font-size:13px}
        .home-nav a{color:inherit;text-decoration:none}.home-nav a:not(.nav-btn):hover{text-decoration:underline}
        .home-nav .site-nav{margin-left:14px;gap:9px;color:var(--home-blue);font-weight:700}
        .home-hero{position:relative;overflow:hidden;background:#021a12;color:#fff}
        .home-hero-inner{position:relative;z-index:5;max-width:1180px;margin:0 auto;padding:66px 28px 96px}
        .hero-bg{position:absolute;inset:0;background:linear-gradient(120deg,#021a12,#05442f,#07613f,#05442f,#021a12);background-size:300% 300%;animation:hero-flow 14s ease-in-out infinite}
        @keyframes hero-flow{50%{background-position:100% 50%}}
        .hero-beam{position:absolute;left:62%;top:40%;width:190vmax;height:190vmax;margin:-95vmax 0 0 -95vmax;background:repeating-conic-gradient(from 0deg,rgba(255,255,255,.045) 0deg 6deg,transparent 6deg 24deg);-webkit-mask-image:radial-gradient(circle,#000 0%,transparent 55%);mask-image:radial-gradient(circle,#000 0%,transparent 55%);animation:hero-spin 120s linear infinite}@keyframes hero-spin{to{transform:rotate(360deg)}}
        .hero-art{position:absolute;inset:0;max-width:1180px;margin:0 auto;z-index:3;pointer-events:none}
        .hero-spark{position:absolute;width:4px;height:4px;border-radius:50%;background:#fff;animation:hero-tw 3s ease-in-out infinite}
        @keyframes hero-tw{50%{opacity:.1;transform:scale(2.2)}}
        .hero-ring{position:absolute;right:150px;top:calc(50% - 60px);width:100px;height:100px;border-radius:50%;border:2px solid rgba(255,255,255,.45);animation:hero-ring 4s ease-out infinite}
        @keyframes hero-ring{from{transform:scale(.3);opacity:.9}to{transform:scale(2.6);opacity:0}}
        .hero-icon{position:absolute;display:flex;align-items:center;justify-content:center;background:rgba(255,255,255,.14);border:1px solid rgba(255,255,255,.35);color:#fff;animation:hero-bob 4s ease-in-out infinite}
        @keyframes hero-bob{50%{transform:translateY(-14px) rotate(4deg)}}
        .hero-icon.main{right:165px;top:calc(50% - 45px);width:80px;height:80px;border-radius:50%;font-size:38px}
        .hero-icon.sm{width:46px;height:46px;border-radius:14px;font-size:20px}
        .hero-wave{position:absolute;left:0;bottom:-1px;width:200%;height:70px;z-index:4;pointer-events:none;animation:hero-slide 9s linear infinite}
        .hero-wave.back{height:56px;opacity:.55;animation-duration:15s;animation-direction:reverse}
        @keyframes hero-slide{to{transform:translateX(-50%)}}
        .home-hero h1 .shine{font-weight:inherit;background:linear-gradient(90deg,#fff,#6ee7b7,#fff);background-size:200% 100%;-webkit-background-clip:text;background-clip:text;color:transparent;animation:hero-shine 4s linear infinite}
        @keyframes hero-shine{to{background-position:-200% 0}}
        @media(max-width:900px){.hero-art .hero-icon,.hero-art .hero-ring{display:none}}
        @media(prefers-reduced-motion:reduce){.hero-bg,.hero-beam,.hero-spark,.hero-ring,.hero-icon,.hero-wave,.home-hero h1 .shine{animation:none}}
        .home-hero-copy{max-width:620px}
        .home-hero h1{margin:0 0 17px;font-size:clamp(38px,5.2vw,60px);line-height:1.08;letter-spacing:-1.5px}
        .home-hero p{max-width:560px;margin:0 0 27px;color:#dcfce7;font-size:15px;line-height:1.55}
        .home-actions{display:flex;gap:12px;flex-wrap:wrap}.home-actions a{display:inline-flex;align-items:center;gap:8px;padding:13px 24px;border-radius:10px;text-decoration:none;font-size:14px;font-weight:700;transition:transform .15s ease,box-shadow .2s ease,background .2s ease}.home-actions a:hover{transform:translateY(-3px)}.home-actions a:active{transform:scale(.98)}.home-actions a:focus-visible{outline:3px solid rgba(255,255,255,.7);outline-offset:3px}.home-primary{background:#fff;color:var(--home-blue);box-shadow:0 8px 20px rgba(0,0,0,.2)}.home-primary:hover{box-shadow:0 12px 26px rgba(0,0,0,.28)}.home-secondary{border:1.5px solid #a7e3c9;color:#fff;background:rgba(255,255,255,.06)}.home-secondary:hover{background:rgba(255,255,255,.18)}@media(prefers-reduced-motion:reduce){.home-actions a{transition:none}.home-actions a:hover{transform:none}}
        .home-features{max-width:1180px;margin:0 auto;padding:54px 28px 58px;display:grid;grid-template-columns:repeat(3,1fr);gap:20px}
        .home-feature{background:#fff;border:1px solid #e0e6ef;border-radius:14px;padding:28px 24px 25px;box-shadow:0 3px 12px rgba(15,23,42,.04)}
        .home-feature-icon{width:28px;height:28px;color:var(--home-blue);font-size:25px;line-height:28px;margin-bottom:14px}.home-feature-icon.clock{font-size:24px}.home-feature-icon.check{font-size:26px}
        .home-feature h2{margin:0 0 9px;font-size:15px}.home-feature p{margin:0;color:var(--home-muted);font-size:13px;line-height:1.6}
        @media(max-width:760px){.home-brand-row{align-items:flex-start;flex-direction:column;padding:16px 20px}.home-nav{width:100%;justify-content:space-between;gap:12px;flex-wrap:wrap}.home-nav .site-nav{margin-left:0}.home-hero-inner{padding:52px 20px 84px}.home-features{grid-template-columns:1fr;padding:36px 20px 42px}}
    </style>
</head>
<body>
    <div class="site-chrome">
        <div class="home-brand-row">
            <div class="home-nav" aria-label="Home page navigation">
                
                <nav class="site-nav" aria-label="Account navigation">
                    <a class="nav-btn" href="index.php" aria-current="page">Home</a>
                    <?php if ($loggedIn): ?>
                        <a class="nav-btn nav-btn-outline" href="<?php echo htmlspecialchars($dashboardUrl, ENT_QUOTES, "UTF-8"); ?>">Dashboard</a>
                        <a class="nav-btn nav-btn-danger" href="shared/logout.php">Log-out</a>
                    <?php else: ?>
                        <a class="nav-btn nav-btn-outline" href="signup.php">Register</a>
                        <a class="nav-btn nav-btn-primary" href="login.php">Log-in</a>
                    <?php endif; ?>
                </nav>
            </div>
        </div>
    </div>

    <main>
        <section class="home-hero">
            <div class="hero-bg" aria-hidden="true"></div>
            <div class="hero-beam" aria-hidden="true"></div>
            <div class="hero-art" aria-hidden="true">
                <span class="hero-spark" style="left:46%;top:12%"></span><span class="hero-spark" style="left:58%;top:30%;animation-delay:1s"></span>
                <span class="hero-spark" style="left:70%;top:16%;animation-delay:2s"></span><span class="hero-spark" style="left:82%;top:46%;animation-delay:.5s"></span>
                <span class="hero-spark" style="left:52%;top:58%;animation-delay:1.5s"></span><span class="hero-spark" style="left:92%;top:22%;animation-delay:2.5s"></span>
                <span class="hero-ring"></span><span class="hero-ring" style="animation-delay:1.3s"></span><span class="hero-ring" style="animation-delay:2.6s"></span>
                <div class="hero-icon main"><i class="fa-solid fa-hand-holding-heart"></i></div>
                <div class="hero-icon sm" style="right:330px;top:22%;animation-delay:1s"><i class="fa-regular fa-clock"></i></div>
                <div class="hero-icon sm" style="right:60px;top:62%;animation-delay:2s"><i class="fa-solid fa-circle-check"></i></div>
                <div class="hero-icon sm" style="right:90px;top:14%;animation-delay:.5s"><i class="fa-solid fa-shield-heart"></i></div>
            </div>
            <svg class="hero-wave back" viewBox="0 0 1200 70" preserveAspectRatio="none" aria-hidden="true"><path d="M0 35 Q150 0 300 35 T600 35 T900 35 T1200 35 V70 H0Z" fill="#2fbf8f"/></svg>
            <svg class="hero-wave" viewBox="0 0 1200 70" preserveAspectRatio="none" aria-hidden="true"><path d="M0 40 Q150 10 300 40 T600 40 T900 40 T1200 40 V70 H0Z" fill="#f5f7fb"/></svg>
            <div class="home-hero-inner">
                <div class="home-hero-copy">
                    <h1>A safer campus<br>starts with <span class="shine">being heard.</span></h1>
                    <p>Student Care makes it simple to report campus concerns, track their progress, and get the support you need.</p>
                    <div class="home-actions"><a class="home-primary" href="signup.php">Get Started <i class="fa-solid fa-arrow-right"></i></a><a class="home-secondary" href="#about">Learn more</a></div>
                </div>
            </div>
        </section>

        <section class="home-features" id="about" aria-label="Student Care benefits">
            <article class="home-feature"><div class="home-feature-icon" aria-hidden="true">♡</div><h2>Confidential Support</h2><p>Your reports are seen only by authorized staff and handled with care.</p></article>
            <article class="home-feature" id="resources"><div class="home-feature-icon clock" aria-hidden="true">◷</div><h2>Always Available</h2><p>Submit a concern anytime and receive updates as soon as it is reviewed.</p></article>
            <article class="home-feature" id="contact"><div class="home-feature-icon check" aria-hidden="true">✓</div><h2>Guided by Experts</h2><p>Campus staff review each report and follow up on every case you submit.</p></article>
        </section>
    </main>

    <?php render_site_footer(); ?>
</body>
</html>