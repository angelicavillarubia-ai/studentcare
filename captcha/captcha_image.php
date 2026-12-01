<?php
/**
 * captcha_image.php?form=login|signup|forgot
 * Draws a NEW CAPTCHA image every time it is requested and stores the
 * answer in the session. Needs PHP's GD extension (on in XAMPP by default).
 */
ini_set("display_errors", "0");   // a PHP notice inside a PNG would break the image
ob_start();                       // swallow any stray output before the image

require_once __DIR__ . "/captcha.php";

$form = $_GET["form"] ?? "";
if (!in_array($form, ["login", "signup", "forgot"], true)) {
    http_response_code(400);
    exit();
}
if (!function_exists("imagecreatetruecolor")) {
    http_response_code(500);
    exit("GD extension is not enabled.");
}

$code = captcha_new($form);

$W = 170;
$H = 60;
$img = imagecreatetruecolor($W, $H);
imagealphablending($img, true);
imagefill($img, 0, 0, imagecolorallocate($img, 245, 247, 250));

/* noise lines behind the text */
for ($i = 0; $i < 6; $i++) {
    $c = imagecolorallocate($img, random_int(150, 215), random_int(150, 215), random_int(170, 230));
    imagesetthickness($img, random_int(1, 2));
    imageline($img, random_int(0, $W), random_int(0, $H), random_int(0, $W), random_int(0, $H), $c);
}

/* characters: built-in font, enlarged, rotated and jittered */
$len  = strlen($code);
$slot = ($W - 16) / $len;
for ($i = 0; $i < $len; $i++) {
    $cw = 9;
    $ch = 15;

    $tmp = imagecreatetruecolor($cw, $ch);
    imagealphablending($tmp, false);
    imagesavealpha($tmp, true);
    imagefill($tmp, 0, 0, imagecolorallocatealpha($tmp, 0, 0, 0, 127));
    $ink = imagecolorallocate($tmp, random_int(10, 90), random_int(10, 90), random_int(20, 120));
    imagestring($tmp, 5, 0, 0, $code[$i], $ink);

    $scale = random_int(26, 34) / 10;
    $sw = (int) ($cw * $scale);
    $sh = (int) ($ch * $scale);
    $big = imagecreatetruecolor($sw, $sh);
    imagealphablending($big, false);
    imagesavealpha($big, true);
    imagefill($big, 0, 0, imagecolorallocatealpha($big, 0, 0, 0, 127));
    imagecopyresampled($big, $tmp, 0, 0, 0, 0, $sw, $sh, $cw, $ch);

    $rot = imagerotate($big, random_int(-28, 28), imagecolorallocatealpha($big, 0, 0, 0, 127));
    imagealphablending($rot, false);
    imagesavealpha($rot, true);

    $x = (int) (8 + $i * $slot + random_int(0, 4));
    $y = (int) (($H - imagesy($rot)) / 2 + random_int(-4, 4));
    imagecopy($img, $rot, $x, $y, 0, 0, imagesx($rot), imagesy($rot));
}

/* wave distortion */
$out   = imagecreatetruecolor($W, $H);
imagefill($out, 0, 0, imagecolorallocate($out, 245, 247, 250));
$phase = random_int(0, 628) / 100;
$amp   = random_int(2, 4);
for ($x = 0; $x < $W; $x++) {
    $dy = (int) round(sin($x / 11 + $phase) * $amp);
    imagecopy($out, $img, $x, $dy, $x, 0, 1, $H);
}
$img = $out;

/* noise lines and dots over the text */
for ($i = 0; $i < 3; $i++) {
    $c = imagecolorallocate($img, random_int(60, 150), random_int(60, 150), random_int(80, 170));
    imagesetthickness($img, 1);
    imageline($img, random_int(0, 30), random_int(0, $H), random_int($W - 30, $W), random_int(0, $H), $c);
}
for ($i = 0; $i < 140; $i++) {
    $c = imagecolorallocate($img, random_int(90, 200), random_int(90, 200), random_int(90, 200));
    imagesetpixel($img, random_int(0, $W - 1), random_int(0, $H - 1), $c);
}

ob_end_clean();
header("Content-Type: image/png");
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
imagepng($img);