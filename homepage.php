<?php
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

$addedCourts = [];
$courtSql = "SELECT * FROM FP_COURTS WHERE status = 'ACTIVE' ORDER BY id DESC";
$courtRes = sqlsrv_query($conn, $courtSql);
if ($courtRes != false) {
    while ($c = sqlsrv_fetch_array($courtRes, SQLSRV_FETCH_ASSOC)) {
        $addedCourts[] = $c;
    }
}
?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>PikUrBal - Let the Ball Pick You</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-rbsA2VBKQhggwzxH7pPCaAqO46MgnOM80zW1RWuH61DGLwZJEdK2Kadq2F9CUG65" crossorigin="anonymous">
    <link rel="stylesheet" href="pikurbal-base.css">
    <link rel="stylesheet" href="pikurbal-home.css">
  </head>
  <body class="player-dash" id="top">
    <nav class="navbar navbar-expand-lg bg-primary navbar-dark sticky-top py-2">
      <div class="container-fluid">
        <a class="navbar-brand fw-bold d-flex align-items-center gap-2 fs-4" href="homepage.php">
          <img src="33799f79-253e-4e1e-9594-8ae25e28cce7.png" alt="PikUrBal TR Logo" width="52" height="52" class="rounded-circle bg-white p-1 border border-2 border-light" style="object-fit: cover;">
          <span>
            PikUrBal
            <small class="d-block text-light fs-6 fw-normal">Let the Ball Pick You</small>
          </span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarSupportedContent" aria-controls="navbarSupportedContent" aria-expanded="false" aria-label="Toggle navigation">
          <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarSupportedContent">
          <ul class="navbar-nav ms-auto mb-2 mb-lg-0 fs-5 gap-lg-2">
            <li class="nav-item">
              <a class="nav-link active" aria-current="page" href="homepage.php">HOME</a>
            </li>
            <li class="nav-item">
              <a class="nav-link" href="#faq">FAQ</a>
            </li>
            <li class="nav-item">
              <a class="nav-link" href="#contact">CONTACT</a>
            </li>
          </ul>
        </div>
      </div>
    </nav>

    <header id="home" class="bg-light py-5 border-bottom">
      <div class="container py-4">
        <div class="row align-items-center gy-4">
          <div class="col-12 col-lg-7">
            <h1 class="display-5 fw-bold fst-italic mb-2">"PikUrBal: Because choosing your own partner is risky—let the plastic ball decide your fate."</h1>
            <p class="fw-semibold text-warning mb-3">
              Where your backhand is questionable, your kitchen violations are frequent, and the ball picks who suffers next.
            </p>
            <p class="lead text-secondary mb-4">
              Skip the awkward court roll-call. Jump into local open plays, lock in court hours, and rally with players who actually show up on time.
            </p>
            <div class="d-flex gap-2">
              <a href="newusers.php" class="btn btn-success btn-lg px-4">REGISTER NOW!</a>
              <a href="existusers.php" class="btn btn-outline-primary btn-lg px-4">LOGIN</a>
            </div>
          </div>
          <div class="col-12 col-lg-5 text-center">
            <div class="hero-photo-box shadow">
              <img src="https://static.vecteezy.com/system/resources/thumbnails/035/916/700/small_2x/cool-editable-pickleball-background-for-any-graphic-purpose-vector.jpg" alt="PikUrBal Court Graphic" class="img-fluid w-100" style="max-height: 340px; object-fit: cover;">
            </div>
          </div>
        </div>
      </div>
    </header>

    <section id="famous-courts" class="py-5">
      <div class="container">
        <div class="text-center mb-5">
          <h2 class="fw-bold">Active Courts Ready for Dinks &amp; Drives</h2>
          <p class="text-muted">Live courts on PikUrBal—pick a spot before someone else dinks it away.</p>
        </div>
        <?php if (count($addedCourts) == 0) { ?>
          <p class="text-center text-muted mb-0">No active courts are listed yet. Court photos will appear when a facility manager uploads them.</p>
        <?php } else { ?>
        <div class="row g-4">
          <?php foreach ($addedCourts as $court) {
            $courtPic = str_replace("\\", "/", trim((string)$court["court_pic"]));
            if (strtolower(substr($courtPic, 0, 8)) != "uploads/" || strpos($courtPic, "..") !== false) {
              $courtPic = "";
            }
          ?>
          <div class="col-12 col-md-4">
            <article class="card h-100 shadow-sm border-0 court-listing-card">
              <?php if ($courtPic != "") { ?>
              <img class="court-card-image" src="<?php print htmlspecialchars($courtPic, ENT_QUOTES, "UTF-8"); ?>" alt="<?php print htmlspecialchars($court["court_name"], ENT_QUOTES, "UTF-8"); ?> court" loading="lazy">
              <?php } else { ?>
              <div class="court-photo-missing">Court photo not uploaded</div>
              <?php } ?>
              <div class="card-body">
                <span class="badge bg-primary mb-2"><?php print $court["location"]; ?></span>
                <h5 class="card-title fw-bold"><?php print $court["court_name"]; ?></h5>
                <p class="card-text text-secondary mb-2">
                  Surface: <?php print $court["court_type"]; ?>
                </p>
                <span class="badge bg-success">P<?php print $court["hourly_rate"]; ?> / hr</span>
              </div>
            </article>
          </div>
          <?php } ?>
        </div>
        <?php } ?>
      </div>
    </section>

    <section id="faq" class="py-5 bg-light border-top">
      <div class="container">
        <div class="text-center mb-4">
          <h2 class="fw-bold">Frequently Asked Questions</h2>
          <p class="text-muted">Quick answers about court bookings, open play sessions, and accounts.</p>
        </div>
        <div class="row justify-content-center">
          <div class="col-12 col-lg-8">
            <div class="accordion shadow-sm" id="homeFaqAccordion">
              <div class="accordion-item">
                <h2 class="accordion-header" id="homeFaqOne">
                  <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#homeCollapseOne" aria-expanded="true" aria-controls="homeCollapseOne">
                    How do I start booking courts or joining open plays?
                  </button>
                </h2>
                <div id="homeCollapseOne" class="accordion-collapse collapse show" aria-labelledby="homeFaqOne" data-bs-parent="#homeFaqAccordion">
                  <div class="accordion-body">
                    Create an account on the registration page or log in with an existing account to open your dashboard.
                  </div>
                </div>
              </div>
              <div class="accordion-item">
                <h2 class="accordion-header" id="homeFaqTwo">
                  <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#homeCollapseTwo" aria-expanded="false" aria-controls="homeCollapseTwo">
                    Can I cancel a booking or open play after joining?
                  </button>
                </h2>
                <div id="homeCollapseTwo" class="accordion-collapse collapse" aria-labelledby="homeFaqTwo" data-bs-parent="#homeFaqAccordion">
                  <div class="accordion-body">
                    Yes. Once logged in, your upcoming plays and court bookings appear on your dashboard where you can cancel them.
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>

    <section id="contact" class="py-5 border-top">
      <div class="container">
        <div class="row justify-content-center">
          <div class="col-12 col-md-8 col-lg-6">
            <div class="card shadow-sm border-0 p-4">
              <div class="card-body">
                <h3 class="card-title text-center fw-bold mb-4">Contact Us</h3>
                <form action="inquiry_connect.php" method="POST">
                  <div class="mb-3">
                    <label for="home_name" class="form-label">Name</label>
                    <input type="text" class="form-control" id="home_name" name="name" placeholder="Your name" required>
                  </div>
                  <div class="mb-3">
                    <label for="home_email" class="form-label">Email</label>
                    <input type="email" class="form-control" id="home_email" name="email" placeholder="email@example.com" required>
                  </div>
                  <div class="mb-3">
                    <label for="home_message" class="form-label">Message</label>
                    <textarea class="form-control" id="home_message" name="message" rows="3" placeholder="Type your message here..."></textarea>
                  </div>
                  <button type="submit" class="btn btn-primary w-100">Send</button>
                </form>
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>

    <footer class="py-4 text-center border-top bg-white">
      <p class="mb-0 text-muted">PikUrBal - Let the Ball Pick You &copy; 2026</p>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-kenU1KFdBIe4zVF0s0G1M5b4hcpxyD9F7jL+jjXkk+Q2h455rYXK/7HAuoJl+0I4" crossorigin="anonymous"></script>
  </body>
</html>
<?php
sqlsrv_close($conn);
?>
