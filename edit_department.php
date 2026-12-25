<?php
session_start();
include "config.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

if ($_SESSION["role_id"] != 1) {
    die("Access denied. Admin only.");
}

$department_id = $_GET["id"];

$department = mysqli_fetch_assoc(mysqli_query($conn, "
    SELECT * FROM departments 
    WHERE department_id='$department_id'
"));

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $department_name = $_POST["department_name"];
    $contact_email = $_POST["contact_email"];

    $sql = "UPDATE departments SET
            department_name='$department_name',
            contact_email='$contact_email'
            WHERE department_id='$department_id'";

    mysqli_query($conn, $sql);

    header("Location: view_departments.php");
    exit();
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Edit Department</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>

<body class="bg-light">

<div class="container mt-5">

    <div class="card shadow">

        <div class="card-header bg-warning">
            <h3>Edit Department</h3>
        </div>

        <div class="card-body">

            <form method="POST">

                <div class="mb-3">
                    <label class="form-label">Department Name</label>
                    <input type="text"
                           name="department_name"
                           class="form-control"
                           value="<?php echo $department["department_name"]; ?>"
                           required>
                </div>

                <div class="mb-3">
                    <label class="form-label">Contact Email</label>
                    <input type="email"
                           name="contact_email"
                           class="form-control"
                           value="<?php echo $department["contact_email"]; ?>">
                </div>

                <button type="submit" class="btn btn-warning">
                    Save Changes
                </button>

                <a href="view_departments.php" class="btn btn-secondary">
                    Back
                </a>

            </form>

        </div>

    </div>

</div>

</body>
</html>