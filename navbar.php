<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION["user_id"])) {
    return;
}

$role_id = (int) ($_SESSION["role_id"] ?? 0);
$department_id = (int) ($_SESSION["department_id"] ?? 0);
$full_name = $_SESSION["full_name"] ?? "User";

$is_admin = ($role_id === 1);
$is_cssd = ($role_id === 2);
$is_department_user = ($role_id === 3);

/*
|--------------------------------------------------------------------------
| Find the PHCC department
|--------------------------------------------------------------------------
*/
$phcc_department_id = 0;

$phcc_department_query = mysqli_query($conn, "
    SELECT department_id
    FROM departments
    WHERE department_name = 'PHCC'
    LIMIT 1
");

if ($phcc_department_query) {
    $phcc_department = mysqli_fetch_assoc(
        $phcc_department_query
    );

    if ($phcc_department) {
        $phcc_department_id =
            (int) $phcc_department["department_id"];
    }
}

/*
|--------------------------------------------------------------------------
| Determine the department-user type
|--------------------------------------------------------------------------
*/
$is_phcc_user = (
    $is_department_user &&
    $department_id === $phcc_department_id
);

$is_hospital_department_user = (
    $is_department_user &&
    !$is_phcc_user
);
?>

<style>
    .cssd-navbar {
        background-color: #0d47a1;
    }

    .cssd-navbar .navbar-brand {
        color: white !important;
        font-size: 1.25rem;
    }

    .cssd-navbar .nav-link {
        color: white !important;
        font-weight: 600;
        padding-left: 14px !important;
        padding-right: 14px !important;
    }

    .cssd-navbar .nav-link:hover,
    .cssd-navbar .nav-link:focus {
        background-color: rgba(255, 255, 255, 0.18);
        border-radius: 6px;
    }

    .cssd-navbar .dropdown-menu {
        min-width: 210px;
    }

    .cssd-navbar .dropdown-item {
        padding-top: 9px;
        padding-bottom: 9px;
    }

    .cssd-navbar .user-menu {
        color: white !important;
        font-weight: 600;
    }
</style>

<nav class="navbar navbar-expand-lg navbar-dark cssd-navbar shadow">

    <div class="container-fluid">

        <a class="navbar-brand fw-bold"
           href="<?php
           echo $is_phcc_user
               ? 'phcc_dashboard.php'
               : 'dashboard.php';
           ?>">

            🏥 CSSD Tracking System

        </a>

        <button class="navbar-toggler"
                type="button"
                data-bs-toggle="collapse"
                data-bs-target="#cssdNavbar"
                aria-controls="cssdNavbar"
                aria-expanded="false"
                aria-label="Open navigation">

            <span class="navbar-toggler-icon"></span>

        </button>

        <div class="collapse navbar-collapse"
             id="cssdNavbar">

            <ul class="navbar-nav me-auto">

                <!-- Admin and CSSD can switch between both modules -->
                <?php if ($is_admin || $is_cssd) { ?>

                    <li class="nav-item">

                        <a class="nav-link"
                           href="dashboard.php">

                            Hospital Department

                        </a>

                    </li>

                    <li class="nav-item">

                        <a class="nav-link"
                           href="phcc_dashboard.php">

                            PHCC Department

                        </a>

                    </li>

                <?php } ?>

                <!-- Hospital department users -->
                <?php if ($is_hospital_department_user) { ?>

                    <li class="nav-item">

                        <a class="nav-link"
                           href="dashboard.php">

                            Hospital Department

                        </a>

                    </li>

                <?php } ?>

                <!-- PHCC users -->
                <?php if ($is_phcc_user) { ?>

                    <li class="nav-item">

                        <a class="nav-link"
                           href="phcc_dashboard.php">

                            PHCC Department

                        </a>

                    </li>

                <?php } ?>

                <!-- Reports for Admin and CSSD -->
                <?php if ($is_admin || $is_cssd) { ?>

                    <li class="nav-item">

                        <a class="nav-link"
                           href="reports.php">

                            Reports

                        </a>

                    </li>

                <?php } ?>

                <!-- Admin user management -->
                <?php if ($is_admin) { ?>

                    <li class="nav-item dropdown">

                        <a class="nav-link dropdown-toggle"
                           href="#"
                           role="button"
                           data-bs-toggle="dropdown"
                           aria-expanded="false">

                            Users

                        </a>

                        <ul class="dropdown-menu">

                            <li>
                                <a class="dropdown-item"
                                   href="create_user.php">

                                    Create User

                                </a>
                            </li>

                            <li>
                                <a class="dropdown-item"
                                   href="view_users.php">

                                    View Users

                                </a>
                            </li>

                        </ul>

                    </li>

                    <li class="nav-item dropdown">

                        <a class="nav-link dropdown-toggle"
                           href="#"
                           role="button"
                           data-bs-toggle="dropdown"
                           aria-expanded="false">

                            Departments

                        </a>

                        <ul class="dropdown-menu">

                            <li>
                                <a class="dropdown-item"
                                   href="create_department.php">

                                    Create Department

                                </a>
                            </li>

                            <li>
                                <a class="dropdown-item"
                                   href="view_departments.php">

                                    View Departments

                                </a>
                            </li>

                            <li>
                                <a class="dropdown-item"
                                   href="manage_department_instruments.php">

                                    Manage Instrument Lists

                                </a>
                            </li>

                            <li>
                                <hr class="dropdown-divider">
                            </li>

                            <li>
                                <a class="dropdown-item"
                                   href="create_phcc_center.php">

                                    Add PHCC Center

                                </a>
                            </li>

                            <li>
                                <a class="dropdown-item"
                                   href="view_phcc_centers.php">

                                    View PHCC Centers

                                </a>
                            </li>

                        </ul>

                    </li>

                <?php } ?>

            </ul>

            <!-- Account menu -->
            <ul class="navbar-nav">

                <li class="nav-item dropdown">

                    <a class="nav-link dropdown-toggle user-menu"
                       href="#"
                       role="button"
                       data-bs-toggle="dropdown"
                       aria-expanded="false">

                        👤 <?php
                        echo htmlspecialchars($full_name);
                        ?>

                    </a>

                    <ul class="dropdown-menu dropdown-menu-end">

                        <li>
                            <a class="dropdown-item"
                               href="change_password.php">

                                Change Password

                            </a>
                        </li>

                        <li>
                            <hr class="dropdown-divider">
                        </li>

                        <li>
                            <a class="dropdown-item text-danger"
                               href="logout.php">

                                Logout

                            </a>
                        </li>

                    </ul>

                </li>

            </ul>

        </div>

    </div>

</nav>