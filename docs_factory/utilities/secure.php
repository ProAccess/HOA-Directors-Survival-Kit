<?php
// Provides security services
function genHash($str1, $str2)
{    // Generate a unique hash from two strings (password and email in the case of user login)
    $salt = "498#2D83B631%3800EBD!801600D*7E3CC13"; // Create a unique salt.
    return hash('sha512', $salt . $str1 . $str2);    // Create the unique user password reset key
}
