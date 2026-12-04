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
$statusMessage = "";
$statusType = "success";

$profilePic = "https://placehold.co/150x150/0d6efd/ffffff?text=User";
$playerName = "";
$playerSkill = "Beginner";
$userRes = sqlsrv_query($conn, "SELECT * FROM FP_USERS WHERE id = " . sqlInteger($userId));
if ($userRes == false) {
    sqlsrv_close($conn);
    header("Location: existusers.php");
    exit();
}
$userRow = sqlsrv_fetch_array($userRes, SQLSRV_FETCH_ASSOC);
if ($userRow == null) {
    sqlsrv_close($conn);
    header("Location: existusers.php?logout=1");
    exit();
}
$storedRole = strtolower(trim((string)$userRow["role"]));
if ($storedRole == "2" || $storedRole == "admin" || $storedRole == "facility_manager" || $storedRole == "facility manager") {
    sqlsrv_close($conn);
    header("Location: admin_dashboard.php");
    exit();
}
if ($storedRole != "1" && $storedRole != "player") {
    sqlsrv_close($conn);
    header("Location: existusers.php?logout=1");
    exit();
}
if ($userRow["profile_pic"] != "") {
    $profilePic = $userRow["profile_pic"];
}
$playerName = $userRow["firstname"] . " " . $userRow["lastname"];
if ($userRow["skill_level"] != "") {
    $playerSkill = $userRow["skill_level"];
}

$selectedDate = isset($_GET["filterDate"]) && $_GET["filterDate"] != "" ? $_GET["filterDate"] : date("Y-m-d");
$selectedCourtId = isset($_GET["courtId"]) ? (int)$_GET["courtId"] : 0;
$selectedSlotId = 0;
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (isset($_POST["filterDate"]) && preg_match("/^\d{4}-\d{2}-\d{2}$/", (string)$_POST["filterDate"])) {
        $selectedDate = $_POST["filterDate"];
    }
    if (isset($_POST["courtId"])) {
        $selectedCourtId = (int)$_POST["courtId"];
    }
    if (isset($_POST["slotId"])) {
        $selectedSlotId = (int)$_POST["slotId"];
    }
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $actionType = isset($_POST["actionType"]) ? $_POST["actionType"] : "";

    if ($actionType == "filter_court_slots") {
        $statusMessage = "Available times updated for your selection.";
        $statusType = "info";
    } elseif ($actionType == "book_court_slot") {
        $slotId = (int)$_POST["slotId"];
        $slotsQty = max(1, (int)$_POST["slotsQty"]);

        $slotCheckSql = "SELECT TS.*, C.court_name, C.location, C.hourly_rate FROM FP_TIME_SLOTS TS INNER JOIN FP_COURTS C ON TS.court_id = C.id WHERE TS.id = " . sqlInteger($slotId) . " AND TS.slot_date = " . sqlLiteral($selectedDate);
        if ($selectedCourtId > 0) {
            $slotCheckSql .= " AND TS.court_id = " . sqlInteger($selectedCourtId);
        }
        $slotCheck = sqlsrv_query($conn, $slotCheckSql);
        $slotData = $slotCheck != false ? sqlsrv_fetch_array($slotCheck, SQLSRV_FETCH_ASSOC) : null;

        if ($slotData != null) {
            $available = (int)$slotData["total_slots"] - (int)$slotData["booked_slots"];
            if ($slotData["status"] == "OPEN" && $slotsQty <= $available) {
                $totalPrice = $slotsQty * (float)$slotData["hourly_rate"];
                $receiptNo = "PKB-" . date("Ymd") . "-" . rand(1000, 9999);
                $bookingSql = "INSERT INTO FP_BOOKINGS (user_id, booking_type, reference_id, activity_name, venue_name, booking_date, time_slot, slots_booked, total_amount, status) VALUES (" .
                    sqlInteger($userId) . ", 'COURT', " . sqlInteger($slotId) . ", " . sqlLiteral($slotData["court_name"]) . ", " .
                    sqlLiteral($slotData["location"]) . ", " . sqlLiteral($slotData["slot_date"]) . ", " .
                    sqlLiteral($slotData["time_slot"]) . ", " . sqlInteger($slotsQty) . ", " . sqlDecimal($totalPrice) . ", 'CONFIRMED')";
                $insBooking = sqlsrv_query($conn, $bookingSql);
                $updateSlotSql = "UPDATE FP_TIME_SLOTS SET booked_slots = booked_slots + " . sqlInteger($slotsQty) . " WHERE id = " . sqlInteger($slotId);
                sqlsrv_query($conn, $updateSlotSql);
                $historySql = "INSERT INTO FP_PLAY_HISTORY (receipt_no, user_id, booking_type, activity_name, venue_name, play_date, time_slot, slots_count, amount_paid, status) VALUES (" .
                    sqlLiteral($receiptNo) . ", " . sqlInteger($userId) . ", 'COURT', " . sqlLiteral($slotData["court_name"]) . ", " .
                    sqlLiteral($slotData["location"]) . ", " . sqlLiteral($slotData["slot_date"]) . ", " .
                    sqlLiteral($slotData["time_slot"]) . ", " . sqlInteger($slotsQty) . ", " . sqlDecimal($totalPrice) . ", 'CONFIRMED')";
                sqlsrv_query($conn, $historySql);
                if ($insBooking != false) {
                    $statusMessage = "Court booked ($slotsQty slot/s). Receipt: $receiptNo.";
                    $statusType = "success";
                }
            } else {
                $statusMessage = "Not enough open slots available for this time slot.";
                $statusType = "danger";
            }
        } else {
            $statusMessage = "That court time is not available for the selected date. Choose another time.";
            $statusType = "danger";
        }
    } elseif ($actionType == "join_open_play") {
        $playId = (int)$_POST["playId"];
        $slotsQty = max(1, (int)$_POST["slotsQty"]);

        $playCheck = sqlsrv_query($conn, "SELECT * FROM FP_OPEN_PLAYS WHERE id = " . sqlInteger($playId));
        $playData = $playCheck != false ? sqlsrv_fetch_array($playCheck, SQLSRV_FETCH_ASSOC) : null;

        if ($playData != null) {
            $available = (int)$playData["max_slots"] - (int)$playData["booked_slots"];
            if ($slotsQty <= $available) {
                $totalPrice = $slotsQty * (float)$playData["fee"];
                $receiptNo = "PKB-" . date("Ymd") . "-" . rand(1000, 9999);
                $bookingSql = "INSERT INTO FP_BOOKINGS (user_id, booking_type, reference_id, activity_name, venue_name, booking_date, time_slot, slots_booked, total_amount, status) VALUES (" .
                    sqlInteger($userId) . ", 'OPEN_PLAY', " . sqlInteger($playId) . ", " . sqlLiteral($playData["title"]) . ", " .
                    sqlLiteral($playData["venue_name"]) . ", " . sqlLiteral($playData["play_date"]) . ", " .
                    sqlLiteral($playData["time_slot"]) . ", " . sqlInteger($slotsQty) . ", " . sqlDecimal($totalPrice) . ", 'CONFIRMED')";
                $insPlay = sqlsrv_query($conn, $bookingSql);
                $updatePlaySql = "UPDATE FP_OPEN_PLAYS SET booked_slots = booked_slots + " . sqlInteger($slotsQty) . " WHERE id = " . sqlInteger($playId);
                sqlsrv_query($conn, $updatePlaySql);
                $historySql = "INSERT INTO FP_PLAY_HISTORY (receipt_no, user_id, booking_type, activity_name, venue_name, play_date, time_slot, slots_count, amount_paid, status) VALUES (" .
                    sqlLiteral($receiptNo) . ", " . sqlInteger($userId) . ", 'OPEN_PLAY', " . sqlLiteral($playData["title"]) . ", " .
                    sqlLiteral($playData["venue_name"]) . ", " . sqlLiteral($playData["play_date"]) . ", " .
                    sqlLiteral($playData["time_slot"]) . ", " . sqlInteger($slotsQty) . ", " . sqlDecimal($totalPrice) . ", 'CONFIRMED')";
                sqlsrv_query($conn, $historySql);
                if ($insPlay != false) {
                    $statusMessage = "Joined " . $playData["title"] . " ($slotsQty slot/s). Receipt: $receiptNo.";
                    $statusType = "success";
                }
            } else {
                $statusMessage = "Only $available slot(s) remaining for this Open Play.";
                $statusType = "danger";
            }
        }
    } elseif ($actionType == "cancel_booking") {
        $bookingId = (int)$_POST["bookingId"];
        $bCheckSql = "SELECT * FROM FP_BOOKINGS WHERE id = " . sqlInteger($bookingId) . " AND user_id = " . sqlInteger($userId);
        $bCheck = sqlsrv_query($conn, $bCheckSql);
        $bRow = $bCheck != false ? sqlsrv_fetch_array($bCheck, SQLSRV_FETCH_ASSOC) : null;

        if ($bRow != null) {
            if ($bRow["booking_type"] == "COURT") {
                $qty = sqlInteger($bRow["slots_booked"]);
                $referenceId = sqlInteger($bRow["reference_id"]);
                $releaseSql = "UPDATE FP_TIME_SLOTS SET booked_slots = CASE WHEN booked_slots - " . $qty . " < 0 THEN 0 ELSE booked_slots - " . $qty . " END WHERE id = " . $referenceId;
                sqlsrv_query($conn, $releaseSql);
            } elseif ($bRow["booking_type"] == "OPEN_PLAY") {
                $qty = sqlInteger($bRow["slots_booked"]);
                $referenceId = sqlInteger($bRow["reference_id"]);
                $releaseSql = "UPDATE FP_OPEN_PLAYS SET booked_slots = CASE WHEN booked_slots - " . $qty . " < 0 THEN 0 ELSE booked_slots - " . $qty . " END WHERE id = " . $referenceId;
                sqlsrv_query($conn, $releaseSql);
            }
            $cancelSql = "UPDATE FP_BOOKINGS SET status = 'CANCELLED' WHERE id = " . sqlInteger($bookingId) . " AND user_id = " . sqlInteger($userId);
            sqlsrv_query($conn, $cancelSql);
            $receiptNo = "CNL-" . date("Ymd") . "-" . rand(1000, 9999);
            $historySql = "INSERT INTO FP_PLAY_HISTORY (receipt_no, user_id, booking_type, activity_name, venue_name, play_date, time_slot, slots_count, amount_paid, status) VALUES (" .
                sqlLiteral($receiptNo) . ", " . sqlInteger($userId) . ", " . sqlLiteral($bRow["booking_type"]) . ", " .
                sqlLiteral($bRow["activity_name"]) . ", " . sqlLiteral($bRow["venue_name"]) . ", " .
                sqlLiteral($bRow["booking_date"]) . ", " . sqlLiteral($bRow["time_slot"]) . ", " . sqlInteger($bRow["slots_booked"]) . ", 0.00, 'CANCELLED')";
            sqlsrv_query($conn, $historySql);
            $statusMessage = "Booking cancelled and slot(s) released.";
            $statusType = "warning";
        }
    }
}

$courtSql = "SELECT * FROM FP_COURTS WHERE status = 'ACTIVE' ORDER BY court_name ASC";
$courtRes = sqlsrv_query($conn, $courtSql);
$filteredCourts = [];
if ($courtRes != false) {
    while ($c = sqlsrv_fetch_array($courtRes, SQLSRV_FETCH_ASSOC)) {
        $filteredCourts[] = $c;
    }
}

$slotDateSql = sqlLiteral($selectedDate);
$slotSql = "SELECT TS.*, C.court_name, C.location, C.hourly_rate FROM FP_TIME_SLOTS TS INNER JOIN FP_COURTS C ON TS.court_id = C.id WHERE TS.slot_date = " . $slotDateSql . " AND TS.status = 'OPEN' AND C.status = 'ACTIVE' AND TS.booked_slots < TS.total_slots";
if ($selectedCourtId > 0) {
    $slotSql .= " AND TS.court_id = " . sqlInteger($selectedCourtId);
}
$slotSql .= " ORDER BY TS.time_slot ASC, C.court_name ASC";
$slotRes = sqlsrv_query($conn, $slotSql);
$openSlots = [];
if ($slotRes != false) {
    while ($s = sqlsrv_fetch_array($slotRes, SQLSRV_FETCH_ASSOC)) {
        $openSlots[] = $s;
    }
}

$playsRes = sqlsrv_query($conn, "SELECT * FROM FP_OPEN_PLAYS ORDER BY play_date ASC, id DESC");
$openPlays = [];
if ($playsRes != false) {
    while ($p = sqlsrv_fetch_array($playsRes, SQLSRV_FETCH_ASSOC)) {
        $rosterNames = [];
        $rosterSql = "SELECT U.firstname, U.lastname, B.slots_booked FROM FP_BOOKINGS B INNER JOIN FP_USERS U ON B.user_id = U.id WHERE B.booking_type = 'OPEN_PLAY' AND B.reference_id = " . sqlInteger($p["id"]) . " AND B.status = 'CONFIRMED'";
        $rRes = sqlsrv_query($conn, $rosterSql);
        if ($rRes != false) {
            while ($rRow = sqlsrv_fetch_array($rRes, SQLSRV_FETCH_ASSOC)) {
                $rosterNames[] = $rRow["firstname"] . " " . $rRow["lastname"] . " (" . $rRow["slots_booked"] . ")";
            }
        }
        $p["roster"] = count($rosterNames) > 0 ? implode(", ", $rosterNames) : "No players registered yet";
        $openPlays[] = $p;
    }
}

$courtBookings = [];
$openPlayBookings = [];
$myBookingsSql = "SELECT B.*, C.court_pic FROM FP_BOOKINGS B LEFT JOIN FP_TIME_SLOTS TS ON B.booking_type = 'COURT' AND B.reference_id = TS.id LEFT JOIN FP_COURTS C ON TS.court_id = C.id WHERE B.user_id = " . sqlInteger($userId) . " AND B.status = 'CONFIRMED' ORDER BY B.id DESC";
$myRes = sqlsrv_query($conn, $myBookingsSql);
if ($myRes != false) {
    while ($b = sqlsrv_fetch_array($myRes, SQLSRV_FETCH_ASSOC)) {
        if ($b["booking_type"] == "COURT") {
            $courtBookings[] = $b;
        } else {
            $openPlayBookings[] = $b;
        }
    }
}
?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Player Dashboard - PikUrBal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-rbsA2VBKQhggwzxH7pPCaAqO46MgnOM80zW1RWuH61DGLwZJEdK2Kadq2F9CUG65" crossorigin="anonymous">
    <link rel="stylesheet" href="pikurbal-base.css">
    <link rel="stylesheet" href="pikurbal-dashboard.css">
  </head>
  <body id="top" class="player-dash">
    <nav class="navbar navbar-expand-lg bg-primary navbar-dark sticky-top py-2">
      <div class="container-fluid">
        <div class="d-flex align-items-center gap-2">
          <div class="dropdown">
            <button class="btn p-0 border-0 bg-transparent dropdown-toggle" type="button" id="logoDropdownDash" data-bs-toggle="dropdown" aria-expanded="false" aria-label="PikUrBal Menu">
              <img src="33799f79-253e-4e1e-9594-8ae25e28cce7.png" alt="PikUrBal TR Logo" width="52" height="52" class="rounded-circle bg-white p-1 border border-2 border-light" style="object-fit: cover;">
            </button>
            <ul class="dropdown-menu shadow" aria-labelledby="logoDropdownDash">
              <li><a class="dropdown-item" href="faq.html">FAQ</a></li>
              <li><a class="dropdown-item" href="contact.php">Contact</a></li>
            </ul>
          </div>
          <a class="navbar-brand fw-bold fs-4 mb-0" href="homepage_member.php">
            PikUrBal
            <small class="d-block text-light fs-6 fw-normal">Let the Ball Pick You</small>
          </a>
        </div>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarSupportedContent" aria-controls="navbarSupportedContent" aria-expanded="false" aria-label="Toggle navigation">
          <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarSupportedContent">
          <ul class="navbar-nav ms-auto mb-2 mb-lg-0 fs-5 gap-lg-2">
            <li class="nav-item">
              <a class="nav-link" href="homepage_member.php">HOME</a>
            </li>
            <li class="nav-item">
              <a class="nav-link active" aria-current="page" href="dashboard.php">DASHBOARD</a>
            </li>
            <li class="nav-item">
              <a class="nav-link" href="existusers.php?logout=1">LOGOUT</a>
            </li>
          </ul>
        </div>
      </div>
    </nav>

    <header class="bg-light py-4 border-bottom dashboard-profile-panel">
      <div class="container">
        <div class="row align-items-center gy-3">
          <div class="col-12 col-md-8 d-flex align-items-center gap-3">
            <img src="<?php print $profilePic; ?>" alt="Player Profile Picture" width="76" height="76" class="rounded-circle border border-2 border-primary shadow-sm" style="object-fit: cover;">
            <div>
              <span class="badge bg-primary mb-1">PLAYER DASHBOARD &bull; <?php print $playerSkill; ?></span>
              <h2 class="fw-bold mb-0"><?php print $playerName; ?></h2>
              <p class="text-muted small mb-0">Court Rentals &amp; Public Open Plays</p>
            </div>
          </div>
          <div class="col-12 col-md-4 text-md-end">
            <a href="edit_profile.php" class="btn btn-outline-secondary btn-sm">Edit Profile</a>
            <a href="play_history.php" class="btn btn-outline-primary btn-sm">Play History</a>
          </div>
        </div>
      </div>
    </header>

    <main class="py-5 dashboard-main-scroll">
      <div class="container">

        <div class="dashboard-welcome mb-4">
          <h1 class="fw-bold mb-1">Welcome back, <?php print $playerName; ?>.</h1>
          <p class="text-muted mb-0">Your next game is one booking away.</p>
        </div>

        <?php if ($statusMessage != "") { ?>
        <div class="alert alert-<?php print $statusType; ?> mb-4" role="alert">
          <?php print $statusMessage; ?>
        </div>
        <?php } ?>

        <section class="mb-5">
          <div class="row g-4">
            <div class="col-12 col-lg-6">
              <h3 class="fw-bold mb-3">Upcoming Reserved Courts</h3>
              <?php if (count($courtBookings) == 0) { ?>
                <div class="card border-0 shadow-sm p-3"><p class="text-muted mb-0">No active court reservations.</p></div>
              <?php } ?>
              <div class="row g-3">
                <?php foreach ($courtBookings as $cb) {
                  $bookingCourtPic = isset($cb["court_pic"]) ? str_replace("\\", "/", trim((string)$cb["court_pic"])) : "";
                  if (strtolower(substr($bookingCourtPic, 0, 8)) != "uploads/" || strpos($bookingCourtPic, "..") !== false) {
                    $bookingCourtPic = "";
                  }
                ?>
                <div class="col-12">
                  <div class="card shadow-sm border-0">
                    <?php if ($bookingCourtPic != "") { ?>
                    <img class="booking-court-image" src="<?php print htmlspecialchars($bookingCourtPic, ENT_QUOTES, "UTF-8"); ?>" alt="<?php print htmlspecialchars($cb["activity_name"], ENT_QUOTES, "UTF-8"); ?> court" loading="lazy">
                    <?php } else { ?>
                    <div class="court-photo-missing booking-court-photo-missing">Court photo not uploaded</div>
                    <?php } ?>
                    <div class="card-body">
                      <span class="badge bg-primary mb-1"><?php print $cb["booking_date"]; ?></span>
                      <h5 class="card-title fw-bold mb-1"><?php print $cb["activity_name"]; ?></h5>
                      <p class="text-secondary small mb-1"><?php print $cb["venue_name"]; ?> &bull; <?php print $cb["time_slot"]; ?></p>
                      <p class="text-muted small mb-2">Slots: <?php print $cb["slots_booked"]; ?> &bull; Total: P<?php print $cb["total_amount"]; ?></p>
                      <form action="dashboard.php" method="POST">
                        <input type="hidden" name="actionType" value="cancel_booking">
                        <input type="hidden" name="bookingId" value="<?php print $cb["id"]; ?>">
                        <button type="submit" class="btn btn-sm btn-outline-danger">Cancel Booking</button>
                      </form>
                    </div>
                  </div>
                </div>
                <?php } ?>
              </div>
            </div>

            <div class="col-12 col-lg-6">
              <h3 class="fw-bold mb-3">Joined Open Play Games</h3>
              <?php if (count($openPlayBookings) == 0) { ?>
                <div class="card border-0 shadow-sm p-3"><p class="text-muted mb-0">No joined open play games.</p></div>
              <?php } ?>
              <div class="row g-3">
                <?php foreach ($openPlayBookings as $ob) { ?>
                <div class="col-12">
                  <div class="card shadow-sm border-0">
                    <div class="card-body">
                      <span class="badge bg-success mb-1"><?php print $ob["booking_date"]; ?></span>
                      <h5 class="card-title fw-bold mb-1"><?php print $ob["activity_name"]; ?></h5>
                      <p class="text-secondary small mb-1"><?php print $ob["venue_name"]; ?> &bull; <?php print $ob["time_slot"]; ?></p>
                      <p class="text-muted small mb-2">Slots: <?php print $ob["slots_booked"]; ?> &bull; Total: P<?php print $ob["total_amount"]; ?></p>
                      <form action="dashboard.php" method="POST">
                        <input type="hidden" name="actionType" value="cancel_booking">
                        <input type="hidden" name="bookingId" value="<?php print $ob["id"]; ?>">
                        <button type="submit" class="btn btn-sm btn-outline-danger">Leave Game</button>
                      </form>
                    </div>
                  </div>
                </div>
                <?php } ?>
              </div>
            </div>
          </div>
        </section>

        <section class="mb-5">
          <h3 class="fw-bold mb-3">Open Play Sessions &amp; Roster</h3>
          <?php if (count($openPlays) == 0) { ?>
            <div class="card border-0 shadow-sm p-3"><p class="text-muted mb-0">No open play sessions available right now.</p></div>
          <?php } else { ?>
          <div class="row g-4">
            <?php foreach ($openPlays as $play) { ?>
              <?php $remSlots = (int)$play["max_slots"] - (int)$play["booked_slots"]; ?>
              <div class="col-12 col-md-4">
                <div class="card h-100 shadow-sm border-0">
                  <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                      <span class="badge bg-success">P<?php print $play["fee"]; ?> / slot</span>
                      <span class="badge bg-secondary"><?php print $remSlots; ?> / <?php print $play["max_slots"]; ?> slots open</span>
                    </div>
                    <h5 class="card-title fw-bold"><?php print $play["title"]; ?></h5>
                    <p class="text-secondary small mb-1">
                      <?php print $play["venue_name"]; ?><br>
                      <?php print $play["play_date"]; ?> &bull; <?php print $play["time_slot"]; ?><br>
                      Level: <?php print $play["skill_level"]; ?>
                    </p>
                    <p class="text-muted small mb-0"><strong>Roster:</strong> <?php print $play["roster"]; ?></p>
                  </div>
                  <div class="card-footer bg-transparent border-0">
                    <?php if ($remSlots > 0) { ?>
                    <form action="dashboard.php" method="POST" class="d-flex gap-2">
                      <input type="hidden" name="actionType" value="join_open_play">
                      <input type="hidden" name="playId" value="<?php print $play["id"]; ?>">
                      <input type="number" name="slotsQty" class="form-control form-control-sm" value="1" min="1" max="<?php print $remSlots; ?>" style="max-width: 75px;">
                      <button type="submit" class="btn btn-sm btn-primary flex-grow-1">Join Game</button>
                    </form>
                    <?php } else { ?>
                    <button type="button" class="btn btn-sm btn-secondary w-100" disabled>Full</button>
                    <?php } ?>
                  </div>
                </div>
              </div>
            <?php } ?>
          </div>
          <?php } ?>
        </section>

        <section id="book-court" class="mb-4">
          <h3 class="fw-bold mb-3">Book a Court</h3>
          <div class="booking-panel">
            <p class="text-muted mb-4">Choose a court, a date, and an open time slot.</p>
            <form action="dashboard.php#book-court" method="POST" class="court-booking-form">
              <div class="court-booking-fields">
                <div>
                  <label for="courtId" class="form-label fw-bold">Court</label>
                  <select name="courtId" id="courtId" class="form-select">
                    <option value="0">All active courts</option>
                    <?php foreach ($filteredCourts as $courtOption) { ?>
                    <option value="<?php print (int)$courtOption["id"]; ?>" <?php if ($selectedCourtId == (int)$courtOption["id"]) { ?>selected<?php } ?>><?php print htmlspecialchars($courtOption["court_name"] . " · " . $courtOption["location"], ENT_QUOTES, "UTF-8"); ?></option>
                    <?php } ?>
                  </select>
                </div>
                <div>
                  <label for="filterDate" class="form-label fw-bold">Date</label>
                  <input type="date" class="form-control" id="filterDate" name="filterDate" min="<?php print date("Y-m-d"); ?>" value="<?php print htmlspecialchars($selectedDate, ENT_QUOTES, "UTF-8"); ?>" required>
                </div>
                <div>
                  <label for="slotId" class="form-label fw-bold">Time</label>
                  <select name="slotId" id="slotId" class="form-select" <?php if (count($openSlots) == 0) { ?>disabled<?php } ?> required>
                    <?php if (count($openSlots) == 0) { ?>
                    <option value="">No open times for this selection</option>
                    <?php } else { ?>
                    <option value="">Select an open time</option>
                    <?php foreach ($openSlots as $os) { $free = (int)$os["total_slots"] - (int)$os["booked_slots"]; ?>
                    <option value="<?php print (int)$os["id"]; ?>" <?php if ($selectedSlotId == (int)$os["id"]) { ?>selected<?php } ?>><?php print htmlspecialchars($os["court_name"] . " · " . $os["time_slot"], ENT_QUOTES, "UTF-8"); ?> — <?php print $free; ?> open · P<?php print number_format((float)$os["hourly_rate"], 2); ?> / slot</option>
                    <?php } ?>
                    <?php } ?>
                  </select>
                </div>
              </div>
              <div class="court-booking-actions">
                <button type="submit" name="actionType" value="filter_court_slots" class="btn btn-outline-primary" formnovalidate>Show available times</button>
                <div class="court-booking-quantity">
                  <label for="slotsQty" class="form-label fw-bold mb-1">Slots</label>
                  <input type="number" name="slotsQty" id="slotsQty" class="form-control" value="1" min="1" required>
                </div>
                <button type="submit" name="actionType" value="book_court_slot" class="btn btn-success fw-bold" <?php if (count($openSlots) == 0) { ?>disabled<?php } ?>>Book selected time</button>
              </div>
            </form>
            <?php if (count($openSlots) == 0) { ?>
            <p class="small text-muted mt-3 mb-0">No court times are open on this date. Choose a different court or date and show availability.</p>
            <?php } ?>
          </div>
        </section>

        <section>
          <h3 class="fw-bold mb-3">Active Courts</h3>
          <?php if (count($filteredCourts) == 0) { ?>
            <div class="card p-3 mb-4"><p class="text-muted mb-0">No active courts are listed yet. Photos appear after a facility manager uploads a court photo.</p></div>
          <?php } else { ?>
          <div class="row g-3 mb-4">
            <?php foreach ($filteredCourts as $fc) {
              $courtPic = str_replace("\\", "/", trim((string)$fc["court_pic"]));
              if (strtolower(substr($courtPic, 0, 8)) != "uploads/" || strpos($courtPic, "..") !== false) {
                $courtPic = "";
              }
            ?>
            <div class="col-12 col-md-4">
              <article class="card h-100 court-listing-card">
                <?php if ($courtPic != "") { ?>
                <img class="court-card-image" src="<?php print htmlspecialchars($courtPic, ENT_QUOTES, "UTF-8"); ?>" alt="<?php print htmlspecialchars($fc["court_name"], ENT_QUOTES, "UTF-8"); ?> court" loading="lazy">
                <?php } else { ?>
                <div class="court-photo-missing">Court photo not uploaded</div>
                <?php } ?>
                <div class="card-body">
                  <span class="badge bg-primary mb-2">P<?php print $fc["hourly_rate"]; ?> / hr</span>
                  <h5 class="fw-bold mb-1"><?php print $fc["court_name"]; ?></h5>
                  <p class="text-muted small mb-0"><?php print $fc["location"]; ?> &bull; <?php print $fc["court_type"]; ?></p>
                </div>
              </article>
            </div>
            <?php } ?>
          </div>
          <?php } ?>
        </section>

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
