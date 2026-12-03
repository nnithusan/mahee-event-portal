<?php
// Copy this file to db.php and fill in your own database values. db.php is git-ignored.
$host   = 'localhost';
$dbname = 'mahee_db';   // exact name from InfinityFree > MySQL Databases
$user   = 'root';        // NO spaces inside the quotes
$pass   = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
} catch (PDOException $e) {
    die("Database connection failed. Please try again later.");
}
