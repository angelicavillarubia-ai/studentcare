<?php
/**
 * shared/includes/seed.php
 * ONE place for every seeded value (student number 241-01159 -> D1 = 5, D2 = 9).
 * Change a number here and every page follows. Put this table in your docs.
 */

const USERNAME_MIN      = 6;    
const USERNAME_MAX      = 20;   
const PASSWORD_MIN      = 8;    
const PASSWORD_MAX      = 72;   // bcrypt only uses the first 72 bytes
const NAME_MAX          = 50;   

const FORGOT_AFTER      = 2;    // "Forgot Password?" appears after 2 failed log-ins
const LOCK_TIER_SECONDS = [15, 30, 60];   // tier 1 = 15 s, tier 2 = 30 s, tier 3 = 60 s
const LOCK_EVERY        = 3;    // lock at 3, 6, 9 (and every 3 after) consecutive failures

const IDLE_MINUTES      = 10;    // idle session timeout: 10 seconds
const IDLE_WARN_SECONDS = 60;   // warn one minute before logging out

/** Character rule for usernames (letters, digits, underscore). Edit if your handout says otherwise. */
const USERNAME_REGEX    = '/^[A-Za-z0-9_]+$/';

function username_rule_text(): string
{
    return "Username must be " . USERNAME_MIN . "-" . USERNAME_MAX
         . " characters: letters, numbers and underscore only.";
}

/** Returns an error message, or "" if the username follows the seeded rules. */
function username_problem(string $u): string
{
    $len = strlen($u);
    if ($len < USERNAME_MIN || $len > USERNAME_MAX || !preg_match(USERNAME_REGEX, $u)) {
        return username_rule_text();
    }
    return "";
}

/** Section 5 authentication-question bank. IDs match the handout's Q1-Q8. */
const AUTH_QUESTIONS = [
    1 => "What was the name of your first pet?",
    2 => "Who was your best friend in elementary school?",
    3 => "Who was your favorite teacher in high school?",
    4 => "What is your mother's maiden first name?",
    5 => "What street did you live on in Grade 1?",
    6 => "What was the first song you learned by heart?",
    7 => "What was the name of your elementary school?",
    8 => "What dish did you cook for the first time?",
];
const ANSWER_MIN = 2;             // answers: 2-50 characters,
const ANSWER_MAX = 50;
const ANSWER_REGEX = '/^\p{L}+(?: \p{L}+)*$/u';   // letters and single spaces only (no double spaces)
const RECOVERY_MAX_WRONG = 3;     // wrong answers before the recovery attempt is cancelled
const RESET_WINDOW_SECONDS = 600; // time allowed to set the new password after the OTP