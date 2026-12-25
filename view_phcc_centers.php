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

$result = mysqli_query($conn, "
    SELECT
        center_id,
        center_name,
        created_at
    FROM phcc_centers
    ORDER BY center_name ASC
");

if (!$result) {
    die("PHCC centers error: " . mysqli_error($conn));
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>PHCC Centers</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">
</head>

<body class="bg-light">

<?php include "navbar.php"; ?>

<div class="container mt-5 mb-5">

    <div class="card shadow">

        <div class="card-header bg-primary text-white">

            <h3 class="mb-0">
                Primary Health Care Centers
            </h3>

        </div>

        <div class="card-body">

            <a href="create_phcc_center.php"
               class="btn btn-success mb-3">

                Add New PHCC Center

            </a>

            <div class="table-responsive">

                <table class="table table-bordered table-striped align-middle">

                    <thead>

                    <tr>
                        <th>ID</th>
                        <th>Center Name</th>
                        <th>Created At</th>
                        <th>Action</th>
                    </tr>

                    </thead>

                    <tbody>

                    <?php if (mysqli_num_rows($result) > 0) { ?>

                        <?php while ($row = mysqli_fetch_assoc($result)) { ?>

                            <tr>

                                <td>
                                    <?php echo (int) $row["center_id"]; ?>
                                </td>

                                <td>
                                    <?php
                                    echo htmlspecialchars(
                                        $row["center_name"]
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo htmlspecialchars(
                                        $row["created_at"]
                                    );
                                    ?>
                                </td>

                                <td>

                                    <a href="edit_phcc_center.php?id=<?php
                                    echo (int) $row["center_id"];
                                    ?>"
                                       class="btn btn-sm btn-warning">

                                        Edit

                                    </a>

                                </td>

                            </tr>

                        <?php } ?>

                    <?php } else { ?>

                        <tr>

                            <td colspan="4"
                                class="text-center text-muted">

                                No PHCC centers have been added yet.

                            </td>

                        </tr>

                    <?php } ?>

                    </tbody>

                </table>

            </div>

            <a href="dashboard.php"
               class="btn btn-secondary">

                Back to Dashboard

            </a>

        </div>

    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>

</html>