<?php
$host = 'localhost';
$username = 'root';
$password = ''; // Empty by default in Laragon
$database = 'clothingshop';

// Create connection
$conn = new mysqli($host, $username, $password, $database);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
// Optional: Uncomment to confirm connection
// echo "Connected successfully";
?>