<?php

$servername = "sql207.infinityfree.com";
$username = "if0_43514431";
$password = "SAMA2005";
$database = "if0_43514431_stylemate";

$conn = mysqli_connect(
    $servername,
    $username,
    $password,
    $database
);

if (!$conn) {
    die("Connection Failed: " . mysqli_connect_error());
}