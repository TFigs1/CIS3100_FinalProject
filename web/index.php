<?php
require_once __DIR__.'/includes/showcase.php';
if (showcaseEnabled()) {
    require __DIR__.'/db.php';
    redirect(empty($_SESSION['userid']) ? 'showcase.php' : showcaseHome(currentUser()));
}
require __DIR__ . '/login.php';
