<?php
/**
 * Page header + navigation. Set before including:
 *   $pageTitle  (string)   - <title> text
 *   $bodyClass  (string)   - optional
 */
$pageTitle = $pageTitle ?? 'RS CAR RENTAL';
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title><?= e($pageTitle) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Lexend:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="icon" type="image/png" href="images/favicon.png">
<link rel="stylesheet" href="css/style.css">
</head>
<body<?= !empty($bodyClass) ? ' class="' . e($bodyClass) . '"' : '' ?>>
<?php require __DIR__ . '/navbar.php'; ?>
