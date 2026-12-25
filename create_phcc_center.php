<?php
session_start();
include "config.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

/* Admin only */
if ((int) $_SESSION["role_id"] !== 1) {
    die("Access denied. Admin only.");
}

$message = "";
$message_type = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $center_name = trim($_POST["center_name"]);

    if ($center_name === "") {
        $message = "Please enter the Primary Health Care Center name.";
        $message_type = "danger";
    } else {

        $safe_center_name = mysqli_real_escape_string($conn, $center_name);

        $check_query = mysqli_query($conn, "
            SELECT center_id
            FROM phcc_centers
            WHERE center_name = '$safe_center_name'
            LIMIT 1
        ");

        if (mysqli_num_rows($check_query) > 0) {
            $message = "This Primary Health Care Center already exists.";
            $message_type = "warning";
        } else {

            $insert_query = mysqli_query($conn, "
                INSERT INTO phcc_centers (center_name)
                VALUES ('$safe_center_name')
            ");

            if ($insert_query) {
                $message = "Primary Health Care Center added successfully.";
                $message_type = "success";
            } else {
                $message = "Error: " . mysqli_error($conn);
                $message_type = "danger";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Add PHCC Center</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">
</head>

<body class="bg-light">

<?php include "navbar.php"; ?>

<div class="container mt-5 mb-5">

    <div class="card shadow">

        <div class="card-header bg-primary text-white">

            <h3 class="mb-0">
                Add Primary Health Care Center
            </h3>

        </div>

        <div class="card-body">

            <?php if ($message !== "") { ?>

                <div class="alert alert-<?php echo $message_type; ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>

            <?php } ?>

            <form method="POST">

                <div class="mb-3">

                    <label class="form-label">
                        Primary Health Care Center Name
                    </label>

                    <input type="text"
                           name="center_name"
                           class="form-control"
                           placeholder="Example: Al Noor Primary Health Care Center"
                           required>

                </div>

                <button type="submit"
                        class="btn btn-primary">

                    Add Center

                </button>

                <a href="dashboard.php"
                   class="btn btn-secondary">

                    Back to Dashboard

                </a>

            </form>

        </div>

    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>

</html>