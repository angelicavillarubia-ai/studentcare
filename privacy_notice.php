<?php
require_once __DIR__ . "/shared/includes/layout.php";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Care - Privacy Notice</title>
    <link rel="stylesheet" href="shared/assets/site.css">
    <style>
        body{margin:0;background:#f3f6fb;color:#16263d;font-family:Arial,Helvetica,sans-serif}
        .privacy-wrap{max-width:900px;margin:0 auto;padding:34px 22px 52px}
        .privacy-card{background:#fff;border:1px solid #dbe4ef;border-radius:14px;padding:34px 40px;box-shadow:0 12px 30px rgba(15,23,42,.08)}
        .privacy-card h1{margin:0 0 8px;color:#0f3b77;font-size:30px}.privacy-card .updated{color:#64748b;font-size:13px;margin:0 0 26px}
        .privacy-card h2{margin:26px 0 9px;color:#123f79;font-size:18px}.privacy-card p,.privacy-card li{color:#40516a;font-size:14px;line-height:1.65}.privacy-card ul{padding-left:22px}.privacy-card strong{color:#233b59}
        .privacy-actions{display:flex;gap:12px;flex-wrap:wrap;margin-top:28px}.privacy-actions a{padding:11px 18px;border-radius:7px;text-decoration:none;font-weight:700;font-size:14px}.privacy-primary{background:#0752c6;color:#fff}.privacy-secondary{border:1px solid #0752c6;color:#0752c6}
        @media(max-width:600px){.privacy-wrap{padding:22px 14px 36px}.privacy-card{padding:24px 20px}.privacy-card h1{font-size:25px}}
    </style>
</head>
<body>
<?php render_site_header(); ?>
<main class="privacy-wrap">
    <article class="privacy-card">
        <h1>Privacy Notice</h1>
        <p class="updated">Student Care &mdash; Data Privacy Act of 2012 (Republic Act No. 10173)</p>

        <p>Student Care respects your privacy. This notice explains what personal information we collect, why we collect it, how we protect it, how long we keep it, and how you may contact the system administrator about your data.</p>

        <h2>Information we collect</h2>
        <ul>
            <li><strong>Identity and account details:</strong> full name, username, email address, ID number, and academic program.</li>
            <li><strong>Authentication data:</strong> your password is stored only as a one-way hash and is not stored in readable form. Security-question answers are also stored as one-way hashes.</li>
            <li><strong>Verification and security records:</strong> email-verification OTP records, account activity, login/security events, and CAPTCHA results may be recorded to protect accounts and prevent abuse. OTPs are stored as hashes and expire automatically.</li>
            <li><strong>Campus issue information:</strong> reports, locations, descriptions, uploaded images, responses, status history, and related notifications.</li>
        </ul>

        <h2>Why we collect it</h2>
        <p>We use this information to create and secure your account, verify your email, identify the student submitting a report, process and track campus concerns, communicate status updates, prevent fraud and abuse, maintain an audit trail, and improve campus response management. We do not collect information that is unrelated to these purposes.</p>

        <h2>How we protect your information</h2>
        <p>Access is restricted according to account role. Passwords, security answers, and OTPs are protected using one-way hashing. The system uses authenticated sessions, access controls, CSRF protection, validation, security logging, and limited administrator access. You should keep your login credentials and OTPs confidential.</p>

        <h2>How long we keep it</h2>
        <p>Account information and submitted issue records are retained while your account and the campus-response records are needed for legitimate school and operational purposes. Security and audit records are retained only as long as reasonably necessary for account protection, investigation, and compliance. When information is no longer needed, it will be securely deleted, anonymized, or disposed of according to the school’s records policy and applicable law.</p>

        <h2>Your rights</h2>
        <p>Subject to applicable law and school policy, you may request information about your personal data, ask for correction of inaccurate information, and raise questions or concerns about its use. Some information may need to be retained where required for security, legal, or accountability purposes.</p>

        <h2>Who to contact</h2>
        <p>For privacy questions, correction requests, or concerns about the handling of your personal data, contact the <strong>Student Care system administrator</strong> through your school&rsquo;s designated student-services or information-technology support channel.</p>

        <div class="privacy-actions"><a class="privacy-primary" href="signup.php">Return to Registration</a><a class="privacy-secondary" href="index.php">Back to Home</a></div>
    </article>
</main>
<?php render_site_footer(); ?>
</body>
</html>
