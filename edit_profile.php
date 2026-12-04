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
if (!isset($_SESSION["user_id"])) {
    header("Location: existusers.php");
    exit();
}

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

$userId = $_SESSION["user_id"];
$backDashboard = "dashboard.php";
if (isset($_SESSION["role"])) {
    $r = strtolower(trim((string)$_SESSION["role"]));
    if ($r == "2" || $r == "admin" || $r == "facility_manager") {
        $backDashboard = "admin_dashboard.php";
    }
}

$profileMessage = "";
$profileError = "";

$currentPic = "https://placehold.co/150x150/0d6efd/ffffff?text=User";
$currentEmail = "";
$storedPassword = "";
$currentFirstname = "";
$currentLastname = "";
$currentMobileno = "";
$currentCity = "";
$currentSports = "";
$currentSkill = "Beginner";
$currentBio = "";

$loadSql = "SELECT * FROM FP_USERS WHERE id = " . sqlInteger($userId);
$loadResult = sqlsrv_query($conn, $loadSql);
if ($loadResult != false) {
    $row = sqlsrv_fetch_array($loadResult, SQLSRV_FETCH_ASSOC);
    if ($row != null) {
        $currentEmail = (string)$row["email"];
        $storedPassword = (string)$row["pass"];
        if ($row["profile_pic"] != "") {
            $currentPic = $row["profile_pic"];
        }
        $currentFirstname = $row["firstname"];
        $currentLastname = $row["lastname"];
        $currentMobileno = $row["mobileno"];
        $currentCity = $row["city"];
        $currentSports = $row["preferred_sports"];
        if ($row["skill_level"] != "") {
            $currentSkill = $row["skill_level"];
        }
        $currentBio = $row["bio"];
    }
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $email = isset($_POST["email"]) ? trim((string)$_POST["email"]) : $currentEmail;
    $currentPasswordInput = isset($_POST["current_password"]) ? (string)$_POST["current_password"] : "";
    $newPassword = isset($_POST["new_password"]) ? (string)$_POST["new_password"] : "";
    $confirmPassword = isset($_POST["confirm_password"]) ? (string)$_POST["confirm_password"] : "";
    $emailChanged = strtolower($email) != strtolower($currentEmail);
    $passwordChanged = $newPassword != "";
    $currentEmail = $email;

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 120) {
        $profileError = "Enter a valid email address up to 120 characters.";
    } elseif ($passwordChanged && strlen($newPassword) < 8) {
        $profileError = "Use at least 8 characters for a new password.";
    } elseif ($passwordChanged && $newPassword != $confirmPassword) {
        $profileError = "The new password and confirmation do not match.";
    } elseif (!$passwordChanged && $confirmPassword != "") {
        $profileError = "Enter a new password before confirming it.";
    }

    if ($profileError == "" && ($emailChanged || $passwordChanged)) {
        $passwordInfo = password_get_info($storedPassword);
        $passwordAlgorithm = isset($passwordInfo["algoName"]) ? $passwordInfo["algoName"] : "";
        $isPasswordHash = ($passwordAlgorithm != "" && $passwordAlgorithm != "unknown");
        if (isset($passwordInfo["algo"]) && $passwordInfo["algo"] !== 0 && $passwordInfo["algo"] !== null) {
            $isPasswordHash = true;
        }
        $passwordIsValid = $isPasswordHash
            ? password_verify($currentPasswordInput, $storedPassword)
            : hash_equals($storedPassword, $currentPasswordInput);

        if ($currentPasswordInput == "") {
            $profileError = "Enter your current password to change the email or password.";
        } elseif (!$passwordIsValid) {
            $profileError = "Your current password is not correct.";
        }
    }

    if ($profileError == "" && $emailChanged) {
        $emailCheckSql = "SELECT id FROM FP_USERS WHERE email = " . sqlLiteral($email) . " AND id <> " . sqlInteger($userId);
        $emailCheck = sqlsrv_query($conn, $emailCheckSql);
        if ($emailCheck == false) {
            $profileError = "Could not check whether that email is already in use.";
        } elseif (sqlsrv_fetch_array($emailCheck, SQLSRV_FETCH_ASSOC) != null) {
            $profileError = "That email address is already connected to another account.";
        }
    }

    if ($profileError == "") {
        $firstname = isset($_POST["firstname"]) ? trim((string)$_POST["firstname"]) : "";
        $lastname = isset($_POST["lastname"]) ? trim((string)$_POST["lastname"]) : "";
        $mobileno = isset($_POST["mobileno"]) ? trim((string)$_POST["mobileno"]) : "";
        $city = isset($_POST["city"]) ? trim((string)$_POST["city"]) : "";
        $preferredSports = isset($_POST["preferred_sports"]) ? trim((string)$_POST["preferred_sports"]) : "";
        $skillLevel = isset($_POST["skill_level"]) ? trim((string)$_POST["skill_level"]) : "Beginner";
        $bio = isset($_POST["bio"]) ? trim((string)$_POST["bio"]) : "";
        $newPic = $currentPic;

        if (isset($_POST["profile_pic_url"]) && trim((string)$_POST["profile_pic_url"]) != "") {
            $newPic = trim((string)$_POST["profile_pic_url"]);
        }

        if (isset($_FILES["profile_pic_file"]) && $_FILES["profile_pic_file"]["name"] != "") {
            $uploadDir = "uploads/";
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }
            $fileName = time() . "_" . preg_replace("/[^A-Za-z0-9._-]/", "_", basename($_FILES["profile_pic_file"]["name"]));
            $targetPath = $uploadDir . $fileName;
            if (move_uploaded_file($_FILES["profile_pic_file"]["tmp_name"], $targetPath)) {
                $newPic = $targetPath;
            }
        }

        $updateSql = "UPDATE FP_USERS SET email = " . sqlLiteral($email) . ", firstname = " . sqlLiteral($firstname) . ", lastname = " . sqlLiteral($lastname) .
            ", mobileno = " . sqlLiteral($mobileno) . ", city = " . sqlLiteral($city) .
            ", preferred_sports = " . sqlLiteral($preferredSports) . ", skill_level = " . sqlLiteral($skillLevel) .
            ", bio = " . sqlLiteral($bio) . ", profile_pic = " . sqlLiteral($newPic);
        if ($passwordChanged) {
            $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
            if ($passwordHash == false) {
                $profileError = "Could not secure the new password.";
            } else {
                $updateSql .= ", pass = " . sqlLiteral($passwordHash);
            }
        }
        $updateSql .= " WHERE id = " . sqlInteger($userId);

        if ($profileError == "") {
            $updateResult = sqlsrv_query($conn, $updateSql);
            if ($updateResult != false) {
                $_SESSION["fullname"] = $firstname . " " . $lastname;
                $_SESSION["email"] = $email;
                $profileMessage = "Profile updated.";
                $currentPic = $newPic;
                $currentFirstname = $firstname;
                $currentLastname = $lastname;
                $currentMobileno = $mobileno;
                $currentCity = $city;
                $currentSports = $preferredSports;
                $currentSkill = $skillLevel;
                $currentBio = $bio;
                $storedPassword = $passwordChanged ? $passwordHash : $storedPassword;
            } else {
                $profileError = "Could not update profile. Check the entered details and try again.";
            }
        }
    }
}
?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Edit Profile - PikUrBal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-rbsA2VBKQhggwzxH7pPCaAqO46MgnOM80zW1RWuH61DGLwZJEdK2Kadq2F9CUG65" crossorigin="anonymous">
    <link rel="stylesheet" href="pikurbal-base.css?v=homepage-brand-colors-3">
    <link rel="stylesheet" href="pikurbal-auth-profile.css?v=edit-profile-background-2">
  </head>
  <body class="edit-profile">
    <main class="py-5 bg-light min-vh-100 d-flex align-items-center">
      <div class="container py-4">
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
                <h2 class="card-title text-center fw-bold mb-2">Edit Profile</h2>
                <p class="text-center text-muted mb-4">Update your avatar, preferred sports, skill level, and contact details.</p>

                <?php if ($profileMessage != "") { ?>
                <div class="alert alert-success" role="alert">
                  <?php print $profileMessage; ?>
                </div>
                <?php } ?>

                <?php if ($profileError != "") { ?>
                <div class="alert alert-danger" role="alert">
                  <?php print $profileError; ?>
                </div>
                <?php } ?>

                <div class="text-center mb-4">
                  <img src="<?php print $currentPic; ?>" alt="Profile Picture" width="120" height="120" class="rounded-circle border border-3 border-primary shadow-sm" style="object-fit: cover;">
                </div>

                <form action="edit_profile.php" method="POST" enctype="multipart/form-data">
                  <div class="mb-3">
                    <label for="profile_pic_file" class="form-label">Upload Profile Picture</label>
                    <input type="file" class="form-control" id="profile_pic_file" name="profile_pic_file" accept="image/*">
                  </div>
                  <div class="mb-4">
                    <label for="profile_pic_url" class="form-label">Or Image URL / Path</label>
                  <input type="text" class="form-control" id="profile_pic_url" name="profile_pic_url" value="<?php print htmlspecialchars($currentPic, ENT_QUOTES, "UTF-8"); ?>">
                  </div>

                <fieldset class="account-access-fields mb-4">
                  <legend class="h5 fw-bold mb-1">Account Access</legend>
                  <p class="small text-muted mb-3">Players and facility managers can update their email and password here.</p>
                  <div class="mb-3">
                    <label for="email" class="form-label">Email Address *</label>
                    <input type="email" class="form-control" id="email" name="email" value="<?php print htmlspecialchars($currentEmail, ENT_QUOTES, "UTF-8"); ?>" maxlength="120" autocomplete="email" required>
                  </div>
                  <div class="mb-3">
                    <label for="current_password" class="form-label">Current Password <span class="text-muted fw-normal">(required to change email or password)</span></label>
                    <input type="password" class="form-control" id="current_password" name="current_password" autocomplete="current-password">
                  </div>
                  <div class="row g-3">
                    <div class="col-12 col-md-6">
                      <label for="new_password" class="form-label">New Password</label>
                      <input type="password" class="form-control" id="new_password" name="new_password" minlength="8" autocomplete="new-password" aria-describedby="passwordHelp">
                    </div>
                    <div class="col-12 col-md-6">
                      <label for="confirm_password" class="form-label">Confirm New Password</label>
                      <input type="password" class="form-control" id="confirm_password" name="confirm_password" minlength="8" autocomplete="new-password">
                    </div>
                  </div>
                  <div id="passwordHelp" class="form-text">Leave both new-password fields blank to keep your current password. New passwords need at least 8 characters.</div>
                </fieldset>

                  <div class="row g-3 mb-3">
                    <div class="col-12 col-md-6">
                      <label for="firstname" class="form-label">First Name *</label>
                      <input type="text" class="form-control" id="firstname" name="firstname" value="<?php print $currentFirstname; ?>" required>
                    </div>
                    <div class="col-12 col-md-6">
                      <label for="lastname" class="form-label">Last Name *</label>
                      <input type="text" class="form-control" id="lastname" name="lastname" value="<?php print $currentLastname; ?>" required>
                    </div>
                  </div>
                  <div class="row g-3 mb-3">
                    <div class="col-12 col-md-6">
                      <label for="mobileno" class="form-label">Mobile Number</label>
                      <input type="tel" class="form-control" id="mobileno" name="mobileno" value="<?php print $currentMobileno; ?>">
                    </div>
                    <div class="col-12 col-md-6">
                      <label for="city" class="form-label">City</label>
                      <input type="text" class="form-control" id="city" name="city" value="<?php print $currentCity; ?>">
                    </div>
                  </div>
                  <div class="row g-3 mb-3">
                    <div class="col-12 col-md-6">
                      <label for="preferred_sports" class="form-label">Preferred Sports</label>
                      <input type="text" class="form-control" id="preferred_sports" name="preferred_sports" value="<?php print $currentSports; ?>">
                    </div>
                    <div class="col-12 col-md-6">
                      <label for="skill_level" class="form-label">Skill Level</label>
                      <select class="form-select" id="skill_level" name="skill_level">
                        <option value="Beginner" <?php if ($currentSkill == "Beginner") { ?>selected<?php } ?>>Beginner</option>
                        <option value="Intermediate" <?php if ($currentSkill == "Intermediate") { ?>selected<?php } ?>>Intermediate</option>
                        <option value="Advanced" <?php if ($currentSkill == "Advanced") { ?>selected<?php } ?>>Advanced</option>
                      </select>
                    </div>
                  </div>
                  <div class="mb-4">
                    <label for="bio" class="form-label">Short Bio</label>
                    <textarea class="form-control" id="bio" name="bio" rows="2" maxlength="280"><?php print $currentBio; ?></textarea>
                  </div>

                  <button type="submit" class="btn btn-primary w-100 mb-3">Save Changes</button>
                  <div class="text-center">
                    <a href="<?php print $backDashboard; ?>" class="text-decoration-none fw-bold small">Back to Dashboard</a>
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
