<?php
include 'db_connection.php';

$result = $conn->query("SELECT id, password FROM users WHERE password NOT LIKE '\$2%'");
$count = 0;

while ($row = $result->fetch_assoc()) {
    $hashed = password_hash($row['password'], PASSWORD_DEFAULT);
    $conn->query("UPDATE users SET password = '$hashed' WHERE id = {$row['id']}");
    $count++;
    echo "Updated user ID: " . $row['id'] . "<br>";
}

echo "<h3>$count passwords hashed successfully!</h3>";
echo "<a href='Login.php'>Back to Login</a>";
?>