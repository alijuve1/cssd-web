<?php
session_start();
include "config.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

$user_id = (int) $_SESSION["user_id"];
$role_id = (int) $_SESSION["role_id"];
$department_id = (int) $_SESSION["department_id"];

if (!isset($_GET["id"]) || !is_numeric($_GET["id"])) {
    die("Invalid PHCC request ID.");
}

$request_id = (int) $_GET["id"];
$print_mode = isset($_GET["print"]) && $_GET["print"] === "1";

$phcc_department_query = mysqli_query($conn, "
    SELECT department_id
    FROM departments
    WHERE department_name = 'PHCC'
    LIMIT 1
");

if (!$phcc_department_query) {
    die("PHCC department error: " . mysqli_error($conn));
}

$phcc_department = mysqli_fetch_assoc($phcc_department_query);

if (!$phcc_department) {
    die("PHCC department was not found.");
}

$phcc_department_id = (int) $phcc_department["department_id"];

$is_admin = ($role_id === 1);
$is_cssd = ($role_id === 2);
$is_phcc_user = (
    $role_id === 3 &&
    $department_id === $phcc_department_id
);

if (!$is_admin && !$is_cssd && !$is_phcc_user) {
    die("Access denied.");
}

if ($is_admin || $is_cssd) {
    $request_sql = "
        SELECT
            pr.*,
            pc.center_name,
            u.full_name AS account_name
        FROM phcc_requests AS pr
        JOIN phcc_centers AS pc
            ON pr.center_id = pc.center_id
        JOIN users AS u
            ON pr.submitted_by = u.user_id
        WHERE pr.request_id = $request_id
        LIMIT 1
    ";
} else {
    $request_sql = "
        SELECT
            pr.*,
            pc.center_name,
            u.full_name AS account_name
        FROM phcc_requests AS pr
        JOIN phcc_centers AS pc
            ON pr.center_id = pc.center_id
        JOIN users AS u
            ON pr.submitted_by = u.user_id
        WHERE pr.request_id = $request_id
        AND pr.submitted_by = $user_id
        LIMIT 1
    ";
}

$request_result = mysqli_query($conn, $request_sql);

if (!$request_result) {
    die("PHCC request error: " . mysqli_error($conn));
}

$request = mysqli_fetch_assoc($request_result);

if (!$request) {
    die("PHCC request was not found or you do not have permission to view it.");
}

$items_result = mysqli_query($conn, "
    SELECT
        row_number,
        instrument_name,
        quantity,
        item_notes
    FROM phcc_request_items
    WHERE request_id = $request_id
    ORDER BY row_number ASC
");

if (!$items_result) {
    die("PHCC request items error: " . mysqli_error($conn));
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>PHCC Request <?php echo $request_id; ?></title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <style>
        .request-document {
            background: white;
        }

        .center-title {
            font-size: 1.8rem;
            font-weight: bold;
            text-align: center;
            text-transform: uppercase;
        }

        .request-information {
            border: 1px solid #dee2e6;
            padding: 18px;
            border-radius: 8px;
            background-color: #f8f9fa;
        }

        @media print {
            .no-print {
                display: none !important;
            }

            body {
                background: white !important;
            }

            .container-fluid {
                padding: 0 !important;
                margin: 0 !important;
            }

            .card {
                border: none !important;
                box-shadow: none !important;
            }

            .table {
                font-size: 11px;
            }
        }
    </style>
</head>

<body class="bg-light">

<?php if (!$print_mode) { ?>
    <div class="no-print">
        <?php include "navbar.php"; ?>
    </div>
<?php } ?>

<div class="container-fluid px-4 mt-4 mb-5">

    <div class="card shadow request-document">

        <div class="card-header bg-primary text-white no-print">
            <h3 class="mb-0">PHCC Sterilization Request</h3>
        </div>

        <div class="card-body">

            <div class="center-title mb-4">
                <?php echo htmlspecialchars($request["center_name"]); ?>
            </div>

            <div class="request-information mb-4">

                <div class="row">

                    <div class="col-md-4 mb-3">
                        <strong>Request ID:</strong>
                        <?php echo (int) $request["request_id"]; ?>
                    </div>

                    <div class="col-md-4 mb-3">
                        <strong>DA / Nurse Name:</strong>
                        <?php echo htmlspecialchars($request["submitted_name"]); ?>
                    </div>

                    <div class="col-md-4 mb-3">
                        <strong>Clinic Number:</strong>
                        <?php echo htmlspecialchars($request["clinic_number"]); ?>
                    </div>

                    <div class="col-md-4 mb-3">
                        <strong>Status:</strong>
                        <?php echo htmlspecialchars($request["request_status"]); ?>
                    </div>

                    <div class="col-md-4 mb-3">
                        <strong>Urgent:</strong>
                        <?php echo htmlspecialchars($request["is_urgent"]); ?>
                    </div>

                    <div class="col-md-4 mb-3">
                        <strong>Created At:</strong>
                        <?php echo htmlspecialchars($request["created_at"]); ?>
                    </div>

                    

                </div>

            </div>

            <div class="table-responsive">

                <table class="table table-bordered table-striped align-middle">

                    <thead class="table-dark">
                    <tr>
                        <th style="width: 70px;">No.</th>
                        <th>Instrument Name</th>
                        <th style="width: 140px;">Quantity</th>
                        <th>Notes</th>
                    </tr>
                    </thead>

                    <tbody>

                    <?php if (mysqli_num_rows($items_result) > 0) { ?>

                        <?php while ($item = mysqli_fetch_assoc($items_result)) { ?>

                            <tr>
                                <td class="text-center">
                                    <?php echo (int) $item["row_number"]; ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($item["instrument_name"]); ?>
                                </td>

                                <td class="text-center">
                                    <?php echo (int) $item["quantity"]; ?>
                                </td>

                                <td>
                                    <?php
                                    echo $item["item_notes"] !== ""
                                        ? htmlspecialchars($item["item_notes"])
                                        : "";
                                    ?>
                                </td>
                            </tr>

                        <?php } ?>

                    <?php } else { ?>

                        <tr>
                            <td colspan="4"
                                class="text-center text-muted">
                                No instruments were found.
                            </td>
                        </tr>

                    <?php } ?>

                    </tbody>

                </table>

            </div>

            <div class="mt-4">
                <strong>Overall Remarks:</strong>
                <?php
                echo !empty($request["remarks"])
                    ? nl2br(htmlspecialchars($request["remarks"]))
                    : "No remarks";
                ?>
            </div>

            <div class="mt-4 no-print">

                <button type="button"
                        class="btn btn-danger"
                        onclick="window.print()">
                    Download / Save as PDF
                </button>

                <a href="view_phcc_requests.php"
                   class="btn btn-secondary">
                    Back to PHCC Requests
                </a>

            </div>

        </div>

    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<?php if ($print_mode) { ?>
<script>
window.addEventListener("load", function () {
    window.print();
});
</script>
<?php } ?>

</body>
</html>