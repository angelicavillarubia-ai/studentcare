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

  // warn one minute before logging out

/** Character rule for usernames (letters, digits, underscore). Edit if your handout says otherwise. */
const USERNAME_REGEX    = '/^[A-Za-z0-9_]+$/';

function username_rule_text(): string
{
    return "Username must be " . USERNAME_MIN . "-" . USERNAME_MAX
         . " characters: letters, numbers and underscore only.";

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
