<?php

if (PHP_SAPI !== "cli" && !isset($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

function csrfToken()
{
    return $_SESSION["csrf_token"] ?? "";
}

function csrfField()
{
    return '<input type="hidden" name="csrf_token" value="' .
        htmlspecialchars(csrfToken(), ENT_QUOTES, "UTF-8") .
        '">';
}

function verifyCsrf()
{
    if (
        !isset($_POST["csrf_token"], $_SESSION["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    ) {
        http_response_code(403);
        die("Permintaan tidak valid (CSRF token tidak cocok).");
    }
}
