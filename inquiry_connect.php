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

$inquirySent = false;
$inquiryError = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $senderName = trim($_POST["name"]);
    $senderEmail = trim($_POST["email"]);
    $message = trim($_POST["message"]);
    $submittedAt = date("Y-m-d H:i:s");

    $sql = "INSERT INTO FP_INQUIRIES (sender_name, sender_email, message, submitted_at) VALUES (" .
        sqlLiteral($senderName) . ", " . sqlLiteral($senderEmail) . ", " .
        sqlLiteral($message) . ", " . sqlLiteral($submittedAt) . ")";
    $result = sqlsrv_query($conn, $sql);

    if ($result != false) {
        $inquirySent = true;
    } else {
        $inquiryError = "Could not send inquiry. Please try again.";
    }
}

$returnPage = "homepage.php";
if (isset($_SESSION["role"])) {
    $r = strtolower(trim((string)$_SESSION["role"]));
    if ($r == "2" || $r == "admin" || $r == "facility_manager") {
        $returnPage = "admin_dashboard.php";
    } else {
        $returnPage = "homepage_member.php";
    }
}
?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Inquiry Sent - PikUrBal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-rbsA2VBKQhggwzxH7pPCaAqO46MgnOM80zW1RWuH61DGLwZJEdK2Kadq2F9CUG65" crossorigin="anonymous">
    <link rel="stylesheet" href="pikurbal-base.css">
    <link rel="stylesheet" href="pikurbal-auth-profile.css">
  </head>
  <body>
    <main class="py-5 bg-light min-vh-100 d-flex align-items-center">
      <div class="container py-4">
        <div class="row justify-content-center">
          <div class="col-12 col-md-8 col-lg-5">
            <div class="card shadow-sm border-0 p-4 text-center">
              <div class="card-body">
                <?php if ($inquirySent) { ?>
                  <div class="alert alert-success mb-4" role="alert">
                    Your inquiry has been submitted!
                  </div>
                  <h2 class="fw-bold mb-2">Message Sent</h2>
                  <p class="text-muted mb-4">Thank you for contacting PikUrBal. Our team will review your message shortly.</p>
                <?php } else { ?>
                  <div class="alert alert-danger mb-4" role="alert">
                    <?php print $inquiryError; ?>
                  </div>
                <?php } ?>
                <a href="<?php print $returnPage; ?>" class="btn btn-primary w-100">Back to Homepage</a>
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
