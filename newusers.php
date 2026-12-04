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

$serverName = "DESKTOP-RPHNGU6\SQLEXPRESS";
$connectionOptions = [
    "Database" => "DLSU",
    "Uid" => "",
    "PWD" => ""
];
$conn = sqlsrv_connect($serverName, $connectionOptions);
if ($conn == false) {
    die(print_r(sqlsrv_errors(), true));
}

$accountCreated = false;
$registerError = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $email = trim($_POST["email"]);
    $pass = isset($_POST["pass"]) ? (string)$_POST["pass"] : "";
    $username = trim($_POST["username"]);
    $firstname = trim($_POST["firstname"]);
    $lastname = trim($_POST["lastname"]);
    $mobileno = trim($_POST["mobileno"]);
    $birthdate = $_POST["birthdate"];
    $country = trim($_POST["country"]);
    $city = trim($_POST["city"]);
    $preferredSports = trim($_POST["preferred_sports"]);
    $skillLevel = $_POST["skill_level"];
    $bio = trim($_POST["bio"]);
    $role = isset($_POST["role"]) ? trim((string)$_POST["role"]) : "";
    $profilePic = "https://placehold.co/150x150/0d6efd/ffffff?text=User";

    if ($role != "1" && $role != "2") {
        $registerError = "Please choose a valid account role.";
    } else {
        $passwordHash = $pass;
        $sql = "INSERT INTO FP_USERS (email, pass, username, firstname, lastname, mobileno, birthdate, country, city, preferred_sports, skill_level, bio, role, profile_pic) VALUES (" .
            sqlLiteral($email) . ", " . sqlLiteral($passwordHash) . ", " . sqlLiteral($username) . ", " .
            sqlLiteral($firstname) . ", " . sqlLiteral($lastname) . ", " . sqlLiteral($mobileno) . ", " .
            sqlLiteral($birthdate) . ", " . sqlLiteral($country) . ", " . sqlLiteral($city) . ", " .
            sqlLiteral($preferredSports) . ", " . sqlLiteral($skillLevel) . ", " . sqlLiteral($bio) . ", " .
            sqlInteger($role) . ", " . sqlLiteral($profilePic) . ")";
        $result = sqlsrv_query($conn, $sql);

        if ($result != false) {
            $accountCreated = true;
        } else {
            $registerError = "Could not create account. Please check your details and try again.";
        }
    }
}
?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Register - PikUrBal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-rbsA2VBKQhggwzxH7pPCaAqO46MgnOM80zW1RWuH61DGLwZJEdK2Kadq2F9CUG65" crossorigin="anonymous">
    <link rel="stylesheet" href="pikurbal-base.css?v=homepage-brand-colors-3">
    <link rel="stylesheet" href="pikurbal-auth-profile.css">
  </head>
  <body>
    <main class="py-5 bg-light">
      <div class="container">
        <div class="row justify-content-center">
          <div class="col-12 col-md-8 col-lg-7">
            <div class="d-flex align-items-center justify-content-center gap-3 mb-4">
              <img src="33799f79-253e-4e1e-9594-8ae25e28cce7.png" alt="PikUrBal Logo" width="64" height="64" class="rounded-circle bg-white p-1 border border-2 border-primary" style="object-fit: cover;">
              <div>
                <h1 class="fw-bold brand-title mb-0">PikUrBal</h1>
                <p class="small brand-tagline mb-0">Let the Ball Pick You</p>
              </div>
            </div>
            <div class="card shadow-sm border-0 p-4">
              <div class="card-body">
                <?php if ($accountCreated) { ?>
                <div class="text-center py-3">
                  <div class="alert alert-success mb-4" role="alert">
                    Your account has been created!
                  </div>
                  <h2 class="fw-bold mb-2">Account Created</h2>
                  <p class="text-muted mb-4">You can now sign in with your new PikUrBal account.</p>
                  <a href="existusers.php" class="btn btn-primary w-100 mb-2">Go to Login Page</a>
                  <a href="homepage.php" class="btn btn-outline-secondary w-100">Back to Homepage</a>
                </div>
                <?php } else { ?>
                <h2 class="card-title text-center fw-bold mb-2">Create Account</h2>
                <p class="text-center text-muted mb-4">Register as a Player or Facility Manager / Admin.</p>

                <?php if ($registerError != "") { ?>
                <div class="alert alert-danger" role="alert">
                  <?php print $registerError; ?>
                </div>
                <?php } ?>

                <form action="newusers.php" method="POST">
                  <h5 class="fw-bold mb-3 border-bottom pb-2">1) Account Information</h5>
                  <div class="mb-3">
                    <label for="email" class="form-label">Email *</label>
                    <input type="email" class="form-control" id="email" name="email" placeholder="you@example.com" required>
                  </div>
                  <div class="mb-3">
                    <label for="pass" class="form-label">Password *</label>
                    <input type="password" class="form-control" id="pass" name="pass" minlength="8" required>
                    <div class="form-text">At least 8 characters</div>
                  </div>
                  <div class="mb-4">
                    <label for="username" class="form-label">Username *</label>
                    <input type="text" class="form-control" id="username" name="username" required>
                  </div>

                  <h5 class="fw-bold mb-3 border-bottom pb-2">2) Player &amp; Personal Details</h5>
                  <div class="row g-3 mb-3">
                    <div class="col-12 col-md-6">
                      <label for="firstname" class="form-label">First Name *</label>
                      <input type="text" class="form-control" id="firstname" name="firstname" maxlength="50" required>
                    </div>
                    <div class="col-12 col-md-6">
                      <label for="lastname" class="form-label">Last Name *</label>
                      <input type="text" class="form-control" id="lastname" name="lastname" maxlength="50" required>
                    </div>
                  </div>
                  <div class="row g-3 mb-3">
                    <div class="col-12 col-md-6">
                      <label for="mobileno" class="form-label">Mobile Number</label>
                      <input type="tel" class="form-control" id="mobileno" name="mobileno" placeholder="09XX XXX XXXX">
                    </div>
                    <div class="col-12 col-md-6">
                      <label for="birthdate" class="form-label">Birth Date</label>
                      <input type="date" class="form-control" id="birthdate" name="birthdate">
                    </div>
                  </div>
                  <div class="row g-3 mb-3">
                    <div class="col-12 col-md-6">
                      <label for="country" class="form-label">Country / Region *</label>
                      <input type="text" class="form-control" id="country" name="country" placeholder="Philippines" required>
                    </div>
                    <div class="col-12 col-md-6">
                      <label for="city" class="form-label">City</label>
                      <input type="text" class="form-control" id="city" name="city" placeholder="City">
                    </div>
                  </div>
                  <div class="row g-3 mb-3">
                    <div class="col-12 col-md-6">
                      <label for="preferred_sports" class="form-label">Preferred Sports</label>
                      <input type="text" class="form-control" id="preferred_sports" name="preferred_sports" placeholder="Pickleball, Tennis">
                    </div>
                    <div class="col-12 col-md-6">
                      <label for="skill_level" class="form-label">Skill Level</label>
                      <select class="form-select" id="skill_level" name="skill_level">
                        <option value="Beginner" selected>Beginner</option>
                        <option value="Intermediate">Intermediate</option>
                        <option value="Advanced">Advanced</option>
                      </select>
                    </div>
                  </div>
                  <div class="mb-4">
                    <label for="bio" class="form-label">Short Bio</label>
                    <textarea class="form-control" id="bio" name="bio" rows="2" maxlength="280" placeholder="Tell us about your playing style or experience"></textarea>
                  </div>

                  <h5 class="fw-bold mb-3 border-bottom pb-2">3) Account Role</h5>
                  <div class="mb-4">
                    <div class="form-check form-check-inline">
                      <input class="form-check-input" type="radio" name="role" id="rolePlayer" value="1" checked>
                      <label class="form-check-label" for="rolePlayer">Player</label>
                    </div>
                    <div class="form-check form-check-inline">
                      <input class="form-check-input" type="radio" name="role" id="roleVenue" value="2">
                      <label class="form-check-label" for="roleVenue">Facility Manager / Admin</label>
                    </div>
                  </div>

                  <button type="submit" class="btn btn-success w-100 mb-2">Create Account</button>
                  <a href="homepage.php" class="btn btn-outline-secondary w-100 mb-3">Back to Homepage</a>
                  <div class="text-center">
                    <p class="mb-0 text-muted small">Already have an account? <a href="existusers.php" class="fw-bold text-decoration-none">Login as Existing User</a></p>
                  </div>
                </form>
                <?php } ?>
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
