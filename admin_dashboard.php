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

function changeBookingCapacity($conn, $booking, $direction)
{
    $bookingId = (int)$booking["reference_id"];
    $quantity = (int)$booking["slots_booked"];
    if ($booking["booking_type"] == "COURT") {
        if ($direction == "release") {
            $sql = "UPDATE FP_TIME_SLOTS SET booked_slots = CASE WHEN booked_slots - " . sqlInteger($quantity) . " < 0 THEN 0 ELSE booked_slots - " . sqlInteger($quantity) . " END WHERE id = " . sqlInteger($bookingId);
        } else {
            $sql = "UPDATE FP_TIME_SLOTS SET booked_slots = booked_slots + " . sqlInteger($quantity) . " WHERE id = " . sqlInteger($bookingId) . " AND status = 'OPEN' AND booked_slots + " . sqlInteger($quantity) . " <= total_slots";
        }
    } elseif ($booking["booking_type"] == "OPEN_PLAY") {
        if ($direction == "release") {
            $confirmedCount = "ISNULL((SELECT SUM(B.slots_booked) FROM FP_BOOKINGS B WHERE B.booking_type = 'OPEN_PLAY' AND B.reference_id = FP_OPEN_PLAYS.id AND B.status = 'CONFIRMED'), 0)";
            $sql = "UPDATE FP_OPEN_PLAYS SET booked_slots = CASE WHEN " . $confirmedCount . " - " . sqlInteger($quantity) . " < 0 THEN 0 ELSE " . $confirmedCount . " - " . sqlInteger($quantity) . " END WHERE id = " . sqlInteger($bookingId);
        } else {
            $confirmedCount = "ISNULL((SELECT SUM(B.slots_booked) FROM FP_BOOKINGS B WHERE B.booking_type = 'OPEN_PLAY' AND B.reference_id = FP_OPEN_PLAYS.id AND B.status = 'CONFIRMED'), 0)";
            $sql = "UPDATE FP_OPEN_PLAYS SET booked_slots = " . $confirmedCount . " + " . sqlInteger($quantity) . " WHERE id = " . sqlInteger($bookingId) . " AND " . $confirmedCount . " + " . sqlInteger($quantity) . " <= max_slots";
        }
    } else {
        return false;
    }
    $result = sqlsrv_query($conn, $sql);
    return $result != false && ($direction == "release" || sqlsrv_rows_affected($result) == 1);
}

session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: existusers.php");
    exit();
}

$sessionRole = isset($_SESSION["role"]) ? strtolower(trim((string)$_SESSION["role"])) : "";
if ($sessionRole != "admin" && $sessionRole != "2" && $sessionRole != "facility_manager" && $sessionRole != "facility manager") {
    if ($sessionRole == "player" || $sessionRole == "1") {
        header("Location: dashboard.php");
    } else {
        header("Location: existusers.php");
    }
    exit();
}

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

$statusMessage = "";
$statusType = "success";

$profilePic = "https://placehold.co/150x150/198754/ffffff?text=Admin";
$adminName = "Facility Manager / Admin";
$adminSql = "SELECT * FROM FP_USERS WHERE id = " . sqlInteger($_SESSION["user_id"]);
$adminResult = sqlsrv_query($conn, $adminSql);
$adminRow = $adminResult != false ? sqlsrv_fetch_array($adminResult, SQLSRV_FETCH_ASSOC) : null;
if ($adminRow == null) {
    sqlsrv_close($conn);
    header("Location: existusers.php");
    exit();
}

$storedRole = strtolower(trim((string)$adminRow["role"]));
if ($storedRole != "2" && $storedRole != "admin" && $storedRole != "facility_manager" && $storedRole != "facility manager") {
    sqlsrv_close($conn);
    header("Location: dashboard.php");
    exit();
}

if ($adminResult != false) {
    if ($adminRow["profile_pic"] != "") {
        $profilePic = $adminRow["profile_pic"];
    }
    $adminName = $adminRow["firstname"] . " " . $adminRow["lastname"];
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $actionType = $_POST["actionType"];

    if ($actionType == "add_court") {
        $courtName = trim($_POST["courtName"]);
        $location = trim($_POST["courtLocation"]);
        $courtType = trim($_POST["courtType"]);
        $rate = (float)$_POST["courtRate"];
        $courtPic = "";
        $courtPicUploadError = "";
        if (!isset($_FILES["courtPicFile"]) || $_FILES["courtPicFile"]["error"] == UPLOAD_ERR_NO_FILE) {
            $courtPicUploadError = "Upload the court's photo before listing it.";
        } elseif ($_FILES["courtPicFile"]["error"] != UPLOAD_ERR_OK) {
            $courtPicUploadError = "The court photo upload failed. Choose the image again and retry.";
        } elseif ($_FILES["courtPicFile"]["size"] > 8388608) {
            $courtPicUploadError = "The court photo must be 8 MB or smaller.";
        } else {
            $imageInfo = @getimagesize($_FILES["courtPicFile"]["tmp_name"]);
            $imageExtensions = array(IMAGETYPE_JPEG => "jpg", IMAGETYPE_PNG => "png", IMAGETYPE_GIF => "gif", IMAGETYPE_WEBP => "webp");
            if ($imageInfo == false || !isset($imageExtensions[$imageInfo[2]])) {
                $courtPicUploadError = "Choose a valid JPG, PNG, GIF, or WebP image.";
            } else {
                $uploadDir = __DIR__ . DIRECTORY_SEPARATOR . "uploads";
                if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
                    $courtPicUploadError = "The uploads folder could not be created.";
                } else {
                    $fileName = "court_" . str_replace(".", "", uniqid("", true)) . "." . $imageExtensions[$imageInfo[2]];
                    $absolutePath = $uploadDir . DIRECTORY_SEPARATOR . $fileName;
                    if (move_uploaded_file($_FILES["courtPicFile"]["tmp_name"], $absolutePath)) {
                        $courtPic = "uploads/" . $fileName;
                    } else {
                        $courtPicUploadError = "The court photo could not be saved. Check the uploads folder and retry.";
                    }
                }
            }
        }
        if ($courtPicUploadError != "") {
            $statusMessage = $courtPicUploadError;
            $statusType = "danger";
        } else {
            $sql = "INSERT INTO FP_COURTS (court_name, location, court_type, hourly_rate, status, court_pic) VALUES (" . sqlLiteral($courtName) . ", " . sqlLiteral($location) . ", " . sqlLiteral($courtType) . ", " . sqlDecimal($rate) . ", 'ACTIVE', " . sqlLiteral($courtPic) . ")";
            $result = sqlsrv_query($conn, $sql);
            if ($result != false) {
                $statusMessage = "Court listed with its uploaded photo: " . $courtName . ".";
                $statusType = "success";
            } else {
                $statusMessage = "Could not list court.";
                $statusType = "danger";
            }
        }
    } elseif ($actionType == "update_court") {
        $courtId = (int)$_POST["courtId"];
        $courtName = trim($_POST["courtName"]);
        $location = trim($_POST["courtLocation"]);
        $courtType = trim($_POST["courtType"]);
        $rate = (float)$_POST["courtRate"];
        $courtStatus = $_POST["courtStatus"];
        $courtPicLookupSql = "SELECT court_pic FROM FP_COURTS WHERE id = " . sqlInteger($courtId);
        $courtPicLookup = sqlsrv_query($conn, $courtPicLookupSql);
        $courtPicRow = $courtPicLookup != false ? sqlsrv_fetch_array($courtPicLookup, SQLSRV_FETCH_ASSOC) : null;
        $courtPicUploadError = "";
        $courtPic = $courtPicRow != null ? str_replace("\\", "/", trim((string)$courtPicRow["court_pic"])) : "";
        if ($courtPicLookup == false || $courtPicRow == null) {
            $courtPicUploadError = "The court record could not be loaded. Refresh and try again.";
        } elseif (strtolower(substr($courtPic, 0, 8)) != "uploads/" || strpos($courtPic, "..") !== false) {
            $courtPic = "";
        }
        if ($courtPicUploadError == "" && isset($_FILES["courtPicFile"]) && $_FILES["courtPicFile"]["error"] != UPLOAD_ERR_NO_FILE) {
            if ($_FILES["courtPicFile"]["error"] != UPLOAD_ERR_OK) {
                $courtPicUploadError = "The replacement photo upload failed. Choose the image again and retry.";
            } elseif ($_FILES["courtPicFile"]["size"] > 8388608) {
                $courtPicUploadError = "The court photo must be 8 MB or smaller.";
            } else {
                $imageInfo = @getimagesize($_FILES["courtPicFile"]["tmp_name"]);
                $imageExtensions = array(IMAGETYPE_JPEG => "jpg", IMAGETYPE_PNG => "png", IMAGETYPE_GIF => "gif", IMAGETYPE_WEBP => "webp");
                if ($imageInfo == false || !isset($imageExtensions[$imageInfo[2]])) {
                    $courtPicUploadError = "Choose a valid JPG, PNG, GIF, or WebP image.";
                } else {
                    $uploadDir = __DIR__ . DIRECTORY_SEPARATOR . "uploads";
                    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
                        $courtPicUploadError = "The uploads folder could not be created.";
                    } else {
                        $fileName = "court_" . str_replace(".", "", uniqid("", true)) . "." . $imageExtensions[$imageInfo[2]];
                        $absolutePath = $uploadDir . DIRECTORY_SEPARATOR . $fileName;
                        if (move_uploaded_file($_FILES["courtPicFile"]["tmp_name"], $absolutePath)) {
                            $courtPic = "uploads/" . $fileName;
                        } else {
                            $courtPicUploadError = "The court photo could not be saved. Check the uploads folder and retry.";
                        }
                    }
                }
            }
        }
        if ($courtPicUploadError != "") {
            $statusMessage = $courtPicUploadError;
            $statusType = "danger";
        } else {
            $sql = "UPDATE FP_COURTS SET court_name = " . sqlLiteral($courtName) . ", location = " . sqlLiteral($location) . ", court_type = " . sqlLiteral($courtType) . ", hourly_rate = " . sqlDecimal($rate) . ", status = " . sqlLiteral($courtStatus) . ", court_pic = " . sqlLiteral($courtPic) . " WHERE id = " . sqlInteger($courtId);
            $result = sqlsrv_query($conn, $sql);
            if ($result != false) {
                $statusMessage = $courtPic != "" ? "Court updated. Its uploaded photo is linked." : "Court details updated, but this court still needs an uploaded photo.";
                $statusType = "success";
            } else {
                $statusMessage = "Could not update court.";
                $statusType = "danger";
            }
        }
    } elseif ($actionType == "delete_court") {
        $courtId = (int)$_POST["courtId"];
        $sql = "DELETE FROM FP_COURTS WHERE id = " . sqlInteger($courtId);
        $result = sqlsrv_query($conn, $sql);
        if ($result != false) {
            $statusMessage = "Court removed.";
            $statusType = "warning";
        } else {
            $statusMessage = "Could not remove court.";
            $statusType = "danger";
        }
    } elseif ($actionType == "add_slot") {
        $courtId = (int)$_POST["courtId"];
        $slotDate = $_POST["slotDate"];
        $slotTime = trim($_POST["slotTime"]);
        $totalSlots = max(1, (int)$_POST["totalSlots"]);
        $slotStatus = $_POST["slotStatus"];
        $sql = "INSERT INTO FP_TIME_SLOTS (court_id, slot_date, time_slot, total_slots, booked_slots, status) VALUES (" . sqlInteger($courtId) . ", " . sqlLiteral($slotDate) . ", " . sqlLiteral($slotTime) . ", " . sqlInteger($totalSlots) . ", 0, " . sqlLiteral($slotStatus) . ")";
        $result = sqlsrv_query($conn, $sql);
        if ($result != false) {
            $statusMessage = "Time slot added.";
            $statusType = "success";
        } else {
            $statusMessage = "Could not add time slot.";
            $statusType = "danger";
        }
    } elseif ($actionType == "toggle_slot") {
        $slotId = (int)$_POST["slotId"];
        $newStatus = $_POST["newStatus"];
        $sql = "UPDATE FP_TIME_SLOTS SET status = " . sqlLiteral($newStatus) . " WHERE id = " . sqlInteger($slotId);
        $result = sqlsrv_query($conn, $sql);
        if ($result != false) {
            $statusMessage = "Time slot set to " . $newStatus . ".";
            $statusType = "success";
        } else {
            $statusMessage = "Could not update time slot.";
            $statusType = "danger";
        }
    } elseif ($actionType == "delete_slot") {
        $slotId = (int)$_POST["slotId"];
        $sql = "DELETE FROM FP_TIME_SLOTS WHERE id = " . sqlInteger($slotId);
        $result = sqlsrv_query($conn, $sql);
        if ($result != false) {
            $statusMessage = "Time slot deleted.";
            $statusType = "warning";
        } else {
            $statusMessage = "Could not delete time slot.";
            $statusType = "danger";
        }
    } elseif ($actionType == "save_open_play") {
        $playId = (int)$_POST["playId"];
        $title = trim($_POST["playTitle"]);
        $venueName = trim($_POST["playVenue"]);
        $playDate = $_POST["playDate"];
        $timeSlot = trim($_POST["playTime"]);
        $skillLevel = $_POST["playSkill"];
        $fee = (float)$_POST["playFee"];
        $maxSlots = max(1, (int)$_POST["maxSlots"]);

        if ($playId > 0) {
            $sql = "UPDATE FP_OPEN_PLAYS SET title = " . sqlLiteral($title) . ", venue_name = " . sqlLiteral($venueName) . ", play_date = " . sqlLiteral($playDate) . ", time_slot = " . sqlLiteral($timeSlot) . ", skill_level = " . sqlLiteral($skillLevel) . ", fee = " . sqlDecimal($fee) . ", max_slots = " . sqlInteger($maxSlots) . " WHERE id = " . sqlInteger($playId);
            $result = sqlsrv_query($conn, $sql);
            $statusMessage = ($result != false) ? "Open play session updated." : "Could not update open play.";
        } else {
            $sql = "INSERT INTO FP_OPEN_PLAYS (title, venue_name, play_date, time_slot, skill_level, fee, max_slots, booked_slots) VALUES (" . sqlLiteral($title) . ", " . sqlLiteral($venueName) . ", " . sqlLiteral($playDate) . ", " . sqlLiteral($timeSlot) . ", " . sqlLiteral($skillLevel) . ", " . sqlDecimal($fee) . ", " . sqlInteger($maxSlots) . ", 0)";
            $result = sqlsrv_query($conn, $sql);
            $statusMessage = ($result != false) ? "Open play session created." : "Could not create open play.";
        }
        $statusType = ($result != false) ? "success" : "danger";
    } elseif ($actionType == "delete_open_play") {
        $playId = (int)$_POST["playId"];
        $sql = "DELETE FROM FP_OPEN_PLAYS WHERE id = " . sqlInteger($playId);
        $result = sqlsrv_query($conn, $sql);
        if ($result != false) {
            $statusMessage = "Open play session deleted.";
            $statusType = "warning";
        } else {
            $statusMessage = "Could not delete open play session.";
            $statusType = "danger";
        }
    } elseif ($actionType == "update_booking_status") {
        $bookingId = (int)$_POST["bookingId"];
        $newBookingStatus = isset($_POST["newBookingStatus"]) ? $_POST["newBookingStatus"] : "";
        $bookingRes = sqlsrv_query($conn, "SELECT * FROM FP_BOOKINGS WHERE id = " . sqlInteger($bookingId));
        $bookingData = $bookingRes != false ? sqlsrv_fetch_array($bookingRes, SQLSRV_FETCH_ASSOC) : null;
        if ($bookingData == null || ($newBookingStatus != "CONFIRMED" && $newBookingStatus != "CANCELLED")) {
            $statusMessage = "Could not update booking status.";
            $statusType = "danger";
        } else {
            $needsCapacityChange = ($bookingData["status"] == "CONFIRMED" && $newBookingStatus == "CANCELLED") || ($bookingData["status"] == "CANCELLED" && $newBookingStatus == "CONFIRMED");
            $capacityDirection = $newBookingStatus == "CANCELLED" ? "release" : "reserve";
            $transactionStarted = sqlsrv_begin_transaction($conn);
            $capacityOk = $transactionStarted && (!$needsCapacityChange || changeBookingCapacity($conn, $bookingData, $capacityDirection));
            $statusOk = false;
            if ($capacityOk) {
                $statusSql = "UPDATE FP_BOOKINGS SET status = " . sqlLiteral($newBookingStatus) . " WHERE id = " . sqlInteger($bookingId) . " AND status = " . sqlLiteral($bookingData["status"]);
                $statusResult = sqlsrv_query($conn, $statusSql);
                $statusOk = $statusResult != false && sqlsrv_rows_affected($statusResult) == 1;
            }
            if ($statusOk && sqlsrv_commit($conn)) {
                $statusMessage = "Booking #" . $bookingId . " updated to " . $newBookingStatus . ".";
                $statusType = "success";
            } else {
                if ($transactionStarted) {
                    sqlsrv_rollback($conn);
                }
                $statusMessage = $needsCapacityChange && $capacityDirection == "reserve" ? "Could not confirm this booking because capacity is full." : "Could not update booking.";
                $statusType = "danger";
            }
        }
    } elseif ($actionType == "delete_booking") {
        $bookingId = (int)$_POST["bookingId"];
        $bookingRes = sqlsrv_query($conn, "SELECT * FROM FP_BOOKINGS WHERE id = " . sqlInteger($bookingId));
        $bookingData = $bookingRes != false ? sqlsrv_fetch_array($bookingRes, SQLSRV_FETCH_ASSOC) : null;
        $transactionStarted = $bookingData != null ? sqlsrv_begin_transaction($conn) : false;
        $capacityOk = $transactionStarted && ($bookingData["status"] != "CONFIRMED" || changeBookingCapacity($conn, $bookingData, "release"));
        $deleteResult = $capacityOk ? sqlsrv_query($conn, "DELETE FROM FP_BOOKINGS WHERE id = " . sqlInteger($bookingId)) : false;
        if ($deleteResult != false && sqlsrv_rows_affected($deleteResult) == 1 && sqlsrv_commit($conn)) {
            $statusMessage = "Booking #" . $bookingId . " removed.";
            $statusType = "warning";
        } else {
            if ($transactionStarted) {
                sqlsrv_rollback($conn);
            }
            $statusMessage = "Could not remove booking.";
            $statusType = "danger";
        }
    } elseif ($actionType == "delete_inquiry") {
        $inquiryId = (int)$_POST["inquiryId"];
        $sql = "DELETE FROM FP_INQUIRIES WHERE id = " . sqlInteger($inquiryId);
        $result = sqlsrv_query($conn, $sql);
        if ($result != false) {
            $statusMessage = "Inquiry #" . $inquiryId . " removed.";
            $statusType = "warning";
        } else {
            $statusMessage = "Could not remove inquiry.";
            $statusType = "danger";
        }
    }
}

$courtsList = [];
$courtsRes = sqlsrv_query($conn, "SELECT * FROM FP_COURTS ORDER BY id DESC");
if ($courtsRes != false) {
    while ($r = sqlsrv_fetch_array($courtsRes, SQLSRV_FETCH_ASSOC)) {
        $courtsList[] = $r;
    }
}

$slotsList = [];
$slotsRes = sqlsrv_query($conn, "SELECT TS.*, C.court_name, C.location FROM FP_TIME_SLOTS TS INNER JOIN FP_COURTS C ON TS.court_id = C.id ORDER BY TS.slot_date ASC, TS.id DESC");
if ($slotsRes != false) {
    while ($r = sqlsrv_fetch_array($slotsRes, SQLSRV_FETCH_ASSOC)) {
        $slotsList[] = $r;
    }
}

$playsList = [];
$playsRes = sqlsrv_query($conn, "SELECT OP.*, ISNULL((SELECT SUM(B.slots_booked) FROM FP_BOOKINGS B WHERE B.booking_type = 'OPEN_PLAY' AND B.reference_id = OP.id AND B.status = 'CONFIRMED'), 0) AS confirmed_slots FROM FP_OPEN_PLAYS OP ORDER BY OP.play_date ASC, OP.id DESC");
if ($playsRes != false) {
    while ($r = sqlsrv_fetch_array($playsRes, SQLSRV_FETCH_ASSOC)) {
        $r["booked_slots"] = (int)$r["confirmed_slots"];
        $playsList[] = $r;
    }
}

$bookingsList = [];
$bookingsRes = sqlsrv_query($conn, "SELECT B.*, U.firstname, U.lastname FROM FP_BOOKINGS B INNER JOIN FP_USERS U ON B.user_id = U.id ORDER BY B.id DESC");
if ($bookingsRes != false) {
    while ($r = sqlsrv_fetch_array($bookingsRes, SQLSRV_FETCH_ASSOC)) {
        $bookingsList[] = $r;
    }
}

$inquiriesList = [];
$inquiriesRes = sqlsrv_query($conn, "SELECT * FROM FP_INQUIRIES ORDER BY id DESC");
if ($inquiriesRes != false) {
    while ($r = sqlsrv_fetch_array($inquiriesRes, SQLSRV_FETCH_ASSOC)) {
        $inquiriesList[] = $r;
    }
}
?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin Dashboard - PikUrBal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-rbsA2VBKQhggwzxH7pPCaAqO46MgnOM80zW1RWuH61DGLwZJEdK2Kadq2F9CUG65" crossorigin="anonymous">
    <link rel="stylesheet" href="pikurbal-base.css">
    <link rel="stylesheet" href="pikurbal-dashboard.css">
  </head>
  <body class="admin-dash">
    <nav class="navbar navbar-expand-lg bg-primary navbar-dark sticky-top py-2">
      <div class="container-fluid">
        <div class="d-flex align-items-center gap-2">
          <img src="33799f79-253e-4e1e-9594-8ae25e28cce7.png" alt="PikUrBal TR Logo" width="52" height="52" class="rounded-circle bg-white p-1 border border-2 border-light" style="object-fit: cover;">
          <a class="navbar-brand fw-bold fs-4 mb-0" href="admin_dashboard.php">
            PikUrBal
            <small class="d-block text-light fs-6 fw-normal">Let the Ball Pick You</small>
          </a>
        </div>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarSupportedContent" aria-controls="navbarSupportedContent" aria-expanded="false" aria-label="Toggle navigation">
          <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarSupportedContent">
          <ul class="navbar-nav ms-auto mb-2 mb-lg-0 fs-5 gap-lg-2 align-items-lg-center">
            <li class="nav-item">
              <a class="nav-link active" aria-current="page" href="admin_dashboard.php">ADMIN DASHBOARD</a>
            </li>
            <li class="nav-item">
              <form action="existusers.php" method="POST" class="d-inline">
                <input type="hidden" name="actionType" value="logout">
                <button type="submit" class="nav-link btn btn-link border-0 bg-transparent px-0">LOGOUT</button>
              </form>
            </li>
          </ul>
        </div>
      </div>
    </nav>

    <header class="bg-light py-4 border-bottom dashboard-profile-panel">
      <div class="container">
        <div class="row align-items-center gy-3">
          <div class="col-12 col-md-8 d-flex align-items-center gap-3">
            <img src="<?php print $profilePic; ?>" alt="Admin Profile Picture" width="76" height="76" class="rounded-circle border border-2 border-success shadow-sm" style="object-fit: cover;">
            <div>
              <span class="badge bg-success mb-1">FACILITY MANAGER / ADMIN</span>
              <h2 class="fw-bold mb-0"><?php print $adminName; ?></h2>
              <p class="text-muted small mb-0">Courts, Time Slots, Open Plays &amp; Booking Monitoring</p>
            </div>
          </div>
          <div class="col-12 col-md-4 text-md-end">
            <a href="edit_profile.php" class="btn btn-outline-secondary btn-sm">Edit Profile</a>
          </div>
        </div>
      </div>
    </header>

    <main class="py-5 dashboard-main-scroll">
      <div class="container">

        <div class="dashboard-welcome mb-4">
          <h1 class="fw-bold mb-1">Welcome back, <?php print $adminName; ?>.</h1>
          <p class="text-muted mb-0">Manage courts, open plays, and reservations.</p>
        </div>

        <?php if ($statusMessage != "") { ?>
        <div class="alert alert-<?php print $statusType; ?> mb-4" role="alert">
          <?php print $statusMessage; ?>
        </div>
        <?php } ?>

        <section class="mb-5">
          <h3 class="fw-bold mb-3">1) List &amp; Manage Courts</h3>
          <div class="card shadow-sm border-0 p-4 mb-4">
            <div class="card-body">
              <form action="admin_dashboard.php" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="actionType" value="add_court">
                <div class="row g-3">
                  <div class="col-12 col-md-4">
                    <label for="courtName" class="form-label fw-bold">Court Name *</label>
                    <input type="text" class="form-control" id="courtName" name="courtName" placeholder="Court name" required>
                  </div>
                  <div class="col-12 col-md-3">
                    <label for="courtLocation" class="form-label fw-bold">Location *</label>
                    <input type="text" class="form-control" id="courtLocation" name="courtLocation" placeholder="City / Address" required>
                  </div>
                  <div class="col-12 col-md-3">
                    <label for="courtType" class="form-label fw-bold">Surface / Type</label>
                    <input type="text" class="form-control" id="courtType" name="courtType" placeholder="Indoor / Outdoor">
                  </div>
                  <div class="col-12 col-md-2">
                    <label for="courtRate" class="form-label fw-bold">Hourly Rate (P) *</label>
                    <input type="number" step="0.01" class="form-control" id="courtRate" name="courtRate" placeholder="0.00" required>
                  </div>
                  <div class="col-12 col-md-6">
                    <label for="courtPicFile" class="form-label fw-bold">Upload Court Picture *</label>
                    <input type="file" class="form-control" id="courtPicFile" name="courtPicFile" accept=".jpg,.jpeg,.png,.gif,.webp" required>
                    <div class="form-text">Use a photo of this court (JPG, PNG, GIF, or WebP, up to 8 MB).</div>
                  </div>
                </div>
                <button type="submit" class="btn btn-primary mt-3">List Court</button>
              </form>
            </div>
          </div>

          <div class="table-responsive">
            <table class="table table-bordered align-middle bg-white">
              <thead class="table-light">
                <tr>
                  <th>Court Name</th>
                  <th>Location</th>
                  <th>Type</th>
                  <th>Rate</th>
                  <th>Status</th>
                  <th>Update / Remove</th>
                </tr>
              </thead>
              <tbody>
                <?php if (count($courtsList) == 0) { ?>
                <tr>
                  <td colspan="6" class="text-center text-muted">No courts listed yet. Add a court above to get started.</td>
                </tr>
                <?php } ?>
                <?php foreach ($courtsList as $courtRow) { ?>
                <?php
                  $rowPic = str_replace("\\", "/", trim((string)$courtRow["court_pic"]));
                  if (strtolower(substr($rowPic, 0, 8)) != "uploads/" || strpos($rowPic, "..") !== false) {
                    $rowPic = "";
                  }
                ?>
                <tr>
                  <td colspan="6">
                    <form action="admin_dashboard.php" method="POST" enctype="multipart/form-data" class="row g-2 align-items-center">
                      <input type="hidden" name="actionType" value="update_court">
                      <input type="hidden" name="courtId" value="<?php print $courtRow["id"]; ?>">
                      <div class="col-auto">
                        <?php if ($rowPic != "") { ?>
                        <img src="<?php print htmlspecialchars($rowPic, ENT_QUOTES, "UTF-8"); ?>" alt="<?php print htmlspecialchars($courtRow["court_name"], ENT_QUOTES, "UTF-8"); ?> court" width="88" height="60" class="rounded border" style="object-fit: cover;">
                        <?php } else { ?>
                        <div class="admin-court-photo-missing">Photo missing</div>
                        <?php } ?>
                      </div>
                      <div class="col-12 col-md-2">
                        <input type="text" name="courtName" class="form-control form-control-sm fw-bold" value="<?php print $courtRow["court_name"]; ?>" required>
                      </div>
                      <div class="col-12 col-md-2">
                        <input type="text" name="courtLocation" class="form-control form-control-sm" value="<?php print $courtRow["location"]; ?>" required>
                      </div>
                      <div class="col-12 col-md-2">
                        <input type="text" name="courtType" class="form-control form-control-sm" value="<?php print $courtRow["court_type"]; ?>">
                      </div>
                      <div class="col-6 col-md-1">
                        <input type="number" step="0.01" name="courtRate" class="form-control form-control-sm" value="<?php print $courtRow["hourly_rate"]; ?>">
                      </div>
                      <div class="col-6 col-md-2">
                        <select name="courtStatus" class="form-select form-select-sm">
                          <option value="ACTIVE" <?php if ($courtRow["status"] == "ACTIVE") { ?>selected<?php } ?>>ACTIVE</option>
                          <option value="MAINTENANCE" <?php if ($courtRow["status"] == "MAINTENANCE") { ?>selected<?php } ?>>MAINTENANCE</option>
                        </select>
                      </div>
                      <div class="col-12 col-md-4">
                        <label class="form-label small fw-bold mb-1">Upload a replacement court photo</label>
                        <input type="file" name="courtPicFile" class="form-control form-control-sm" accept=".jpg,.jpeg,.png,.gif,.webp">
                        <div class="form-text">Leave blank to keep the current uploaded photo.</div>
                      </div>
                      <div class="col-12 col-md-2">
                        <button type="submit" class="btn btn-sm btn-outline-success">Save</button>
                      </div>
                    </form>
                    <form action="admin_dashboard.php" method="POST" class="mt-2">
                      <input type="hidden" name="actionType" value="delete_court">
                      <input type="hidden" name="courtId" value="<?php print $courtRow["id"]; ?>">
                      <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                    </form>
                  </td>
                </tr>
                <?php } ?>
              </tbody>
            </table>
          </div>
        </section>

        <section class="mb-5">
          <h3 class="fw-bold mb-3">2) Manage Time Slots &amp; Unavailable Hours</h3>
          <div class="card shadow-sm border-0 p-4 mb-4">
            <div class="card-body">
              <?php if (count($courtsList) == 0) { ?>
                <p class="text-muted mb-0">List at least one court above before adding time slots.</p>
              <?php } else { ?>
              <form action="admin_dashboard.php" method="POST">
                <input type="hidden" name="actionType" value="add_slot">
                <div class="row g-3">
                  <div class="col-12 col-md-3">
                    <label for="slotCourtId" class="form-label fw-bold">Court *</label>
                    <select class="form-select" id="slotCourtId" name="courtId" required>
                      <?php foreach ($courtsList as $courtRow) { ?>
                      <option value="<?php print $courtRow["id"]; ?>"><?php print $courtRow["court_name"]; ?> (<?php print $courtRow["location"]; ?>)</option>
                      <?php } ?>
                    </select>
                  </div>
                  <div class="col-12 col-md-2">
                    <label for="slotDate" class="form-label fw-bold">Date *</label>
                    <input type="date" class="form-control" id="slotDate" name="slotDate" required>
                  </div>
                  <div class="col-12 col-md-3">
                    <label for="slotTime" class="form-label fw-bold">Time Slot *</label>
                    <input type="text" class="form-control" id="slotTime" name="slotTime" placeholder="6:00 AM - 7:00 AM" required>
                  </div>
                  <div class="col-6 col-md-2">
                    <label for="totalSlots" class="form-label fw-bold">Slots *</label>
                    <input type="number" min="1" class="form-control" id="totalSlots" name="totalSlots" value="1" required>
                  </div>
                  <div class="col-6 col-md-2">
                    <label for="slotStatus" class="form-label fw-bold">Status</label>
                    <select class="form-select" id="slotStatus" name="slotStatus">
                      <option value="OPEN" selected>OPEN</option>
                      <option value="BLOCKED">BLOCKED</option>
                    </select>
                  </div>
                </div>
                <button type="submit" class="btn btn-success mt-3">Save Time Slot</button>
              </form>
              <?php } ?>
            </div>
          </div>

          <div class="table-responsive">
            <table class="table table-bordered align-middle bg-white">
              <thead class="table-light">
                <tr>
                  <th>Court</th>
                  <th>Date</th>
                  <th>Time Slot</th>
                  <th>Booked</th>
                  <th>Status</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php if (count($slotsList) == 0) { ?>
                <tr>
                  <td colspan="6" class="text-center text-muted">No time slots configured yet.</td>
                </tr>
                <?php } ?>
                <?php foreach ($slotsList as $slotRow) { ?>
                <tr>
                  <td class="fw-bold"><?php print $slotRow["court_name"]; ?></td>
                  <td><?php print $slotRow["slot_date"]; ?></td>
                  <td><?php print $slotRow["time_slot"]; ?></td>
                  <td><?php print $slotRow["booked_slots"]; ?> / <?php print $slotRow["total_slots"]; ?></td>
                  <td>
                    <span class="badge <?php if ($slotRow["status"] == "OPEN") { ?>bg-success<?php } else { ?>bg-secondary<?php } ?>">
                      <?php print $slotRow["status"]; ?>
                    </span>
                  </td>
                  <td class="d-flex gap-2">
                    <form action="admin_dashboard.php" method="POST" class="d-inline">
                      <input type="hidden" name="actionType" value="toggle_slot">
                      <input type="hidden" name="slotId" value="<?php print $slotRow["id"]; ?>">
                      <input type="hidden" name="newStatus" value="<?php if ($slotRow["status"] == "OPEN") { ?>BLOCKED<?php } else { ?>OPEN<?php } ?>">
                      <button type="submit" class="btn btn-sm btn-outline-primary">
                        <?php if ($slotRow["status"] == "OPEN") { ?>Block Slot<?php } else { ?>Open Slot<?php } ?>
                      </button>
                    </form>
                    <form action="admin_dashboard.php" method="POST" class="d-inline">
                      <input type="hidden" name="actionType" value="delete_slot">
                      <input type="hidden" name="slotId" value="<?php print $slotRow["id"]; ?>">
                      <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                    </form>
                  </td>
                </tr>
                <?php } ?>
              </tbody>
            </table>
          </div>
        </section>

        <section class="mb-5">
          <h3 class="fw-bold mb-3">3) Manage Open Play Sessions</h3>
          <div class="card shadow-sm border-0 p-4 mb-4">
            <div class="card-body">
              <form action="admin_dashboard.php" method="POST">
                <input type="hidden" name="actionType" value="save_open_play">
                <input type="hidden" name="playId" value="0">
                <div class="row g-3">
                  <div class="col-12 col-md-3">
                    <label for="playTitle" class="form-label fw-bold">Session Title *</label>
                    <input type="text" class="form-control" id="playTitle" name="playTitle" placeholder="Open Play title" required>
                  </div>
                  <div class="col-12 col-md-3">
                    <label for="playVenue" class="form-label fw-bold">Venue / Court *</label>
                    <input type="text" class="form-control" id="playVenue" name="playVenue" placeholder="Venue name" required>
                  </div>
                  <div class="col-12 col-md-2">
                    <label for="playDate" class="form-label fw-bold">Date *</label>
                    <input type="date" class="form-control" id="playDate" name="playDate" required>
                  </div>
                  <div class="col-12 col-md-2">
                    <label for="playTime" class="form-label fw-bold">Time *</label>
                    <input type="text" class="form-control" id="playTime" name="playTime" placeholder="6:00 AM - 9:00 AM" required>
                  </div>
                  <div class="col-6 col-md-1">
                    <label for="playFee" class="form-label fw-bold">Fee (P) *</label>
                    <input type="number" step="0.01" class="form-control" id="playFee" name="playFee" placeholder="0.00" required>
                  </div>
                  <div class="col-6 col-md-1">
                    <label for="maxSlots" class="form-label fw-bold">Slots *</label>
                    <input type="number" min="1" class="form-control" id="maxSlots" name="maxSlots" value="8" required>
                  </div>
                </div>
                <div class="row g-3 mt-1">
                  <div class="col-12 col-md-3">
                    <label for="playSkill" class="form-label fw-bold">Skill Level</label>
                    <select class="form-select" id="playSkill" name="playSkill">
                      <option value="All Levels" selected>All Levels</option>
                      <option value="Beginner">Beginner</option>
                      <option value="Intermediate">Intermediate</option>
                      <option value="Advanced">Advanced</option>
                    </select>
                  </div>
                </div>
                <button type="submit" class="btn btn-primary mt-3">Create Open Play</button>
              </form>
            </div>
          </div>

          <div class="table-responsive">
            <table class="table table-bordered align-middle bg-white">
              <thead class="table-light">
                <tr>
                  <th>Session</th>
                  <th>Venue</th>
                  <th>Date &amp; Time</th>
                  <th>Fee</th>
                  <th>Slots</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php if (count($playsList) == 0) { ?>
                <tr>
                  <td colspan="6" class="text-center text-muted">No open play sessions created yet.</td>
                </tr>
                <?php } ?>
                <?php foreach ($playsList as $playRow) { ?>
                <tr>
                  <td class="fw-bold"><?php print $playRow["title"]; ?> <span class="badge bg-info text-dark"><?php print $playRow["skill_level"]; ?></span></td>
                  <td><?php print $playRow["venue_name"]; ?></td>
                  <td><?php print $playRow["play_date"]; ?> | <?php print $playRow["time_slot"]; ?></td>
                  <td>P<?php print $playRow["fee"]; ?></td>
                  <td><?php print $playRow["booked_slots"]; ?> / <?php print $playRow["max_slots"]; ?></td>
                  <td>
                    <form action="admin_dashboard.php" method="POST" class="d-inline">
                      <input type="hidden" name="actionType" value="delete_open_play">
                      <input type="hidden" name="playId" value="<?php print $playRow["id"]; ?>">
                      <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                    </form>
                  </td>
                </tr>
                <?php } ?>
              </tbody>
            </table>
          </div>
        </section>

        <section class="mb-5">
          <h3 class="fw-bold mb-3">4) Monitor Bookings</h3>
          <div class="table-responsive">
            <table class="table table-bordered align-middle bg-white">
              <thead class="table-light">
                <tr>
                  <th>ID</th>
                  <th>Player</th>
                  <th>Type</th>
                  <th>Activity / Court</th>
                  <th>Date &amp; Time</th>
                  <th>Slots</th>
                  <th>Total</th>
                  <th>Status</th>
                  <th>Manage</th>
                </tr>
              </thead>
              <tbody>
                <?php if (count($bookingsList) == 0) { ?>
                <tr>
                  <td colspan="9" class="text-center text-muted">No bookings recorded yet.</td>
                </tr>
                <?php } ?>
                <?php foreach ($bookingsList as $bookingRow) { ?>
                <tr>
                  <td><?php print $bookingRow["id"]; ?></td>
                  <td><?php print $bookingRow["firstname"]; ?> <?php print $bookingRow["lastname"]; ?></td>
                  <td><?php print $bookingRow["booking_type"]; ?></td>
                  <td class="fw-bold"><?php print $bookingRow["activity_name"]; ?></td>
                  <td><?php print $bookingRow["booking_date"]; ?> | <?php print $bookingRow["time_slot"]; ?></td>
                  <td><?php print $bookingRow["slots_booked"]; ?></td>
                  <td>P<?php print $bookingRow["total_amount"]; ?></td>
                  <td>
                    <span class="badge <?php if ($bookingRow["status"] == "CONFIRMED") { ?>bg-success<?php } else { ?>bg-warning text-dark<?php } ?>">
                      <?php print $bookingRow["status"]; ?>
                    </span>
                  </td>
                  <td class="d-flex flex-wrap gap-1">
                    <form action="admin_dashboard.php" method="POST" class="d-inline">
                      <input type="hidden" name="actionType" value="update_booking_status">
                      <input type="hidden" name="bookingId" value="<?php print $bookingRow["id"]; ?>">
                      <input type="hidden" name="newBookingStatus" value="CONFIRMED">
                      <button type="submit" class="btn btn-sm btn-outline-success">Confirm</button>
                    </form>
                    <form action="admin_dashboard.php" method="POST" class="d-inline">
                      <input type="hidden" name="actionType" value="update_booking_status">
                      <input type="hidden" name="bookingId" value="<?php print $bookingRow["id"]; ?>">
                      <input type="hidden" name="newBookingStatus" value="CANCELLED">
                      <button type="submit" class="btn btn-sm btn-outline-warning text-dark">Cancel</button>
                    </form>
                    <form action="admin_dashboard.php" method="POST" class="d-inline">
                      <input type="hidden" name="actionType" value="delete_booking">
                      <input type="hidden" name="bookingId" value="<?php print $bookingRow["id"]; ?>">
                      <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                    </form>
                  </td>
                </tr>
                <?php } ?>
              </tbody>
            </table>
          </div>
        </section>

        <section>
          <h3 class="fw-bold mb-3">5) Player Inquiries</h3>
          <div class="table-responsive">
            <table class="table table-bordered align-middle bg-white">
              <thead class="table-light">
                <tr>
                  <th>ID</th>
                  <th>Name</th>
                  <th>Email</th>
                  <th>Message</th>
                  <th>Submitted</th>
                  <th>Action</th>
                </tr>
              </thead>
              <tbody>
                <?php if (count($inquiriesList) == 0) { ?>
                <tr>
                  <td colspan="6" class="text-center text-muted">No inquiries submitted yet.</td>
                </tr>
                <?php } ?>
                <?php foreach ($inquiriesList as $inqRow) { ?>
                <tr>
                  <td><?php print $inqRow["id"]; ?></td>
                  <td class="fw-bold"><?php print $inqRow["sender_name"]; ?></td>
                  <td><?php print $inqRow["sender_email"]; ?></td>
                  <td><?php print $inqRow["message"]; ?></td>
                  <td><?php print $inqRow["submitted_at"]; ?></td>
                  <td>
                    <form action="admin_dashboard.php" method="POST" class="d-inline">
                      <input type="hidden" name="actionType" value="delete_inquiry">
                      <input type="hidden" name="inquiryId" value="<?php print $inqRow["id"]; ?>">
                      <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                    </form>
                  </td>
                </tr>
                <?php } ?>
              </tbody>
            </table>
          </div>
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
