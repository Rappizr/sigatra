<?php
/*
==================================================
 SIGATRA V2 - KONEKSI DATABASE
==================================================
*/

date_default_timezone_set("Asia/Jakarta");

$host     = "sql205.infinityfree.com";
$database = "if0_43635647_sigatra_db";
$username = "if0_43635647";
$password = "BelqisRavellya";

try {

    $db = new PDO(
        "mysql:host=$host;port=3306;dbname=$database;charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false
        ]
    );

} catch (PDOException $e) {

    error_log("SIGATRA V2: " . $e->getMessage());

    http_response_code(500);

    exit("Koneksi database SIGATRA gagal.");
}