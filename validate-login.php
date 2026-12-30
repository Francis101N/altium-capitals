<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

include('connect.php');
if (file_exists('fns.php')) {
    require_once('fns.php');
}

$username = isset($_POST['username']) ? mysqli_real_escape_string($conn, $_POST['username']) : '';
$password = isset($_POST['password']) ? mysqli_real_escape_string($conn, $_POST['password']) : '';

if (!$username || !$password) {
    $error = 'Enter your username and password to continue';
    include('index.php');
    exit;
}

$query = "SELECT * FROM registration 
          WHERE (username = '$username' AND password = '$password') 
          OR (account_id = '$username' AND password = '$password')";

$result = mysqli_query($conn, $query);

if (!$result) {
    echo 'Cannot run query: ' . mysqli_error($conn);
    exit;
}

$count = mysqli_num_rows($result);
$row = mysqli_fetch_array($result);

if ($count > 0) {
    // Visitor's credentials are correct
    $_SESSION['fullname'] = $row['surname'] . ' ' . $row['firstname'] . ' ' . $row['middlename'];
    $_SESSION['client_email'] = $row['email'];
    $_SESSION['account_user'] = $row['username'];
    $_SESSION['account_id'] = $row['account_id'];

    if (!empty($row['last_login'])) {
        $_SESSION['last_login'] = $row['last_login'];
    } else {
        $_SESSION['last_login'] = 'Never';
    }

    // Update last login column
    $update_lastlogin = date('jS M, Y h:ia');
    $safe_username = mysqli_real_escape_string($conn, $row['username']);
    mysqli_query($conn, "UPDATE registration SET last_login = '$update_lastlogin' WHERE username = '$safe_username'");

    header("Location: redirecting-login.php");
    exit();
} else {
    // Visitor's credentials are not correct
    $error = 'Incorrect username/account ID or password. Please check your credentials and try again.';
    include('signin.php');
    exit();
}