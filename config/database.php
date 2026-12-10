<?php
/**
 * Common Database Connection for Team B – Coaching Class Management System
 */
$host = "localhost";
$username = "root";
$password = "";
$database = "classmate_db";

mysqli_report(MYSQLI_REPORT_OFF);
$conn = mysqli_connect($host, $username, $password, $database);

if (!$conn) {
    die("Database Connection Failed: " . mysqli_connect_error());
}

mysqli_set_charset($conn, "utf8mb4");
?>
