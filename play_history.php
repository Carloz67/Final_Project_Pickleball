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

$sessionRole = isset($_SESSION["role"]) ? strtolower(trim((string)$_SESSION["role"])) : "";
if ($sessionRole == "admin" || $sessionRole == "2" || $sessionRole == "facility_manager" || $sessionRole == "facility manager") {
    header("Location: admin_dashboard.php");
    exit();
}
if ($sessionRole != "player" && $sessionRole != "1") {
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
$historyRows = [];
$historySql = "SELECT B.id, CONCAT('Booking #', B.id) AS receipt_no, B.booking_type, B.activity_name, B.venue_name, B.booking_date AS play_date, B.time_slot, B.slots_booked AS slots_count, B.total_amount AS amount_paid, B.status FROM FP_BOOKINGS B WHERE B.user_id = " . sqlInteger($userId) . " AND B.status IN ('CONFIRMED', 'CANCELLED') ORDER BY B.id DESC";
$historyResult = sqlsrv_query($conn, $historySql);
if ($historyResult != false) {
    while ($r = sqlsrv_fetch_array($historyResult, SQLSRV_FETCH_ASSOC)) {
        $historyRows[] = $r;
    }
}
?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Play History &amp; Receipts - PikUrBal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-rbsA2VBKQhggwzxH7pPCaAqO46MgnOM80zW1RWuH61DGLwZJEdK2Kadq2F9CUG65" crossorigin="anonymous">
    <link rel="stylesheet" href="pikurbal-base.css?v=homepage-brand-colors-3">
    <link rel="stylesheet" href="pikurbal-dashboard.css">
  </head>
  <body class="play-history">
    <main class="py-5 bg-light min-vh-100 d-flex align-items-center">
      <div class="container py-4">
        <div class="row justify-content-center">
          <div class="col-12 col-md-11 col-lg-9">
            <div class="d-flex align-items-center justify-content-center gap-3 mb-4">
              <img src="33799f79-253e-4e1e-9594-8ae25e28cce7.png" alt="PikUrBal Logo" width="64" height="64" class="rounded-circle bg-white p-1 border border-2 border-primary" style="object-fit: cover;">
              <div>
                <h1 class="fw-bold brand-title mb-0">PikUrBal</h1>
                <p class="small brand-tagline mb-0">Let the Ball Pick You</p>
              </div>
            </div>

            <div class="card shadow-sm border-0 p-4">
              <div class="card-body">
                <h2 class="card-title text-center fw-bold mb-2">Play History &amp; Receipts</h2>
                <p class="text-center text-muted mb-4">Your confirmed and cancelled court bookings and Open Play joins.</p>

                <div class="table-responsive mb-4">
                  <table class="table table-bordered align-middle">
                    <thead class="table-light">
                      <tr>
                        <th>Booking #</th>
                        <th>Type</th>
                        <th>Activity / Court</th>
                        <th>Venue</th>
                        <th>Date &amp; Time</th>
                        <th>Slots</th>
                        <th>Amount</th>
                        <th>Status</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php if (count($historyRows) == 0) { ?>
                      <tr>
                        <td colspan="8" class="text-center text-muted">No confirmed or cancelled bookings yet.</td>
                      </tr>
                      <?php } ?>
                      <?php foreach ($historyRows as $h) { ?>
                      <tr>
                        <td class="fw-bold"><?php print $h["receipt_no"]; ?></td>
                        <td><?php print $h["booking_type"]; ?></td>
                        <td><?php print $h["activity_name"]; ?></td>
                        <td><?php print $h["venue_name"]; ?></td>
                        <td><?php print $h["play_date"]; ?> &bull; <?php print $h["time_slot"]; ?></td>
                        <td><?php print $h["slots_count"]; ?></td>
                        <td>P<?php print $h["amount_paid"]; ?></td>
                        <td>
                          <span class="badge <?php if ($h["status"] == "CONFIRMED") { ?>bg-success<?php } else { ?>bg-warning text-dark<?php } ?>">
                            <?php print $h["status"]; ?>
                          </span>
                        </td>
                      </tr>
                      <?php } ?>
                    </tbody>
                  </table>
                </div>

                <div class="d-flex justify-content-between">
                  <a href="dashboard.php" class="btn btn-primary">Back to Dashboard</a>
                  <a href="edit_profile.php" class="btn btn-outline-secondary">Edit Profile</a>
                </div>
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
