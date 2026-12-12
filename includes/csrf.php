<?php

/* --------------------------------
   CSRF TOKEN HELPER
--------------------------------- */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


/* Generate CSRF token */

function csrf_token()
{
    if (empty($_SESSION["csrf_token"])) {
        $_SESSION["csrf_token"] = bin2hex(
            random_bytes(32)
        );
    }

    return $_SESSION["csrf_token"];
}


/* Return hidden input */

function csrf_input()
{
    return
        '<input type="hidden" name="csrf_token" value="' .
        htmlspecialchars(
            csrf_token(),
            ENT_QUOTES,
            "UTF-8"
        ) .
        '">';
}


/* Verify CSRF token */

function verify_csrf()
{
    if (
        !isset($_POST["csrf_token"]) ||
        !isset($_SESSION["csrf_token"])
    ) {
        die("Invalid security token.");
    }

    if (
        !hash_equals(
            $_SESSION["csrf_token"],
            $_POST["csrf_token"]
        )
    ) {
        die("Invalid security token.");
    }

    return true;
}

?>