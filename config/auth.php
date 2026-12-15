<?php

function loginRequired()
{
    if (!isset($_SESSION["user"])) {
        $base = function_exists("appBase") ? appBase() : "../";
        header("Location: " . $base . "auth/login.php");
        exit;
    }
}

function roleRequired($role)
{
    loginRequired();

    if ($_SESSION["user"]["role"] !== $role) {
        $base = function_exists("appBase") ? appBase() : "../";
        header("Location: " . $base . "index.php");
        exit;
    }
}

function currentUser()
{
    return $_SESSION["user"] ?? null;
}
