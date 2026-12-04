<?php
/**
 * shared/includes/name_rules.php
 * Handout 4.5 name rules + the 4.10 error messages.
 * Applies to First Name, Middle Name (optional), Family Name and Name Extension (optional).
 *
 * The server runs these checks; the browser's checks are only a convenience.
 */
require_once __DIR__ . "/../../login_security/seed.php";    // NAME_MAX (your seeded maximum)

const NAME_MIN = 2;
const NAME_EXTENSION_CHOICES = ["Jr.", "Sr.", "Other"];     // the dropdown
const NAME_EXTENSION_OTHER   = ["I", "II", "III", "IV", "IX", "X"];   // allowed when "Other" is picked

/**
 * @param string $value    already trimmed
 * @param string $label    "First Name", "Middle Name" or "Family Name"
 * @return string "" when the value is fine, otherwise the exact message to show
 */
function name_part_error(string $value, string $label, bool $required): string
{
    if ($value === "") {
        return $required ? "{$label} is required." : "";
    }

    if (preg_match('/\s{2,}/u', $value)) {
        return "Double space is not allowed.";
    }
    if (preg_match('/\p{N}/u', $value)) {
        return "Numbers are not allowed in {$label}.";
    }
    if (preg_match('/[^\p{L} ]/u', $value)) {                 // anything except letters and a single space
        return "Special characters are not allowed in {$label}.";
    }

    $length = mb_strlen($value);
    if ($length < NAME_MIN) {
        return "{$label} must be at least " . NAME_MIN . " characters.";
    }
    if ($length > NAME_MAX) {
        return "{$label} must be at most " . NAME_MAX . " characters.";
    }

    if (preg_match('/(\p{L})\1\1/iu', $value)) {              // Juaaan and JuAaan
        return "Three consecutive identical letters are not allowed.";
    }

    $firstLetter = mb_substr($value, 0, 1);
    if ($firstLetter !== mb_strtoupper($firstLetter)) {       // juan
        return "First letter of your name must be capital.";
    }
    if ($value === mb_strtoupper($value)) {                   // JUAN
        return "Do not use all capital letters.";
    }

    foreach (explode(" ", $value) as $i => $word) {           // Juan carlo, JuAn
        $head = mb_substr($word, 0, 1);
        $rest = mb_substr($word, 1);
        if ($head !== mb_strtoupper($head)) {
            return $i === 0 ? "First letter of your name must be capital."
                            : "First letter of each word must be capital.";
        }
        if ($rest !== mb_strtolower($rest)) {
            return "Only the first letter of each word may be capital.";
        }
    }
    return "";
}

/**
 * Name Extension: Jr., Sr., or Other + a typed Roman numeral.
 * @return array{0:string,1:string} [value to save, error message]
 */
function name_extension_check(string $choice, string $other): array
{
    if ($choice === "") {
        return ["", ""];
    }
    if (!in_array($choice, NAME_EXTENSION_CHOICES, true)) {   // a faked dropdown value
        return ["", "Please select a valid name extension."];
    }
    if ($choice !== "Other") {
        return [$choice, ""];
    }
    if (!in_array($other, NAME_EXTENSION_OTHER, true)) {
        return ["", "Name Extension must be one of: " . implode(", ", NAME_EXTENSION_OTHER) . "."];
    }
    return [$other, ""];                                      // saved exactly as typed
}

/**
 * Checks all four name fields.
 * @return array<string,string> field => message (empty array = all good)
 */
function name_fields_errors(string $first, string $middle, string $family, string $extChoice, string $extOther): array
{
    $errors = [];
    if (($m = name_part_error($first, "First Name", true)) !== "")   { $errors["first_name"]  = $m; }
    if (($m = name_part_error($middle, "Middle Name", false)) !== "") { $errors["middle_name"] = $m; }
    if (($m = name_part_error($family, "Family Name", true)) !== "")  { $errors["family_name"] = $m; }
    [, $extError] = name_extension_check($extChoice, $extOther);
    if ($extError !== "") { $errors["name_ext"] = $extError; }
    return $errors;
}

/** "Juan Carlo Dela Cruz Jr." - stored in users.name so the rest of the system keeps working. */
function compose_full_name(string $first, string $middle, string $family, string $extValue): string
{
    return trim(implode(" ", array_filter([$first, $middle, $family, $extValue], fn($p) => $p !== "")));
}