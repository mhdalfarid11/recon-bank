
<?php

require_once __DIR__ . '/../app/services/AuthService.php';

AuthService::logout();

header('Location: index.php');
exit;
