<?php
session_start();
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'resident') {
    header("Location: ../public/index.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Resident Portal - E-Serbisyo Baybay</title>
    <style>
        body { font-family: sans-serif; background: #f0f9ff; display: flex; justify-content: center; align-items: center; height: 100vh; margin: 0; }
        .box { background: white; padding: 40px; border-radius: 16px; text-align: center; box-shadow: 0 6px 20px rgba(0,0,0,0.08); max-width: 420px; }
        h2 { font-family: 'Georgia', serif; color: #1a202c; }
        .btn { display: inline-block; margin-top: 20px; background: #0369a1; color: #fff; padding: 12px 24px; border-radius: 24px; text-decoration: none; font-weight: bold; }
        .btn:hover { background: #075985; }
    </style>
</head>
<body>
    <div class="box">
        <h2>Welcome, <?php echo htmlspecialchars($_SESSION['full_name']); ?>! 🎉</h2>
        <p style="color:#4a5568; font-size:14px;">Naka-record na sa Barangay Admin database ang iyong pag-login mula sa <b><?php echo htmlspecialchars($_SESSION['purok']); ?></b>.</p>
        <a href="../public/logout.php" class="btn">Sign Out</a>
    </div>
</body>
</html>