<?php
session_start();
require_once "config.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

if ((int) ($_SESSION["role_id"] ?? 0) !== 1) {
    http_response_code(403);
    die("Access denied. Admin only.");
}

$table_check = $conn->query("SHOW TABLES LIKE 'department_instrument_catalog'");
if (!$table_check || $table_check->num_rows === 0) {
    header("Location: setup_department_instrument_catalog.php");
    exit();
}

if (empty($_SESSION["catalog_csrf_token"])) {
    $_SESSION["catalog_csrf_token"] = bin2hex(random_bytes(32));
}

$csrf_token = $_SESSION["catalog_csrf_token"];
$message = "";
$message_type = "success";
$selected_department_id = (int) ($_GET["department_id"] ?? $_POST["department_id"] ?? 0);

function redirect_catalog(int $department_id, string $status): never
{
    $query = http_build_query([
        "department_id" => $department_id,
        "status" => $status
    ]);
    header("Location: manage_department_instruments.php?" . $query);
    exit();
}

$status_messages = [
    "added" => ["Instrument name added successfully.", "success"],
    "updated" => ["Instrument name updated successfully.", "success"],
    "deleted" => ["Instrument name deleted successfully.", "success"],
    "duplicate" => ["That instrument name already exists for this department.", "warning"],
    "invalid" => ["Please enter a valid department and instrument name.", "danger"],
    "error" => ["The action could not be completed.", "danger"]
];

$status = $_GET["status"] ?? "";
if (isset($status_messages[$status])) {
    [$message, $message_type] = $status_messages[$status];
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $posted_token = (string) ($_POST["csrf_token"] ?? "");
    if (!hash_equals($csrf_token, $posted_token)) {
        http_response_code(419);
        die("Invalid form token. Please return to the page and try again.");
    }

    $action = (string) ($_POST["action"] ?? "");
    $department_id = (int) ($_POST["department_id"] ?? 0);
    $catalog_id = (int) ($_POST["catalog_id"] ?? 0);
    $instrument_name = trim((string) ($_POST["instrument_name"] ?? ""));
    $user_id = (int) $_SESSION["user_id"];

    if ($action === "add") {
        if ($department_id <= 0 || $instrument_name === "") {
            redirect_catalog($department_id, "invalid");
        }

        $stmt = $conn->prepare(
            "INSERT INTO department_instrument_catalog
             (department_id, instrument_name, is_active, created_by)
             VALUES (?, ?, 1, ?)"
        );
        $stmt->bind_param("isi", $department_id, $instrument_name, $user_id);

        if ($stmt->execute()) {
            redirect_catalog($department_id, "added");
        }

        redirect_catalog(
            $department_id,
            $stmt->errno === 1062 ? "duplicate" : "error"
        );
    }

    if ($action === "edit") {
        if ($department_id <= 0 || $catalog_id <= 0 || $instrument_name === "") {
            redirect_catalog($department_id, "invalid");
        }

        $stmt = $conn->prepare(
            "UPDATE department_instrument_catalog
             SET instrument_name = ?
             WHERE catalog_id = ? AND department_id = ?"
        );
        $stmt->bind_param("sii", $instrument_name, $catalog_id, $department_id);

        if ($stmt->execute()) {
            redirect_catalog($department_id, "updated");
        }

        redirect_catalog(
            $department_id,
            $stmt->errno === 1062 ? "duplicate" : "error"
        );
    }

    if ($action === "delete") {
        if ($department_id <= 0 || $catalog_id <= 0) {
            redirect_catalog($department_id, "invalid");
        }

        $stmt = $conn->prepare(
            "DELETE FROM department_instrument_catalog
             WHERE catalog_id = ? AND department_id = ?"
        );
        $stmt->bind_param("ii", $catalog_id, $department_id);

        if ($stmt->execute()) {
            redirect_catalog($department_id, "deleted");
        }

        redirect_catalog($department_id, "error");
    }
}

$departments = [];
$department_result = $conn->query(
    "SELECT department_id, department_name
     FROM departments
     ORDER BY department_name ASC"
);

while ($department_result && $row = $department_result->fetch_assoc()) {
    $departments[] = $row;
}

if ($selected_department_id <= 0 && !empty($departments)) {
    $selected_department_id = (int) $departments[0]["department_id"];
}

$selected_department_name = "";
foreach ($departments as $department) {
    if ((int) $department["department_id"] === $selected_department_id) {
        $selected_department_name = $department["department_name"];
        break;
    }
}

$catalog_items = [];
if ($selected_department_id > 0) {
    $stmt = $conn->prepare(
        "SELECT catalog_id, instrument_name, created_at, updated_at
         FROM department_instrument_catalog
         WHERE department_id = ? AND is_active = 1
         ORDER BY instrument_name ASC"
    );
    $stmt->bind_param("i", $selected_department_id);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $catalog_items[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Manage Instrument Lists</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<?php include "navbar.php"; ?>

<div class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h2 class="mb-1">Manage Instrument Lists</h2>
            <p class="text-muted mb-0">
                Add, edit, or delete dropdown instrument names for each department, including PHCC.
            </p>
        </div>
        <a href="dashboard.php" class="btn btn-outline-secondary">Dashboard</a>
    </div>

    <?php if ($message !== "") { ?>
        <div class="alert alert-<?php echo htmlspecialchars($message_type); ?>">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php } ?>

    <?php if (empty($departments)) { ?>
        <div class="alert alert-warning">
            No departments were found. Create a department first.
        </div>
    <?php } else { ?>
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <form method="GET" id="departmentCatalogForm" class="row g-3 align-items-end">
                    <div class="col-md-8">
                        <label class="form-label" for="department_id">Department</label>
                        <select class="form-select" id="department_id" name="department_id" required onchange="this.form.submit()">
                            <?php foreach ($departments as $department) { ?>
                                <option
                                    value="<?php echo (int) $department["department_id"]; ?>"
                                    <?php echo ((int) $department["department_id"] === $selected_department_id) ? "selected" : ""; ?>
                                >
                                    <?php echo htmlspecialchars($department["department_name"]); ?>
                                </option>
                            <?php } ?>
                        </select>
                        <div class="form-text">Changing the department automatically loads its instrument list.</div>
                    </div>
                    <div class="col-md-4">
                        <button class="btn btn-primary w-100" type="submit">
                            Load Selected Department
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card shadow-sm mb-4">
            <div class="card-header bg-success text-white">
                <h5 class="mb-0">
                    Add Instrument to <?php echo htmlspecialchars($selected_department_name); ?>
                </h5>
            </div>
            <div class="card-body">
                <form method="POST" class="row g-3">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                    <input type="hidden" name="action" value="add">
                    <input type="hidden" name="department_id" value="<?php echo $selected_department_id; ?>">

                    <div class="col-md-9">
                        <label class="form-label" for="new_instrument_name">Instrument Name</label>
                        <input
                            class="form-control"
                            type="text"
                            id="new_instrument_name"
                            name="instrument_name"
                            maxlength="255"
                            placeholder="Example: Needle Holder"
                            required
                        >
                    </div>
                    <div class="col-md-3 d-flex align-items-end">
                        <button class="btn btn-success w-100" type="submit">
                            Add Instrument
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center">
                <h5 class="mb-0">
                    <?php echo htmlspecialchars($selected_department_name); ?> Instruments
                </h5>
                <span class="badge bg-light text-dark">
                    <?php echo count($catalog_items); ?> item(s)
                </span>
            </div>
            <div class="card-body">
                <?php if (empty($catalog_items)) { ?>
                    <div class="alert alert-info mb-0">
                        No instrument names have been added for this department yet.
                    </div>
                <?php } else { ?>
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped align-middle mb-0">
                            <thead class="table-light">
                            <tr>
                                <th style="width: 70px;">#</th>
                                <th>Instrument Name</th>
                                <th style="width: 270px;">Actions</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($catalog_items as $index => $item) { ?>
                                <tr>
                                    <td><?php echo $index + 1; ?></td>
                                    <td>
                                        <form method="POST" class="d-flex gap-2">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                            <input type="hidden" name="action" value="edit">
                                            <input type="hidden" name="department_id" value="<?php echo $selected_department_id; ?>">
                                            <input type="hidden" name="catalog_id" value="<?php echo (int) $item["catalog_id"]; ?>">
                                            <input
                                                class="form-control"
                                                type="text"
                                                name="instrument_name"
                                                maxlength="255"
                                                value="<?php echo htmlspecialchars($item["instrument_name"]); ?>"
                                                required
                                            >
                                    </td>
                                    <td>
                                            <button class="btn btn-warning btn-sm" type="submit">
                                                Save Edit
                                            </button>
                                        </form>

                                        <form method="POST" class="d-inline">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="department_id" value="<?php echo $selected_department_id; ?>">
                                            <input type="hidden" name="catalog_id" value="<?php echo (int) $item["catalog_id"]; ?>">
                                            <button
                                                class="btn btn-danger btn-sm mt-2"
                                                type="submit"
                                                onclick="return confirm('Delete this instrument name from the department list?');"
                                            >
                                                Delete
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php } ?>
                            </tbody>
                        </table>
                    </div>
                <?php } ?>
            </div>
        </div>
    <?php } ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
