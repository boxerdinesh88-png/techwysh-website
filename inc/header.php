<?php /* Site header for PHP pages: set $page_title, $page_desc, $page_heading, $page_crumbs first. */ ?>
<!DOCTYPE html>
<html lang="en">

<head>
    <!-- Basic Page Needs -->
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="description" content="<?= h($page_desc) ?>">
    <?php if (!empty($page_og)): ?>
    <meta property="og:type" content="article">
    <meta property="og:title" content="<?= h($page_og['title']) ?>">
    <meta property="og:description" content="<?= h($page_desc) ?>">
    <meta property="og:url" content="<?= h($page_og['url']) ?>">
    <?php if ($page_og['image'] !== ''): ?><meta property="og:image" content="<?= h($page_og['image']) ?>"><?php endif; ?>
    <meta name="twitter:card" content="summary_large_image">
    <?php endif; ?>


    <!-- Page Title -->
    <title><?= h($page_title) ?> | Techwysh Energy Pvt. Ltd.</title>
	<META NAME="Description" CONTENT="Techwysh Energy Pvt. Ltd. formed in the year 2013 as Techwysh Services & Solutions as an Oil & Gas service Provider Company.">
<META NAME="Keywords" CONTENT="Techwysh Energy Pvt. Ltd.">
<meta name="Robots" content="index,follow" />

    <!-- Favicon -->
    <link rel="icon" type="image/png" href="favicon.png">

    <!-- Mobile Specific Metas -->
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <!-- Bootstrap core CSS -->
    <link href="css/bootstrap.min.css" rel="stylesheet">

    <!-- Font Awesome CSS -->
    <link rel="stylesheet" href="fonts/font-awesome/css/font-awesome.min.css">

    <!-- Custom styles for this template -->
    <link href="css/style.css" rel="stylesheet">
    <link href="css/pro.css" rel="stylesheet">

</head>

<body class="about company-pg">
   <!-- Page Wrapper -->
<div class="wrapper">

<!-- H start -->
        <header>
            <div class="header-area">

                <!-- Top Contact Info -->
                <div class="row logo-top-info">
                    <div class="container">
                        <div class="col-md-3 logo">
                            <!-- Main Logo -->
                            <a href="index.html"><img src="images/logo.png" alt="Techwysh Service Pvt. Ltd." /></a>
                            <!-- Responsive Toggle Menu -->
                            <button type="button" class="navbar-toggle" data-toggle="collapse" data-target="#navbar">
                                <span class="sr-only"> Main Menu </span>
                                <span class="icon-bar"></span>
                                <span class="icon-bar"></span>
                                <span class="icon-bar"></span>
                            </button>
                        </div>
                        <div class="col-md-9 top-info-social">
                            <div class="pull-right">
                                <div class="top-info">
                                    <div class="call">
                                        <h3> CALL US </h3>
                                        <p> +91-11-40050611 </p>
                                    </div>
                                    <div class="email">
                                        <h3> EMAIL US </h3>
                                        <p> info@techwysh.com </p>
                                    </div>
                                    
                                </div>
                                <a href="employee/" class="hdr-login"><i class="fa fa-user" aria-hidden="true"></i> Employee Login</a>
                                <div class="social">
                                    <ul class="social-icons">
                                        <li><a href="https://www.linkedin.com/company/techwyshenergy/" target="_blank" rel="noopener" aria-label="Techwysh Energy on LinkedIn"><i class="fa fa-linkedin" aria-hidden="true"></i></a></li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Main Navigation Section -->

                <nav id="navbar" class="collapse navbar-collapse main-menu">

                    <div class="container">

                        <ul class="main-menu">

                            <li class="active"> <a href="index.html"> Home </a></li>

							<li><a href="techwysh.html"> About Us</a> </li>

                            

                            <li class="dropdown"><a href="#" data-toggle="dropdown"> Services

                                <i class="fa fa-chevron-down dropdown-toggle"> </i>  </a>

                                <ul><li><a href="drilling-workover-operations.html"> Drilling & Workover Operations</a> </li>

                                    <li><a href="well-testing-flow-back-services.html"> Well Testing &#038; Flow back Services </a> </li>

                                    <li><a href="manpower-services.html"> Manpower Services </a> </li>

									<li><a href="slickline-services.html"> Slickline Services </a> </li>

									<li><a href="top-site-mechanical-construction.html"> Top Site Mechanical Construction </a> </li>

									<li><a href="wellhead-maintenance-services.html"> Wellhead Maintenance Services </a> </li>

									<li><a href="https://www.techwyshchem.com" target="_new"> Chemical Supplies </a> </li>

									<li><a href="miscellaneous-oilfield-support.html"> Miscellaneous Oilfield support</a> </li>

                                </ul>

                            </li>

                           

                            

                            <li><a href="products.html"> Products</a> </li>

                            <li><a href="our-strength.html"> Our Strength</a> </li>

							<li><a href="clients.html"> CLIENTS</a> </li>

                            <li><a href="careers.php"> Careers</a> </li>

                            <li><a href="blog.php"> Blog</a> </li>

                            <li><a href="brochure.php"> Brochure</a> </li>
                            <li><a href="contact.html"> CONTACT </a> </li>

                            <li class="menu-employee"><a href="employee/"> Employee Login</a> </li>

                        </ul>

                    </div>

                </nav>

            </div>

        </header>

<!-- H end -->
<!-- Main Content Section -->
        <main class="main">
            <!-- Page Title -->
            <div class="page-title text-center">
                <h2 class="title"><?= h($page_heading) ?></h2>
                
            </div>
            <!-- Page Title -->
            <!-- Breadcrumbs -->
            <div class="breadcrumbs">
                <div class="container">
                    <span class="parent"> <i class="fa fa-home"></i> <a href="index.html"> Home </a> </span>
                    <?php foreach ($page_crumbs as $c): ?><i class="fa fa-chevron-right"></i><?php if (!empty($c[1])): ?><span class="parent"> <a href="<?= h($c[1]) ?>"><?= h($c[0]) ?></a> </span><?php else: ?><span class="child"> <?= h($c[0]) ?></span><?php endif; endforeach; ?></div></div>
