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
$bookingNotice = isset($_SESSION["booking_notice"]) ? $_SESSION["booking_notice"] : "";
unset($_SESSION["booking_notice"]);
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

$selectedDate = isset($_GET["filterDate"]) && preg_match("/^\d{4}-\d{2}-\d{2}$/", (string)$_GET["filterDate"]) ? $_GET["filterDate"] : "";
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

        $slotCheckSql = "SELECT TS.*, C.court_name, C.location, C.hourly_rate FROM FP_TIME_SLOTS TS INNER JOIN FP_COURTS C ON TS.court_id = C.id WHERE TS.id = " . sqlInteger($slotId) . " AND TS.slot_date = " . sqlLiteral($selectedDate) . " AND TS.court_id = " . sqlInteger($selectedCourtId) . " AND TS.status = 'OPEN' AND TS.booked_slots < TS.total_slots AND C.status = 'ACTIVE'";
        $slotCheck = sqlsrv_query($conn, $slotCheckSql);
        $slotData = $slotCheck != false ? sqlsrv_fetch_array($slotCheck, SQLSRV_FETCH_ASSOC) : null;

        if ($slotData != null) {
            $available = (int)$slotData["total_slots"] - (int)$slotData["booked_slots"];
            if ($selectedCourtId > 0 && $selectedDate != "" && $slotData["status"] == "OPEN" && $slotsQty <= $available) {
                $totalPrice = $slotsQty * (float)$slotData["hourly_rate"];
                $receiptNo = "PKB-" . date("Ymd") . "-" . rand(1000, 9999);
                $bookingSql = "INSERT INTO FP_BOOKINGS (user_id, booking_type, reference_id, activity_name, venue_name, booking_date, time_slot, slots_booked, total_amount, status) VALUES (" .
                    sqlInteger($userId) . ", 'COURT', " . sqlInteger($slotId) . ", " . sqlLiteral($slotData["court_name"]) . ", " .
                    sqlLiteral($slotData["location"]) . ", " . sqlLiteral($slotData["slot_date"]) . ", " .
                    sqlLiteral($slotData["time_slot"]) . ", " . sqlInteger($slotsQty) . ", " . sqlDecimal($totalPrice) . ", 'CONFIRMED')";
                $insBooking = sqlsrv_query($conn, $bookingSql);
                if ($insBooking != false) {
                    $updateSlotSql = "UPDATE FP_TIME_SLOTS SET booked_slots = booked_slots + " . sqlInteger($slotsQty) . " WHERE id = " . sqlInteger($slotId);
                    sqlsrv_query($conn, $updateSlotSql);
                }
                $historySql = "INSERT INTO FP_PLAY_HISTORY (receipt_no, user_id, booking_type, activity_name, venue_name, play_date, time_slot, slots_count, amount_paid, status) VALUES (" .
                    sqlLiteral($receiptNo) . ", " . sqlInteger($userId) . ", 'COURT', " . sqlLiteral($slotData["court_name"]) . ", " .
                    sqlLiteral($slotData["location"]) . ", " . sqlLiteral($slotData["slot_date"]) . ", " .
                    sqlLiteral($slotData["time_slot"]) . ", " . sqlInteger($slotsQty) . ", " . sqlDecimal($totalPrice) . ", 'CONFIRMED')";
                sqlsrv_query($conn, $historySql);
                if ($insBooking != false) {
                    $_SESSION["booking_notice"] = "Booking successful! $slotsQty court(s) booked. Receipt: $receiptNo.";
                    sqlsrv_close($conn);
                    header("Location: dashboard.php#top");
                    exit();
                }
            } else {
            $statusMessage = "Choose no more courts than are available for this time.";
                $statusType = "danger";
            }
        } else {
            $statusMessage = "That court time is not available for the selected date. Choose another time.";
            $statusType = "danger";
        }
    } elseif ($actionType == "join_open_play") {
        $playId = (int)$_POST["playId"];
        $slotsQty = isset($_POST["slotsQty"]) ? max(1, (int)$_POST["slotsQty"]) : 1;

        $playCheckSql = "SELECT OP.*, ISNULL((SELECT SUM(B.slots_booked) FROM FP_BOOKINGS B WHERE B.booking_type = 'OPEN_PLAY' AND B.reference_id = OP.id AND B.status = 'CONFIRMED'), 0) AS confirmed_slots FROM FP_OPEN_PLAYS OP WHERE OP.id = " . sqlInteger($playId);
        $playCheck = sqlsrv_query($conn, $playCheckSql);
        $playData = $playCheck != false ? sqlsrv_fetch_array($playCheck, SQLSRV_FETCH_ASSOC) : null;
        if ($playData != null) {
            $playData["booked_slots"] = (int)$playData["confirmed_slots"];
        }
        $existingJoinSql = "SELECT id FROM FP_BOOKINGS WHERE user_id = " . sqlInteger($userId) . " AND booking_type = 'OPEN_PLAY' AND reference_id = " . sqlInteger($playId) . " AND status = 'CONFIRMED'";
        $existingJoinRes = sqlsrv_query($conn, $existingJoinSql);
        $existingJoin = $existingJoinRes != false ? sqlsrv_fetch_array($existingJoinRes, SQLSRV_FETCH_ASSOC) : null;

        if ($playData != null && $existingJoin == null) {
            $available = (int)$playData["max_slots"] - (int)$playData["booked_slots"];
            if ($available >= 1 && $slotsQty <= $available) {
                $totalPrice = $slotsQty * (float)$playData["fee"];
                $receiptNo = "PKB-" . date("Ymd") . "-" . rand(1000, 9999);
                $bookingSql = "INSERT INTO FP_BOOKINGS (user_id, booking_type, reference_id, activity_name, venue_name, booking_date, time_slot, slots_booked, total_amount, status) VALUES (" .
                    sqlInteger($userId) . ", 'OPEN_PLAY', " . sqlInteger($playId) . ", " . sqlLiteral($playData["title"]) . ", " .
                    sqlLiteral($playData["venue_name"]) . ", " . sqlLiteral($playData["play_date"]) . ", " .
                    sqlLiteral($playData["time_slot"]) . ", " . sqlInteger($slotsQty) . ", " . sqlDecimal($totalPrice) . ", 'CONFIRMED')";
                $insPlay = sqlsrv_query($conn, $bookingSql);
                if ($insPlay != false) {
                    $updatePlaySql = "UPDATE FP_OPEN_PLAYS SET booked_slots = ISNULL((SELECT SUM(B.slots_booked) FROM FP_BOOKINGS B WHERE B.booking_type = 'OPEN_PLAY' AND B.reference_id = FP_OPEN_PLAYS.id AND B.status = 'CONFIRMED'), 0) WHERE id = " . sqlInteger($playId);
                    sqlsrv_query($conn, $updatePlaySql);
                }
                $historySql = "INSERT INTO FP_PLAY_HISTORY (receipt_no, user_id, booking_type, activity_name, venue_name, play_date, time_slot, slots_count, amount_paid, status) VALUES (" .
                    sqlLiteral($receiptNo) . ", " . sqlInteger($userId) . ", 'OPEN_PLAY', " . sqlLiteral($playData["title"]) . ", " .
                    sqlLiteral($playData["venue_name"]) . ", " . sqlLiteral($playData["play_date"]) . ", " .
                    sqlLiteral($playData["time_slot"]) . ", " . sqlInteger($slotsQty) . ", " . sqlDecimal($totalPrice) . ", 'CONFIRMED')";
                sqlsrv_query($conn, $historySql);
                if ($insPlay != false) {
                    $_SESSION["booking_notice"] = "Booking successful! Joined " . $playData["title"] . " for $slotsQty player(s). Receipt: $receiptNo.";
                    sqlsrv_close($conn);
                    header("Location: dashboard.php#top");
                    exit();
                }
            } else {
                $statusMessage = $available < 1 ? "This Open Play is full." : "Only $available slot(s) remain for this Open Play.";
                $statusType = "danger";
            }
        } elseif ($existingJoin != null) {
            $statusMessage = "Your account has already joined this Open Play.";
            $statusType = "warning";
        }
    } elseif ($actionType == "cancel_booking") {
        $bookingId = (int)$_POST["bookingId"];
        $bCheckSql = "SELECT * FROM FP_BOOKINGS WHERE id = " . sqlInteger($bookingId) . " AND user_id = " . sqlInteger($userId) . " AND status = 'CONFIRMED'";
        $bCheck = sqlsrv_query($conn, $bCheckSql);
        $bRow = $bCheck != false ? sqlsrv_fetch_array($bCheck, SQLSRV_FETCH_ASSOC) : null;

        if ($bRow != null) {
            $beginResult = sqlsrv_begin_transaction($conn);
            if ($beginResult == false) {
                $statusMessage = "Could not start cancellation. Please try again.";
                $statusType = "danger";
            } else {
            $cancelSql = "UPDATE FP_BOOKINGS SET status = 'CANCELLED' WHERE id = " . sqlInteger($bookingId) . " AND user_id = " . sqlInteger($userId) . " AND status = 'CONFIRMED'";
            $cancelResult = sqlsrv_query($conn, $cancelSql);
            $capacityResult = false;
            if ($cancelResult != false && sqlsrv_rows_affected($cancelResult) == 1 && $bRow["booking_type"] == "COURT") {
                $qty = sqlInteger($bRow["slots_booked"]);
                $referenceId = sqlInteger($bRow["reference_id"]);
                $releaseSql = "UPDATE FP_TIME_SLOTS SET booked_slots = CASE WHEN booked_slots - " . $qty . " < 0 THEN 0 ELSE booked_slots - " . $qty . " END WHERE id = " . $referenceId;
                $capacityResult = sqlsrv_query($conn, $releaseSql);
            } elseif ($cancelResult != false && sqlsrv_rows_affected($cancelResult) == 1 && $bRow["booking_type"] == "OPEN_PLAY") {
                $referenceId = sqlInteger($bRow["reference_id"]);
                $releaseSql = "UPDATE FP_OPEN_PLAYS SET booked_slots = ISNULL((SELECT SUM(B.slots_booked) FROM FP_BOOKINGS B WHERE B.booking_type = 'OPEN_PLAY' AND B.reference_id = FP_OPEN_PLAYS.id AND B.status = 'CONFIRMED'), 0) WHERE id = " . $referenceId;
                $capacityResult = sqlsrv_query($conn, $releaseSql);
            }
            if ($cancelResult != false && sqlsrv_rows_affected($cancelResult) == 1 && $capacityResult != false && sqlsrv_commit($conn)) {
            $receiptNo = "CNL-" . date("Ymd") . "-" . rand(1000, 9999);
            $historySql = "INSERT INTO FP_PLAY_HISTORY (receipt_no, user_id, booking_type, activity_name, venue_name, play_date, time_slot, slots_count, amount_paid, status) VALUES (" .
                sqlLiteral($receiptNo) . ", " . sqlInteger($userId) . ", " . sqlLiteral($bRow["booking_type"]) . ", " .
                sqlLiteral($bRow["activity_name"]) . ", " . sqlLiteral($bRow["venue_name"]) . ", " .
                sqlLiteral($bRow["booking_date"]) . ", " . sqlLiteral($bRow["time_slot"]) . ", " . sqlInteger($bRow["slots_booked"]) . ", 0.00, 'CANCELLED')";
            sqlsrv_query($conn, $historySql);
            $statusMessage = "Booking cancelled and court capacity released.";
            $statusType = "warning";
            } else {
                sqlsrv_rollback($conn);
                $statusMessage = "Could not cancel the booking. Please refresh and try again.";
                $statusType = "danger";
            }
            }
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

$validCourtIds = array_map(function ($court) { return (int)$court["id"]; }, $filteredCourts);
if (!in_array($selectedCourtId, $validCourtIds, true)) {
    $selectedCourtId = 0;
}

$availableDates = [];
if ($selectedCourtId > 0) {
    $dateSql = "SELECT DISTINCT TS.slot_date FROM FP_TIME_SLOTS TS INNER JOIN FP_COURTS C ON TS.court_id = C.id WHERE TS.court_id = " . sqlInteger($selectedCourtId) . " AND TS.status = 'OPEN' AND TS.booked_slots < TS.total_slots AND C.status = 'ACTIVE' AND TS.slot_date >= " . sqlLiteral(date("Y-m-d")) . " ORDER BY TS.slot_date ASC";
    $dateRes = sqlsrv_query($conn, $dateSql);
    if ($dateRes != false) {
        while ($dateRow = sqlsrv_fetch_array($dateRes, SQLSRV_FETCH_ASSOC)) {
            $dateValue = $dateRow["slot_date"];
            if ($dateValue instanceof DateTimeInterface) {
                $dateValue = $dateValue->format("Y-m-d");
            } else {
                $dateValue = substr((string)$dateValue, 0, 10);
            }
            $availableDates[] = $dateValue;
        }
    }
}
if (!in_array($selectedDate, $availableDates, true)) {
    $selectedDate = count($availableDates) > 0 ? $availableDates[0] : "";
}

$openSlots = [];
if ($selectedCourtId > 0 && $selectedDate != "") {
    $slotSql = "SELECT TS.*, C.court_name, C.location, C.hourly_rate FROM FP_TIME_SLOTS TS INNER JOIN FP_COURTS C ON TS.court_id = C.id WHERE TS.court_id = " . sqlInteger($selectedCourtId) . " AND TS.slot_date = " . sqlLiteral($selectedDate) . " AND TS.status = 'OPEN' AND C.status = 'ACTIVE' AND TS.booked_slots < TS.total_slots ORDER BY TS.time_slot ASC";
    $slotRes = sqlsrv_query($conn, $slotSql);
    if ($slotRes != false) {
        while ($s = sqlsrv_fetch_array($slotRes, SQLSRV_FETCH_ASSOC)) {
            $openSlots[] = $s;
        }
    }
}
$selectedCourtCapacity = 1;
foreach ($openSlots as $courtTimeOption) {
    if ((int)$courtTimeOption["id"] == $selectedSlotId) {
        $selectedCourtCapacity = max(1, (int)$courtTimeOption["total_slots"] - (int)$courtTimeOption["booked_slots"]);
        break;
    }
}

$playsRes = sqlsrv_query($conn, "SELECT OP.*, ISNULL((SELECT SUM(B.slots_booked) FROM FP_BOOKINGS B WHERE B.booking_type = 'OPEN_PLAY' AND B.reference_id = OP.id AND B.status = 'CONFIRMED'), 0) AS confirmed_slots FROM FP_OPEN_PLAYS OP ORDER BY OP.play_date ASC, OP.id DESC");
$openPlays = [];
if ($playsRes != false) {
    while ($p = sqlsrv_fetch_array($playsRes, SQLSRV_FETCH_ASSOC)) {
        $p["booked_slots"] = (int)$p["confirmed_slots"];
        $rosterNames = [];
        $joinedByUser = false;
        $rosterSql = "SELECT U.firstname, U.lastname, B.slots_booked, B.user_id FROM FP_BOOKINGS B INNER JOIN FP_USERS U ON B.user_id = U.id WHERE B.booking_type = 'OPEN_PLAY' AND B.reference_id = " . sqlInteger($p["id"]) . " AND B.status = 'CONFIRMED'";
        $rRes = sqlsrv_query($conn, $rosterSql);
        if ($rRes != false) {
            while ($rRow = sqlsrv_fetch_array($rRes, SQLSRV_FETCH_ASSOC)) {
                $rosterNames[] = $rRow["firstname"] . " " . $rRow["lastname"] . " (" . $rRow["slots_booked"] . ")";
                if ((int)$rRow["user_id"] == (int)$userId) {
                    $joinedByUser = true;
                }
            }
        }
        $p["roster"] = count($rosterNames) > 0 ? implode(", ", $rosterNames) : "No players registered yet";
        $p["joined_by_user"] = $joinedByUser;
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

    <?php if ($bookingNotice != "") { ?>
    <div class="toast-container position-fixed top-0 end-0 p-3" style="z-index: 1090;">
      <div id="bookingSuccessToast" class="toast align-items-center text-bg-success border-0" role="status" aria-live="polite" aria-atomic="true" data-bs-delay="5500">
        <div class="d-flex">
          <div class="toast-body fw-semibold"><?php print htmlspecialchars($bookingNotice, ENT_QUOTES, "UTF-8"); ?></div>
          <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
        </div>
      </div>
    </div>
    <?php } ?>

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
                    <?php if (!empty($play["joined_by_user"])) { ?>
                    <button type="button" class="btn btn-sm btn-outline-secondary w-100" disabled>Already joined</button>
                    <?php } elseif ($remSlots > 0) { ?>
                    <form action="dashboard.php" method="POST" class="d-flex gap-2">
                      <input type="hidden" name="actionType" value="join_open_play">
                      <input type="hidden" name="playId" value="<?php print $play["id"]; ?>">
                      <label for="openPlaySlots<?php print (int)$play["id"]; ?>" class="small fw-bold mb-0 align-self-center">Slots</label>
                      <input type="number" id="openPlaySlots<?php print (int)$play["id"]; ?>" name="slotsQty" class="form-control form-control-sm" value="1" min="1" max="<?php print $remSlots; ?>" aria-label="Slots" style="max-width: 75px;">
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
            <form action="dashboard.php#book-court" method="POST" class="court-booking-form" id="courtBookingForm">
              <div class="court-booking-fields">
                <div>
                  <label for="courtId" class="form-label fw-bold">Court</label>
                  <select name="courtId" id="courtId" class="form-select" required>
                    <option value="">Select an active court</option>
                    <?php foreach ($filteredCourts as $courtOption) { ?>
                    <option value="<?php print (int)$courtOption["id"]; ?>" <?php if ($selectedCourtId == (int)$courtOption["id"]) { ?>selected<?php } ?>><?php print htmlspecialchars($courtOption["court_name"] . " · " . $courtOption["location"], ENT_QUOTES, "UTF-8"); ?></option>
                    <?php } ?>
                  </select>
                </div>
                <div>
                  <label for="filterDate" class="form-label fw-bold">Date</label>
                  <select class="form-select" id="filterDate" name="filterDate" <?php if (count($availableDates) == 0) { ?>disabled<?php } ?> required>
                    <?php if ($selectedCourtId == 0) { ?>
                    <option value="">Select a court first</option>
                    <?php } elseif (count($availableDates) == 0) { ?>
                    <option value="">No admin-set dates for this court</option>
                    <?php } else { ?>
                    <option value="">Select an available date</option>
                    <?php foreach ($availableDates as $availableDate) { ?>
                    <option value="<?php print htmlspecialchars($availableDate, ENT_QUOTES, "UTF-8"); ?>" <?php if ($selectedDate == $availableDate) { ?>selected<?php } ?>><?php print date("F j, Y", strtotime($availableDate)); ?></option>
                    <?php } ?>
                    <?php } ?>
                  </select>
                </div>
                <div>
                  <label for="slotId" class="form-label fw-bold">Time</label>
                  <select name="slotId" id="slotId" class="form-select" <?php if (count($openSlots) == 0) { ?>disabled<?php } ?> required>
                    <?php if (count($openSlots) == 0) { ?>
                    <option value=""><?php print $selectedCourtId == 0 ? "Select a court first" : "No admin-set times for this court and date"; ?></option>
                    <?php } else { ?>
                    <option value="">Select an open time</option>
                    <?php foreach ($openSlots as $os) { $free = (int)$os["total_slots"] - (int)$os["booked_slots"]; ?>
                    <option value="<?php print (int)$os["id"]; ?>" data-available="<?php print $free; ?>" <?php if ($selectedSlotId == (int)$os["id"]) { ?>selected<?php } ?>><?php print htmlspecialchars($os["court_name"] . " · " . $os["time_slot"], ENT_QUOTES, "UTF-8"); ?> — <?php print $free; ?> courts open · P<?php print number_format((float)$os["hourly_rate"], 2); ?> / court</option>
                    <?php } ?>
                    <?php } ?>
                  </select>
                </div>
              </div>
              <div class="court-booking-actions">
                <button type="submit" id="showAvailableTimes" name="actionType" value="filter_court_slots" class="btn btn-outline-primary" formnovalidate>Show available times</button>
                <div class="court-booking-quantity">
                  <label for="slotsQty" class="form-label fw-bold mb-1">Courts</label>
                  <input type="number" name="slotsQty" id="slotsQty" class="form-control" value="1" min="1" max="<?php print $selectedCourtCapacity; ?>" required>
                </div>
                <button type="submit" name="actionType" value="book_court_slot" class="btn btn-success fw-bold" <?php if (count($openSlots) == 0) { ?>disabled<?php } ?>>Book selected time</button>
              </div>
            </form>
            <?php if (count($openSlots) == 0) { ?>
            <p class="small text-muted mt-3 mb-0"><?php print $selectedCourtId == 0 ? "Choose a court to see dates and times set by the facility manager." : (count($availableDates) == 0 ? "This court has no future dates set by the facility manager." : "No court times are open for the selected court and date."); ?></p>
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

    <script>
      const courtBookingForm = document.getElementById("courtBookingForm");
      const filterAvailabilityButton = document.getElementById("showAvailableTimes");
      const courtSelect = document.getElementById("courtId");
      const bookingDateSelect = document.getElementById("filterDate");
      const timeSlotSelect = document.getElementById("slotId");
      const courtQuantityInput = document.getElementById("slotsQty");
      function setAvailableCourtLimit() {
        const selectedTime = timeSlotSelect.options[timeSlotSelect.selectedIndex];
        const availableCourts = selectedTime ? parseInt(selectedTime.getAttribute("data-available"), 10) : 0;
        courtQuantityInput.max = availableCourts > 0 ? availableCourts : 1;
        if (parseInt(courtQuantityInput.value, 10) > availableCourts && availableCourts > 0) {
          courtQuantityInput.value = availableCourts;
        }
      }
      timeSlotSelect.addEventListener("change", setAvailableCourtLimit);
      setAvailableCourtLimit();
      courtSelect.addEventListener("change", function () {
        timeSlotSelect.value = "";
        courtBookingForm.requestSubmit(filterAvailabilityButton);
      });
      bookingDateSelect.addEventListener("change", function () {
        timeSlotSelect.value = "";
        courtBookingForm.requestSubmit(filterAvailabilityButton);
      });
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-kenU1KFdBIe4zVF0s0G1M5b4hcpxyD9F7jL+jjXkk+Q2h455rYXK/7HAuoJl+0I4" crossorigin="anonymous"></script>
    <?php if ($bookingNotice != "") { ?>
    <script>
      window.addEventListener("DOMContentLoaded", function () {
        const bookingToast = document.getElementById("bookingSuccessToast");
        if (bookingToast && window.bootstrap) {
          bootstrap.Toast.getOrCreateInstance(bookingToast).show();
        }
      });
    </script>
    <?php } ?>
  </body>
</html>
<?php
sqlsrv_close($conn);
?>
