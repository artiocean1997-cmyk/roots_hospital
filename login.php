<?php
// C:\xampp\htdocs\roots_hospital\login.php
require_once __DIR__ . '/config/db.php';

$error = '';

if (isset($_SESSION['user_id'])) {
    header("Location: " . BASE_URL . "/dashboard");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = clean_input($conn, $_POST['email'] ?? '');
    $password = clean_input($conn, $_POST['password'] ?? '');

    if (!empty($email) && !empty($password)) {
        // Hash password check using standard md5 or direct verification matching database
        $sql = "SELECT id, name, email, password, role FROM users WHERE (LOWER(email) = LOWER('$email') OR LOWER(username) = LOWER('$email')) AND status = 'active' LIMIT 1";
        $result = mysqli_query($conn, $sql);

        if ($result && mysqli_num_rows($result) === 1) {
            $user = mysqli_fetch_assoc($result);
            $hashedInput = md5($password);

            if ($user['password'] === $hashedInput || $user['password'] === $password) {
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_name'] = $user['name'];
                $_SESSION['user_email'] = $user['email'];
                $_SESSION['user_role'] = $user['role'];

                // Load permissions for doctor or staff
                $_SESSION['user_permissions'] = [];
                $userEmail = clean_input($conn, $user['email']);
                $docQ = mysqli_query($conn, "SELECT id, role FROM doctors WHERE LOWER(email_personal) = LOWER('$userEmail') LIMIT 1");
                if ($docQ && mysqli_num_rows($docQ) > 0) {
                    $docRow = mysqli_fetch_assoc($docQ);
                    $docId = intval($docRow['id']);
                    $docType = ($docRow['role'] === 'Staff') ? 'staff' : 'doctor';
                    $_SESSION['doctor_id'] = $docId;

                    $pRes = mysqli_query($conn, "SELECT * FROM user_permissions WHERE entity_id = $docId AND user_type = '$docType'");
                    if ($pRes) {
                        while ($p = mysqli_fetch_assoc($pRes)) {
                            $_SESSION['user_permissions'][$p['module_name']] = $p;
                        }
                    }
                }

                log_activity('login', 'Auth', 'Logged in');
                header("Location: " . BASE_URL . "/dashboard");
                exit();
            } else {
                $error = "Invalid password. Please check your credentials.";
                log_activity('login', 'Auth', 'Failed login: wrong password', [
                    'status' => 'failed', 'user_id' => $user['id'], 'user_name' => $user['name'], 'user_role' => $user['role'],
                ]);
            }
        } else {
            $error = "User not found with this email.";
            log_activity('login', 'Auth', "Failed login: unknown user '" . ($_POST['email'] ?? '') . "'", ['status' => 'failed']);
        }
    } else {
        $error = "Please enter both email and password.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | Root Dental Hospital</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background: linear-gradient(135deg, #0b192c 0%, #1e3e62 50%, #000000 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
        }

        .login-card {
            background: #ffffff;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.45);
            max-width: 440px;
            width: 100%;
        }

        .login-header {
            background: linear-gradient(135deg, #0f62fe 0%, #0043ce 100%);
            padding: 2.2rem 2rem 1.8rem;
            text-align: center;
            color: #ffffff;
        }

        .logo-circle {
            width: 64px;
            height: 64px;
            background: rgba(255, 255, 255, 0.18);
            border-radius: 16px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            margin-bottom: 1rem;
            backdrop-filter: blur(4px);
        }

        .form-floating>.form-control:focus~label,
        .form-floating>.form-control:not(:placeholder-shown)~label {
            color: #0f62fe;
        }

        .form-control:focus {
            border-color: #0f62fe;
            box-shadow: 0 0 0 0.25rem rgba(15, 98, 254, 0.15);
        }

        .btn-brand {
            background: linear-gradient(135deg, #0f62fe 0%, #0043ce 100%);
            color: #ffffff;
            border: none;
            padding: 0.8rem;
            font-weight: 600;
            border-radius: 10px;
            transition: all 0.2s;
        }

        .btn-brand:hover {
            background: linear-gradient(135deg, #0050e6 0%, #002d9c 100%);
            color: #ffffff;
            box-shadow: 0 8px 18px rgba(15, 98, 254, 0.35);
        }
    </style>
</head>

<body>

    <div class="login-card">
        <div class="login-header">
            <div class="logo-circle">
                <i class="fa-solid fa-tooth"></i>
            </div>
            <h4 class="fw-bold mb-1">Root Dental Hospital</h4>
        </div>

        <div class="p-4 p-md-4">
            <?php if (!empty($error)): ?>
                <div class="alert alert-danger py-2 small d-flex align-items-center" role="alert">
                    <i class="fa-solid fa-circle-exclamation me-2"></i>
                    <div><?php echo htmlspecialchars($error); ?></div>
                </div>
            <?php endif; ?>

            <form method="POST" action="">
                <div class="mb-3">
                    <label class="form-label text-muted small fw-semibold">Email or Username</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0 text-muted"><i class="fa-regular fa-envelope"></i></span>
                        <input type="text" name="email" class="form-control border-start-0 ps-0" placeholder="name@domain.com" value="" required>
                    </div>
                </div>

                <div class="mb-3">
                    <div class="d-flex justify-content-between">
                        <label class="form-label text-muted small fw-semibold">Password</label>
                    </div>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0 text-muted"><i class="fa-solid fa-lock"></i></span>
                        <input type="password" name="password" id="loginPasswordInput" class="form-control border-start-0 border-end-0 ps-0" placeholder="••••••••" value="" required>
                        <button type="button" class="btn bg-light border border-start-0 text-muted" onclick="toggleLoginPassword()" aria-label="Toggle password visibility">
                            <i class="fa-regular fa-eye" id="loginPasswordEyeIcon"></i>
                        </button>
                    </div>
                    <script>
                        function toggleLoginPassword() {
                            const input = document.getElementById('loginPasswordInput');
                            const icon = document.getElementById('loginPasswordEyeIcon');
                            if (!input || !icon) return;
                            const isPwd = input.type === 'password';
                            input.type = isPwd ? 'text' : 'password';
                            icon.classList.toggle('fa-eye', !isPwd);
                            icon.classList.toggle('fa-eye-slash', isPwd);
                        }
                    </script>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="remember" checked>
                        <label class="form-check-label text-muted small" for="remember">
                            Remember Me
                        </label>
                    </div>
                </div>

                <button type="submit" class="btn btn-brand w-100 mb-3">
                    <i class="fa-solid fa-right-to-bracket me-2"></i> Sign In
                </button>
            </form>
        </div>
    </div>

</body>

</html>