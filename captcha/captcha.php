<?php
/**
 * shared/includes/captcha.php
 * Own image CAPTCHA (PHP GD) - section 7, option 2.
 *
 *  - 5 or 6 random characters (no look-alikes such as 0/O or 1/I/l)
 *  - the answer lives ONLY in the server session, never in the page or JS
 *  - compared case-insensitively
 
 *  - single use: the stored answer is destroyed on every check, so a new
 *    image is always needed after an attempt (right or wrong)
 *  - checked on the SERVER by captcha_check(); the browser can't skip it
 */


const CAPTCHA_ALPHABET = "FGHJKMNPQRSTUVWXYZ23456789";
const CAPTCHA_TTL      = 300; // seconds an image stays valid

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/** Make a new code for a form ("login", "signup", "forgot") and remember it. */
function captcha_new(string $form): string
{
    $len  = random_int(5, 6);
    $code = "";
    $max  = strlen(CAPTCHA_ALPHABET) - 1;
    for ($i = 0; $i < $len; $i++) {
        $code .= CAPTCHA_ALPHABET[random_int(0, $max)];
    }
    $_SESSION["captcha"][$form] = ["code" => $code, "time" => time()];
    return $code;
}

/**
 * Server-side check. Always destroys the stored code, pass or fail.
 * Missing, empty, expired or wrong answers all return false.
 */
function captcha_check(string $form, string $answer): bool
{
    $stored = $_SESSION["captcha"][$form] ?? null;
    unset($_SESSION["captcha"][$form]);          // single use

    $answer = trim($answer);
    if (!is_array($stored) || $answer === "") {
        return false;
    }
    if (time() - (int) $stored["time"] > CAPTCHA_TTL) {
        return false;
    }
    return hash_equals(strtolower($stored["code"]), strtolower($answer));
}

/** The HTML block (image + refresh button + answer box) for a form.
 *  $prefix = path from the page to the project root ("" in the root, "../" from a sub-folder). */
function captcha_field_html(string $form, string $prefix = ""): string
{
    $f = htmlspecialchars($form, ENT_QUOTES);
    return '
            <div class="form-group">
                <label> Security check </label>
                <div style="display:flex;align-items:center;gap:10px;margin-bottom:10px;">
                    <img id="captchaImg" data-base="' . htmlspecialchars($prefix, ENT_QUOTES) . 'captcha/captcha_image.php"
                         src="' . htmlspecialchars($prefix, ENT_QUOTES) . 'captcha/captcha_image.php?form=' . $f . '&t=' . time() . '"
                         alt="CAPTCHA" width="170" height="60"
                         style="border:1px solid #d7dce3;border-radius:8px;background:#f5f7fa;">
                    <button type="button" onclick="refreshCaptcha(\'' . $f . '\')" title="Get a new image"
                            style="border:1px solid #d7dce3;background:#fff;border-radius:8px;width:42px;height:42px;cursor:pointer;">
                        <i class="fa-solid fa-rotate"></i>
                    </button>
                </div>
                <div class="input-box">
                    <span class="input-icon"><i class="fa-solid fa-robot"></i></span>
                    <input type="text" name="captcha" maxlength="6" autocomplete="off"
                           autocapitalize="characters" placeholder="Type the characters shown" required>
                </div>
            </div>';
}

/** The small script that powers the refresh button. */
function captcha_script_html(): string
{
    return '
<script>
function refreshCaptcha(form) {
    var img = document.getElementById("captchaImg");
    img.src = img.getAttribute("data-base") + "?form=" + encodeURIComponent(form) + "&t=" + Date.now();
}
</script>';
}