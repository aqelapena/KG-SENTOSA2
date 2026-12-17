<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link
        href="https://fonts.googleapis.com/css2?family=Great+Vibes&family=Poppins:wght@100;200;300;400;500;600;700;800&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="https://stackpath.bootstrapcdn.com/font-awesome/4.7.0/css/font-awesome.min.css">
    <link rel="stylesheet" href="https://stackpath.bootstrapcdn.com/bootstrap/4.5.2/css/bootstrap.min.css">
    <link rel="stylesheet" href="assets/vendor/css/animate.css">
    <link rel="stylesheet" href="assets/vendor/css/owl.carousel.min.css">
    <link rel="stylesheet" href="assets/vendor/css/owl.theme.default.min.css">

    <link rel="stylesheet" href="assets/vendor/css/aos.css">

    <link rel="stylesheet" href="http://code.ionicframework.com/ionicons/2.0.1/css/ionicons.min.css">

    <link rel="stylesheet" href="assets/vendor/css/bootstrap-datepicker.css">
    <link rel="stylesheet" href="assets/vendor/css/jquery.timepicker.css">


    <link rel="stylesheet" href="assets/vendor/css/flaticon.css">
    <link rel="stylesheet" href="assets/vendor/css/icomoon.css">
    <link rel="stylesheet" href="assets/css/style.css">
	<link rel="icon" href="assets/images/icon.png" />

    <style>
    /* ===== NAVBAR: skrin kecil (menu jadi butang ☰) ===== */
    @media (max-width: 991.98px) {
      .ftco-navbar-light {
        top: 20px;
        padding: 0 10px;
      }
      .ftco-navbar-light .navbar-toggler {
        border-color: rgba(255, 255, 255, .45);
        padding: 6px 10px;
      }
      .ftco-navbar-light .navbar-collapse {
        background: rgba(20, 22, 24, .95);
        border-radius: 10px;
        margin-top: 12px;
        padding: 8px 0;
      }
      .ftco-navbar-light .navbar-nav > .nav-item > .nav-link {
        padding: 10px 20px;
      }
    }

    /* ===== HERO TEXT: kecilkan ikut saiz skrin ===== */
    @media (max-width: 991.98px) {
      .owl-carousel.home-slider .slider-item .slider-text .subheading {
        font-size: 56px;
      }
      .owl-carousel.home-slider .slider-item .slider-text h1 {
        font-size: 34px;
        letter-spacing: 2px;
        line-height: 1.35;
      }
    }
    @media (max-width: 575.98px) {
      .owl-carousel.home-slider .slider-item .slider-text .subheading {
        font-size: 42px;
      }
      .owl-carousel.home-slider .slider-item .slider-text h1 {
        font-size: 24px;
        letter-spacing: 1px;
      }
    }

    /* ===== ABOUT / INTRO SECTION ===== */
    @media screen and (max-width: 1199px) {
      .intro { padding-top: 60px; }

      .intro .col {
        display: flex;
        flex-direction: column;
      }

      .intro .col > .row { order: 1; }
      .intro .intro_col {
        flex: 0 0 100%;
        max-width: 100%;
      }
      .intro_image img {
        width: 100%;
        height: 320px;
        object-fit: cover;
        display: block;
      }

      .intro_content {
        order: 2;
        position: relative;
        top: auto;
        right: auto;
        transform: none;
        max-width: 92%;
        margin: -60px auto 0;
        padding: 35px 30px;
        box-shadow: 0 25px 50px rgba(0, 0, 0, 0.15);
      }
    }

    @media screen and (max-width: 767px) {
      .intro_image img { height: 220px; }

      .intro_content {
        max-width: 100%;
        margin: -30px 0 0;
        padding: 28px 20px;
        border-radius: 0 0 20px 20px;
      }

      .intro_title h2 { font-size: 32px; }

      .intro_text {
        margin-top: 18px;
        font-size: 13px;
        line-height: 1.8;
      }
    }
    </style>

    <title>Home</title>
</head>

<body>
 
    <nav class="navbar navbar-expand-lg navbar-dark ftco_navbar bg-dark ftco-navbar-light" id="ftco-navbar">
        <div class="container">
            <a href="index.php" class="navbar-brand">Issues Tracker</a>

            <button class="navbar-toggler" type="button" data-toggle="collapse" data-target="#ftco-nav"
                aria-controls="ftco-nav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="ftco-nav">
                <ul class="navbar-nav ml-auto">
                    <li class="nav-item active"><a href="index.php" class="nav-link">About us</a></li>
                    <li class="nav-item"><a href="role-select.php" class="nav-link">Register</a></li>
                    <li class="nav-item"><a href="contact.php" class="nav-link">Contact Us</a></li>
                </ul>
            </div>
        </div>
    </nav>

    <section class="home-slider owl-carousel js-fullheight">
        <div class="slider-item js-fullheight" style="background-image: url(assets/images/kampung.jpeg);">
            <div class="overlay"></div>
            <div class="container">
                <div class="row slider-text js-fullheight justify-content-center align-items-center"
                    data-scrollax-parent="true">

                    <div class="col-md-12 col-sm-12 text-center ftco-animate">
                        <span class="subheading">Kampung Sentosa</span>
                        <h1 class="mb-4">"Where Everyone Feels at Home"</h1>
                    </div>

                </div>
            </div>
        </div>

    </section>
	
 <section class="ftco-wrap-about" id="about">
        <div class="intro">
            <div class="container">
                <div class="row">
                    <div class="col">
                        <div class="intro_content">
                            <div class="intro_title">
                                <h2>Issues Tracker</h2>
                            </div>
                            <div class="intro_text">
                                <p>The Kampung Sentosa Issues Tracker is a community-driven platform that enables residents to easily report neighborhood 
                                    problems, such as potholes, garbage, broken facilities, and other issues. For the local authorities, it provides a robust 
                                    system to efficiently manage, prioritize, and resolve these issues, ensuring transparency and accountability. This collaborative 
                                    tool fosters a stronger connection between residents and local teams, ultimately working together to maintain a clean, safe, and 
                                    well-functioning community.</p>
                            </div>
								
                        </div>
                        <div class="row">
                            <div class="col-xl-4 col-md-6 intro_col">
                                <div class="intro_image"><img src="assets/images/gambar.jpg" alt="intro"></div>
                            </div>
                     
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

	<br><br>


    <section class="ftco-section" id="chef">
        <div class="container">
            <div class="row justify-content-center mb-5 pb-2">
                <div class="col-md-12 text-center heading-section ftco-animate">
                    <span class="subheading">Our</span>
                    <h2 class="mb-4">Vision, Mission and Objectives</h2>
                </div>
            </div>
            <div class="row">
                <div class="col-md-6 col-lg-3 ftco-animate">
                    <div class="staff">
                        <div class="text pt-4">
                            <h3>Mission</h3>
                            <span class="position mb-2">To provide a streamlined, efficient, and collaborative platform for identifying, 
                                managing, and resolving issues, ensuring transparency, accountability, and continuous improvement in workflows</span>
                        </div>
                    </div>
                </div>
                <div class="col-md-6 col-lg-3 ftco-animate">
                    <div class="staff">
                        <div class="text pt-4">
                            <h3>Vision</h3>
                            <span class="position mb-2">To be the most trusted and user-friendly issue-tracking solution, empowering teams worldwide to achieve operational 
                            excellence through effective problem-solving and seamless collaboration.</span>
                        </div>
                    </div>
                </div>
                <div class="col-md-6 col-lg-3 ftco-animate">
                    <div class="staff">
                        <div class="text pt-4">
                            <h3>Objective</h3>
                            <span class="position mb-2"><b>Streamline Issue Management</b></span>
                            <span class="position mb-2">Simplify the process of logging, categorizing, 
                                and prioritizing issues to enhance team productivity and focus on critical tasks.</span>

                                <span class="position mb-2"><b>Increase Efficiency</b></span>
                            <span class="position mb-2">Reduce time to resolution by implementing automated workflows, 
                                notifications, and prioritization mechanisms.</span>
                                
                        </div>
                    </div>
                </div>
                <div class="col-md-6 col-lg-3 ftco-animate">
                    <div class="staff">
                        <div class="text pt-4">
                        <span class="position mb-2"><b>Facilitate Continuous Improvement</b></span>
                            <span class="position mb-2">Enable data-driven decision-making by tracking trends, 
                                analyzing performance metrics, and generating actionable insights from historical data.</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
 
    <section class="ftco-footer ftco-bg-dark ftco-section">
        <div class="container">

<footer style="background-color: #f8f9fa; padding: 20px; text-align: center; border-top: 1px solid #e0e0e0;">
    <p style="margin: 0; font-size: 14px; color: #6c757d;">
        &copy; <?php echo date('Y'); ?> Kampung Sentosa Issues Tracker. All rights reserved.
    </p>
    <p style="margin: 5px 0 0; font-size: 12px; color: #6c757d;">
        Designed for seamless issue management and collaboration.
    </p>
</footer>
        </div>
    </section>

	
	    <!-- scripts -->
    <script src="assets/vendor/js/jquery.min.js"></script>
    <script src="assets/vendor/js/jquery-migrate-3.0.1.min.js"></script>
    <script src="assets/vendor/js/bootstrap.min.js"></script>
    <script src="assets/vendor/js/jquery.waypoints.min.js"></script>
    <script src="assets/vendor/js/jquery.stellar.min.js"></script>
    <script src="assets/vendor/js/owl.carousel.min.js"></script>
    <script src="assets/vendor/js/jquery.magnific-popup.min.js"></script>
    <script src="assets/vendor/js/aos.js"></script>
    <script src="assets/vendor/js/jquery.animateNumber.min.js"></script>
    <script src="assets/vendor/js/bootstrap-datepicker.js"></script>
    <script src="assets/vendor/js/jquery.timepicker.min.js"></script>
    <script src="assets/vendor/js/scrollax.min.js"></script>
    <script src="assets/js/main.js"></script>
</body>

</html>