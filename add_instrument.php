<?php
session_start();
require_once "config.php";
require_once "notification_helper.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

$user_id = (int) $_SESSION["user_id"];
$role_id = (int) ($_SESSION["role_id"] ?? 0);
$user_department_id = (int) ($_SESSION["department_id"] ?? 0);

$phcc_stmt = $conn->prepare("SELECT department_id FROM departments WHERE department_name='PHCC' LIMIT 1");
$phcc_stmt->execute();
$phcc_row = $phcc_stmt->get_result()->fetch_assoc();
$phcc_department_id = (int) ($phcc_row["department_id"] ?? 0);

if ($role_id === 3 && $user_department_id === $phcc_department_id) {
    header("Location: create_phcc_request.php");
    exit();
}

$table_check = $conn->query("SHOW TABLES LIKE 'department_instrument_catalog'");
if (!$table_check || $table_check->num_rows === 0) {
    die("The department instrument catalog has not been set up yet.");
}

$required_columns = ["request_batch_id", "quantity", "item_notes"];
foreach ($required_columns as $required_column) {
    $safe = $conn->real_escape_string($required_column);
    $check = $conn->query("SHOW COLUMNS FROM instruments LIKE '$safe'");
    if (!$check || $check->num_rows === 0) {
        if ($role_id === 1) {
            header("Location: setup_hospital_multi_item_requests.php");
            exit();
        }
        die("Hospital request setup is incomplete. Please ask the Admin to run setup_hospital_multi_item_requests.php.");
    }
}

$user_stmt = $conn->prepare(
    "SELECT u.full_name, u.department_id, d.department_name
     FROM users u
     LEFT JOIN departments d ON d.department_id=u.department_id
     WHERE u.user_id=? LIMIT 1"
);
$user_stmt->bind_param("i", $user_id);
$user_stmt->execute();
$user = $user_stmt->get_result()->fetch_assoc();
if (!$user) die("User account was not found.");

$full_name = (string) $user["full_name"];
$current_department_name = (string) ($user["department_name"] ?? "Department");
$message = "";
$message_type = "";

/*
 * Always trust the department stored in the users table for hospital
 * department users. The session department can be stale after an Admin
 * changes a user's department.
 */
$database_department_id = (int) ($user["department_id"] ?? 0);
if ($role_id === 3) {
    $selected_department_id = $database_department_id;
    $_SESSION["department_id"] = $database_department_id;
} else {
    $selected_department_id = (int) (
        $_POST["department_id"]
        ?? ($database_department_id > 0 ? $database_department_id : $user_department_id)
    );
}

$selected_is_urgent = (string) ($_POST["is_urgent"] ?? "No");
$entered_remarks = trim((string) ($_POST["remarks"] ?? ""));
$entered_names = $_POST["instrument_name"] ?? array_fill(0, 40, "");
$entered_quantities = $_POST["quantity"] ?? array_fill(0, 40, "");
$entered_notes = $_POST["item_notes"] ?? array_fill(0, 40, "");
$row_count = max(40, count($entered_names), count($entered_quantities), count($entered_notes));

$department_stmt = $conn->prepare("SELECT department_name FROM departments WHERE department_id=? LIMIT 1");
$department_stmt->bind_param("i", $selected_department_id);
$department_stmt->execute();
$selected_department = $department_stmt->get_result()->fetch_assoc();
$selected_department_name = (string) ($selected_department["department_name"] ?? $current_department_name);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if ($selected_department_id <= 0) {
        $message = "Please select a department.";
        $message_type = "danger";
    } elseif (!in_array($selected_is_urgent, ["Yes", "No"], true)) {
        $message = "Please select a valid urgency option.";
        $message_type = "danger";
    } else {
        mysqli_begin_transaction($conn);
        try {
            $batch_id = "HOSP-" . date("YmdHis") . "-" . $user_id . "-" . bin2hex(random_bytes(3));
            $insert = $conn->prepare(
                "INSERT INTO instruments
                 (request_batch_id,instrument_name,quantity,item_notes,item_type,is_urgent,department_id,received_by,remarks,current_status)
                 VALUES (?,?,?,?, 'Single Instrument', ?, ?, ?, ?, 'Received')"
            );
            $status_stmt = $conn->prepare(
                "INSERT INTO statuses (instrument_id,status_name,updated_by) VALUES (?, 'Received', ?)"
            );
            if (!$insert || !$status_stmt) throw new Exception("Could not prepare request insertion: " . $conn->error);

            $saved_ids = [];
            $saved_names = [];
            for ($i = 0; $i < $row_count; $i++) {
                $name = trim((string) ($entered_names[$i] ?? ""));
                if ($name === "") continue;
                $quantity = max(1, (int) ($entered_quantities[$i] ?? 1));
                $note = trim((string) ($entered_notes[$i] ?? ""));
                $combined_remarks = $note;
                if ($entered_remarks !== "") {
                    $combined_remarks .= ($combined_remarks !== "" ? "\n\n" : "") . "General remarks: " . $entered_remarks;
                }
                $insert->bind_param(
                    "ssissiis",
                    $batch_id,
                    $name,
                    $quantity,
                    $note,
                    $selected_is_urgent,
                    $selected_department_id,
                    $user_id,
                    $combined_remarks
                );
                if (!$insert->execute()) throw new Exception("Could not save row " . ($i + 1) . ": " . $insert->error);
                $instrument_id = (int) $conn->insert_id;
                $status_stmt->bind_param("ii", $instrument_id, $user_id);
                if (!$status_stmt->execute()) throw new Exception("Could not save initial status: " . $status_stmt->error);
                $saved_ids[] = $instrument_id;
                $saved_names[] = $name;
            }

            if (!$saved_ids) throw new Exception("Please enter at least one instrument name.");

            $first_id = $saved_ids[0];
            $count = count($saved_ids);
            $urgency = $selected_is_urgent === "Yes" ? "Urgent " : "";
            $notification_message = "New {$urgency}hospital request #{$first_id} from {$selected_department_name} containing {$count} item" . ($count === 1 ? "" : "s") . ".";
            $recipients = createAdminAndCssdNotifications(
                $conn, "hospital", $first_id, $notification_message, $first_id, $selected_department_id
            );

            mysqli_commit($conn);
            pushNotificationToUsers($recipients, "🔔 New Hospital Request", $notification_message, [
                "screen" => "RequestDetails",
                "requestType" => "hospital",
                "requestId" => $first_id
            ]);

            $message = "Hospital sterilization request submitted successfully with {$count} item" . ($count === 1 ? "" : "s") . ".";
            $message_type = "success";
            $entered_names = array_fill(0, 40, "");
            $entered_quantities = array_fill(0, 40, "");
            $entered_notes = array_fill(0, 40, "");
            $entered_remarks = "";
            $selected_is_urgent = "No";
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            $message = "Error: " . $e->getMessage();
            $message_type = "danger";
        }
    }
}

$departments = $conn->query("SELECT department_id,department_name FROM departments WHERE department_name <> 'PHCC' ORDER BY department_name");
$catalog_stmt = $conn->prepare(
    "SELECT instrument_name
     FROM department_instrument_catalog
     WHERE department_id=? AND is_active=1
     ORDER BY instrument_name"
);
$catalog_stmt->bind_param("i", $selected_department_id);
$catalog_stmt->execute();
$catalog_result = $catalog_stmt->get_result();
$catalog = [];
while ($row = $catalog_result->fetch_assoc()) $catalog[] = $row["instrument_name"];
$request_date_display = date("d M Y");
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>New <?php echo htmlspecialchars($selected_department_name); ?> Request</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
.request-header{background:#f8f9fa;border:1px solid #dee2e6;border-radius:14px;padding:22px}
.department-banner{background:linear-gradient(135deg,#0d6efd,#0b5ed7);color:#fff;border-radius:14px;padding:20px 24px;margin-bottom:22px}
.department-banner h2{margin:0;font-weight:700}
.department-banner p{margin:4px 0 0;opacity:.9}
.summary-card{background:#fff;border:1px solid #dee2e6;border-radius:12px;padding:16px;height:100%}
.summary-label{font-size:.8rem;text-transform:uppercase;color:#6c757d;font-weight:700;letter-spacing:.04em}
.summary-value{font-size:1.05rem;font-weight:600;margin-top:3px}
.request-table input{min-width:150px}.instrument-column{min-width:330px}.quantity-column{width:130px}.notes-column{min-width:300px}.sticky-table-header th{position:sticky;top:0;z-index:2}
.autocomplete-wrap{position:relative}
.autocomplete-menu{position:absolute;left:0;right:0;top:100%;z-index:1050;background:#fff;border:1px solid #ced4da;border-top:0;border-radius:0 0 .375rem .375rem;max-height:230px;overflow-y:auto;box-shadow:0 6px 14px rgba(0,0,0,.12);display:none}
.autocomplete-item{padding:9px 12px;cursor:pointer}
.autocomplete-item:hover,.autocomplete-item.active{background:#e9f2ff}
.autocomplete-empty{padding:9px 12px;color:#6c757d;font-style:italic}

</style>
</head>
<body class="bg-light">
<?php include "navbar.php"; ?>
<div class="container-fluid px-4 mt-4 mb-5">
<div class="card shadow">
<div class="card-header bg-primary text-white"><h3 class="mb-0">New <?php echo htmlspecialchars($selected_department_name); ?> Request</h3></div>
<div class="card-body">
<?php if ($message !== "") { ?><div class="alert alert-<?php echo htmlspecialchars($message_type); ?>"><?php echo htmlspecialchars($message); ?></div><?php } ?>
<form method="post">
<div class="department-banner">
    <h2 id="departmentBannerTitle">New <?php echo htmlspecialchars($selected_department_name); ?> Request</h2>
    <p>Hospital sterilization instrument sheet</p>
</div>

<div class="request-header mb-4">
<div class="row g-3">
<div class="col-md-3"><div class="summary-card"><div class="summary-label">Department</div><div class="summary-value" id="departmentSummary"><?php echo htmlspecialchars($selected_department_name); ?></div></div></div>
<div class="col-md-3"><div class="summary-card"><div class="summary-label">Requested By</div><div class="summary-value"><?php echo htmlspecialchars($full_name); ?></div></div></div>
<div class="col-md-3"><div class="summary-card"><div class="summary-label">Request Date</div><div class="summary-value"><?php echo htmlspecialchars($request_date_display); ?></div></div></div>
<div class="col-md-3"><div class="summary-card"><label class="summary-label form-label" for="urgentSelect">Priority</label><select name="is_urgent" id="urgentSelect" class="form-select mt-1"><option value="No" <?php echo $selected_is_urgent==='No'?'selected':''; ?>>Normal</option><option value="Yes" <?php echo $selected_is_urgent==='Yes'?'selected':''; ?>>Urgent</option></select></div></div>
</div>

<?php if ($role_id === 1 || $role_id === 2) { ?>
<div class="row mt-3"><div class="col-md-6"><label class="form-label">Create Request For Department</label><select class="form-select" name="department_id" id="departmentSelect" required><?php while ($d=$departments->fetch_assoc()) { ?><option value="<?php echo (int)$d['department_id']; ?>" <?php echo (int)$d['department_id']===$selected_department_id?'selected':''; ?>><?php echo htmlspecialchars($d['department_name']); ?></option><?php } ?></select></div></div>
<?php } ?>
</div>

<div class="alert alert-info py-2">Search the instrument list for <strong id="catalogDepartmentName"><?php echo htmlspecialchars($selected_department_name); ?></strong>, or type a custom instrument name.</div>
<script id="hospitalCatalogData" type="application/json"><?php echo json_encode(array_values($catalog), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?></script>
<div class="table-responsive"><table class="table table-bordered table-striped request-table"><thead class="table-dark sticky-table-header"><tr><th style="width:70px">No.</th><th class="instrument-column">Instrument Name</th><th class="quantity-column">Quantity</th><th class="notes-column">Notes</th></tr></thead><tbody id="instrumentRows">
<?php for ($i=0;$i<$row_count;$i++) { ?><tr><td class="text-center align-middle"><?php echo $i+1; ?></td><td><div class="autocomplete-wrap"><input class="form-control instrument-autocomplete" name="instrument_name[]" autocomplete="off" value="<?php echo htmlspecialchars((string)($entered_names[$i]??'')); ?>" placeholder="Type or search instrument"><div class="autocomplete-menu"></div></div></td><td><input class="form-control" type="number" min="1" name="quantity[]" value="<?php echo htmlspecialchars((string)($entered_quantities[$i]??'')); ?>" placeholder="1"></td><td><input class="form-control" name="item_notes[]" value="<?php echo htmlspecialchars((string)($entered_notes[$i]??'')); ?>" placeholder="Missing, damaged, or other notes"></td></tr><?php } ?>
</tbody></table></div>
<div class="mb-3"><button type="button" class="btn btn-outline-primary" id="addMoreRows">+ Add 10 More Rows</button></div>
<div class="mb-3"><label class="form-label">General Remarks</label><textarea class="form-control" name="remarks" rows="3"><?php echo htmlspecialchars($entered_remarks); ?></textarea></div>
<div class="d-flex gap-2"><button class="btn btn-success btn-lg" type="submit">Submit Request</button><a class="btn btn-secondary btn-lg" href="dashboard.php">Cancel</a></div>
</form>
</div></div></div>
<script>
const rowsBody = document.getElementById('instrumentRows');
const addMoreRowsButton = document.getElementById('addMoreRows');
let hospitalCatalog = JSON.parse(document.getElementById('hospitalCatalogData').textContent || '[]');

function escapeHtml(value) {
  return String(value).replace(/[&<>"']/g, char => ({
    '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#039;'
  })[char]);
}

function closeAllAutocomplete(exceptMenu = null) {
  document.querySelectorAll('.autocomplete-menu').forEach(menu => {
    if (menu !== exceptMenu) menu.style.display = 'none';
  });
}

function renderAutocomplete(input) {
  const wrap = input.closest('.autocomplete-wrap');
  const menu = wrap.querySelector('.autocomplete-menu');
  const query = input.value.trim().toLowerCase();

  const matches = hospitalCatalog
    .filter(name => query === '' || String(name).toLowerCase().includes(query))
    .slice(0, 25);

  if (matches.length === 0) {
    menu.innerHTML = '<div class="autocomplete-empty">No matching saved instrument. You may keep your custom name.</div>';
  } else {
    menu.innerHTML = matches.map(name =>
      `<div class="autocomplete-item" data-value="${escapeHtml(name)}">${escapeHtml(name)}</div>`
    ).join('');
  }

  menu.style.display = 'block';
  closeAllAutocomplete(menu);
}

function initializeAutocomplete(input) {
  if (input.dataset.autocompleteReady === '1') return;
  input.dataset.autocompleteReady = '1';

  input.addEventListener('focus', () => renderAutocomplete(input));
  input.addEventListener('input', () => renderAutocomplete(input));
  input.addEventListener('keydown', event => {
    const menu = input.closest('.autocomplete-wrap').querySelector('.autocomplete-menu');
    const items = [...menu.querySelectorAll('.autocomplete-item')];
    if (!items.length) return;

    let activeIndex = items.findIndex(item => item.classList.contains('active'));

    if (event.key === 'ArrowDown') {
      event.preventDefault();
      activeIndex = Math.min(activeIndex + 1, items.length - 1);
    } else if (event.key === 'ArrowUp') {
      event.preventDefault();
      activeIndex = Math.max(activeIndex - 1, 0);
    } else if (event.key === 'Enter' && activeIndex >= 0) {
      event.preventDefault();
      input.value = items[activeIndex].dataset.value;
      menu.style.display = 'none';
      return;
    } else if (event.key === 'Escape') {
      menu.style.display = 'none';
      return;
    } else {
      return;
    }

    items.forEach((item, index) => item.classList.toggle('active', index === activeIndex));
    items[activeIndex]?.scrollIntoView({block:'nearest'});
  });
}

document.addEventListener('click', event => {
  const item = event.target.closest('.autocomplete-item');
  if (item) {
    const wrap = item.closest('.autocomplete-wrap');
    wrap.querySelector('.instrument-autocomplete').value = item.dataset.value;
    wrap.querySelector('.autocomplete-menu').style.display = 'none';
    return;
  }
  if (!event.target.closest('.autocomplete-wrap')) closeAllAutocomplete();
});

function initializeAllAutocomplete() {
  document.querySelectorAll('.instrument-autocomplete').forEach(initializeAutocomplete);
}

function appendHospitalRows(numberOfRows = 10) {
  const start = rowsBody.querySelectorAll('tr').length;
  for (let i = 0; i < numberOfRows; i++) {
    const rowNumber = start + i + 1;
    const row = document.createElement('tr');
    row.innerHTML = `<td class="text-center align-middle">${rowNumber}</td>
      <td><div class="autocomplete-wrap"><input class="form-control instrument-autocomplete" name="instrument_name[]" autocomplete="off" placeholder="Type or search instrument"><div class="autocomplete-menu"></div></div></td>
      <td><input class="form-control" type="number" min="1" name="quantity[]" placeholder="1"></td>
      <td><input class="form-control" name="item_notes[]" placeholder="Missing, damaged, or other notes"></td>`;
    rowsBody.appendChild(row);
  }
  initializeAllAutocomplete();
}

addMoreRowsButton.addEventListener('click', () => appendHospitalRows(10));
initializeAllAutocomplete();

const departmentSelect = document.getElementById('departmentSelect');
if (departmentSelect) {
  departmentSelect.addEventListener('change', async () => {
    try {
      const id = departmentSelect.value;
      const response = await fetch('get_department_instruments.php?department_id=' + encodeURIComponent(id));
      const data = await response.json();
      hospitalCatalog = (data.instruments || []).map(item => item.instrument_name || item.name).filter(Boolean);

      const departmentName = data.department_name || 'Department';
      document.title = 'New ' + departmentName + ' Request';
      document.querySelector('.card-header h3').textContent = 'New ' + departmentName + ' Request';
      document.getElementById('departmentBannerTitle').textContent = 'New ' + departmentName + ' Request';
      document.getElementById('departmentSummary').textContent = departmentName;
      document.getElementById('catalogDepartmentName').textContent = departmentName;
      closeAllAutocomplete();
    } catch (error) {
      alert('Could not load the selected department instrument list.');
    }
  });
}
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>
