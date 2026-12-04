<?php
session_start();

$contactName = "";
$contactEmail = "";

if (isset($_SESSION["user_id"])) {
    $serverName = "DESKTOP-RPHNGU6\\SQLEXPRESS";
    $connectionOptions = [
        "Database" => "DLSU",
        "Uid" => "",
        "PWD" => ""
    ];
    $conn = sqlsrv_connect($serverName, $connectionOptions);

    if ($conn != false) {
        $userId = (int)$_SESSION["user_id"];
        $contactUserResult = sqlsrv_query($conn, "SELECT firstname, lastname, email FROM FP_USERS WHERE id = " . $userId);
        if ($contactUserResult != false) {
            $contactUser = sqlsrv_fetch_array($contactUserResult, SQLSRV_FETCH_ASSOC);
            if ($contactUser != null) {
                $contactName = trim((string)$contactUser["firstname"] . " " . (string)$contactUser["lastname"]);
                $contactEmail = (string)$contactUser["email"];
            }
        }
        sqlsrv_close($conn);
    }
}
?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Contact - PikUrBal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css?v=contact-page-2" rel="stylesheet" integrity="sha384-rbsA2VBKQhggwzxH7pPCaAqO46MgnOM80zW1RWuH61DGLwZJEdK2Kadq2F9CUG65" crossorigin="anonymous">
    <link rel="stylesheet" href="pikurbal-base.css?v=contact-page-2">
    <link rel="stylesheet" href="pikurbal-home.css?v=contact-page-2">
  </head>
  <body class="player-dash">
    <nav class="navbar navbar-expand-lg bg-primary navbar-dark sticky-top py-2">
      <div class="container-fluid">
        <div class="d-flex align-items-center gap-2">
          <div class="dropdown">
            <button class="btn p-0 border-0 bg-transparent dropdown-toggle" type="button" id="logoDropdownContact" data-bs-toggle="dropdown" aria-expanded="false" aria-label="PikUrBal Menu">
              <img src="33799f79-253e-4e1e-9594-8ae25e28cce7.png" alt="PikUrBal TR Logo" width="52" height="52" class="rounded-circle bg-white p-1 border border-2 border-light" style="object-fit: cover;">
            </button>
            <ul class="dropdown-menu shadow" aria-labelledby="logoDropdownContact">
              <li><a class="dropdown-item" href="faq.html">FAQ</a></li>
              <li><a class="dropdown-item active" href="contact.php">Contact</a></li>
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
              <a class="nav-link" href="dashboard.php">DASHBOARD</a>
            </li>
            <li class="nav-item">
              <a class="nav-link" href="existusers.php?logout=1">LOGOUT</a>
            </li>
          </ul>
        </div>
      </div>
    </nav>

    <main class="py-5">
      <div class="container">
        <div class="row g-4 justify-content-center">
          <div class="col-12 col-md-8 col-lg-4">
            <div class="card shadow-sm border-0 h-100 p-4">
              <div class="card-body">
                <h4 class="card-title fw-bold mb-3">Contact PikUrBal</h4>
                <p class="text-muted small mb-4">Reach out for court booking support, open play schedules, or venue inquiries.</p>
                <p class="mb-2"><strong class="d-block">Email:</strong> support@pikurbal.local</p>
                <p class="mb-2"><strong class="d-block">Main Hub Area:</strong> Imus, Cavite</p>
              </div>
            </div>
          </div>
          <div class="col-12 col-md-8 col-lg-6">
            <div class="card shadow-sm border-0 p-4">
              <div class="card-body">
                <h3 class="card-title text-center fw-bold mb-4">Inquiry Form</h3>
                <form action="inquiry_connect.php" method="POST">
                  <div class="mb-3">
                    <label for="name" class="form-label">Name</label>
                    <input type="text" class="form-control" id="name" name="name" value="<?php print htmlspecialchars($contactName, ENT_QUOTES, "UTF-8"); ?>" placeholder="Your name" required>
                  </div>
                  <div class="mb-3">
                    <label for="email" class="form-label">Email</label>
                    <input type="email" class="form-control" id="email" name="email" value="<?php print htmlspecialchars($contactEmail, ENT_QUOTES, "UTF-8"); ?>" placeholder="email@example.com" required>
                  </div>
                  <div class="mb-3">
                    <label for="message" class="form-label">Message</label>
                    <textarea class="form-control" id="message" name="message" rows="3" placeholder="Type your message here..."></textarea>
                  </div>
                  <button type="submit" class="btn btn-primary w-100">Send</button>
                  <div class="form-text text-center mt-2 text-muted small">Your profile name won't be shared. Never submit passwords.</div>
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
