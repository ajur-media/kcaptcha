<?php

error_reporting(E_ALL);

require __DIR__ . '/../vendor/autoload.php';

session_start();

$captcha = new \AJUR\Template\KCaptcha();

$sessionName = session_name();
if (isset($_REQUEST[$sessionName])) {
    $_SESSION['captcha_keystring'] = $captcha->getKeyString();
}

$captcha->display();
