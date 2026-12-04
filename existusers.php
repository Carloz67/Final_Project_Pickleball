<?php
/* SQL literal helpers are kept in this file so no separate helper file is needed. */
function sqlLiteral($value)
{
    if ($value === null) {
        return "NULL";
    }

    if ($value instanceof DateTimeInterface) {
        $value = $value->format("Y-m-d H:i:s");
    }

    $text = str_replace(array(chr(0), "'"), array("", "''"), (string)$value);
    return "N'" . $text . "'";
}

function sqlInteger($value)
{
    return (string)((int)$value);
}

function sqlDecimal($value)
{
    return number_format((float)$value, 2, ".", "");
}

session_start();

$serverName = "DESKTOP-RPHNGU6\\SQLEXPRESS";
$connectionOptions = [
    "Database" => "DLSU",
    "Uid" => "",
    "PWD" => ""
];
$conn = sqlsrv_connect($serverName, $connectionOptions);
if ($conn == false) {
    die(print_r(sqlsrv_errors(), true));
}

$loginError = "";

if (isset($_GET["logout"]) || ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST["actionType"]) && $_POST["actionType"] == "logout")) {
    $_SESSION = [];
    session_destroy();
    sqlsrv_close($conn);
    header("Location: existusers.php");
    exit();
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $email = isset($_POST["email"]) ? trim((string)$_POST["email"]) : "";
    $pass = isset($_POST["pass"]) ? (string)$_POST["pass"] : "";

    $sql = "SELECT id, role, firstname, lastname, pass FROM FP_USERS WHERE email = " . sqlLiteral($email);
    $result = sqlsrv_query($conn, $sql);

    if ($result != false) {
        $userRow = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC);
        if ($userRow != null) {
            $storedPassword = (string)$userRow["pass"];
            $passwordInfo = password_get_info($storedPassword);
            $passwordAlgorithm = isset($passwordInfo["algoName"]) ? $passwordInfo["algoName"] : "";
            $isPasswordHash = ($passwordAlgorithm != "" && $passwordAlgorithm != "unknown");
            if (isset($passwordInfo["algo"]) && $passwordInfo["algo"] !== 0 && $passwordInfo["algo"] !== null) {
                $isPasswordHash = true;
            }
            $passwordIsValid = $isPasswordHash ? password_verify($pass, $storedPassword) : hash_equals($storedPassword, $pass);

            $storedRole = strtolower(trim((string)$userRow["role"]));
            $detectedRole = "";
            if ($storedRole == "2" || $storedRole == "admin" || $storedRole == "facility_manager" || $storedRole == "facility manager") {
                $detectedRole = "ADMIN";
            } elseif ($storedRole == "1" || $storedRole == "player") {
                $detectedRole = "PLAYER";
            }

            if ($passwordIsValid && $detectedRole != "") {
                session_regenerate_id(true);
                $_SESSION["user_id"] = (int)$userRow["id"];
                $_SESSION["role"] = $detectedRole;
                $_SESSION["fullname"] = trim((string)$userRow["firstname"] . " " . (string)$userRow["lastname"]);

                sqlsrv_close($conn);
                if ($detectedRole == "ADMIN") {
                    header("Location: admin_dashboard.php");
                } else {
                    header("Location: dashboard.php");
                }
                exit();
            }
        }
        $loginError = "Invalid email or password, or the account role is not valid.";
    } else {
        $loginError = "Login query failed.";
    }
}
?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login - PikUrBal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-rbsA2VBKQhggwzxH7pPCaAqO46MgnOM80zW1RWuH61DGLwZJEdK2Kadq2F9CUG65" crossorigin="anonymous">
    <link rel="stylesheet" href="pikurbal-base.css?v=homepage-brand-colors-3">
    <link rel="stylesheet" href="pikurbal-auth-profile.css">
  </head>
  <body>
    <main class="py-5 bg-light min-vh-100 d-flex align-items-center">
      <div class="container py-4">
        <div class="row justify-content-center">
          <div class="col-12 col-md-8 col-lg-5">
            <div class="d-flex align-items-center justify-content-center gap-3 mb-4">
              <img src="33799f79-253e-4e1e-9594-8ae25e28cce7.png" alt="PikUrBal Logo" width="64" height="64" class="rounded-circle bg-white p-1 border border-2 border-primary" style="object-fit: cover;">
              <div>
                <h1 class="fw-bold brand-title mb-0">PikUrBal</h1>
                <p class="small brand-tagline mb-0">Let the Ball Pick You</p>
              </div>
            </div>
            <div class="card shadow-sm border-0 p-4">
              <div class="card-body">
                <h2 class="card-title text-center fw-bold mb-2">Welcome Back</h2>
                <p class="text-center text-muted mb-4">Sign in to open your Player or Admin dashboard.</p>

                <?php if ($loginError != "") { ?>
                <div class="alert alert-danger" role="alert">
                  <?php print $loginError; ?>
                </div>
                <?php } ?>

                <form action="existusers.php" method="POST">
                  <div class="mb-3">
                    <label for="email" class="form-label">Email Address *</label>
                    <input type="email" class="form-control" id="email" name="email" placeholder="you@example.com" required>
                  </div>
                  <div class="mb-4">
                    <label for="pass" class="form-label">Password *</label>
                    <input type="password" class="form-control" id="pass" name="pass" minlength="8" required>
                  </div>
                  <button type="submit" class="btn btn-primary w-100 mb-2">Login</button>
                  <a href="homepage.php" class="btn btn-outline-secondary w-100 mb-3">Back to Homepage</a>
                  <div class="text-center">
                    <p class="mb-0 text-muted small">New user? <a href="newusers.php" class="fw-bold text-decoration-none">Create a Player or Admin account</a></p>
                  </div>
                </form>

              </div>
            </div>
          </div>
        </div>
      </div>
    </main>

    <footer class="py-4 text-center border-top bg-white">
      <p class="mb-0 text-muted">PikUrBal - Let the Ball Pick You &copy; 2026</p>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-kenU1KFdBIe4zVF0s0G1M5b4hcpxyD9F7jL+jjXkk+Q2h455rYXK/7HAuoJl+0I4" crossorigin="anonymous"></script>
  </body>
</html>
<?php
sqlsrv_close($conn);
?>
