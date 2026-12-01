<?php
require_once __DIR__ . "/shared/includes/session.php";
start_app_session();
require_once __DIR__ . "/shared/includes/otp.php";
require_once __DIR__ . "/shared/includes/security_log.php";
require_once __DIR__ . "/shared/includes/password_policy.php";
require_once __DIR__ . "/captcha/captcha.php";
require_once __DIR__ . "/login_security/recovery.php";
require_once __DIR__ . "/shared/includes/name_rules.php";

/*DATABASE CONNECTION */
$host = "localhost";
$db_user = "root";
$db_password = "";
$db_name = "student_care_db";


$conn = new mysqli($host, $db_user,$db_password,$db_name);

if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

$error = "";
if (empty($_SESSION["csrf"])) { $_SESSION["csrf"] = bin2hex(random_bytes(32)); }
$name = "";
$firstName = "";
$middleName = "";
$familyName = "";
$nameExt = "";
$nameExtOther = "";
$fieldErrors = [];
$username = "";
$email = "";
$idNumber = "";
$program = "";
$privacyConsent = false;
$password = "";
$confirm_password = "";
$question_a = $question_b = $question_c = null;
$sec_a = $sec_b = $sec_c = "";
$allowedPrograms = ["BSIT", "BSCS", "BSBA", "BSN"];

function signup_error_for_field(string $message, string $field): string
{
    if ($message === "") { return ""; }
    $needles = [
        "id_number" => ["Student ID number"],
        "username" => ["username", "Please fill in all fields."],
        "email" => ["email", "Please fill in all fields."],
        "program" => ["program"],
        "password" => ["Password must", "Password is too weak", "Please fill in all fields."],
        "confirm_password" => ["Passwords do not match", "Please fill in all fields."],
        "captcha" => ["CAPTCHA"],
        "question" => ["question", "questions"],
        "answer" => ["answer", "Answers must"],
        "privacy_consent" => ["Privacy Notice"],
    ];
    foreach ($needles[$field] ?? [] as $needle) {
        if (stripos($message, $needle) !== false) { return $message; }
    }
    return "";
}

function signup_field_error(string $field, string $value = ""): string
{
    global $error;
    $message = signup_error_for_field($error, $field);
    if ($message === "Please fill in all fields." && trim($value) === "") {
        return "This field is required.";
    }
    return $message;
}

/* SIGN UP*/
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!hash_equals($_SESSION["csrf"], (string) ($_POST["csrf"] ?? ""))) {
        http_response_code(403);
        security_log_event($conn, "CSRF_REJECTED", (string) ($_POST["username"] ?? ""), null, ["form" => "registration"]);
        $error = "Your session expired. Please try again.";
    } else {
    // Honeypot: real visitors never see or fill this field. Silently stop likely bots.
    if (trim((string) ($_POST["website"] ?? "")) !== "") {
        $conn->close();
        header("Location: signup.php", true, 303);
        exit();
    }
    $firstName    = trim((string) ($_POST["first_name"] ?? ""));
    $middleName   = trim((string) ($_POST["middle_name"] ?? ""));
    $familyName   = trim((string) ($_POST["family_name"] ?? ""));
    $nameExt      = (string) ($_POST["name_ext"] ?? "");
    $nameExtOther = trim((string) ($_POST["name_ext_other"] ?? ""));
    [$nameExtValue] = name_extension_check($nameExt, $nameExtOther);
    $name = compose_full_name($firstName, $middleName, $familyName, $nameExtValue);   // goes into users.name
    $username = trim($_POST["username"] ?? "");
    $email = mb_strtolower(trim((string) ($_POST["email"] ?? "")));   // emails are stored in lowercase
    $idValue = $_POST["id_number"] ?? "";
    $idNumber = is_string($idValue) ? trim($idValue) : "";
    $programValue = $_POST["program"] ?? "";
    $program = is_string($programValue) ? $programValue : "";
    $password = $_POST["password"] ?? "";
    $confirm_password = $_POST["confirm_password"] ?? "";
    $question_a = filter_var($_POST["question_a"] ?? null, FILTER_VALIDATE_INT);
    $question_b = filter_var($_POST["question_b"] ?? null, FILTER_VALIDATE_INT);
    $question_c = filter_var($_POST["question_c"] ?? null, FILTER_VALIDATE_INT);
    $questionIds = [$question_a, $question_b, $question_c];
    $sec_a = (string) ($_POST["sec_a"] ?? "");
    $sec_b = (string) ($_POST["sec_b"] ?? "");
    $sec_c = (string) ($_POST["sec_c"] ?? "");
    $privacyConsent = isset($_POST["privacy_consent"]) && $_POST["privacy_consent"] === "1";

    /* CAPTCHA - checked on the server first */
    if (!captcha_check("signup", $_POST["captcha"] ?? "")) {
        security_log_event($conn, "CAPTCHA_FAILED", $username, null, ["form" => "registration"]);
        $error = "Incorrect CAPTCHA. Please try again with the new image.";
    }

    elseif (!$privacyConsent) {
        $error = "You must agree to the Privacy Notice to register.";
    }

    /* ID NUMBER format is exactly four digits, dash, four digits. */
    elseif (!preg_match('/^\d{4}-\d{4}$/D', $idNumber)) {
        $error = "ID Number must follow the format xxxx-xxxx.";
    }

    /* NAME RULES (handout 4.5): each field gets its own exact message */
    elseif (($fieldErrors = name_fields_errors($firstName, $middleName, $familyName, $nameExt, $nameExtOther)) !== []) {
        $error = reset($fieldErrors);
    }

    /* Validate the submitted program independently of the HTML select. */
    elseif (!in_array($program, $allowedPrograms, true)) {
        $error = "Please select a valid program.";
    }

    /* CHECK EMPTY FIELDS */
    elseif (
        empty($name) ||
        empty($username) ||
        empty($email) ||
        empty($password) ||
        empty($confirm_password)
    ) {
        $error = "Please fill in all fields.";
    }

    /* CHECK USERNAME (seeded length + character rule) */
    elseif (username_problem($username) !== "") {
        $error = username_problem($username);
    }

    /* CHECK EMAIL */
    elseif (preg_match('/\s/', $email) || strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    }

    /* CHECK PASSWORD LENGTH */
    elseif (strlen($password) < PASSWORD_MIN) {
        $error = "Password must be at least " . PASSWORD_MIN . " characters.";
    }
    elseif (strlen($password) > PASSWORD_MAX) {
        $error = "Password must be at most " . PASSWORD_MAX . " characters.";
    }
    elseif (!preg_match('/^[A-Z]/', $password) || !preg_match('/[0-9]/', $password) || !preg_match('/[^A-Za-z0-9\s]/', $password)) {
        $error = "Password must start with an uppercase letter and include at least one number and one special character.";
    }
    elseif (password_strength($password) === "Weak") {
        $error = "Password is too weak. Choose a stronger password.";
    }

    /* CHECK PASSWORD MATCH */
    elseif ($password !== $confirm_password) {
        $error = "Passwords do not match.";
    }

    /* Require three valid, different questions from the Section 5 bank. */
    elseif (($question_problem = question_ids_problem($questionIds)) !== "") {
        $error = $question_problem;
    }

    /* CHECK SECURITY ANSWERS (used later by Forgot Password) */
    elseif (($answer_problem = answers_problem($sec_a, $sec_b, $sec_c)) !== "") {
        $error = $answer_problem;
    }

    else {

        /* CHECK IF EMAIL OR USERNAME EXISTS */
        $check = $conn->prepare("SELECT email, username, id_number FROM users WHERE email = ? OR username = ? OR id_number = ? ORDER BY (id_number = ?) DESC LIMIT 1" );

        $check->bind_param("ssss", $email, $username, $idNumber, $idNumber);
        $check->execute();
        $result = $check->get_result();

        $taken = $result->fetch_assoc();
        if ($taken) {
            if ((string) $taken["id_number"] === $idNumber) {
                $error = "This ID Number is already registered.";
            } elseif (strcasecmp((string) $taken["username"], $username) === 0) {
                $error = "That username is already taken.";
            } else {
                $error = "This email is already registered.";
            }
        } else {

            /* HASH PASSWORD*/
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);

            /* SAVE USER*/
            $stmt = $conn->prepare(
                "INSERT INTO users
                 (name, username, email, password, id_number, program, consent_at, sec_a_question, sec_a, sec_b_question, sec_b, sec_c_question, sec_c,
                  first_name, middle_name, family_name, name_extension)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );

            $h_a = hash_answer($sec_a);
            $h_b = hash_answer($sec_b);
            $h_c = hash_answer($sec_c);
            $consentAt = date("Y-m-d H:i:s");
            $middleToSave = $middleName !== "" ? $middleName : null;
            $extToSave    = $nameExtValue !== "" ? $nameExtValue : null;
            $stmt->bind_param(
                "sssssssisisisssss",
                $name, $username, $email, $hashed_password, $idNumber, $program,
                $consentAt, $question_a, $h_a, $question_b, $h_b, $question_c, $h_c,
                $firstName, $middleToSave, $familyName, $extToSave
            );

            if ($stmt->execute()) {

                /* Account is saved but NOT verified yet (email_verified = 0).
                   Send the registration OTP and go to the verification step. */
                $new_user = [
                    "id"    => $conn->insert_id,
                    "name"  => $name,
                    "email" => $email,
                    "id_number" => $idNumber,
                    "program" => $program,
                ];
                security_log_event($conn, "REGISTERED", $username, (int) $new_user["id"]);
                $sent = otp_issue($conn, $new_user, "register", false);

                $_SESSION["otp_pending"] = [
                    "user_id" => (int) $new_user["id"],
                    "purpose" => "register",
                ];
                if (!$sent["ok"]) {
                    $_SESSION["otp_notice"] = $sent["error"] . " You can use Resend code below.";
                }

                header("Location: verify_otp.php");
                exit();

            } else {
                // Re-check the ID after a unique-key race so the required
                // duplicate-ID message is preserved under concurrent signups.
                if ($stmt->errno === 1062) {
                    $raceCheck = $conn->prepare("SELECT id FROM users WHERE id_number = ? LIMIT 1");
                    $raceCheck->bind_param("s", $idNumber);
                    $raceCheck->execute();
                    $idExists = $raceCheck->get_result()->num_rows > 0;
                    $raceCheck->close();
                    $error = $idExists
                        ? "This ID Number is already registered."
                        : "Registration failed. Please try again.";
                } else {
                    $error = "Registration failed. Please try again.";
                }
            }

            $stmt->close();
        }


        $check->close();
    }
    }
}

$conn->close();

$topError = "";
if ($error !== "" && $fieldErrors === []) {
    $shownUnderField = false;
    foreach (["id_number", "username", "email", "program", "password", "confirm_password", "captcha", "question", "answer", "privacy_consent"] as $f) {
        if (signup_error_for_field($error, $f) !== "") { $shownUnderField = true; }
    }
    if (!$shownUnderField) { $topError = $error; }
}
?>

<!DOCTYPE html> <html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="stylesheet" href="shared/assets/site.css">
    <title>Student Care - Sign Up</title>

    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>
<body>
<?php require_once __DIR__ . "/shared/includes/layout.php"; render_site_header(); ?>
<style>
.signup-progress{margin:0 0 24px;padding:16px 18px;border:1px solid #dce5f1;border-radius:12px;background:#f8faff;}
.signup-step-count{display:block;color:#667085;font-size:13px;margin-bottom:5px;}
.signup-step-title{display:block;color:#172b4d;font-size:18px;margin-bottom:12px;}
.signup-progress-track{height:5px;background:#e4eaf2;border-radius:9px;overflow:hidden;}
.signup-progress-track span{display:block;width:33.333%;height:100%;background:#2563eb;border-radius:9px;transition:width .2s ease;}
.signup-step-panel[hidden],.signup-step-actions button[hidden]{display:none!important;}
.signup-step-actions{display:flex;justify-content:flex-end;gap:12px;margin-top:22px;}
.signup-step-actions button{min-width:130px;}
.secondary-btn{border:1px solid #cbd5e1;background:#fff;color:#334155;border-radius:8px;padding:12px 20px;font-weight:600;cursor:pointer;}
.field-error:empty{display:none;}
.signup-card .required-label::after,.signup-full .form-group > label::after{content:" *";color:#dc2626;font-weight:700}
.signup-hp{position:absolute!important;left:-10000px!important;top:auto!important;width:1px!important;height:1px!important;overflow:hidden!important}
/* Desktop landscape: account details on the left, recovery questions on the right. */
@media (min-width: 701px) {
    .auth-section.signup-section{max-width:1240px;}
    .signup-card{max-width:1180px;padding:36px 42px;}
    .signup-form{display:block;}
    .account-fields,.security-panel{min-width:0;}
    .account-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:0 20px;align-items:start;}
    .signup-columns{grid-template-columns:1fr 1fr;}
    .signup-column{min-width:0;}
    .signup-column .form-group{margin-bottom:16px;}
    .security-question-grid{display:grid;grid-template-columns:1fr;gap:10px;}
}
.security-panel{padding:16px;border:1px solid #dce5f1;border-radius:12px;background:#fbfcff;}
.security-question-card{min-width:0;padding:12px;border:1px solid #dce5f1;border-radius:9px;background:#f8faff;}
.security-question-card select{width:100%;min-height:44px;margin:0 0 12px;padding:8px 10px;border:1px solid #d4dce8;border-radius:7px;background:#fff;font-size:14px;}
.security-question-card .input-box{height:44px;}
.signup-form .signup-full{min-width:0;}
@media (min-width: 701px) and (max-width: 899px) {
    .auth-section.signup-section{max-width:760px;padding-left:12px;padding-right:12px;}
    .signup-card{max-width:700px;padding:30px 24px;}
    .account-fields{grid-template-columns:1fr;}
    .signup-columns{grid-template-columns:1fr;}
}
@media (max-width: 700px) {
    .signup-form{display:block;}
    .security-panel{margin:10px 0 18px;}
}
@media (max-width: 600px) {
    .account-fields{grid-template-columns:1fr;}
    .account-fields .confirm-password-group{grid-column:auto;}
    .signup-card{padding:25px 18px;}
}
</style>
<div class="main-container">

<section class="auth-section signup-section">


    <div class="brand">
        <h2>STUDENT <span>CARE</span></h2>
        <p>We care. We listen. We help.</p>
    </div>

    <!-- SIGN UP CARD -->
    <div class="form-card login-card signup-card">
        <h2>Create Account</h2>
        <p class="subtitle">Sign up to get started with Student Care</p>
        <?php if ($topError !== ""): ?>
            <div class="error-message"><?php echo htmlspecialchars($topError, ENT_QUOTES, "UTF-8"); ?></div>
        <?php endif; ?>

        <form method="POST" action="signup.php" class="signup-form" id="signup-form" novalidate>
            <div class="signup-progress" role="status" aria-live="polite"><span class="signup-step-count">Step 1 of 3</span><strong class="signup-step-title">Your details</strong><div class="signup-progress-track"><span></span></div></div>
            <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION["csrf"], ENT_QUOTES, "UTF-8"); ?>">
            <div class="signup-hp" aria-hidden="true"><label for="signup-website">Leave this field empty</label><input type="text" id="signup-website" name="website" value="" tabindex="-1" autocomplete="off"></div>
            <section class="signup-step-panel" data-step="0" aria-label="Your details">
            <div class="account-fields signup-columns">
              <div class="signup-column signup-name-column">
<!-- FIRST NAME -->
            <div class="form-group">
                <label class="required-label" for="first_name">First Name</label>
                <div class="input-box">
                    <span class="input-icon"><i class="fa-regular fa-user"></i></span>
                    <input type="text" id="first_name" name="first_name" maxlength="<?php echo NAME_MAX; ?>" placeholder="e.g., Juan" title="Use letters and single spaces; capitalize the first letter of each word." autocomplete="off"
                           value="<?php echo htmlspecialchars($firstName, ENT_QUOTES, "UTF-8"); ?>">
                </div>
                <div class="error-message field-error"><?php echo htmlspecialchars($fieldErrors["first_name"] ?? ""); ?></div>
            </div>

            <!-- MIDDLE NAME (optional) -->
            <div class="form-group">
                <label for="middle_name">Middle Name (optional)</label>
                <div class="input-box">
                    <span class="input-icon"><i class="fa-regular fa-user"></i></span>
                    <input type="text" id="middle_name" name="middle_name" maxlength="<?php echo NAME_MAX; ?>" placeholder="Optional; e.g., Maria" title="If entered, use letters and single spaces; capitalize the first letter of each word." autocomplete="off"
                           value="<?php echo htmlspecialchars($middleName, ENT_QUOTES, "UTF-8"); ?>">
                </div>
                <div class="error-message field-error"><?php echo htmlspecialchars($fieldErrors["middle_name"] ?? ""); ?></div>
            </div>

            <!-- FAMILY NAME -->
            <div class="form-group">
                <label class="required-label" for="family_name">Family Name</label>
                <div class="input-box">
                    <span class="input-icon"><i class="fa-regular fa-user"></i></span>
                    <input type="text" id="family_name" name="family_name" maxlength="<?php echo NAME_MAX; ?>" placeholder="e.g., Dela Cruz" title="Use letters and single spaces; capitalize the first letter of each word." autocomplete="off"
                           value="<?php echo htmlspecialchars($familyName, ENT_QUOTES, "UTF-8"); ?>">
                </div>
                <div class="error-message field-error"><?php echo htmlspecialchars($fieldErrors["family_name"] ?? ""); ?></div>
            </div>

            <!-- NAME EXTENSION (optional) -->
            <div class="form-group">
                <label for="name_ext">Name Extension (optional)</label>
                <div class="input-box">
                    <span class="input-icon"><i class="fa-regular fa-user"></i></span>
                    <select name="name_ext" id="name_ext" title="Choose None, Jr., Sr., or Other if applicable.">
                        <option value="">None</option>
                        <?php foreach (NAME_EXTENSION_CHOICES as $choice): ?>
                            <option value="<?php echo htmlspecialchars($choice, ENT_QUOTES, "UTF-8"); ?>" <?php echo $nameExt === $choice ? "selected" : ""; ?>><?php echo htmlspecialchars($choice, ENT_QUOTES, "UTF-8"); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="input-box" id="name_ext_other_box" style="<?php echo $nameExt === "Other" ? "" : "display:none;"; ?>margin-top:8px;">
                    <span class="input-icon"><i class="fa-solid fa-i"></i></span>
                    <input type="text" name="name_ext_other" id="name_ext_other" maxlength="3" placeholder="I, II, III, IV, IX or X" autocomplete="off"
                           value="<?php echo htmlspecialchars($nameExtOther, ENT_QUOTES, "UTF-8"); ?>">
                </div>
                <div class="error-message field-error"><?php echo htmlspecialchars($fieldErrors["name_ext"] ?? ""); ?></div>
            </div>


                          </div>
              <div class="signup-column signup-account-column">
<!-- ID NUMBER -->
            <div class="form-group">
                <label class="required-label" for="id_number">Sudent ID #</label>
                <div class="input-box">
                    <span class="input-icon"><i class="fa-regular fa-id-card"></i></span>
                    <input type="text" name="id_number" id="id_number" placeholder="e.g., 1234-5678" title="Enter 4 digits, a hyphen, then 4 digits (1234-5678)."
                           inputmode="numeric" pattern="[0-9]{4}-[0-9]{4}" maxlength="9"
                           value="<?php echo htmlspecialchars($idNumber, ENT_QUOTES, "UTF-8"); ?>" required>
                </div>
                <div class="error-message field-error"><?php echo htmlspecialchars(signup_field_error("id_number", $idNumber)); ?></div>
            </div>

            <!-- USERNAME -->
            <div class="form-group">

                <label class="required-label" for="username">Username</label>
                <div class="input-box">

                    <span class="input-icon">
                        <i class="fa-solid fa-at"></i>
                    </span>

                    <input type="text" id="username" name="username" placeholder="e.g., maria123"
                           minlength="<?php echo USERNAME_MIN; ?>" maxlength="<?php echo USERNAME_MAX; ?>"
                           pattern="[A-Za-z][A-Za-z0-9]*" title="<?php echo htmlspecialchars(username_rule_text()); ?>"
                           value="<?php echo htmlspecialchars($username); ?>" required>
                </div>
                <div class="password-requirements"><p><?php echo htmlspecialchars(username_rule_text()); ?></p></div>
                <div class="error-message field-error"><?php echo htmlspecialchars(signup_field_error("username", $username)); ?></div>
            </div>


            <!-- EMAIL -->
            <div class="form-group">

                <label class="required-label" for="email">Email Address</label>

                <div class="input-box">
                    <span class="input-icon">
                        <i class="fa-regular fa-envelope"></i>
                    </span>

                    <input type="email" id="email" name="email"  placeholder="e.g., name@example.com" title="Enter a valid email address, such as name@example.com." value="<?php echo htmlspecialchars($email); ?>"  required>
                </div>

                <div class="error-message field-error"><?php echo htmlspecialchars(signup_field_error("email", $email)); ?></div>

            </div>


            <!-- PROGRAM -->
            <div class="form-group">
                <label class="required-label" for="program">Program</label>
                <div class="input-box">
                    <span class="input-icon"><i class="fa-solid fa-graduation-cap"></i></span>
                    <select name="program" id="program" required>
                        <option value="" disabled <?php echo $program === "" ? "selected" : ""; ?>>Choose a program</option>
                        <?php foreach ($allowedPrograms as $allowedProgram): ?>
                            <option value="<?php echo htmlspecialchars($allowedProgram, ENT_QUOTES, "UTF-8"); ?>" <?php echo $program === $allowedProgram ? "selected" : ""; ?>><?php echo htmlspecialchars($allowedProgram, ENT_QUOTES, "UTF-8"); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="error-message field-error"><?php echo htmlspecialchars(signup_field_error("program", $program)); ?></div>
            </div>

              </div>
            </div>
            </section>
            <section class="signup-step-panel" data-step="1" aria-label="Password">
            <div class="account-fields">
            <!-- PASSWORD -->
            <div class="form-group">

                <label class="required-label" for="password">Password</label>

                <div class="input-box">

                    <span class="input-icon">
                        <i class="fa-solid fa-lock"></i>
                    </span>

                    <input type="password"  name="password"  id="password"  minlength="<?php echo PASSWORD_MIN; ?>" maxlength="<?php echo PASSWORD_MAX; ?>" pattern="[A-Z](?=.*[0-9])(?=.*[^A-Za-z0-9\s]).*" title="Start with an uppercase letter; include at least one number and one special character." placeholder="Abcde123@" value="<?php echo htmlspecialchars((string) $password, ENT_QUOTES, "UTF-8"); ?>" required>

                    <span  class="eye"  onclick="togglePassword('password', 'eyeIcon1')"> 
                        <i class="fa-regular fa-eye" id="eyeIcon1"></i>
                    </span>
                </div>
                <div class="password-requirements"><p>Start with an uppercase letter, and include at least one number and one special character.</p></div>
                <div class="password-meter" data-password-meter="#password" data-minimum="<?php echo PASSWORD_MIN; ?>" data-maximum="<?php echo PASSWORD_MAX; ?>" aria-live="polite">Password strength: —</div>

        
                <div class="error-message field-error"><?php echo htmlspecialchars(signup_field_error("password", (string) $password)); ?></div>

            </div>


            <!-- CONFIRM PASSWORD -->
            <div class="form-group confirm-password-group">
                <label class="required-label" for="confirm_password">Confirm Password</label>

                <div class="input-box">

                    <span class="input-icon">
                        <i class="fa-solid fa-lock"></i>
                    </span>

                    <input  type="password"  name="confirm_password"  id="confirm_password"  placeholder="Re-enter the same password"  title="Enter the exact same password again." value="<?php echo htmlspecialchars((string) $confirm_password, ENT_QUOTES, "UTF-8"); ?>" required>
                    <span class="eye" onclick="togglePassword('confirm_password', 'eyeIcon2')">
                        <i class="fa-regular fa-eye" id="eyeIcon2"></i>
                    </span>
                </div>

                <div class="error-message field-error"><?php echo htmlspecialchars(signup_field_error("confirm_password", (string) $confirm_password)); ?></div>

            </div>


            </div>
            </section>
            <section class="signup-step-panel" data-step="2" aria-label="Security and verification">
            <div class="security-panel">
            <!-- AUTHENTICATION QUESTIONS (three distinct questions from Section 5) -->
            <div class="password-requirements">
                <p>Choose three different questions and provide an answer for each.</p>
                <p><?php echo htmlspecialchars(answer_rule_text(), ENT_QUOTES, "UTF-8"); ?></p>
            </div>
            <div class="security-question-grid">
            <?php foreach (["a", "b", "c"] as $slot): ?>
            <div class="form-group security-question-card">
                <label class="required-label" for="question_<?php echo $slot; ?>">Question <?php echo strtoupper($slot); ?></label>
                <select name="question_<?php echo $slot; ?>" id="question_<?php echo $slot; ?>" required>
                    <option value="">Choose a question</option>
                    <?php foreach (AUTH_QUESTIONS as $questionId => $questionText): ?>
                        <option value="<?php echo (int) $questionId; ?>" <?php echo ((int) ${"question_" . $slot} === (int) $questionId) ? "selected" : ""; ?>><?php echo htmlspecialchars($questionText, ENT_QUOTES, "UTF-8"); ?></option>
                    <?php endforeach; ?>
                </select>
                <label class="required-label" for="answer_<?php echo $slot; ?>">Answer</label>
                <div class="input-box">
                    <span class="input-icon"><i class="fa-solid fa-shield-halved"></i></span>
                    <input type="text" name="sec_<?php echo $slot; ?>" id="answer_<?php echo $slot; ?>"
                           autocomplete="off" minlength="<?php echo ANSWER_MIN; ?>" maxlength="<?php echo ANSWER_MAX; ?>"
                           pattern="[\p{L}]+(?: [\p{L}]+)*" title="<?php echo htmlspecialchars(answer_rule_text(), ENT_QUOTES, "UTF-8"); ?>"
                           placeholder="Letters and single spaces only" value="<?php echo htmlspecialchars((string) ${"sec_" . $slot}, ENT_QUOTES, "UTF-8"); ?>" required>
                </div>
                <div class="error-message field-error"><?php echo htmlspecialchars(signup_field_error("answer", "")); ?></div>
            </div>
            <?php endforeach; ?>
            </div>
            <div class="error-message field-error"><?php echo htmlspecialchars(signup_field_error("question")); ?></div>

            </div>
            <!-- CAPTCHA -->
            <div class="signup-full"><?php echo captcha_field_html("signup"); ?><div class="error-message field-error"><?php echo htmlspecialchars(signup_field_error("captcha")); ?></div></div>

            <!-- PRIVACY CONSENT -->
            <div class="signup-full privacy-consent">
                <label class="consent-label" for="privacy_consent">
                    <input type="checkbox" name="privacy_consent" id="privacy_consent" value="1" <?php echo $privacyConsent ? "checked" : ""; ?> required>
                    <span>I have read the <a href="privacy_notice.php" target="_blank" rel="noopener">Privacy Notices</a> and agree to the collection and processed of my personal data in accordance with the Data Privacy Act of 2012 (RA 10173).</span>
                </label>
                <div class="error-message field-error"><?php echo htmlspecialchars(signup_field_error("privacy_consent")); ?></div>
            </div>

            </section>
            <div class="signup-step-actions">
                <button type="button" class="secondary-btn" id="signup-back" hidden>Back</button>
                <button type="button" class="primary-btn" id="signup-continue">Continue</button>
                <button type="submit" class="primary-btn" id="signup-submit" hidden>Sign Up</button>
            </div>
        </form>
        <!-- DIVIDER -->
        <div class="divider">

            <span></span>
            <p>or</p>
            <span></span>

        </div>


        <!-- LOGIN LINK -->
        <p class="bottom-text">  Already have an account?  <a href="login.php"> Log in  </a> </p>

    </div>

</section>
</div>


<?php echo captcha_script_html(); ?>
<script src="js/password_meter.js" defer></script>
<script>
(function () {
    var form = document.getElementById("signup-form");
    if (!form) return;
    var panels = Array.from(form.querySelectorAll(".signup-step-panel"));
    var back = document.getElementById("signup-back");
    var next = document.getElementById("signup-continue");
    var submit = document.getElementById("signup-submit");
    var passwordInput = document.getElementById("password");
    var passwordFormatError = document.getElementById("password-format-error");
    var count = form.querySelector(".signup-step-count");
    var title = form.querySelector(".signup-step-title");
    var bar = form.querySelector(".signup-progress-track span");
    var titles = ["Your details", "Create a password", "Security and verification"];
    var current = 0;
    function showStep(index) {
        current = index;
        panels.forEach(function (panel, i) {
            panel.hidden = i !== index;
            panel.querySelectorAll("input, select, textarea").forEach(function (field) { field.disabled = i !== index; });
        });
        count.textContent = "Step " + (index + 1) + " of " + panels.length;
        title.textContent = titles[index];
        bar.style.width = ((index + 1) / panels.length * 100) + "%";
        back.hidden = index === 0;
        next.hidden = index === panels.length - 1;
        submit.hidden = index !== panels.length - 1;
        var error = panels[index].querySelector(".field-error:not(:empty)");
        if (error) error.scrollIntoView({behavior:"smooth", block:"center"});
    }
    function validateCurrent() {
        var fields = Array.from(panels[current].querySelectorAll("input,select,textarea")).filter(function (field) { return !field.disabled && field.willValidate; });
        for (var field of fields) {
            if (!field.checkValidity()) {
                field.reportValidity();
                field.focus();
                return false;
            }
        }
        if (current === 1 && passwordInput && !(/^[A-Z]/.test(passwordInput.value) && /[0-9]/.test(passwordInput.value) && /[^A-Za-z0-9\s]/.test(passwordInput.value))) {
            passwordFormatError.hidden = false;
            passwordInput.focus();
            return false;
        }
        if (passwordFormatError) passwordFormatError.hidden = true;
        return true;
    }
    if (passwordInput && passwordFormatError) {
        passwordInput.addEventListener("input", function () {
            if (/^[A-Z]/.test(passwordInput.value) && /[0-9]/.test(passwordInput.value) && /[^A-Za-z0-9\s]/.test(passwordInput.value)) passwordFormatError.hidden = true;
        });
    }
    next.addEventListener("click", function () { if (validateCurrent() && current < panels.length - 1) showStep(current + 1); });
    back.addEventListener("click", function () { if (current > 0) showStep(current - 1); });
    form.addEventListener("submit", function (event) {
        if (!validateCurrent()) {
            event.preventDefault();
            return;
        }
        // Disabled controls are omitted from the POST body, so re-enable all
        // steps after validation before sending the complete registration.
        panels.forEach(function (panel) {
            panel.querySelectorAll("input, select, textarea").forEach(function (field) { field.disabled = false; });
        });
    });
    // After a server error, open the step that holds the error instead of step 1.
    var startStep = 0;
    var errStep = panels.findIndex(function (p) { return p.querySelector(".field-error:not(:empty)"); });
    if (errStep > -1) {
        startStep = errStep;
    } else if (document.querySelector(".signup-card > .error-message")) {
        startStep = panels.length - 1;
    }
    showStep(startStep);

    // Security questions: a question picked in one slot is disabled in the other two.
    var qSelects = ["question_a", "question_b", "question_c"].map(function (id) { return document.getElementById(id); }).filter(Boolean);
    function syncQuestions() {
        var chosen = qSelects.map(function (sel) { return sel.value; }).filter(Boolean);
        qSelects.forEach(function (sel) {
            Array.from(sel.options).forEach(function (opt) {
                if (!opt.value) { return; }
                opt.disabled = chosen.indexOf(opt.value) !== -1 && sel.value !== opt.value;
            });
        });
    }
    qSelects.forEach(function (sel) { sel.addEventListener("change", syncQuestions); });
    syncQuestions();
})();
</script>

<script>
(function () {
    var pick = document.getElementById("name_ext");
    var box = document.getElementById("name_ext_other_box");
    if (!pick || !box) { return; }
    pick.addEventListener("change", function () {
        box.style.display = pick.value === "Other" ? "" : "none";
    });
})();
</script>
<script>
function togglePassword(inputId, iconId) {

    const password = document.getElementById(inputId);
    const eyeIcon = document.getElementById(iconId);

    if (!password || !eyeIcon) {
        return;
    }
 
    if (password.type === "password") {
        password.type = "text";
        eyeIcon.classList.remove("fa-eye");
        eyeIcon.classList.add("fa-eye-slash");

    } else {
        password.type = "password";
        eyeIcon.classList.remove("fa-eye-slash");
        eyeIcon.classList.add("fa-eye");
    }
}
</script>
<script src="shared/assets/loading.js" defer></script>
<?php render_site_footer(); ?>
</body>
</html>
