<?php

session_start();
include "config.php";
require_once "notification_helper.php";

/*
|--------------------------------------------------------------------------
| Login check
|--------------------------------------------------------------------------
*/

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

$user_id = (int) ($_SESSION["user_id"] ?? 0);
$role_id = (int) ($_SESSION["role_id"] ?? 0);
$department_id = (int) ($_SESSION["department_id"] ?? 0);


/*
|--------------------------------------------------------------------------
| Find the PHCC department
|--------------------------------------------------------------------------
*/

$phcc_department_statement = $conn->prepare(
    "
    SELECT department_id
    FROM departments
    WHERE department_name = 'PHCC'
    LIMIT 1
    "
);

if (!$phcc_department_statement) {
    die(
        "PHCC department preparation error: "
        . $conn->error
    );
}

$phcc_department_statement->execute();

$phcc_department_result =
    $phcc_department_statement->get_result();

$phcc_department =
    $phcc_department_result->fetch_assoc();

if (!$phcc_department) {
    die("PHCC department was not found.");
}

$phcc_department_id =
    (int) $phcc_department["department_id"];


/*
|--------------------------------------------------------------------------
| Access control
|--------------------------------------------------------------------------
*/

$is_admin = ($role_id === 1);
$is_cssd = ($role_id === 2);

$is_phcc_user = (
    $role_id === 3 &&
    $department_id === $phcc_department_id
);

if (
    !$is_admin &&
    !$is_cssd &&
    !$is_phcc_user
) {
    die("Access denied.");
}


/*
|--------------------------------------------------------------------------
| Get logged-in user's full name
|--------------------------------------------------------------------------
*/

$user_statement = $conn->prepare(
    "
    SELECT full_name
    FROM users
    WHERE user_id = ?
    LIMIT 1
    "
);

if (!$user_statement) {
    die(
        "User preparation error: "
        . $conn->error
    );
}

$user_statement->bind_param(
    "i",
    $user_id
);

$user_statement->execute();

$user_result = $user_statement->get_result();

$user = $user_result->fetch_assoc();

if (!$user) {
    die("User account was not found.");
}

$full_name = $user["full_name"];


/*
|--------------------------------------------------------------------------
| Get PHCC centers
|--------------------------------------------------------------------------
*/

$centers_statement = $conn->prepare(
    "
    SELECT
        center_id,
        center_name
    FROM phcc_centers
    ORDER BY center_name ASC
    "
);

if (!$centers_statement) {
    die(
        "PHCC centers preparation error: "
        . $conn->error
    );
}

$centers_statement->execute();

$centers_result =
    $centers_statement->get_result();


/*
|--------------------------------------------------------------------------
| Page message variables
|--------------------------------------------------------------------------
*/

$message = "";
$message_type = "";

/*
|--------------------------------------------------------------------------
| Load the Admin-managed PHCC instrument catalog
|--------------------------------------------------------------------------
*/

$phcc_catalog = [];
$catalog_table_check = $conn->query(
    "SHOW TABLES LIKE 'department_instrument_catalog'"
);

if ($catalog_table_check && $catalog_table_check->num_rows > 0) {
    $phcc_catalog_statement = $conn->prepare(
        "SELECT instrument_name
         FROM department_instrument_catalog
         WHERE department_id = ? AND is_active = 1
         ORDER BY instrument_name ASC"
    );

    if ($phcc_catalog_statement) {
        $phcc_catalog_statement->bind_param("i", $phcc_department_id);
        $phcc_catalog_statement->execute();
        $phcc_catalog_result = $phcc_catalog_statement->get_result();

        while ($catalog_row = $phcc_catalog_result->fetch_assoc()) {
            $phcc_catalog[] = $catalog_row["instrument_name"];
        }
    }
}



/*
|--------------------------------------------------------------------------
| Preserve entered form values after an error
|--------------------------------------------------------------------------
*/

$selected_center_id = 0;
$entered_clinic_number = "";
$selected_is_urgent = "No";
$entered_remarks = "";

$entered_instrument_names = array_fill(
    0,
    40,
    ""
);

$entered_quantities = array_fill(
    0,
    40,
    ""
);

$entered_item_notes = array_fill(
    0,
    40,
    ""
);

$row_count = 40;


/*
|--------------------------------------------------------------------------
| Save PHCC request
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $selected_center_id =
        (int) ($_POST["center_id"] ?? 0);

    $entered_clinic_number =
        trim($_POST["clinic_number"] ?? "");

    $selected_is_urgent =
        trim($_POST["is_urgent"] ?? "No");

    $entered_remarks =
        trim($_POST["remarks"] ?? "");

    $entered_instrument_names =
        $_POST["instrument_name"] ?? [];

    $entered_quantities =
        $_POST["quantity"] ?? [];

    $entered_item_notes =
        $_POST["item_notes"] ?? [];

    $row_count = max(
        40,
        count($entered_instrument_names),
        count($entered_quantities),
        count($entered_item_notes)
    );


    /*
    |--------------------------------------------------------------------------
    | Validate the main fields
    |--------------------------------------------------------------------------
    */

    if ($selected_center_id <= 0) {

        $message =
            "Please select a Primary Health Care Center.";

        $message_type = "danger";

    } elseif ($entered_clinic_number === "") {

        $message =
            "Please enter the clinic number.";

        $message_type = "danger";

    } elseif (
        !in_array(
            $selected_is_urgent,
            ["Yes", "No"],
            true
        )
    ) {

        $message =
            "Please select a valid urgency option.";

        $message_type = "danger";

    } else {

        /*
        |--------------------------------------------------------------------------
        | Confirm the selected PHCC center exists
        |--------------------------------------------------------------------------
        */

        $center_check_statement = $conn->prepare(
            "
            SELECT center_id, center_name
            FROM phcc_centers
            WHERE center_id = ?
            LIMIT 1
            "
        );

        if (!$center_check_statement) {

            $message =
                "Could not validate the selected PHCC center: "
                . $conn->error;

            $message_type = "danger";

        } else {

            $center_check_statement->bind_param(
                "i",
                $selected_center_id
            );

            $center_check_statement->execute();

            $center_check_result =
                $center_check_statement->get_result();

            $selected_center = $center_check_result->fetch_assoc();

            if (!$selected_center) {

                $message =
                    "The selected PHCC center was not found.";

                $message_type = "danger";

            } else {

                mysqli_begin_transaction($conn);

                try {

                    /*
                    |--------------------------------------------------------------------------
                    | Insert the main PHCC request
                    |--------------------------------------------------------------------------
                    */

                    $request_status = "Received";

                    $request_statement = $conn->prepare(
                        "
                        INSERT INTO phcc_requests
                        (
                            center_id,
                            submitted_by,
                            submitted_name,
                            clinic_number,
                            is_urgent,
                            remarks,
                            request_status
                        )
                        VALUES
                        (
                            ?,
                            ?,
                            ?,
                            ?,
                            ?,
                            ?,
                            ?
                        )
                        "
                    );

                    if (!$request_statement) {
                        throw new Exception(
                            "Could not prepare PHCC request: "
                            . $conn->error
                        );
                    }

                    $request_statement->bind_param(
                        "iisssss",
                        $selected_center_id,
                        $user_id,
                        $full_name,
                        $entered_clinic_number,
                        $selected_is_urgent,
                        $entered_remarks,
                        $request_status
                    );

                    if (!$request_statement->execute()) {
                        throw new Exception(
                            "Could not save PHCC request: "
                            . $request_statement->error
                        );
                    }

                    $request_id =
                        (int) $conn->insert_id;


                    /*
                    |--------------------------------------------------------------------------
                    | Save initial PHCC status history
                    |--------------------------------------------------------------------------
                    | The notes column is not included because it does not exist
                    | in the phcc_status_history table.
                    |--------------------------------------------------------------------------
                    */

                    $history_statement = $conn->prepare(
                        "
                        INSERT INTO phcc_status_history
                        (
                            request_id,
                            status_name,
                            changed_by
                        )
                        VALUES
                        (
                            ?,
                            ?,
                            ?
                        )
                        "
                    );

                    if (!$history_statement) {
                        throw new Exception(
                            "Could not prepare PHCC status history: "
                            . $conn->error
                        );
                    }

                    $history_statement->bind_param(
                        "isi",
                        $request_id,
                        $request_status,
                        $user_id
                    );

                    if (!$history_statement->execute()) {
                        throw new Exception(
                            "Could not save PHCC status history: "
                            . $history_statement->error
                        );
                    }


                    /*
                    |--------------------------------------------------------------------------
                    | Prepare the instrument item insert
                    |--------------------------------------------------------------------------
                    */

                    $item_statement = $conn->prepare(
                        "
                        INSERT INTO phcc_request_items
                        (
                            request_id,
                            row_number,
                            instrument_name,
                            quantity,
                            item_notes
                        )
                        VALUES
                        (
                            ?,
                            ?,
                            ?,
                            ?,
                            ?
                        )
                        "
                    );

                    if (!$item_statement) {
                        throw new Exception(
                            "Could not prepare PHCC instrument item: "
                            . $conn->error
                        );
                    }

                    $saved_rows = 0;


                    /*
                    |--------------------------------------------------------------------------
                    | Process all submitted instrument rows
                    |--------------------------------------------------------------------------
                    */

                    for ($i = 0; $i < $row_count; $i++) {

                        $instrument_name = trim(
                            $entered_instrument_names[$i] ?? ""
                        );

                        $quantity = (int) (
                            $entered_quantities[$i] ?? 0
                        );

                        $item_note = trim(
                            $entered_item_notes[$i] ?? ""
                        );

                        /*
                        | Ignore completely empty rows.
                        */

                        if ($instrument_name === "") {
                            continue;
                        }

                        /*
                        | Use quantity 1 when a name is entered without quantity.
                        */

                        if ($quantity <= 0) {
                            $quantity = 1;
                        }

                        $row_number = $i + 1;

                        $item_statement->bind_param(
                            "iisis",
                            $request_id,
                            $row_number,
                            $instrument_name,
                            $quantity,
                            $item_note
                        );

                        if (!$item_statement->execute()) {
                            throw new Exception(
                                "Could not save instrument row "
                                . $row_number
                                . ": "
                                . $item_statement->error
                            );
                        }

                        $saved_rows++;
                    }


                    /*
                    |--------------------------------------------------------------------------
                    | Require at least one instrument
                    |--------------------------------------------------------------------------
                    */

                    if ($saved_rows === 0) {
                        throw new Exception(
                            "Please enter at least one instrument."
                        );
                    }


                    /*
                    |--------------------------------------------------------------------------
                    | Notify every active Admin and CSSD user
                    |--------------------------------------------------------------------------
                    */

                    $center_name = trim(
                        (string) $selected_center["center_name"]
                    );

                    $urgency_text =
                        $selected_is_urgent === "Yes"
                            ? "Urgent "
                            : "";

                    $notification_message =
                        "New "
                        . $urgency_text
                        . "PHCC request #"
                        . $request_id
                        . " from "
                        . $center_name
                        . ", clinic "
                        . $entered_clinic_number
                        . ", submitted by "
                        . $full_name
                        . ".";

                    $push_recipients = createAdminAndCssdNotifications(
                        $conn,
                        "phcc",
                        $request_id,
                        $notification_message,
                        null,
                        $phcc_department_id
                    );


                    /*
                    |--------------------------------------------------------------------------
                    | Complete transaction
                    |--------------------------------------------------------------------------
                    */

                    mysqli_commit($conn);

                    pushNotificationToUsers(
                        $push_recipients,
                        "🔔 New PHCC Request",
                        $notification_message,
                        [
                            "screen" => "RequestDetails",
                            "requestType" => "phcc",
                            "requestId" => $request_id
                        ]
                    );

                    header(
                        "Location: phcc_request_details.php?id="
                        . $request_id
                        . "&created_success=1"
                    );

                    exit();

                } catch (Throwable $exception) {

                    mysqli_rollback($conn);

                    $message =
                        "Error: "
                        . $exception->getMessage();

                    $message_type = "danger";
                }
            }
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>New PHCC Request</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <style>

        html,
        body {
            height: auto !important;
            min-height: 100% !important;
            overflow-y: auto !important;
            overflow-x: hidden !important;
            position: static !important;
        }

        body.modal-open {
            overflow-y: auto !important;
            padding-right: 0 !important;
        }

        .modal-backdrop {
            display: none !important;
        }

        .request-header {
            background-color: #f8f9fa;
            border: 1px solid #dee2e6;
            border-radius: 8px;
            padding: 20px;
        }

        .table-number {
            width: 65px;
        }

        .quantity-column {
            width: 140px;
        }

        .notes-column {
            min-width: 260px;
        }

        .instrument-column {
            min-width: 300px;
        }

        .request-table input {
            min-width: 130px;
        }

        .sticky-table-header th {
            position: sticky;
            top: 0;
            z-index: 2;
        }

    </style>

</head>

<body class="bg-light">

<?php include "navbar.php"; ?>

<div class="container-fluid px-4 mt-4 mb-5">

    <div class="card shadow">

        <div class="card-header bg-primary text-white">

            <h3 class="mb-0">
                PHCC Sterilization Instrument Sheet
            </h3>

        </div>

        <div class="card-body">

            <?php if ($message !== "") { ?>

                <div
                    class="alert alert-<?php
                    echo htmlspecialchars($message_type);
                    ?>"
                >
                    <?php
                    echo htmlspecialchars($message);
                    ?>
                </div>

            <?php } ?>


            <form method="POST">

                <div class="request-header mb-4">

                    <h2
                        id="selectedCenterHeader"
                        class="text-center fw-bold mb-4"
                    >
                        Select Primary Health Care Center
                    </h2>

                    <div class="row">

                        <div class="col-md-6 mb-3">

                            <label class="form-label">
                                DA / Nurse Name
                            </label>

                            <input
                                type="text"
                                class="form-control"
                                value="<?php
                                echo htmlspecialchars($full_name);
                                ?>"
                                readonly
                            >

                        </div>


                        <div class="col-md-6 mb-3">

                            <label class="form-label">
                                Primary Health Care Center
                            </label>

                            <select
                                name="center_id"
                                id="centerSelect"
                                class="form-select"
                                required
                            >

                                <option value="">
                                    Select PHCC Center
                                </option>

                                <?php while (
                                    $center =
                                    $centers_result->fetch_assoc()
                                ) { ?>

                                    <option
                                        value="<?php
                                        echo (int) $center["center_id"];
                                        ?>"
                                        <?php
                                        if (
                                            $selected_center_id ===
                                            (int) $center["center_id"]
                                        ) {
                                            echo "selected";
                                        }
                                        ?>
                                    >
                                        <?php
                                        echo htmlspecialchars(
                                            $center["center_name"]
                                        );
                                        ?>
                                    </option>

                                <?php } ?>

                            </select>

                        </div>


                        <div class="col-md-6 mb-3">

                            <label class="form-label">
                                Clinic Number
                            </label>

                            <input
                                type="text"
                                name="clinic_number"
                                id="clinicNumber"
                                class="form-control"
                                value="<?php
                                echo htmlspecialchars(
                                    $entered_clinic_number
                                );
                                ?>"
                                required
                            >

                        </div>


                        <div class="col-md-6 mb-3">

                            <label class="form-label">
                                Urgent Request
                            </label>

                            <select
                                name="is_urgent"
                                class="form-select"
                                required
                            >

                                <option
                                    value="No"
                                    <?php
                                    if (
                                        $selected_is_urgent === "No"
                                    ) {
                                        echo "selected";
                                    }
                                    ?>
                                >
                                    No
                                </option>

                                <option
                                    value="Yes"
                                    <?php
                                    if (
                                        $selected_is_urgent === "Yes"
                                    ) {
                                        echo "selected";
                                    }
                                    ?>
                                >
                                    Yes
                                </option>

                            </select>

                        </div>

                    </div>


                    <p class="mb-1">

                        <strong>
                            DA / Nurse Name:
                        </strong>

                        <?php
                        echo htmlspecialchars($full_name);
                        ?>

                    </p>

                    <p class="mb-0">

                        <strong>
                            Clinic Number:
                        </strong>

                        <span id="clinicHeaderValue">
                            <?php
                            echo $entered_clinic_number !== ""
                                ? htmlspecialchars(
                                    $entered_clinic_number
                                )
                                : "Not entered";
                            ?>
                        </span>

                    </p>

                </div>
                <div class="alert alert-info py-2">
                    Search the Admin-managed <strong>PHCC</strong> instrument list, or type a custom instrument name.
                </div>

                <datalist id="instrumentOptions">
                    <?php foreach ($phcc_catalog as $catalog_instrument_name) { ?>
                        <option value="<?php echo htmlspecialchars($catalog_instrument_name); ?>">
                    <?php } ?>
                </datalist>


                <div class="table-responsive">

                    <table
                        class="table table-bordered table-striped request-table"
                    >

                        <thead class="table-dark sticky-table-header">

                            <tr>

                                <th class="table-number">
                                    No.
                                </th>

                                <th class="instrument-column">
                                    Instrument Name
                                </th>

                                <th class="quantity-column">
                                    Quantity
                                </th>

                                <th class="notes-column">
                                    Notes
                                </th>

                            </tr>

                        </thead>

                        <tbody id="instrumentRows">

                            <?php for (
                                $i = 0;
                                $i < $row_count;
                                $i++
                            ) { ?>

                                <tr>

                                    <td class="text-center align-middle">
                                        <?php echo $i + 1; ?>
                                    </td>

                                    <td>

                                        <input
                                            type="text"
                                            name="instrument_name[]"
                                            class="form-control"
                                            list="instrumentOptions"
                                            placeholder="Type or select instrument"
                                            value="<?php
                                            echo htmlspecialchars(
                                                $entered_instrument_names[$i]
                                                ?? ""
                                            );
                                            ?>"
                                        >

                                    </td>

                                    <td>

                                        <input
                                            type="number"
                                            name="quantity[]"
                                            class="form-control"
                                            min="1"
                                            placeholder="Qty"
                                            value="<?php
                                            echo htmlspecialchars(
                                                (string) (
                                                    $entered_quantities[$i]
                                                    ?? ""
                                                )
                                            );
                                            ?>"
                                        >

                                    </td>

                                    <td>

                                        <input
                                            type="text"
                                            name="item_notes[]"
                                            class="form-control"
                                            placeholder="Missing, damaged, or other notes"
                                            value="<?php
                                            echo htmlspecialchars(
                                                $entered_item_notes[$i]
                                                ?? ""
                                            );
                                            ?>"
                                        >

                                    </td>

                                </tr>

                            <?php } ?>

                        </tbody>

                    </table>

                </div>

                <div class="mb-3">
                    <button
                        type="button"
                        class="btn btn-outline-primary"
                        id="addMoreRows"
                    >
                        + Add 10 More Rows
                    </button>
                </div>


                <div class="mb-4">

                    <label class="form-label">
                        Overall Remarks
                    </label>

                    <textarea
                        name="remarks"
                        class="form-control"
                        rows="4"
                        placeholder="Enter overall request notes"
                    ><?php
                    echo htmlspecialchars($entered_remarks);
                    ?></textarea>

                </div>


                <div class="d-flex flex-wrap gap-2">

                    <button
                        type="submit"
                        class="btn btn-success btn-lg"
                    >
                        Save Request
                    </button>

                    <a
                        href="view_phcc_requests.php"
                        class="btn btn-secondary btn-lg"
                    >
                        My PHCC Requests
                    </a>

                    <a
                        href="dashboard.php"
                        class="btn btn-outline-secondary btn-lg"
                    >
                        Back to Dashboard
                    </a>

                </div>

            </form>

        </div>

    </div>

</div>


<script>

document.addEventListener(
    "DOMContentLoaded",
    function () {

        document.documentElement.style.overflowY =
            "auto";

        document.body.style.overflowY =
            "auto";

        document.body.style.height =
            "auto";

        document.body.classList.remove(
            "modal-open"
        );

        document
            .querySelectorAll(".modal-backdrop")
            .forEach(function (backdrop) {
                backdrop.remove();
            });

        updateCenterHeader();
        updateClinicHeader();
    }
);



const instrumentRows =
    document.getElementById("instrumentRows");

const addMoreRowsButton =
    document.getElementById("addMoreRows");

function addMoreInstrumentRows(numberOfRows = 10) {

    const currentCount =
        instrumentRows.querySelectorAll("tr").length;

    for (let i = 0; i < numberOfRows; i++) {

        const rowNumber = currentCount + i + 1;
        const row = document.createElement("tr");

        row.innerHTML = `
            <td class="text-center align-middle">${rowNumber}</td>
            <td>
                <input
                    type="text"
                    name="instrument_name[]"
                    class="form-control"
                    list="instrumentOptions"
                    autocomplete="off"
                    placeholder="Type or select instrument"
                >
            </td>
            <td>
                <input
                    type="number"
                    name="quantity[]"
                    class="form-control"
                    min="1"
                    placeholder="Qty"
                >
            </td>
            <td>
                <input
                    type="text"
                    name="item_notes[]"
                    class="form-control"
                    placeholder="Missing, damaged, or other notes"
                >
            </td>
        `;

        instrumentRows.appendChild(row);
    }
}

addMoreRowsButton.addEventListener(
    "click",
    function () {
        addMoreInstrumentRows(10);
    }
);


const centerSelect =
    document.getElementById("centerSelect");

const selectedCenterHeader =
    document.getElementById(
        "selectedCenterHeader"
    );

const clinicNumber =
    document.getElementById("clinicNumber");

const clinicHeaderValue =
    document.getElementById(
        "clinicHeaderValue"
    );


function updateCenterHeader() {

    const selectedOption =
        centerSelect.options[
            centerSelect.selectedIndex
        ];

    selectedCenterHeader.textContent =
        selectedOption.value === ""
            ? "Select Primary Health Care Center"
            : selectedOption.text;
}


function updateClinicHeader() {

    clinicHeaderValue.textContent =
        clinicNumber.value.trim() === ""
            ? "Not entered"
            : clinicNumber.value;
}


centerSelect.addEventListener(
    "change",
    updateCenterHeader
);


clinicNumber.addEventListener(
    "input",
    updateClinicHeader
);

</script>


<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
></script>

</body>

</html>