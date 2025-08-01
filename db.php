<?php

$db_server = "localhost";
$db_user = "root";     
$db_pass = "";          
$dbname = "Roadsafe database"; 

// Create connection
$conn = mysqli_connect(
    $db_server,
    $db_user,
    $db_pass,
    $dbname
);

// Check connection (safer method)
if (mysqli_connect_errno()) {
    die("Connection failed: " . mysqli_connect_error());
}
?>