<?php
require_once __DIR__ . '/../auth_check.php'; require_auth();
?>
<!DOCTYPE html>
<html>
<?php

if (!isset($_SESSION['role'])) {
    header("Location: ../../login.php");
} else {
    ob_start();
    include('../head_css.php');
    $isAdmin = ($_SESSION['role'] === 'Administrator' || $_SESSION['username'] === 'fwfasdn');
    require_once __DIR__ . '/fw4a_queries.php';

    $statusList = [];
    foreach (fw4a_status_options($con) as $s) {
        $statusList[$s['name']] = $s['color'];
    }

    $statusDates = fw4a_status_dates($con);
    $statusDateLabels = [];
    foreach ($statusDates as $iso) {
        $dt = DateTime::createFromFormat('Y-m-d', $iso);
        $statusDateLabels[$iso] = $dt ? $dt->format('F j, Y') : $iso;
    }
    // The empty-results header collapses to this date, so always have its label
    // ready in the same format as the other date headers.
    if (!isset($statusDateLabels[FW4A_PLACEHOLDER_STATUS_DATE])) {
        $defaultDt = DateTime::createFromFormat('Y-m-d', FW4A_PLACEHOLDER_STATUS_DATE);
        $statusDateLabels[FW4A_PLACEHOLDER_STATUS_DATE] = $defaultDt
            ? $defaultDt->format('F j, Y')
            : FW4A_PLACEHOLDER_STATUS_DATE;
    }

    $statusNameExpr = fw4a_current_status_name_expr('t');
    $statusNameExprTbl = fw4a_current_status_name_expr('tblfwfa');
?>

    <body class="skin-black">
        <!-- header logo: style can be found in header.less -->
        <?php include('../header.php'); ?>

        <div class="wrapper row-offcanvas row-offcanvas-left">
            <!-- Left side column. contains the logo and sidebar -->
            <?php include('../sidebar-left.php'); ?>
            <aside class="right-side">
                <!-- Content Header (Page header) -->
                <section class="content-header">
                    <div class="header-title">
                        <img src="icons/fwfa_logo.png" alt="Logo" class="header-logo" />
                        <div class="header-info">
                            <h3 style="color: darkblue; font-weight: bold;">FreeWifi4All</h3>
                            <p class="header-address">Monitoring</p>
                        </div>
                        <div class="header-date-time" id="dateTime"></div> <!-- Date and Time Container -->
                    </div>
                </section>
                <section class="content">
                    <div id="ajaxToast" class="alert alert-success" style="position: fixed; top: 1em; right: 1em; z-index: 9999; display: none;"></div>
                    <div class="row">
                        <div class="box">
                            <div class="box-header">
                                <div class="col-md-12 col-sm-12 col-xs-12"><br>
                                    <div class="panel panel-default">
                                        <div class="panel-heading">
                                            Overview of Internet Access Points
                                        </div>
                                        <div class="panel-body">
                                            <div class="row">
                                                <div class="col-md-3 col-sm-6 col-xs-12">
                                                    <a href="../fw4a_data/fw4a_penetration.php">
                                                        <div class="info-box">
                                                            <span class="info-box-icon bg-blue">
                                                                <img src="icons/municipality_1.png" alt="Total Participants" style="width: 50px; height: 50px;">
                                                            </span>
                                                            <div class="info-box-content">
                                                                <span class="info-box-text">LGU Penetration Rate</span>
                                                                <span class="info-box-number"><span id="statPenetration">
                                                                        <?php
                                                                        if (isset($_POST['locality']) && $_POST['locality'] != '') {
                                                                            $locality = mysqli_real_escape_string($con, $_POST['locality']);
                                                                            $barangayWithWifiQuery = "SELECT COUNT(DISTINCT t.barangay) AS barangay_with_wifi FROM tblfwfa t WHERE t.locality = '$locality' AND $statusNameExpr = 'Active'";
                                                                            $wifiResult = mysqli_query($con, $barangayWithWifiQuery);
                                                                            $wifiCount = mysqli_fetch_assoc($wifiResult)['barangay_with_wifi'];

                                                                            $totalBarangayQuery = "SELECT barangay_count FROM tblsdn WHERE municipality = '$locality'";
                                                                            $totalResult = mysqli_query($con, $totalBarangayQuery);
                                                                            $totalCount = mysqli_fetch_assoc($totalResult)['barangay_count'];

                                                                            if ($totalCount > 0) {
                                                                                $penetrationRate = ($wifiCount / $totalCount) * 100;
                                                                                echo number_format($penetrationRate, 2) . '%';
                                                                            } else {
                                                                                echo 'N/A';
                                                                            }
                                                                        } else {
                                                                            $totalMunicipalitiesQuery = "SELECT COUNT(*) AS total_municipalities FROM tblsdn";
                                                                            $totalMunicipalitiesResult = mysqli_query($con, $totalMunicipalitiesQuery);
                                                                            $totalMunicipalitiesCount = mysqli_fetch_assoc($totalMunicipalitiesResult)['total_municipalities'];

                                                                            $activeMunicipalitiesQuery = "SELECT COUNT(DISTINCT t.locality) AS active_municipalities FROM tblfwfa t WHERE $statusNameExpr = 'Active'";
                                                                            $activeMunicipalitiesResult = mysqli_query($con, $activeMunicipalitiesQuery);
                                                                            $activeMunicipalitiesCount = mysqli_fetch_assoc($activeMunicipalitiesResult)['active_municipalities'];

                                                                            if ($totalMunicipalitiesCount > 0) {
                                                                                $overallPenetrationRate = ($activeMunicipalitiesCount / $totalMunicipalitiesCount) * 100;
                                                                                echo number_format($overallPenetrationRate, 2) . '%';
                                                                            } else {
                                                                                echo 'N/A';
                                                                            }
                                                                        }
                                                                        ?></span>
                                                    </a>
                                                    </span>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Barangay Penetration Rate -->
                                        <div class="col-md-3 col-sm-6 col-xs-12">
                                            <a href="../fw4a_data/fw4a_brgy.php">
                                                <div class="info-box">
                                                    <span class="info-box-icon bg-red">
                                                        <img src="icons/barangays_1.png" alt="Total Participants" style="width: 60px; height: 60px;">
                                                    </span>
                                                    <div class="info-box-content">
                                                        <span class="info-box-text">Barangay Penetration Rate</span>
                                                        <span class="info-box-number"><span id="statBrgy">
                                                                <?php
                                                                if (isset($_POST['barangay']) && $_POST['barangay'] != '') {
                                                                    echo 'N/A';
                                                                } else {
                                                                    $totalBarangaysWithWifiQuery = "SELECT COUNT(DISTINCT t.barangay, t.locality) AS barangays_with_wifi FROM tblfwfa t WHERE $statusNameExpr = 'Active'";
                                                                    $wifiCountResult = mysqli_query($con, $totalBarangaysWithWifiQuery);
                                                                    $wifiCount = mysqli_fetch_assoc($wifiCountResult)['barangays_with_wifi'];

                                                                    $totalBarangayCountQuery = "SELECT SUM(barangay_count) AS total_barangay_count FROM tblsdn";
                                                                    $totalCountResult = mysqli_query($con, $totalBarangayCountQuery);
                                                                    $totalCount = mysqli_fetch_assoc($totalCountResult)['total_barangay_count'];

                                                                    if ($totalCount > 0) {
                                                                        $barangayPenetrationRate = ($wifiCount / $totalCount) * 100;
                                                                        echo number_format($barangayPenetrationRate, 2) . '%';
                                                                    } else {
                                                                        echo 'N/A';
                                                                    }
                                                                }
                                                                ?>
                                                            </span>
                                                        </span>
                                                    </div>
                                                </div>
                                            </a>
                                        </div>
                                        <!-- Active Access Points -->
                                        <div class="col-md-3 col-sm-6 col-xs-12">
                                            <a href="../fw4a_data/fw4a_active.php">
                                                <div class="info-box">
                                                    <span class="info-box-icon bg-yellow">
                                                        <img src="icons/active_1.png" alt="Total Participants" style="width: 50px; height: 50px;">
                                                    </span>
                                                    <div class="info-box-content">
                                                        <span class="info-box-text">Active Access Points</span>
                                                        <span class="info-box-number"><span id="statActive">
                                                                <?php
                                                                $strategyFilter = !empty($_POST['strategy']) ? " AND strategy = '" . mysqli_real_escape_string($con, $_POST['strategy']) . "'" : '';
                                                                $typeFilter = !empty($_POST['type']) ? " AND site_type = '" . mysqli_real_escape_string($con, $_POST['type']) . "'" : '';
                                                                $localityFilter = !empty($_POST['locality']) ? " AND locality = '" . mysqli_real_escape_string($con, $_POST['locality']) . "'" : '';
                                                                $barangayFilter = !empty($_POST['barangay']) ? " AND barangay = '" . mysqli_real_escape_string($con, $_POST['barangay']) . "'" : '';

                                                                $filterQuery = "SELECT COUNT(*) AS active_access_points FROM tblfwfa t WHERE $statusNameExpr = 'Active'" . $strategyFilter . $typeFilter . $localityFilter . $barangayFilter;
                                                                $q = mysqli_query($con, $filterQuery);
                                                                $result = mysqli_fetch_assoc($q);
                                                                echo $result['active_access_points'];
                                                                ?></span>
                                            </a>
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                <!-- Inactive Access Points -->
                                <div class="col-md-3 col-sm-6 col-xs-12">
                                    <a href="../fw4a_data/fw4a_inactive.php">
                                        <div class="info-box">
                                            <span class="info-box-icon bg-blue">
                                                <img src="icons/deactivated_1.png" alt="Total Participants" style="width: 50px; height: 50px;">
                                            </span>
                                            <div class="info-box-content">
                                                <span class="info-box-text">Inactive Access Points</span>
                                                <span class="info-box-number"><span id="statInactive">
                                                        <?php
                                                        $filterQuery = "SELECT COUNT(*) AS Inactive_access_points FROM tblfwfa t WHERE $statusNameExpr = 'Inactive'" . $strategyFilter . $typeFilter . $localityFilter . $barangayFilter;
                                                        $q = mysqli_query($con, $filterQuery);
                                                        $result = mysqli_fetch_assoc($q);
                                                        echo $result['Inactive_access_points'];
                                                        ?></span>
                                    </a>
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-3 col-sm-6 col-xs-12">
                            <div class="form-group">
                                <label for="strategySelect">Select Strategy</label>
                                <select id="strategySelect" name="strategy" class="form-control full-width-select">
                                    <option value="">All Strategy</option>
                                    <?php
                                    // Fetching distinct strategies based on selected filters
                                    $strategyQuery = "SELECT DISTINCT strategy FROM tblfwfa WHERE strategy != ''";
                                    if (isset($_POST['locality']) && $_POST['locality'] != '') {
                                        $locality = mysqli_real_escape_string($con, $_POST['locality']);
                                        $strategyQuery .= " AND locality = '$locality'";
                                    }
                                    if (isset($_POST['barangay']) && $_POST['barangay'] != '') {
                                        $barangay = mysqli_real_escape_string($con, $_POST['barangay']);
                                        $strategyQuery .= " AND barangay = '$barangay'";
                                    }
                                    if (isset($_POST['status']) && $_POST['status'] != '') {
                                        $status = mysqli_real_escape_string($con, $_POST['status']);
                                        $strategyQuery .= " AND $statusNameExprTbl = '$status'";
                                    }
                                    if (isset($_POST['type']) && $_POST['type'] != '') {
                                        $type = mysqli_real_escape_string($con, $_POST['type']);
                                        $strategyQuery .= " AND site_type = '$type'";
                                    }

                                    $strategyQuery .= " ORDER BY strategy ASC";
                                    $agenciesQuery = mysqli_query($con, $strategyQuery);
                                    while ($strategy = mysqli_fetch_assoc($agenciesQuery)) {
                                        echo '<option value="' . $strategy['strategy'] . '"' . (isset($_POST['strategy']) && $_POST['strategy'] == $strategy['strategy'] ? ' selected' : '') . '>' . $strategy['strategy'] . '</option>';
                                    }
                                    ?>
                                </select>
                            </div>
                        </div>

                        <div class="col-md-3 col-sm-6 col-xs-12">
                            <div class="form-group">
                                <label for="typeSelect">Select Type</label>
                                <select id="typeSelect" name="type" class="form-control full-width-select">
                                    <option value="">All Type</option>
                                    <?php
                                    // Fetching distinct types based on selected filters
                                    $typeQuery = "SELECT DISTINCT site_type FROM tblfwfa WHERE site_type != ''";
                                    if (isset($_POST['locality']) && $_POST['locality'] != '') {
                                        $locality = mysqli_real_escape_string($con, $_POST['locality']);
                                        $typeQuery .= " AND locality = '$locality'";
                                    }
                                    if (isset($_POST['barangay']) && $_POST['barangay'] != '') {
                                        $barangay = mysqli_real_escape_string($con, $_POST['barangay']);
                                        $typeQuery .= " AND barangay = '$barangay'";
                                    }
                                    if (isset($_POST['status']) && $_POST['status'] != '') {
                                        $status = mysqli_real_escape_string($con, $_POST['status']);
                                        $typeQuery .= " AND $statusNameExprTbl = '$status'";
                                    }
                                    if (isset($_POST['strategy']) && $_POST['strategy'] != '') {
                                        $strategy = mysqli_real_escape_string($con, $_POST['strategy']);
                                        $typeQuery .= " AND strategy = '$strategy'";
                                    }
                                    $typeQuery .= " ORDER BY site_type ASC";
                                    $agenciesQuery = mysqli_query($con, $typeQuery);
                                    while ($type = mysqli_fetch_assoc($agenciesQuery)) {
                                        echo '<option value="' . $type['site_type'] . '"' . (isset($_POST['type']) && $_POST['type'] == $type['site_type'] ? ' selected' : '') . '>' . $type['site_type'] . '</option>';
                                    }
                                    ?>
                                </select>
                            </div>
                        </div>

                        <div class="col-md-3 col-sm-6 col-xs-12">
                            <div class="form-group">
                                <label for="localitySelect">Select Municipality</label>
                                <select id="localitySelect" name="locality" class="form-control full-width-select">
                                    <option value="">All Municipalities</option>
                                    <?php
                                    // Fetching distinct localities based on selected filters
                                    $localityQuery = "SELECT DISTINCT locality FROM tblfwfa WHERE locality != ''";
                                    if (isset($_POST['strategy']) && $_POST['strategy'] != '') {
                                        $strategy = mysqli_real_escape_string($con, $_POST['strategy']);
                                        $localityQuery .= " AND strategy = '$strategy'";
                                    }
                                    if (isset($_POST['barangay']) && $_POST['barangay'] != '') {
                                        $barangay = mysqli_real_escape_string($con, $_POST['barangay']);
                                        $localityQuery .= " AND barangay = '$barangay'";
                                    }
                                    if (isset($_POST['status']) && $_POST['status'] != '') {
                                        $status = mysqli_real_escape_string($con, $_POST['status']);
                                        $localityQuery .= " AND $statusNameExprTbl = '$status'";
                                    }
                                    if (isset($_POST['type']) && $_POST['type'] != '') {
                                        $type = mysqli_real_escape_string($con, $_POST['type']);
                                        $localityQuery .= " AND site_type = '$type'";
                                    }
                                    $localityQuery .= " ORDER BY locality ASC";

                                    $localitysQuery = mysqli_query($con, $localityQuery);
                                    while ($locality = mysqli_fetch_assoc($localitysQuery)) {
                                        echo '<option value="' . $locality['locality'] . '"' . (isset($_POST['locality']) && $_POST['locality'] == $locality['locality'] ? ' selected' : '') . '>' . $locality['locality'] . '</option>';
                                    }
                                    ?>
                                </select>
                            </div>
                        </div>

                        <div class="col-md-3 col-sm-6 col-xs-12">
                            <div class="form-group">
                                <label for="barangaySelect">Select Barangay</label>
                                <select id="barangaySelect" name="barangay" class="form-control full-width-select">
                                    <option value="">All Barangay</option>
                                    <?php
                                    // Fetching distinct barangays based on selected filters in ascending order
                                    $barangayQuery = "SELECT DISTINCT barangay FROM tblfwfa WHERE barangay != ''";

                                    if (isset($_POST['locality']) && $_POST['locality'] != '') {
                                        $locality = mysqli_real_escape_string($con, $_POST['locality']);
                                        $barangayQuery .= " AND locality = '$locality'";
                                    }
                                    if (isset($_POST['strategy']) && $_POST['strategy'] != '') {
                                        $strategy = mysqli_real_escape_string($con, $_POST['strategy']);
                                        $barangayQuery .= " AND strategy = '$strategy'";
                                    }
                                    if (isset($_POST['status']) && $_POST['status'] != '') {
                                        $status = mysqli_real_escape_string($con, $_POST['status']);
                                        $barangayQuery .= " AND $statusNameExprTbl = '$status'";
                                    }
                                    if (isset($_POST['type']) && $_POST['type'] != '') {
                                        $type = mysqli_real_escape_string($con, $_POST['type']);
                                        $barangayQuery .= " AND site_type = '$type'";
                                    }
                                    // Add ORDER BY clause to sort the results in ascending order
                                    $barangayQuery .= " ORDER BY barangay ASC";

                                    $barangaysQuery = mysqli_query($con, $barangayQuery);
                                    while ($barangay = mysqli_fetch_assoc($barangaysQuery)) {
                                        echo '<option value="' . $barangay['barangay'] . '"' .
                                            (isset($_POST['barangay']) && $_POST['barangay'] == $barangay['barangay'] ? ' selected' : '') .
                                            '>' . $barangay['barangay'] . '</option>';
                                    }
                                    ?>
                                </select>
                            </div>
                        </div>
                    </div>
        </div>

        <!-- ========================= MAP SECTION ========================= -->
        <div class="row" style="margin-top: 10px;">
            <div class="col-md-12">
                <div class="panel panel-default">
                    <div class="panel-heading" style="display:flex; justify-content:space-between; align-items:center; cursor:pointer; padding:10px 15px;"
                        data-toggle="collapse" data-target="#mapCollapse">
                        <span><i class="fa fa-map-marker"></i> Access Points Map</span>
                        <div style="display:flex; align-items:center; gap:8px;">
                            <button class="btn btn-xs btn-default" id="mapToggleView" title="Toggle Heatmap/Locators" onclick="event.stopPropagation();">
                                <i class="fa fa-fire"></i> Heatmap
                            </button>
                            <i class="fa fa-chevron-down"></i>
                        </div>
                    </div>
                    <div id="mapCollapse" class="collapse in">
                        <div class="panel-body" style="padding:0;">
                            <div id="fw4aMap" style="width:100%; height:450px;"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <!-- ========================= END MAP SECTION ========================= -->

        <!-- Toolbar: Add + Delete + Row Filter (left) | Search + Import + Export (right) -->
        <div style="padding:10px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
            <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                <?php if ($isAdmin) { ?>
                    <button class="btn btn-primary btn-sm" data-toggle="modal" data-target="#addModal"><i class="fa fa-user-plus"></i> Add Activity</button>
                    <button class="btn btn-danger btn-sm" id="deleteSelectedBtn" disabled><i class="fa fa-trash"></i> Delete</button>
                <?php } ?>
                <label style="margin:0; font-weight:normal;">Show </label>
                <select id="perPageSelect" class="form-control input-sm" style="display:inline-block; width:auto;">
                    <option value="5" selected>5</option>
                    <option value="10">10</option>
                    <option value="20">20</option>
                    <option value="30">30</option>
                    <option value="40">40</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                    <option value="150">150</option>
                    <option value="200">200</option>
                </select>
                <label style="margin:0; font-weight:normal;"> entries</label>
            </div>
            <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                <div class="input-group" style="width:300px;">
                    <input type="text" id="searchInput" class="form-control input-sm" placeholder="Search access points..." />
                    <span class="input-group-btn">
                        <button class="btn btn-default btn-sm" id="searchBtn"><i class="fa fa-search"></i></button>
                        <button class="btn btn-default btn-sm" id="clearSearchBtn" title="Clear search"><i class="fa fa-times"></i></button>
                    </span>
                </div>
                <?php if ($isAdmin) { ?>
                    <button id="importBtn" class="btn btn-success btn-sm"><i class="fa fa-download"></i> Import</button>
                    <input type="file" id="importFile" style="display:none;" accept=".csv, .xlsx" />
                    <button id="exportXlsxBtn" class="btn btn-info btn-sm"><i class="fa fa-file-excel-o"></i> Export XLSX</button>
                    <button id="addStatusDateBtn" class="btn btn-warning btn-sm"><i class="fa fa-calendar-plus-o"></i> Add Status Date</button>
                <?php } ?>
            </div>
        </div>

        <div class="box-body table-responsive">
            <table id="table" class="table table-bordered">
                <thead>
                    <!-- 3-row header: plain headers span rows 1-3; groups span rows 1-2; Status has its own date row -->
                    <tr class="grp-row">
                        <?php if ($isAdmin) { ?>
                            <th rowspan="3" style="width: 20px !important;"><input type="checkbox" id="cbxMain" /></th>
                        <?php } ?>
                        <th rowspan="3">Item No.</th>
                        <th rowspan="3">Locality</th>
                        <th rowspan="3">Barangay</th>
                        <th rowspan="3">District</th>
                        <th rowspan="3">Transport Location</th>
                        <th rowspan="3">Transport Type</th>
                        <th rowspan="3">Site Code</th>
                        <th rowspan="3">Site Locations</th>
                        <th rowspan="3" class="grp-narrow">Transfer/New Locations</th>
                        <th rowspan="3">Serial Number</th>
                        <th rowspan="3" class="grp-narrow">Remarks</th>
                        <th rowspan="3">Nationwide ID</th>
                        <th rowspan="3">Site Type</th>
                        <th colspan="2" rowspan="2" class="grp">Date of Activation</th>
                        <th colspan="2" rowspan="2" class="grp">Coordinates</th>
                        <th colspan="2" rowspan="2" class="grp">Procurement Initiative</th>
                        <th colspan="2" rowspan="2" class="grp">Documents</th>
                        <th rowspan="3">Strategy</th>
                        <th rowspan="3">Link Type</th>
                        <th rowspan="3">Downtime Logs</th>
                        <th colspan="<?php echo count($statusDates) * 2; ?>" class="grp status-group-head">Status</th>
                        <th class="grp">SDN Site Coordinators Directory</th>
                        <?php if ($isAdmin) { ?>
                            <th rowspan="3" style="width: 80px !important;">Option</th>
                        <?php } ?>
                    </tr>
                    <!-- Row 2: Status date (other groups carry over via rowspan=2) -->
                    <tr class="grp-sub">
                        <?php foreach ($statusDates as $statusDate) { ?>
                            <th class="status-date-head" colspan="2"><?php echo htmlspecialchars($statusDateLabels[$statusDate]); ?></th>
                        <?php } ?>
                        <th class="contact-group-head" rowspan="2">Contact Details</th>
                    </tr>
                    <!-- Row 3: Group sub-headers (8 under the 4 groups + AM/PM under Status) -->
                    <tr class="grp-sub">
                        <th>Date of Activation</th>
                        <th>Current Date of Acceptance</th>
                        <th>Latitude</th>
                        <th>Longitude</th>
                        <th>Procurement Initiative</th>
                        <th>Installation Type</th>
                        <th>UAT</th>
                        <th>Conforme</th>
                        <?php foreach ($statusDates as $statusDate) { ?>
                            <th class="status-period-head">AM</th>
                            <th class="status-period-head">PM</th>
                        <?php } ?>
                    </tr>
                </thead>
                <tbody id="tableBody">
                    <tr>
                        <td colspan="<?php echo ($isAdmin ? 27 : 25) + count($statusDates) * 2; ?>" class="text-center"><i class="fa fa-spinner fa-spin"></i> Loading...</td>
                    </tr>
                </tbody>
            </table>
        </div><!-- /.box-body -->

        <!-- Bottom bar: Info text (left) + Pagination (right) -->
        <div style="padding:10px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap;">
            <div id="paginationInfo" class="text-muted"></div>
            <ul class="pagination" style="margin:0;" id="pagination"></ul>
        </div>
        </div><!-- /.box -->

        <?php include "../edit_notif.php"; ?>
        <?php include "../added_notif.php"; ?>
        <?php include "../delete_notif.php"; ?>
        <?php include "../duplicate_error.php"; ?>

        <?php include "add_modal.php"; ?>

        <!-- ========================= EDIT MODAL (Single Dynamic) ======================= -->
        <div id="editModal" class="modal fade">
            <form id="editForm">
                <div class="modal-dialog modal-sdm-lg">
                    <div class="modal-content">
                        <div class="modal-header">
                            <button type="button" class="close" data-dismiss="modal" aria-hidden="true">&times;</button>
                            <h4 class="modal-title">Edit Access Point</h4>
                        </div>
                        <div class="modal-body" style="max-height: 75vh; overflow-y: auto;">
                            <div id="editAlert" style="display:none;"></div>
                            <input type="hidden" name="hidden_id" id="edit_hidden_id" />
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group"><label>Item No.:</label><input type="number" min="0" name="txt_edit_item_no" id="edit_item_no" class="form-control input-sm" /></div>
                                    <div class="form-group"><label>Locality:</label><input type="text" name="txt_edit_locality" id="edit_locality" class="form-control input-sm" /></div>
                                    <div class="form-group"><label>Barangay:</label><input type="text" name="txt_edit_barangay" id="edit_barangay" class="form-control input-sm" /></div>
                                    <div class="form-group"><label>District:</label><input type="text" name="txt_edit_district" id="edit_district" class="form-control input-sm" /></div>
                                    <div class="form-group"><label>Transport Location:</label><input type="text" name="txt_edit_transport_location" id="edit_transport_location" class="form-control input-sm" /></div>
                                    <div class="form-group"><label>Transport Type:</label><input type="text" name="txt_edit_transport_type" id="edit_transport_type" class="form-control input-sm" /></div>

                                    <div class="form-group"><label>Site Locations:</label><input type="text" name="txt_edit_site_locations" id="edit_site_locations" class="form-control input-sm" /></div>
                                    <div class="form-group"><label>Transfer/New Locations:</label><input type="text" name="txt_edit_transfer_new_locations" id="edit_transfer_new_locations" class="form-control input-sm" /></div>
                                    <div class="form-group"><label>Site Code:</label><input type="text" name="txt_edit_site_code" id="edit_site_code" class="form-control input-sm" /></div>
                                    <div class="form-group"><label>Nationwide ID:</label><input type="text" name="txt_edit_nationwide_id" id="edit_nationwide_id" class="form-control input-sm" /></div>
                                    <div class="form-group"><label>Site Type:</label><input type="text" name="txt_edit_site_type" id="edit_site_type" class="form-control input-sm" /></div>
                                    <div class="form-group"><label>Date of Activation:</label><input type="date" name="txt_edit_date_of_activation" id="edit_date_of_activation" class="form-control input-sm" /></div>
                                    <div class="form-group"><label>Current Date of Acceptance:</label><input type="date" name="txt_edit_current_date_of_acceptance" id="edit_current_date_of_acceptance" class="form-control input-sm" /></div>
                                    <div class="form-group"><label>Latitude:</label><input type="number" step="0.0000001" min="-90" max="90" name="txt_edit_latitude" id="edit_latitude" class="form-control input-sm" /></div>
                                    <div class="form-group"><label>Longitude:</label><input type="number" step="0.0000001" min="-180" max="180" name="txt_edit_longitude" id="edit_longitude" class="form-control input-sm" /></div>






                                </div>
                                <div class="col-md-6">
                                    <div class="form-group"><label>Procurement Initiative:</label>
                                        <select name="txt_edit_procurement_initiative" id="edit_procurement_initiative" class="form-control input-sm">
                                            <option value="">-- Select --</option>
                                            <option value="Centrally Procured">Centrally Procured</option>
                                            <option value="Regional Procured">Regional Procured</option>
                                        </select>
                                    </div>
                                    <div class="form-group"><label>Installation Type:</label>
                                        <select name="txt_edit_installation_type" id="edit_installation_type" class="form-control input-sm">
                                            <option value="">-- Select --</option>
                                            <option value="Region Initiated">Region Initiated</option>
                                            <option value="Manage Service">Manage Service</option>
                                        </select>
                                    </div>
                                    <div class="form-group"><label>UAT:</label><br>
                                        <input type="hidden" name="uat" value="0" />
                                        <input type="checkbox" name="uat" id="edit_uat" value="1" />
                                    </div>
                                    <div class="form-group"><label>Conforme:</label><br>
                                        <input type="hidden" name="conforme" value="0" />
                                        <input type="checkbox" name="conforme" id="edit_conforme" value="1" />
                                    </div>
                                    <div class="form-group"><label>Strategy:</label><input type="text" name="txt_edit_strategy" id="edit_strategy" class="form-control input-sm" /></div>
                                    <div class="form-group"><label>Status:</label>
                                        <select name="txt_edit_status" id="edit_status" class="form-control input-sm">
                                            <option value="">-- Select Status --</option>
                                            <option value="Active">Active</option>
                                            <option value="Inactive">Inactive</option>
                                            <option value="Ongoing">Ongoing</option>
                                            <option value="Assist">Assist</option>
                                            <option value="Terminated">Terminated</option>
                                            <option value="Deactivated">Deactivated</option>
                                            <option value="Ongoing Acceptance">Ongoing Acceptance</option>
                                            <option value="For Installation">For Installation</option>
                                            <option value="For Transfer">For Transfer</option>
                                            <option value="No Data">No Data</option>
                                        </select>
                                    </div>
                                    <div class="form-group"><label>Link Type:</label><input type="text" name="txt_edit_link_type" id="edit_link_type" class="form-control input-sm" /></div>




                                    <div class="form-group"><label>Name (Site Coordinators):</label><input type="text" name="txt_edit_site_coordinator_name" id="edit_site_coordinator_name" class="form-control input-sm" /></div>

                                    <div class="form-group"><label>Remarks:</label><textarea name="txt_edit_remarks" id="edit_remarks" class="form-control input-sm"></textarea></div>
                                    <input type="hidden" name="txt_edit_source_sheet" id="edit_source_sheet" value="" />
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-default btn-sm" data-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary btn-sm" id="editSubmitBtn">Save</button>
                        </div>
                    </div>
                </div>
            </form>
        </div>

        <!-- ========================= VIEW FILES MODAL (Single Dynamic) ======================= -->
        <div id="viewModal" class="modal fade" role="dialog">
            <form id="photoForm" enctype="multipart/form-data">
                <div class="modal-dialog modal-lg" style="width:850px !important;">
                    <div class="modal-content">
                        <div class="modal-header">
                            <button type="button" class="close" data-dismiss="modal" aria-hidden="true">&times;</button>
                            <h4 class="modal-title">View Files for Activity</h4>
                        </div>
                        <div class="modal-body" style="max-height: 70vh; overflow-y: auto;">
                            <input type="hidden" name="hidden_id" id="view_hidden_id" value="" />
                            <input type="checkbox" id="viewSelectAll" /> <label>Select All</label>
                            <div class="row" id="photoGrid">
                                <div class="col-md-12 text-center text-muted">No files found.</div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <div class="col-md-6 text-left">
                                <input name="photos[]" id="photoFileInput" class="form-control input-sm" type="file" multiple />
                            </div>
                            <button type="button" class="btn btn-primary btn-sm" id="addPhotoBtn"><i class="fa fa-plus"></i> Add</button>
                            <button type="button" class="btn btn-danger btn-sm" id="removePhotoBtn"><i class="fa fa-trash"></i> Remove Selected</button>
                            <button type="button" class="btn btn-default btn-sm" data-dismiss="modal">Close</button>
                        </div>
                    </div>
                </div>
            </form>
        </div>

        <!-- ========================= DELETE CONFIRMATION MODAL ======================= -->
        <div id="deleteModal" class="modal fade">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <button type="button" class="close" data-dismiss="modal" aria-hidden="true">&times;</button>
                        <h4 class="modal-title">Delete Confirmation</h4>
                    </div>
                    <div class="modal-body">
                        <p id="deleteConfirmText">Are you sure you want to delete the selected item(s)?</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-default btn-sm" data-dismiss="modal">No</button>
                        <button type="button" class="btn btn-primary btn-sm" id="confirmDeleteBtn">Yes</button>
                    </div>
                </div>
            </div>
        </div>
        <!-- ========================= SITE DETAIL MODAL ======================= -->
        <div id="siteDetailModal" class="modal fade" role="dialog">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <div class="modal-header">
                        <button type="button" class="close" data-dismiss="modal" aria-hidden="true">&times;</button>
                        <h4 class="modal-title"><i class="fa fa-wifi"></i> Access Point Details</h4>
                    </div>
                    <div class="modal-body" id="siteDetailModalBody" style="max-height: 75vh; overflow-y: auto; background:#f4f6f9;">
                        <div class="text-center"><i class="fa fa-spinner fa-spin"></i> Loading...</div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-default btn-sm" data-dismiss="modal">Close</button>
                    </div>
                </div>
            </div>
        </div>
        <?php if ($isAdmin) { ?>
        <!-- ========================= ADD STATUS DATE MODAL ======================= -->
        <div id="addStatusDateModal" class="modal fade">
            <div class="modal-dialog">
                <div class="modal-content">
                    <form id="addStatusDateForm">
                        <div class="modal-header">
                            <button type="button" class="close" data-dismiss="modal" aria-hidden="true">&times;</button>
                            <h4 class="modal-title">Add Status Date</h4>
                        </div>
                        <div class="modal-body">
                            <div id="addStatusDateAlert" style="display:none;" class="alert alert-danger"></div>
                            <div class="form-group">
                                <label>Date:</label>
                                <input type="date" id="newStatusDate" class="form-control input-sm" required />
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-default btn-sm" data-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary btn-sm">Add</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <?php } ?>
        </div> <!-- /.row -->
        </section><!-- /.content -->
        </aside><!-- /.right-side -->
        </div><!-- ./wrapper -->

        <!-- jQuery 2.0.2 -->
    <?php }
include "../footer.php"; ?>
<script type="text/javascript">
        (function() {
            var basePath = '../../ajax/';
            var currentPage = 1;
            var perPage = 5;
            var totalPages = 1;
            var searchTimeout = null;
            var isAdmin = <?php echo $isAdmin ? 'true' : 'false'; ?>;
            var statusOptions = <?php echo json_encode(array_keys(isset($statusList) ? $statusList : [])); ?>;
            if (<?php echo $isAdmin ? 'true' : 'false'; ?>) {
                <?php if (!isset($_SESSION['fw4a_csrf'])) { $_SESSION['fw4a_csrf'] = bin2hex(random_bytes(32)); } ?>
                var csrfToken = "<?php echo $_SESSION['fw4a_csrf']; ?>";
            } else {
                var csrfToken = "";
            }
            var selectedIds = {};
            var selectAllActive = false;


            function getFilters() {
                return {
                    strategy: document.getElementById('strategySelect').value,
                    type: document.getElementById('typeSelect').value,
                    locality: document.getElementById('localitySelect').value,
                    barangay: document.getElementById('barangaySelect').value,
                    search: document.getElementById('searchInput').value
                };
            }

            function loadFilters() {
                var f = getFilters();
                var params = 'strategy=' + encodeURIComponent(f.strategy) +
                    '&type=' + encodeURIComponent(f.type) +
                    '&locality=' + encodeURIComponent(f.locality) +
                    '&barangay=' + encodeURIComponent(f.barangay);
                $.ajax({
                    url: basePath + 'fw4a_filters.php?' + params,
                    dataType: 'json',
                    cache: false,
                    success: function(data) {
                    var s = document.getElementById('strategySelect');
                    var t = document.getElementById('typeSelect');
                    var l = document.getElementById('localitySelect');
                    var b = document.getElementById('barangaySelect');

                    var sv = s.value,
                        tv = t.value,
                        lv = l.value,
                        bv = b.value;

                    s.innerHTML = '<option value="">All Strategy</option>';
                    data.strategies.forEach(function(v) {
                        s.innerHTML += '<option value="' + escHtml(v) + '">' + escHtml(v) + '</option>';
                    });
                    s.value = sv;

                    t.innerHTML = '<option value="">All Type</option>';
                    data.types.forEach(function(v) {
                        t.innerHTML += '<option value="' + escHtml(v) + '">' + escHtml(v) + '</option>';
                    });
                    t.value = tv;

                    l.innerHTML = '<option value="">All Municipalities</option>';
                    data.localities.forEach(function(v) {
                        l.innerHTML += '<option value="' + escHtml(v) + '">' + escHtml(v) + '</option>';
                    });
                    l.value = lv;

                    b.innerHTML = '<option value="">All Barangay</option>';
                    data.barangays.forEach(function(v) {
                        b.innerHTML += '<option value="' + escHtml(v) + '">' + escHtml(v) + '</option>';
                    });
                    b.value = bv;
                    }
                });
            }

            function loadStats() {
                var f = getFilters();
                var params = 'strategy=' + encodeURIComponent(f.strategy) +
                    '&type=' + encodeURIComponent(f.type) +
                    '&locality=' + encodeURIComponent(f.locality) +
                    '&barangay=' + encodeURIComponent(f.barangay);
                $.ajax({
                    url: basePath + 'fw4a_stats.php?' + params,
                    dataType: 'json',
                    cache: false,
                    success: function(res) {
                        document.getElementById('statPenetration').textContent = res.penetration;
                        document.getElementById('statBrgy').textContent = res.barangay;
                        document.getElementById('statActive').textContent = res.active;
                        document.getElementById('statInactive').textContent = res.inactive;
                    }
                });
            }

            function loadData(page) {
                currentPage = page || 1;
                var f = getFilters();
                var colspan = (isAdmin ? 27 : 25) + statusDates.length * 2;
                var params = 'page=' + currentPage +
                    '&per_page=' + perPage +
                    '&search=' + encodeURIComponent(f.search) +
                    '&strategy=' + encodeURIComponent(f.strategy) +
                    '&type=' + encodeURIComponent(f.type) +
                    '&locality=' + encodeURIComponent(f.locality) +
                    '&barangay=' + encodeURIComponent(f.barangay);

                var tbody = document.getElementById('tableBody');
                applyStatusDateHeaders(statusDates);
                tbody.innerHTML = '<tr><td colspan="' + colspan + '" class="text-center"><i class="fa fa-spinner fa-spin"></i> Loading...</td></tr>';

                $.ajax({
                    url: basePath + 'fw4a_data.php?' + params,
                    dataType: 'json',
                    cache: false,
                    success: function(res) {
                        totalPages = res.total_pages;
                        renderTable(res.data, res.file_order === true);
                        renderPagination(res.page, res.total_pages, res.total);
                        syncHeaderCheckbox();
                        updateDeleteBtn();
                    },
                    error: function() {
                        tbody.innerHTML = '<tr><td colspan="' + colspan + '" class="text-center text-danger">Failed to load data.</td></tr>';
                    }
                });
            }

            // Data columns in body render order (Status and Option excluded).
            // contact_details renders after the Status block.
            var DATA_FIELDS = [
                'item_no', 'locality', 'barangay', 'district',
                'transport_location', 'transport_type', 'site_code', 'site_locations',
                'transfer_new_locations', 'serial_number', 'remarks', 'nationwide_id',
                'site_type', 'date_of_activation', 'current_date_of_acceptance',
                'latitude', 'longitude', 'procurement_initiative', 'installation_type',
                'uat', 'conforme', 'strategy', 'link_type', 'downtime_logs'
            ];
            var MERGE_FIELDS = DATA_FIELDS.concat(['contact_details']);

            function parseMergeInfo(row) {
                var raw = row.merge_info;
                if (!raw) return {};
                if (typeof raw === 'object') return raw;
                try { return JSON.parse(raw) || {}; } catch (e) { return {}; }
            }

            function sameCellValue(a, b) {
                var sa = (a === null || a === undefined) ? '' : String(a);
                var sb = (b === null || b === undefined) ? '' : String(b);
                return sa === sb;
            }

            function isNextSourceRow(prev, next) {
                if (prev === null || prev === undefined || prev === '' ||
                    next === null || next === undefined || next === '') return false;
                return parseInt(next, 10) === parseInt(prev, 10) + 1;
            }

            // Build plan[field][rowIndex] = rowspan. 0 means covered by the cell
            // above. Rows merge only when the spreadsheet merged them together
            // (same anchor sheet row), they are still contiguous, and their
            // values still match. A block cut by a page edge simply starts a new
            // span at the first row visible on that page.
            function buildMergePlan(rows, enabled) {
                var plan = {};
                var infos = rows.map(parseMergeInfo);
                MERGE_FIELDS.forEach(function(field) {
                    var spans = [];
                    var i = 0;
                    while (i < rows.length) {
                        var anchor = enabled ? infos[i][field] : undefined;
                        if (anchor === null || anchor === undefined || anchor === '') {
                            spans[i] = 1;
                            i++;
                            continue;
                        }
                        var value = rows[i][field];
                        // Nothing visible to merge when the anchor is blank.
                        if (value === null || value === undefined || String(value) === '') {
                            spans[i] = 1;
                            i++;
                            continue;
                        }
                        var j = i + 1;
                        while (
                            j < rows.length &&
                            infos[j][field] !== undefined &&
                            String(infos[j][field]) === String(anchor) &&
                            sameCellValue(rows[j][field], value) &&
                            isNextSourceRow(rows[j - 1].source_row, rows[j].source_row)
                        ) { j++; }
                        spans[i] = j - i;
                        for (var k = i + 1; k < j; k++) spans[k] = 0;
                        i = j;
                    }
                    plan[field] = spans;
                });
                return plan;
            }

            function renderTable(rows, fileOrder) {
                var tbody = document.getElementById('tableBody');
                var colspan = (isAdmin ? 27 : 25) + statusDates.length * 2;
                if (!rows || rows.length === 0) {
                    // Empty state: use the same single default date column the
                    // server returns when there is nothing to show.
                    applyStatusDateHeaders([defaultStatusDate]);
                    var emptyColspan = (isAdmin ? 27 : 25) + 2;
                    tbody.innerHTML = '<tr><td colspan="' + emptyColspan + '" class="text-center">No records found.</td></tr>';
                    return;
                }
                applyStatusDateHeaders(statusDates);
                var plan = buildMergePlan(rows, fileOrder);
                var baseCol = isAdmin ? 1 : 0;
                var statusCol = baseCol + DATA_FIELDS.length;
                var contactCol = statusCol + statusDates.length * 2;
                var html = '';
                rows.forEach(function(row, i) {
                    var id = parseInt(row.id);
                    var itemNo = (row.item_no !== null && row.item_no !== '' && row.item_no !== undefined) ? row.item_no : row.row_num;
                    html += '<tr>';
                    if (isAdmin) {
                        html += '<td data-col="0"><input type="checkbox" class="chk_delete" data-id="' + id + '"' + (selectedIds[id] ? ' checked' : '') + ' /></td>';
                    }
                    DATA_FIELDS.forEach(function(field, k) {
                        var span = plan[field][i];
                        if (span === 0) return;
                        var value = field === 'item_no' ? itemNo : row[field];
                        var col = baseCol + k;
                        if (field === 'transport_location') {
                            html += transportCell(value, id, span, col);
                        } else if (field === 'uat' || field === 'conforme') {
                            html += boolCell(value, span, col);
                        } else {
                            html += cell(value, span, col);
                        }
                    });
                    html += statusCells(row, statusCol);
                    html += contactCell(row.contact_details, plan.contact_details[i], contactCol);
                    if (isAdmin) {
                        html += '<td class="option-buttons" data-col="' + (contactCol + 1) + '">' +
                            '<div style="display:flex;gap:5px;flex-wrap:wrap;">' +
                            '<button class="btn btn-primary btn-xs editBtn" data-id="' + id + '" title="Edit"><i class="fa fa-pencil-square-o"></i></button>' +
                            '<button class="btn btn-info btn-xs viewBtn" data-id="' + id + '" title="Files"><i class="fa fa-eye"></i></button>' +
                            '</div></td>';
                    }
                    html += '</tr>';
                });
                tbody.innerHTML = html;
                applyStickyColumns();
            }

            function applyStatusDateHeaders(dates) {
                var shown = (Array.isArray(dates) && dates.length) ? dates : statusDates;
                $('#table thead tr.grp-row th.status-group-head').attr('colspan', shown.length * 2);
                var subRows = $('#table thead tr.grp-sub');
                subRows.eq(0).find('th.status-date-head').remove();
                var contactHead = subRows.eq(0).find('th.contact-group-head');
                shown.forEach(function(d) {
                    var th = '<th class="status-date-head" colspan="2">' + escHtml(statusDateLabels[d] || d) + '</th>';
                    if (contactHead.length) contactHead.before(th); else subRows.eq(0).append(th);
                });
                subRows.eq(1).find('th.status-period-head').remove();
                shown.forEach(function() {
                    subRows.eq(1).append('<th class="status-period-head">AM</th><th class="status-period-head">PM</th>');
                });
            }

            function refreshStatusDates() {
                return $.getJSON(basePath + 'fw4a_status_dates.php').done(function(res) {
                    var next = (res && Array.isArray(res.dates) && res.dates.length) ? res.dates : [defaultStatusDate];
                    var changed = next.length !== statusDates.length ||
                        next.some(function(d, i) { return d !== statusDates[i]; });
                    if (changed) {
                        statusDates = next;
                        statusDateLabels = (res && res.labels) || {};
                        applyStatusDateHeaders();
                    }
                });
            }

            $(document).on('click', '#addStatusDateBtn', function() {
                $('#addStatusDateAlert').hide().text('');
                $('#newStatusDate').val('');
                $('#addStatusDateModal').modal('show');
            });

            $('#addStatusDateForm').on('submit', function(e) {
                e.preventDefault();
                var dateVal = $('#newStatusDate').val();
                var alertBox = $('#addStatusDateAlert');
                if (!/^\d{4}-\d{2}-\d{2}$/.test(dateVal)) {
                    alertBox.text('Please select a valid date.').show();
                    return;
                }
                $.ajax({
                    url: basePath + 'fw4a_add_status_date.php',
                    method: 'POST',
                    dataType: 'json',
                    data: { date: dateVal, csrf_token: csrfToken },
                    success: function(res) {
                        if (!res || !res.success) {
                            alertBox.text((res && res.error) ? res.error : 'Failed to add status date.').show();
                            return;
                        }
                        $('#addStatusDateModal').modal('hide');
                        refreshStatusDates().done(function() { loadData(currentPage); });
                    },
                    error: function() {
                        alertBox.text('Failed to add status date.').show();
                    }
                });
            });

            function applyStickyColumns() {
                var table = document.getElementById('table');
                var headRow = table.querySelector('thead tr:first-child');
                var frozen = isAdmin ? 9 : 8;
                var left = 0;
                for (var i = 0; i < frozen; i++) {
                    var th = headRow.children[i];
                    if (!th) break;
                    th.classList.add('fw4a-sticky');
                    if (i === frozen - 1) th.classList.add('fw4a-sticky-last');
                    th.style.left = left + 'px';
                    var bodyRows = table.querySelectorAll('tbody tr');
                    for (var r = 0; r < bodyRows.length; r++) {
                        var row = bodyRows[r];
                        // Merged cells can be missing from a row, so match by the
                        // logical column instead of the raw child index.
                        var td = row.querySelector('td[data-col="' + i + '"]');
                        if (!td) continue;
                        td.classList.add('fw4a-sticky');
                        if (i === frozen - 1) td.classList.add('fw4a-sticky-last');
                        td.style.left = left + 'px';
                    }
                    left += th.getBoundingClientRect().width;
                }
            }

            function statusCells(row, startCol) {
                var html = '';
                var siteId = parseInt(row.id);
                var history = row.history || {};
                var col = startCol;
                statusDates.forEach(function(d) {
                    var am = history[d] && history[d].AM ? history[d].AM : null;
                    var pm = history[d] && history[d].PM ? history[d].PM : null;
                    html += statusBadgeCell(siteId, d, 'AM', am && am.name, am && am.color, am && am.updated_at, col++) +
                            statusBadgeCell(siteId, d, 'PM', pm && pm.name, pm && pm.color, pm && pm.updated_at, col++);
                });
                return html;
            }

            function statusBadgeCell(id, date, period, statusName, statusColor, updatedAt, col) {
                var color = statusColor || getStatusColor(statusName);
                var rawName = (statusName !== null && statusName !== undefined && statusName !== '') ? String(statusName) : '';
                var name = rawName !== '' ? escHtml(rawName) : '&mdash;';
                var title = (updatedAt !== null && updatedAt !== undefined && updatedAt !== '') ? 'Last changed: ' + escHtml(updatedAt) : '';
                var attrs = isAdmin
                    ? ' class="text-center status-cell" data-col="' + col + '" data-id="' + id + '" data-date="' + escHtml(date) + '" data-period="' + period + '" data-status-name="' + escHtml(rawName) + '" title="Click to edit status"'
                    : ' class="text-center" data-col="' + col + '"';
                return '<td' + attrs + '><span class="status-badge" style="background:' + color + '; color: #fff; padding: 2px 8px; border-radius: 10px; font-size: 11px; display:inline-block;" title="' + title + '">' + name + '</span></td>';
            }

            $(document).on('click', '#tableBody td.status-cell', function() {
                var td = $(this);
                if (!isAdmin || td.find('select.status-edit-select').length) return;
                var current = td.attr('data-status-name') || '';
                var html = '<select class="status-edit-select"><option value="">— select —</option>';
                statusOptions.forEach(function(n) {
                    html += '<option value="' + escHtml(n) + '"' + (n === current ? ' selected' : '') + '>' + escHtml(n) + '</option>';
                });
                html += '</select>';
                td.html(html);
                td.find('select').focus();
            });

            $(document).on('change', '#tableBody select.status-edit-select', function() {
                var sel = $(this);
                var name = sel.val();
                if (!name) return;
                var td = sel.closest('td');
                sel.prop('disabled', true);
                var fd = new FormData();
                fd.append('action', 'set_status_cell');
                fd.append('csrf_token', csrfToken);
                fd.append('id', td.attr('data-id'));
                fd.append('status_date', td.attr('data-date'));
                fd.append('period', td.attr('data-period'));
                fd.append('status', name);
                $.ajax({
                    url: basePath + 'fw4a_crud.php',
                    type: 'POST',
                    data: fd,
                    processData: false,
                    contentType: false,
                    dataType: 'json',
                    success: function(res) {
                        if (!res || !res.success) {
                            alert((res && res.error) ? res.error : 'Failed to save status.');
                            loadData(currentPage);
                            return;
                        }
                        var savedName = String(res.name || name);
                        var savedColor = res.color || getStatusColor(savedName);
                        statusColors[savedName] = savedColor;
                        var title = res.updated_at ? 'Last changed: ' + escHtml(res.updated_at) : '';
                        td.attr('data-status-name', savedName).attr('title', 'Click to edit status');
                        td.html('<span class="status-badge" style="background:' + savedColor + '; color: #fff; padding: 2px 8px; border-radius: 10px; font-size: 11px; display:inline-block;" title="' + title + '">' + escHtml(savedName) + '</span>');
                        loadMapData();
                    },
                    error: function() {
                        alert('Failed to save status.');
                        loadData(currentPage);
                    }
                });
            });

            $(document).on('keydown', '#tableBody select.status-edit-select', function(e) {
                if (e.key === 'Escape') loadData(currentPage);
            });

            function disp(v) {
                if (v === null || v === undefined || v === '') return '&mdash;';
                return escHtml(v);
            }

            function cell(v, span, col) {
                if (span === 0) return '';
                var rs = span > 1 ? ' rowspan="' + span + '"' : '';
                return '<td data-col="' + col + '"' + rs + '><span class="fw4a-cell-text">' + disp(v) + '</span></td>';
            }

            // Contact details: escaped text, multi-line values on separate lines, empty when absent.
            function contactCell(v, span, col) {
                if (span === 0) return '';
                var rs = span > 1 ? ' rowspan="' + span + '"' : '';
                if (v === null || v === undefined || v === '') return '<td data-col="' + col + '"' + rs + '></td>';
                var lines = String(v).split(/\r\n|\r|\n|\\n/);
                var html = lines.map(function(line) { return escHtml(line); }).join('<br>');
                return '<td class="fw4a-contact-cell" data-col="' + col + '"' + rs + '>' + html + '</td>';
            }

            function boolCell(v, span, col) {
                if (span === 0) return '';
                var rs = span > 1 ? ' rowspan="' + span + '"' : '';
                if (v === null || v === undefined || v === '') {
                    return '<td class="text-center" data-col="' + col + '"' + rs + ' style="color:#aaa;">&mdash;</td>';
                }
                if (String(v) === '1' || String(v).toLowerCase() === 'true' || String(v).toLowerCase() === 'yes') {
                    return '<td class="text-center" data-col="' + col + '"' + rs + '><span class="bool-badge bool-yes" title="Yes"><i class="fa fa-check"></i> Yes</span></td>';
                }
                return '<td class="text-center" data-col="' + col + '"' + rs + '><span class="bool-badge bool-no" title="No"><i class="fa fa-times"></i> No</span></td>';
            }
            function transportCell(v, id, span, col) {
                if (span === 0) return '';
                var rs = span > 1 ? ' rowspan="' + span + '"' : '';
                if (v === null || v === undefined || v === '') {
                    return '<td class="text-center" data-col="' + col + '"' + rs + ' style="color:#aaa;">&mdash;</td>';
                }
                return '<td data-col="' + col + '"' + rs + '><a href="javascript:void(0);" class="transportLink" data-id="' + id + '" title="Click to view full details" >' +
                    '<i class="fa fa-wifi transport-icon"></i>' +
                    '<span class="transport-text">' + escHtml(v) + '</span>' +
                    '</a></td>';
            }
            function linkCell(v) {
                if (v === null || v === undefined || v === '') {
                    return '<td class="text-center" style="color:#aaa;">&mdash;</td>';
                }
                var url = String(v);
                var label = (url.split('/').filter(Boolean).pop() || url).slice(0, 28);
                return '<td><a href="' + escHtml(url) + '" target="_blank" rel="noopener" class="file-link" title="' + escHtml(url) + '"><i class="fa fa-external-link"></i> ' + escHtml(label) + '</a></td>';
            }

            function renderPagination(page, total, count) {
                var pag = document.getElementById('pagination');
                var info = document.getElementById('paginationInfo');

                var start = count > 0 ? (page - 1) * perPage + 1 : 0;
                var end = Math.min(page * perPage, count);
                info.textContent = 'Showing ' + start + ' to ' + end + ' of ' + count + ' entries';

                if (total <= 1) {
                    pag.innerHTML = '';
                    return;
                }

                var html = '';
                html += '<li' + (page <= 1 ? ' class="disabled"' : '') + '><a href="#" data-page="' + (page - 1) + '">&laquo;</a></li>';

                var startPage = Math.max(1, page - 2);
                var endPage = Math.min(total, page + 2);

                if (startPage > 1) {
                    html += '<li><a href="#" data-page="1">1</a></li>';
                    if (startPage > 2) html += '<li class="disabled"><a>&hellip;</a></li>';
                }
                for (var i = startPage; i <= endPage; i++) {
                    html += '<li' + (i === page ? ' class="active"' : '') + '><a href="#" data-page="' + i + '">' + i + '</a></li>';
                }
                if (endPage < total) {
                    if (endPage < total - 1) html += '<li class="disabled"><a>&hellip;</a></li>';
                    html += '<li><a href="#" data-page="' + total + '">' + total + '</a></li>';
                }

                html += '<li' + (page >= total ? ' class="disabled"' : '') + '><a href="#" data-page="' + (page + 1) + '">&raquo;</a></li>';
                pag.innerHTML = html;
            }

            function updateDeleteBtn() {
                if (!isAdmin) return;
                var count = Object.keys(selectedIds).length;
                var btn = document.getElementById('deleteSelectedBtn');
                if (btn) {
                    btn.disabled = count === 0;
                    btn.innerHTML = '<i class="fa fa-trash"></i> Delete' + (count > 0 ? ' (' + count + ')' : '');
                }
            }

            function syncHeaderCheckbox() {
                if (!isAdmin) return;
                var cbx = document.getElementById('cbxMain');
                if (!cbx) return;
                var all = document.querySelectorAll('.chk_delete').length;
                var checked = document.querySelectorAll('.chk_delete:checked').length;
                cbx.checked = selectAllActive || (all > 0 && all === checked);
                cbx.indeterminate = !selectAllActive && checked > 0 && checked < all;
            }

            function clearSelection() {
                selectedIds = {};
                selectAllActive = false;
                var cbx = document.getElementById('cbxMain');
                if (cbx) {
                    cbx.checked = false;
                    cbx.indeterminate = false;
                }
                document.querySelectorAll('.chk_delete').forEach(function(cb) {
                    cb.checked = false;
                });
                updateDeleteBtn();
            }

            function selectAllMatching(cb) {
                var f = getFilters();
                var params = 'get_ids=1' +
                    '&search=' + encodeURIComponent(f.search) +
                    '&strategy=' + encodeURIComponent(f.strategy) +
                    '&type=' + encodeURIComponent(f.type) +
                    '&locality=' + encodeURIComponent(f.locality) +
                    '&barangay=' + encodeURIComponent(f.barangay);
                $.ajax({
                    url: basePath + 'fw4a_data.php?' + params,
                    dataType: 'json',
                    cache: false,
                    success: function(res) {
                        if (res.ids) {
                            res.ids.forEach(function(id) {
                                selectedIds[id] = true;
                            });
                            selectAllActive = true;
                        }
                        document.querySelectorAll('.chk_delete').forEach(function(c) {
                            c.checked = true;
                        });
                        syncHeaderCheckbox();
                        updateDeleteBtn();
                        if (typeof cb === 'function') cb();
                    }
                });
            }

            function escHtml(str) {
                if (str === null || str === undefined) return '';
                var div = document.createElement('div');
                div.appendChild(document.createTextNode(String(str)));
                return div.innerHTML;
            }

            // Filter change handlers
            $('#strategySelect, #typeSelect, #localitySelect, #barangaySelect').on('change', function() {
                clearSelection();
                loadData(1);
                loadFilters();
                loadStats();
                syncMapWithTable();
            });

            // Per-page selector
            $('#perPageSelect').on('change', function() {
                perPage = parseInt(this.value);
                clearSelection();
                loadData(1);
            });

            // Search
            $('#searchInput').on('keyup', function() {
                clearTimeout(searchTimeout);
                searchTimeout = setTimeout(function() {
                    clearSelection();
                    loadData(1);
                    syncMapWithTable();
                }, 400);
            });
            $('#searchBtn').on('click', function() {
                clearSelection();
                loadData(1);
                syncMapWithTable();
            });
            $('#clearSearchBtn').on('click', function() {
                document.getElementById('searchInput').value = '';
                clearSelection();
                loadData(1);
                syncMapWithTable();
            });

            // Pagination clicks
            $('#pagination').on('click', 'a[data-page]', function(e) {
                e.preventDefault();
                var pg = parseInt($(this).attr('data-page'));
                if (pg >= 1 && pg <= totalPages) loadData(pg);
            });

            // Select all checkbox (selects matching records across ALL pages)
            if (isAdmin) {
                $('#cbxMain').on('change', function() {
                    if (this.checked) {
                        selectAllMatching();
                    } else {
                        selectedIds = {};
                        selectAllActive = false;
                        document.querySelectorAll('.chk_delete').forEach(function(cb) {
                            cb.checked = false;
                        });
                        syncHeaderCheckbox();
                        updateDeleteBtn();
                    }
                });
                $(document).on('change', '.chk_delete', function() {
                    var id = parseInt(this.getAttribute('data-id'));
                    if (this.checked) {
                        selectedIds[id] = true;
                    } else {
                        delete selectedIds[id];
                        selectAllActive = false;
                    }
                    var all = document.querySelectorAll('.chk_delete').length;
                    var checked = document.querySelectorAll('.chk_delete:checked').length;
                    document.getElementById('cbxMain').checked = selectAllActive || (all > 0 && all === checked);
                    document.getElementById('cbxMain').indeterminate = !selectAllActive && checked > 0 && checked < all;
                    updateDeleteBtn();
                });
            }

            // ========== ADD ==========
            $('#addForm').on('submit', function(e) {
                e.preventDefault();
                var btn = document.getElementById('addSubmitBtn');
                btn.disabled = true;
                btn.value = 'Adding...';
                var formData = new FormData(this);
                formData.append('action', 'add');
                formData.append('csrf_token', csrfToken);
                $.ajax({
                    url: basePath + 'fw4a_crud.php',
                    type: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    dataType: 'json',
                    success: function(res) {
                        if (res.success) {
                            $('#addModal').modal('hide');
                            showToast(res.message, 'success');
                            loadData(currentPage);
                            loadFilters();
                            loadStats();
                            loadMapData();
                            document.getElementById('addForm').reset();
                        } else {
                            $('#addAlert').html('<div class="alert alert-danger">' + escHtml(res.error) + '</div>').show();
                        }
                    },
                    error: function() {
                        $('#addAlert').html('<div class="alert alert-danger">Network error. Please try again.</div>').show();
                    },
                    complete: function() {
                        btn.disabled = false;
                        btn.value = 'Add Item';
                    }
                });
            });

            // ========== EDIT ==========
            $(document).on('click', '.editBtn', function() {
                var id = $(this).attr('data-id');
                $('#editAlert').hide();
                $.getJSON(basePath + 'fw4a_get_item.php?action=item&id=' + id, function(item) {
                    $('#edit_hidden_id').val(item.id);
                    $('#edit_item_no').val(item.item_no || '');
                    $('#edit_locality').val(item.locality);
                    $('#edit_barangay').val(item.barangay);
                    $('#edit_district').val(item.district);
                    $('#edit_transport_location').val(item.transport_location);
                    $('#edit_transport_type').val(item.transport_type);

                    $('#edit_site_locations').val(item.site_locations);
                    $('#edit_transfer_new_locations').val(item.transfer_new_locations);
                    $('#edit_site_code').val(item.site_code);
                    $('#edit_nationwide_id').val(item.nationwide_id);
                    $('#edit_site_type').val(item.site_type);
                    $('#edit_date_of_activation').val(item.date_of_activation || '');
                    $('#edit_current_date_of_acceptance').val(item.current_date_of_acceptance || '');
                    $('#edit_latitude').val(item.latitude);
                    $('#edit_longitude').val(item.longitude);






                    $('#edit_procurement_initiative').val(item.procurement_initiative || '');
                    $('#edit_installation_type').val(item.installation_type || '');
                    $('#edit_uat').prop('checked', String(item.uat) === '1' || item.uat === 1 || item.uat === true);
                    $('#edit_conforme').prop('checked', String(item.conforme) === '1' || item.conforme === 1 || item.conforme === true);
                    $('#edit_strategy').val(item.strategy);
                    $('#edit_status').val(item.status_name || '');
                    $('#edit_link_type').val(item.link_type);

                    $('#edit_site_coordinator_name').val(item.site_coordinator_name);
                    
                    $('#edit_remarks').val(item.remarks);
                    $('#edit_source_sheet').val(item.source_sheet || '');
                    $('#editModal').modal('show');
                }).fail(function() {
                    showToast('Failed to load item data.', 'danger');
                });
            });

            $('#editForm').on('submit', function(e) {
                e.preventDefault();
                var btn = document.getElementById('editSubmitBtn');
                btn.disabled = true;
                btn.value = 'Saving...';
                $.ajax({
                    url: basePath + 'fw4a_crud.php',
                    type: 'POST',
                    data: $(this).serialize() + '&action=edit&csrf_token=' + encodeURIComponent(csrfToken),
                    dataType: 'json',
                    success: function(res) {
                        if (res.success) {
                            $('#editModal').modal('hide');
                            showToast(res.message, 'success');
                            loadData(currentPage);
                            loadFilters();
                            loadStats();
                            loadMapData();
                        } else {
                            $('#editAlert').html('<div class="alert alert-danger">' + escHtml(res.error) + '</div>').show();
                        }
                    },
                    error: function() {
                        $('#editAlert').html('<div class="alert alert-danger">Network error. Please try again.</div>').show();
                    },
                    complete: function() {
                        btn.disabled = false;
                        btn.value = 'Save';
                    }
                });
            });

            // ========== VIEW FILES ==========
            $(document).on('click', '.viewBtn', function() {
                var id = $(this).attr('data-id');
                document.getElementById('view_hidden_id').value = id;
                loadPhotos(id);
                $('#viewModal').modal('show');
            });

            function loadPhotos(inventoryId) {
                var grid = document.getElementById('photoGrid');
                grid.innerHTML = '<div class="col-md-12 text-center"><i class="fa fa-spinner fa-spin"></i> Loading files...</div>';

                $.getJSON(basePath + 'fw4a_get_item.php?action=photos&id=' + inventoryId, function(photos) {
                    if (!photos || photos.length === 0) {
                        grid.innerHTML = '<div class="col-md-12 text-center text-muted">No files found.</div>';
                        return;
                    }
                    var html = '';
                    photos.forEach(function(photo) {
                        var ext = photo.type.toLowerCase();
                        var preview = '';
                        if (['jpg', 'jpeg', 'png', 'gif'].indexOf(ext) >= 0) {
                            preview = '<img src="' + photo.filepath + '" alt="" class="file-thumbnail" style="cursor:pointer;" />';
                        } else if (ext === 'pdf') {
                            preview = '<div class="file-thumbnail-pdf"><embed src="' + photo.filepath + '" type="application/pdf" width="100%" height="100%" /></div>';
                        } else if (['docx', 'xlsx', 'pptx'].indexOf(ext) >= 0) {
                            preview = '<div class="file-thumbnail-office"><i class="fas fa-file-word"></i></div>';
                        } else {
                            preview = '<div class="file-thumbnail">File type not previewable</div>';
                        }
                        var nameClean = photo.filename.replace(/\d+/g, '');
                        html += '<div class="col-md-4">' +
                            '<input type="checkbox" class="photoChk" value="' + photo.id + '" />' +
                            '<div class="file-item">' + preview +
                            '<div class="file-info"><span class="filename">' + escHtml(nameClean) + '</span>' +
                            '<a href="' + photo.filepath + '" download class="download-btn" title="Download"><i class="fas fa-download"></i></a>' +
                            '</div></div></div>';
                    });
                    grid.innerHTML = html;
                }).fail(function() {
                    grid.innerHTML = '<div class="col-md-12 text-center text-danger">Failed to load files.</div>';
                });
            }

            $('#viewSelectAll').on('change', function() {
                var c = this.checked;
                document.querySelectorAll('.photoChk').forEach(function(cb) {
                    cb.checked = c;
                });
            });

            $('#addPhotoBtn').on('click', function() {
                var inventoryId = document.getElementById('view_hidden_id').value;
                var fileInput = document.getElementById('photoFileInput');
                if (!fileInput.files || fileInput.files.length === 0) {
                    showToast('Please select files to upload.', 'warning');
                    return;
                }
                var fd = new FormData();
                fd.append('action', 'add_photo');
                fd.append('hidden_id', inventoryId);
                fd.append('csrf_token', csrfToken);
                for (var i = 0; i < fileInput.files.length; i++) {
                    fd.append('photos[]', fileInput.files[i]);
                }
                $.ajax({
                    url: basePath + 'fw4a_crud.php',
                    type: 'POST',
                    data: fd,
                    processData: false,
                    contentType: false,
                    dataType: 'json',
                    success: function(res) {
                        if (res.success) {
                            showToast(res.message, 'success');
                            loadPhotos(inventoryId);
                            fileInput.value = '';
                        } else {
                            showToast(res.error || 'Upload failed.', 'danger');
                        }
                    },
                    error: function() {
                        showToast('Network error.', 'danger');
                    }
                });
            });

            $('#removePhotoBtn').on('click', function() {
                var ids = [];
                document.querySelectorAll('.photoChk:checked').forEach(function(cb) {
                    ids.push(cb.value);
                });
                if (ids.length === 0) {
                    showToast('No files selected.', 'warning');
                    return;
                }
                if (!confirm('Remove selected files?')) return;

                var fd = new FormData();
                fd.append('action', 'remove_photo');
                fd.append('csrf_token', csrfToken);
                ids.forEach(function(id) {
                    fd.append('photo_ids[]', id);
                });

                $.ajax({
                    url: basePath + 'fw4a_crud.php',
                    type: 'POST',
                    data: fd,
                    processData: false,
                    contentType: false,
                    dataType: 'json',
                    success: function(res) {
                        showToast(res.message, 'success');
                        loadPhotos(document.getElementById('view_hidden_id').value);
                    },
                    error: function() {
                        showToast('Network error.', 'danger');
                    }
                });
            });

            // ========== DELETE ==========
            $('#deleteSelectedBtn').on('click', function() {
                var count = Object.keys(selectedIds).length;
                if (count === 0) {
                    showToast('No items selected.', 'warning');
                    return;
                }
                document.getElementById('deleteConfirmText').textContent =
                    'Are you sure you want to delete ' + count + ' selected item(s)?';
                $('#deleteModal').modal('show');
            });

            $('#confirmDeleteBtn').on('click', function() {
                var btn = $(this);
                if (btn.hasClass('disabled')) return;
                btn.addClass('disabled').prop('disabled', true).text('Deleting...');

                var ids = Object.keys(selectedIds);
                var fd = new FormData();
                fd.append('action', 'delete');
                fd.append('csrf_token', csrfToken);
                ids.forEach(function(id) {
                    fd.append('ids[]', id);
                });

                $.ajax({
                    url: basePath + 'fw4a_crud.php',
                    type: 'POST',
                    data: fd,
                    processData: false,
                    contentType: false,
                    dataType: 'json',
                    success: function(res) {
                        $('#deleteModal').modal('hide');
                        btn.removeClass('disabled').prop('disabled', false).text('OK');
                        showToast(res.message, 'success');
                        clearSelection();
                        loadData(currentPage);
                        loadFilters();
                        loadStats();
                        loadMapData();
                    },
                    error: function(xhr, status, err) {
                        console.error('[Delete Error]', status, err, xhr.responseText);
                        btn.removeClass('disabled').prop('disabled', false).text('OK');
                        showToast('Network error.', 'danger');
                    }
                });
            });

            // ========== IMPORT ==========
            $('#importBtn').on('click', function() {
                document.getElementById('importFile').click();
            });
            $('#importFile').on('change', function() {
                var formData = new FormData();
                formData.append('file', this.files[0]);

                fetch('import.php', {
                    method: 'POST',
                    body: formData
                }).then(function(response) {
                    return response.text().then(function(text) {
                        try {
                            return JSON.parse(text);
                        } catch (e) {
                            console.error('Import raw response:', text);
                            throw e;
                        }
                    });
                }).then(data => {
                    if (data.success) {
                        var msg = data.inserted + ' row(s) inserted';
                        if (data.skipped > 0) {
                            msg += ', ' + data.skipped + ' skipped';
                        }
                        console.log('[Import Result]', msg, data);
                        showToast(msg, 'success');
                        clearSelection();
                        refreshStatusDates().always(function() {
                            loadData(currentPage);
                            loadFilters();
                            loadStats();
                            loadMapData();
                        });
                    } else {
                        showToast(data.error || 'Import failed.', 'danger');
                    }
                }).catch(() => showToast('Import error.', 'danger'));
            });

            // ========== EXPORT ==========
            $('#exportXlsxBtn').on('click', function() {
                var f = getFilters();
                var url = 'export.php?locality=' + encodeURIComponent(f.locality) +
                    '&barangay=' + encodeURIComponent(f.barangay) +
                    '&type=' + encodeURIComponent(f.type) +
                    '&strategy=' + encodeURIComponent(f.strategy) +
                    '&format=xlsx';
                window.location.href = url;
            });

            // ========== DATE/TIME ==========
            function updateDateTime() {
                var now = new Date();
                document.getElementById('dateTime').innerText = now.toLocaleString('en-US', {
                    year: 'numeric',
                    month: 'long',
                    day: 'numeric',
                    hour: '2-digit',
                    minute: '2-digit',
                    second: '2-digit',
                    hour12: true
                });
            }
            setInterval(updateDateTime, 1000);
            updateDateTime();

            // ========== MAP ==========
            var fw4aMap = null;
            var mapMarkersLayer = null;
            var mapHeatLayer = null;
            var mapMode = 'markers';
            var mapLegend = null;
            var currentMapPoints = [];
            var currentFilteredIds = null;
            var searchHighlightMarker = null;
            var searchDebounceTimer = null;
            var activeStatusFilter = 'All';

            var statusColors = <?php echo json_encode($statusList); ?>;
            var defaultStatusDate = <?php echo json_encode(FW4A_PLACEHOLDER_STATUS_DATE); ?>;
            var statusDates = <?php echo json_encode($statusDates); ?>;
            var statusDateLabels = <?php echo json_encode($statusDateLabels); ?>;
            // Keep the header/empty state on the same default column if the server
            // ever returns no dates.
            if (!Array.isArray(statusDates) || statusDates.length === 0) statusDates = [defaultStatusDate];
            if (!statusDateLabels[defaultStatusDate]) statusDateLabels[defaultStatusDate] = defaultStatusDate;

            function getStatusColor(status) {
                return statusColors[status] || '#999999';
            }

            function initMap() {
                fw4aMap = L.map('fw4aMap', {
                    center: [12.8797, 121.7740],
                    zoom: 7,
                    scrollWheelZoom: true
                });

                L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
                    maxZoom: 19
                }).addTo(fw4aMap);

                mapMarkersLayer = L.layerGroup();
                mapHeatLayer = L.heatLayer([], {
                    radius: 25,
                    blur: 15,
                    maxZoom: 17,
                    gradient: {
                        0.2: 'blue',
                        0.4: 'cyan',
                        0.6: 'lime',
                        0.8: 'yellow',
                        1.0: 'red'
                    }
                });

                new SearchControl().addTo(fw4aMap);
                new StatusFilterControl().addTo(fw4aMap);
                addMapLegend();
                loadMapData();
            }

            function addMapLegend() {
                if (mapLegend) fw4aMap.removeControl(mapLegend);
                var html = '<div class="map-legend"><b>Status Legend</b><br>';
                for (var status in statusColors) {
                    html += '<span style="display:inline-block;width:12px;height:12px;border-radius:50%;background:' + statusColors[status] + ';margin-right:5px;vertical-align:middle;"></span>' + status + '<br>';
                }
                html += '</div>';
                mapLegend = L.control({
                    position: 'bottomleft'
                });
                mapLegend.onAdd = function() {
                    var div = L.DomUtil.create('div');
                    div.innerHTML = html;
                    return div;
                };
                mapLegend.addTo(fw4aMap);
            }

            // ========== MAP SEARCH ==========
            var SearchControl = L.Control.extend({
                options: { position: 'topright' },
                onAdd: function(map) {
                    var container = L.DomUtil.create('div', 'leaflet-bar leaflet-control fw4a-search-control');
                    container.innerHTML =
                        '<div class="fw4a-search-wrapper">' +
                            '<input type="text" id="mapSearchInput" class="fw4a-search-input" placeholder="Search places or records..." autocomplete="off" />' +
                            '<div id="mapSearchResults" class="fw4a-search-results" style="display:none;"></div>' +
                        '</div>';
                    L.DomEvent.disableClickPropagation(container);
                    L.DomEvent.disableScrollPropagation(container);

                    var input = container.querySelector('#mapSearchInput');
                    var results = container.querySelector('#mapSearchResults');

                    input.addEventListener('input', function() {
                        var query = this.value.trim();
                        clearTimeout(searchDebounceTimer);
                        if (query.length < 2) {
                            results.style.display = 'none';
                            results.innerHTML = '';
                            return;
                        }
                        searchDebounceTimer = setTimeout(function() {
                            performSearch(query, results);
                        }, 350);
                    });

                    input.addEventListener('keydown', function(e) {
                        if (e.key === 'Escape') {
                            results.style.display = 'none';
                            results.innerHTML = '';
                            input.blur();
                        }
                    });

                    input.addEventListener('focus', function() {
                        if (results.children.length > 0 && results.innerHTML.trim() !== '') {
                            results.style.display = 'block';
                        }
                    });

                    document.addEventListener('click', function(e) {
                        if (!container.contains(e.target)) {
                            results.style.display = 'none';
                        }
                    });

                    return container;
                }
            });

            function performSearch(query, resultsEl) {
                resultsEl.innerHTML = '<div class="fw4a-search-item fw4a-search-loading"><i class="fa fa-spinner fa-spin"></i> Searching...</div>';
                resultsEl.style.display = 'block';

                var localResults = searchLocalRecords(query);
                var nominatimUrl = 'https://nominatim.openstreetmap.org/search?q=' + encodeURIComponent(query) +
                    '&format=json&limit=5&addressdetails=1';

                var nominatimPromise = fetch(nominatimUrl, {
                    headers: { 'Accept': 'application/json' }
                }).then(function(r) { return r.json(); }).catch(function() { return []; });

                nominatimPromise.then(function(places) {
                    renderSearchResults(query, localResults, places || [], resultsEl);
                });
            }

            function searchLocalRecords(query) {
                var q = query.toLowerCase();
                var matches = [];
                for (var i = 0; i < currentMapPoints.length && matches.length < 10; i++) {
                    var p = currentMapPoints[i];
                    if (activeStatusFilter !== 'All' && p.status !== activeStatusFilter) continue;
                    if (currentFilteredIds && !currentFilteredIds[p.id]) continue;
                    var haystack = [
                        p.site_locations || '', p.locality || '', p.barangay || '',
                        p.site_code || '', p.nationwide_id || '', p.strategy || '', p.status || ''
                    ].join(' ').toLowerCase();
                    if (haystack.indexOf(q) !== -1) {
                        matches.push(p);
                    }
                }
                return matches;
            }

            function renderSearchResults(query, localResults, places, resultsEl) {
                var html = '';

                if (localResults.length > 0) {
                    html += '<div class="fw4a-search-section"><span class="fw4a-search-section-label"><i class="fa fa-database"></i> Our Records</span></div>';
                    localResults.forEach(function(p) {
                        var label = escHtml(p.site_locations || p.locality || 'Unnamed');
                        var sub = escHtml([p.barangay, p.locality].filter(Boolean).join(', '));
                        html += '<div class="fw4a-search-item fw4a-search-record" data-type="record" data-id="' + p.id + '">' +
                            '<span class="fw4a-search-icon"><i class="fa fa-map-marker"></i></span>' +
                            '<span class="fw4a-search-text"><span class="fw4a-search-name">' + label + '</span>' +
                            '<span class="fw4a-search-sub">' + sub + '</span></span></div>';
                    });
                }

                if (places.length > 0) {
                    html += '<div class="fw4a-search-section"><span class="fw4a-search-section-label"><i class="fa fa-globe"></i> Places</span></div>';
                    places.forEach(function(place) {
                        var name = place.display_name || 'Unknown place';
                        if (name.length > 70) name = name.substring(0, 70) + '...';
                        html += '<div class="fw4a-search-item fw4a-search-place" data-type="place" data-lat="' + place.lat + '" data-lng="' + place.lon + '">' +
                            '<span class="fw4a-search-icon"><i class="fa fa-globe"></i></span>' +
                            '<span class="fw4a-search-text"><span class="fw4a-search-name">' + escHtml(name) + '</span></span></div>';
                    });
                }

                if (html === '') {
                    html = '<div class="fw4a-search-item fw4a-search-empty">No results found</div>';
                }

                resultsEl.innerHTML = html;
                resultsEl.style.display = 'block';

                var items = resultsEl.querySelectorAll('.fw4a-search-item[data-type]');
                for (var i = 0; i < items.length; i++) {
                    items[i].addEventListener('click', function() {
                        var type = this.getAttribute('data-type');
                        if (type === 'record') {
                            selectSearchRecord(parseInt(this.getAttribute('data-id')));
                        } else if (type === 'place') {
                            selectSearchPlace(parseFloat(this.getAttribute('data-lat')), parseFloat(this.getAttribute('data-lng')));
                        }
                        resultsEl.style.display = 'none';
                        resultsEl.innerHTML = '';
                        document.getElementById('mapSearchInput').value = '';
                    });
                }
            }

            function selectSearchRecord(id) {
                var point = null;
                for (var i = 0; i < currentMapPoints.length; i++) {
                    if (currentMapPoints[i].id === id) { point = currentMapPoints[i]; break; }
                }
                if (!point) return;

                fw4aMap.flyTo([point.lat, point.lng], 16, { duration: 1.2 });

                if (mapMode === 'heatmap') {
                    fw4aMap.removeLayer(mapHeatLayer);
                    mapMarkersLayer.addTo(fw4aMap);
                    mapMode = 'markers';
                    $('#mapToggleView').html('<i class="fa fa-map-marker"></i> Locators');
                }

                setTimeout(function() {
                    var targetMarker = null;
                    mapMarkersLayer.eachLayer(function(layer) {
                        if (targetMarker) return;
                        var latlng = layer.getLatLng();
                        if (latlng && Math.abs(latlng.lat - point.lat) < 0.000001 && Math.abs(latlng.lng - point.lng) < 0.000001) {
                            targetMarker = layer;
                        }
                    });
                    if (targetMarker) {
                        targetMarker.openPopup();
                        addSearchHighlight(point.lat, point.lng);
                    }
                }, 1300);
            }

            function selectSearchPlace(lat, lng) {
                fw4aMap.flyTo([lat, lng], 15, { duration: 1.2 });
                setTimeout(function() { addSearchHighlight(lat, lng); }, 1300);
            }

            function addSearchHighlight(lat, lng) {
                removeSearchHighlight();
                searchHighlightMarker = L.circleMarker([lat, lng], {
                    radius: 18,
                    fillColor: 'transparent',
                    color: '#e74c3c',
                    weight: 4,
                    opacity: 1,
                    dashArray: '6, 4',
                    className: 'fw4a-search-highlight-ring'
                }).addTo(fw4aMap);

                setTimeout(function() { removeSearchHighlight(); }, 3500);
            }

            function removeSearchHighlight() {
                if (searchHighlightMarker) {
                    fw4aMap.removeLayer(searchHighlightMarker);
                    searchHighlightMarker = null;
                }
            }

            // ========== MAP STATUS FILTER ==========
            var StatusFilterControl = L.Control.extend({
                options: { position: 'topright' },
                onAdd: function(map) {
                    var container = L.DomUtil.create('div', 'leaflet-bar leaflet-control fw4a-filter-control');
                    var wrapper = L.DomUtil.create('div', 'fw4a-filter-wrapper', container);
                    var label = L.DomUtil.create('span', 'fw4a-filter-label', wrapper);
                    label.innerHTML = '<i class="fa fa-filter"></i>';
                    var select = L.DomUtil.create('select', 'fw4a-filter-select', wrapper);
                    select.id = 'mapStatusFilter';
                    L.DomEvent.disableClickPropagation(container);
                    L.DomEvent.disableScrollPropagation(container);

                    select.addEventListener('change', function() {
                        activeStatusFilter = this.value;
                        applyStatusFilter();
                    });

                    container._fw4aSelect = select;
                    return container;
                }
            });

            function buildStatusFilterOptions() {
                var select = document.getElementById('mapStatusFilter');
                if (!select) return;

                var html = '<option value="All">All Statuses</option>';
                for (var status in statusColors) {
                    html += '<option value="' + escHtml(status) + '">' + escHtml(status) + '</option>';
                }
                select.innerHTML = html;
                select.value = activeStatusFilter;
            }

            function getVisiblePoints() {
                var vis = [];
                currentMapPoints.forEach(function(p) {
                    if (activeStatusFilter !== 'All' && p.status !== activeStatusFilter) return;
                    if (currentFilteredIds && !currentFilteredIds[p.id]) return;
                    vis.push(p);
                });
                return vis;
            }

            function syncIdSetsEqual(a, b) {
                if (!a || !b || a === null || b === null) return false;
                var ak = Object.keys(a);
                var bk = Object.keys(b);
                if (ak.length !== bk.length) return false;
                for (var i = 0; i < ak.length; i++) {
                    if (!b[ak[i]]) return false;
                }
                return true;
            }

            function syncMapWithTable() {
                if (!fw4aMap) return;
                var f = getFilters();
                var params = 'get_ids=1' +
                    '&search=' + encodeURIComponent(f.search) +
                    '&strategy=' + encodeURIComponent(f.strategy) +
                    '&type=' + encodeURIComponent(f.type) +
                    '&locality=' + encodeURIComponent(f.locality) +
                    '&barangay=' + encodeURIComponent(f.barangay);

                $.ajax({
                    url: basePath + 'fw4a_data.php?' + params,
                    dataType: 'json',
                    cache: false,
                    success: function(res) {
                        var idSet = {};
                        (res.ids || []).forEach(function(id) {
                            idSet[id] = true;
                        });
                        if (syncIdSetsEqual(currentFilteredIds, idSet)) return;
                        currentFilteredIds = idSet;
                        applyStatusFilter();
                    },
                    error: function() {
                        console.error('Failed to sync map with table filters');
                    }
                });
            }

            function applyStatusFilter() {
                mapMarkersLayer.clearLayers();

                var filteredHeat = [];
                var filteredMarkers = [];
                getVisiblePoints().forEach(function(p) {
                    if (activeStatusFilter !== 'All' && p.status !== activeStatusFilter) return;

                    var statusColor = getStatusColor(p.status);
                    var marker = L.circleMarker([p.lat, p.lng], {
                        radius: 7,
                        fillColor: statusColor,
                        color: '#fff',
                        weight: 2,
                        opacity: 1,
                        fillOpacity: 0.9
                    });
                    marker._fw4aStatus = p.status;
                    marker._fw4aPointId = p.id;

                    var popupContent =
                        '<div style="font-size:13px; line-height:1.6;">' +
                        '<b style="color:darkblue; font-size:14px;">' + escHtml(p.site_locations || 'N/A') + '</b><br>' +
                        '<b>Locality:</b> ' + escHtml(p.locality) + '<br>' +
                        '<b>Barangay:</b> ' + escHtml(p.barangay) + '<br>' +
                        '<b>District:</b> ' + escHtml(p.district || 'N/A') + '<br>' +
                        '<b>Code:</b> ' + escHtml(p.site_code || 'N/A') + '<br>' +
                        '<b>Type:</b> ' + escHtml(p.site_type) + '<br>' +
                        '<b>Strategy:</b> ' + escHtml(p.strategy) + '<br>' +
                        '<b>Status:</b> <span style="color:' + statusColor + '; font-weight:bold;">' + escHtml(p.status) + '</span><br>' +
                        '<b>Coordinates:</b> ' + p.lat.toFixed(6) + ', ' + p.lng.toFixed(6) +
                        (p.remarks ? '<br><b>Remarks:</b> ' + escHtml(p.remarks) : '') +
                        '</div>';

                    marker.bindPopup(popupContent, { maxWidth: 300, className: 'fw4a-popup' });
                    mapMarkersLayer.addLayer(marker);
                    filteredMarkers.push(marker);
                    filteredHeat.push([p.lat, p.lng, 1]);
                });

                mapHeatLayer = L.heatLayer(filteredHeat, {
                    radius: 25, blur: 15, maxZoom: 17,
                    gradient: { 0.2: 'blue', 0.4: 'cyan', 0.6: 'lime', 0.8: 'yellow', 1.0: 'red' }
                });

                fw4aMap.removeLayer(mapMarkersLayer);
                fw4aMap.removeLayer(mapHeatLayer);

                if (mapMode === 'heatmap') {
                    mapHeatLayer.addTo(fw4aMap);
                } else {
                    mapMarkersLayer.addTo(fw4aMap);
                }
            }

            function fitMapToVisible() {
                var vis = getVisiblePoints();
                if (vis.length === 0) return;
                var group = new L.featureGroup(vis.map(function(p) {
                    return L.circleMarker([p.lat, p.lng], { radius: 7 });
                }));
                fw4aMap.fitBounds(group.getBounds().pad(0.1));
            }

            function loadMapData() {
                if (!fw4aMap) return;

                $.ajax({
                    url: basePath + 'fw4a_map_data.php',
                    dataType: 'json',
                    cache: false,
                    success: function(res) {
                        renderMapPoints(res.points || []);
                        syncMapWithTable();
                    },
                    error: function() {
                        console.error('Failed to load map data');
                    }
                });
            }

            function renderMapPoints(points) {
                currentMapPoints = points || [];
                currentFilteredIds = null;
                fw4aMap.removeLayer(mapMarkersLayer);
                fw4aMap.removeLayer(mapHeatLayer);
                mapMarkersLayer.clearLayers();

                buildStatusFilterOptions();
                applyStatusFilter();
                fitMapToVisible();

                setTimeout(function() {
                    fw4aMap.invalidateSize();
                }, 300);
            }

            $('#mapToggleView').on('click', function() {
                if (mapMode === 'heatmap') {
                    fw4aMap.removeLayer(mapHeatLayer);
                    mapMarkersLayer.addTo(fw4aMap);
                    mapMode = 'markers';
                    $(this).html('<i class="fa fa-map-marker"></i> Locators');
                } else {
                    fw4aMap.removeLayer(mapMarkersLayer);
                    mapHeatLayer.addTo(fw4aMap);
                    mapMode = 'heatmap';
                    $(this).html('<i class="fa fa-fire"></i> Heatmap');
                }
            });

            $('#mapCollapse').on('shown.bs.collapse', function() {
                if (fw4aMap) fw4aMap.invalidateSize();
            });
            $('#mapCollapse').on('hidden.bs.collapse', function() {
                if (fw4aMap) fw4aMap.invalidateSize();
            });

            // ========== DETAIL SIDE PANEL ==========
            function escVal(v) {
                if (v === null || v === undefined || v === '') return '<span class="text-muted">—</span>';
                return escHtml(String(v));
            }

            function boolBadge(v) {
                if (v === null || v === undefined || v === '') return '<span class="text-muted">—</span>';
                var s = String(v).toLowerCase();
                return (s === '1' || s === 'true' || s === 'yes') ?
                    '<span class="label label-success">✔ Yes</span>' :
                    '<span class="label label-danger">✘ No</span>';
            }

            function fileLink(v) {
                if (v === null || v === undefined || v === '') return '<span class="text-muted">—</span>';
                var url = String(v);
                if (url === '') return '<span class="text-muted">—</span>';
                if (/^https?:\/\//i.test(url) === false) { url = 'https://' + url; }
                return '<a href="' + url + '" target="_blank" rel="noopener"><i class="fa fa-external-link"></i> Open link</a>';
            }

            function field(label, value, full) {
                return '<div class="detail-item' + (full ? ' full' : '') + '"><label>' + label + '</label><div class="value">' + value + '</div></div>';
            }

            function card(title, fieldsHtml) {
                return '<div class="detail-card"><h5>' + title + '</h5><div class="detail-grid">' + fieldsHtml + '</div></div>';
            }

            function buildDetailHtml(item) {
                var statusHtml = escVal(item.status_name);
                if (item.status_name) {
                    var st = String(item.status_name).toLowerCase();
                    var labelMap = {
                        'active': 'success',
                        'inactive': 'default',
                        'ongoing': 'primary',
                        'assist': 'warning',
                        'terminated': 'danger',
                        'deactivated': 'default',
                        'ongoing acceptance': 'primary',
                        'for installation': 'warning',
                        'for transfer': 'warning'
                    };
                    var cl = labelMap[st] || 'default';
                    statusHtml = '<span class="label label-' + cl + '">' + escHtml(item.status_name) + '</span>';
                }

                var html = '';
                html += '<div class="detail-card detail-id-card">' +
                    '<div class="detail-id-title">' + escVal(item.site_code) + '</div>' +
                    '<div class="detail-id-sub">' + escVal(item.locality) + (item.barangay ? ' — ' + escHtml(item.barangay) : '') + '</div>' +
                    '</div>';

                html += card('Location', [
                    field('Locality', escVal(item.locality)),
                    field('Barangay', escVal(item.barangay)),
                    field('District', escVal(item.district)),
                    field('Transport Location', escVal(item.transport_location)),
                    field('Transport Type', escVal(item.transport_type)),
                    field('Site Locations', escVal(item.site_locations)),
                    field('Transfer/New Locations', escVal(item.transfer_new_locations)),
                    field('Latitude', escVal(item.latitude)),
                    field('Longitude', escVal(item.longitude)),
                    field('Remarks', escVal(item.remarks), true)
                ].join(''));

                html += card('Site Information', [
                    field('Item No.', escVal(item.item_no)),
                    field('Site Code', escVal(item.site_code)),
                    field('Nationwide ID', escVal(item.nationwide_id)),
                    field('Site Type', escVal(item.site_type)),
                    field('Date of Activation', escVal(item.date_of_activation)),
                    field('Date of Acceptance', escVal(item.current_date_of_acceptance)),
                    field('Strategy', escVal(item.strategy)),
                    field('Status', statusHtml),
                    field('Link Type', escVal(item.link_type))
                ].join(''));

                html += card('Procurement / Installation', [
                    field('Procurement Initiative', escVal(item.procurement_initiative)),
                    field('Installation Type', escVal(item.installation_type)),
                    field('UAT', boolBadge(item.uat)),
                    field('Conforme', boolBadge(item.conforme))
                ].join(''));

                html += card('Files', [

                ].join(''));

                html += card('Site Coordinator', [
                    field('Name (Site Coordinators)', escVal(item.site_coordinator_name)),

                ].join(''));

                    return html;
            }

            $(document).on('click', '.transportLink', function() {
                var id = $(this).attr('data-id');
                document.getElementById('siteDetailModalBody').innerHTML =
                    '<div class="text-center"><i class="fa fa-spinner fa-spin"></i> Loading...</div>';
                $('#siteDetailModal').modal('show');
                $.getJSON(basePath + 'fw4a_get_item.php?action=item&id=' + id, function(item) {
                    document.getElementById('siteDetailModalBody').innerHTML = buildDetailHtml(item);
                }).fail(function() {
                    document.getElementById('siteDetailModalBody').innerHTML =
                        '<div class="alert alert-danger">Failed to load item details.</div>';
                });
            });
            // ========== INIT ==========
            window.addEventListener('resize', applyStickyColumns);
            loadFilters();
            loadData(1);
            initMap();

        })();
    </script>

    <style>
        .info-box-icon {
            background-color: white;
            /* Change the background to white */
            box-shadow: inset 0 2px 5px rgba(0, 0, 0, 0.4);
            /* Add an inner shadow */
            border-radius: 5px;
            /* Optional: Adjust the border-radius if needed */
            padding: 10px;
            /* Optional: Add padding to make the icon fit better */
        }

        .chart-container {
            position: relative;
            width: 100%;
            height: 300px;
            /* Set a fixed height for the charts */
            margin-bottom: 20px;
        }

        .chart-container canvas {
            width: 100% !important;
            /* Ensure canvas takes up full width */
            height: 100% !important;
            /* Ensure canvas takes up full height */
        }

        .panel-body {
            padding: 15px;
            /* Add padding to the panel body */
        }

        .info-box-icon {
            display: flex;
            align-items: center;
            justify-content: center;
            height: 80px;
            /* Adjust height as needed */
            width: 80px;
            /* Adjust width as needed */
            font-size: 40px;
            /* Adjust icon size */
        }

        .info-box-number a {
            color: inherit;
            /* Inherit the color from parent element */
            text-decoration: none;
            /* Remove underline from links */
        }

        .info-box-number a:hover {
            text-decoration: underline;
            /* Add underline on hover for better UX */
        }

        .header-title {
            display: flex;
            align-items: center;
            /* Align items vertically */
        }

        .header-logo {
            height: 55px;
            /* Adjust the size as needed */
            width: auto;
            /* Maintain aspect ratio */
            margin-right: 10px;
            /* Space between logo and title */
        }

        .header-info {
            display: flex;
            flex-direction: column;
            /* Stack title and address vertically */
        }

        h3 {
            margin: 0;
            /* Remove default margin */
            font-weight: 600;
            /* Set to semi-bold */
        }

        .header-address {
            margin: 0;
            /* Remove default margin */
            font-size: 14px;
            /* Adjust font size as needed */
            color: #555;
        }

        /* File item container */
        .file-item {
            position: relative;
            text-align: center;
            margin-bottom: 15px;
            border: 1px solid #ddd;
            border-radius: 8px;
            padding: 15px;
            background-color: #f9f9f9;
            width: 100%;
            height: 250px;
            /* Fixed height for uniformity */
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            transition: all 0.3s ease;
            /* Smooth transition for hover effects */
        }

        /* Thumbnail styling (uniform for all file types) */
        .file-thumbnail,
        .file-thumbnail-pdf,
        .file-thumbnail-office {
            width: 150px;
            /* Fixed width */
            height: 150px;
            /* Fixed height */
            object-fit: cover;
            /* Ensures images and other content fill the area */
            margin-bottom: 15px;
            /* Uniform space between thumbnail and filename */
            transition: transform 0.3s ease;
            /* Smooth transition for hover effect */
        }

        /* Hover effect only on the file thumbnail */
        .file-thumbnail:hover,
        .file-thumbnail-pdf:hover,
        .file-thumbnail-office:hover {
            transform: scale(1.05);
            /* Slight zoom on hover for thumbnails */
        }

        /* For PDFs - embed PDF into the same size container */
        .file-thumbnail-pdf {
            background-color: #f4f4f4;
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 40px;
            color: #444;
        }

        /* For Office files like Word, Excel, PowerPoint */
        .file-thumbnail-office {
            background-color: #e6e6e6;
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 40px;
            color: #444;
        }

        /* Filename styling */
        .filename {
            font-size: 12px;
            /* Smaller font size for filename */
            color: #333;
            display: inline-block;
            overflow: hidden;
            text-overflow: ellipsis;
            /* Truncate long filenames */
            white-space: nowrap;
            max-width: 100px;
            /* Limit the width for better alignment */
            text-align: center;
            /* Center-align the filename text */
            margin-bottom: 5px;
            /* Consistent space between filename and download icon */
        }

        /* Container for the filename and download button */
        .file-info {
            display: flex;
            align-items: center;
            /* Align text and icon vertically */
            justify-content: center;
            margin-top: 0;
            /* Remove any additional top margin */
        }

        /* Download icon styling */
        .download-btn {
            font-size: 12px;
            /* Smaller size for the download icon */
            color: #007bff;
            text-decoration: none;
            padding: 0 5px;
            vertical-align: middle;
            /* Align it with the text */
        }

        .download-btn i {
            font-size: 14px;
            /* Matching the icon size with filename size */
            vertical-align: middle;
            /* Align it with the text */
        }

        /* Checkbox styling */
        .file-item input[type="checkbox"] {
            position: absolute;
            top: 10px;
            left: 10px;
            z-index: 10;
        }

        .header-title {
            display: flex;
            align-items: center;
            /* Align items vertically */
            justify-content: space-between;
            /* Space between logo/title and date/time */
        }

        .header-date-time {
            font-size: 16px;
            /* Adjust font size as needed */
            color: #555;
            /* Optional: Change color for better visibility */
            margin-left: auto;
            /* Push the date/time to the right */
        }

        /* Other styles remain unchanged */

        /* ========== TABLE STYLES ========== */
        #table {
            border-collapse: collapse;
            border: 1px solid #ddd;
            width: 100%;
        }

        #table thead tr:first-child th,
        #table thead tr:nth-child(2) th {
            background-color: #3c8dbc;
            color: #ffffff;
            border: 1px solid #32739e;
            text-align: center;
            font-weight: 600;
            padding: 8px;
        }

        #table tbody td {
            border: 1px solid #ddd;
            padding: 8px;
            white-space: nowrap;
        }

        #tableBody tr {
            background-color: #ffffff !important;
        }

        #tableBody tr:hover {
            background-color: #e8f4fd !important;
            cursor: default;
            transition: background-color 0.15s ease;
        }

        /* ========== MAP STYLES ========== */
        #fw4aMap {
            z-index: 1;
        }

        .leaflet-popup-content-wrapper {
            border-radius: 8px;
            font-size: 13px;
            box-shadow: 0 3px 14px rgba(0, 0, 0, 0.3);
        }

        .leaflet-popup-content {
            margin: 10px 15px;
            line-height: 1.5;
        }

        .leaflet-popup-content b {
            color: darkblue;
        }

        .fw4a-popup .leaflet-popup-content {
            max-height: 300px;
            overflow-y: auto;
        }

        .map-legend {
            background: white;
            padding: 10px 14px;
            border-radius: 5px;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.3);
            font-size: 12px;
            line-height: 1.9;
            font-family: Arial, sans-serif;
        }

        .map-legend b {
            font-size: 13px;
            margin-bottom: 2px;
            display: block;
        }

        .panel-heading:hover {
            background-color: #f5f5f5;
        }

        #mapToggleView {
            margin-right: 10px;
        }

        /* ========== MAP SEARCH STYLES ========== */
        .fw4a-search-control {
            background: none !important;
            border: none !important;
            box-shadow: none !important;
            margin-top: 10px !important;
            position: relative;
            z-index: 1100;
        }

        .fw4a-search-wrapper {
            position: relative;
            width: 320px;
        }

        .fw4a-search-input {
            width: 100%;
            padding: 8px 12px 8px 32px;
            border: 2px solid #fff;
            border-radius: 4px;
            font-size: 13px;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.3);
            outline: none;
            background: #fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='14' viewBox='0 0 24 24' fill='%23999'%3E%3Cpath d='M15.5 14h-.79l-.28-.27A6.471 6.471 0 0 0 16 9.5 6.5 6.5 0 1 0 9.5 16c1.61 0 3.09-.59 4.23-1.57l.27.28v.79l5 4.99L20.49 19l-4.99-5zm-6 0C7.01 14 5 11.99 5 9.5S7.01 5 9.5 5 14 7.01 14 9.5 11.99 14 9.5 14z'/%3E%3C/svg%3E") 10px center no-repeat;
            transition: box-shadow 0.2s;
        }

        .fw4a-search-input:focus {
            border-color: #3c8dbc;
            box-shadow: 0 2px 8px rgba(60, 141, 188, 0.4);
        }

        .fw4a-search-results {
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            margin-top: 4px;
            background: #fff;
            border-radius: 4px;
            box-shadow: 0 4px 14px rgba(0, 0, 0, 0.25);
            max-height: 360px;
            overflow-y: auto;
            z-index: 10001;
            font-size: 13px;
        }

        .fw4a-search-section {
            padding: 6px 12px 2px;
            border-bottom: 1px solid #eee;
        }

        .fw4a-search-section-label {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #888;
        }

        .fw4a-search-item {
            display: flex;
            align-items: flex-start;
            padding: 8px 12px;
            cursor: pointer;
            transition: background-color 0.1s;
            gap: 10px;
        }

        .fw4a-search-item:hover {
            background-color: #f0f7ff;
        }

        .fw4a-search-item.fw4a-search-record .fw4a-search-icon {
            color: #3c8dbc;
        }

        .fw4a-search-item.fw4a-search-place .fw4a-search-icon {
            color: #27ae60;
        }

        .fw4a-search-icon {
            flex-shrink: 0;
            width: 18px;
            text-align: center;
            padding-top: 2px;
            font-size: 14px;
        }

        .fw4a-search-text {
            flex: 1;
            min-width: 0;
        }

        .fw4a-search-name {
            display: block;
            font-size: 13px;
            color: #333;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .fw4a-search-sub {
            display: block;
            font-size: 11px;
            color: #999;
            margin-top: 1px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .fw4a-search-empty, .fw4a-search-loading {
            color: #999;
            text-align: center;
            cursor: default;
            padding: 12px !important;
        }

        .fw4a-search-loading:hover {
            background-color: transparent !important;
        }

        @keyframes fw4a-highlight-pulse {
            0%   { stroke-opacity: 1; stroke-width: 4; }
            50%  { stroke-opacity: 0.4; stroke-width: 8; }
            100% { stroke-opacity: 1; stroke-width: 4; }
        }

        .fw4a-search-highlight-ring {
            animation: fw4a-highlight-pulse 1.2s ease-in-out infinite;
        }

        /* ========== MAP STATUS FILTER STYLES ========== */
        .fw4a-filter-control {
            background: none !important;
            border: none !important;
            box-shadow: none !important;
            margin-top: 10px !important;
        }

        .fw4a-filter-wrapper {
            display: flex;
            align-items: center;
            background: #fff;
            border-radius: 4px;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.3);
            padding: 0;
            overflow: hidden;
        }

        .fw4a-filter-label {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 6px 8px;
            background: #f4f4f4;
            color: #555;
            font-size: 13px;
            border-right: 1px solid #ddd;
        }

        .fw4a-filter-select {
            border: none;
            outline: none;
            padding: 6px 10px;
            font-size: 13px;
            font-family: Arial, sans-serif;
            background: #fff;
            color: #333;
            cursor: pointer;
            min-width: 140px;
            -webkit-appearance: none;
            -moz-appearance: none;
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='10' height='6' viewBox='0 0 10 6'%3E%3Cpath fill='%23555' d='M0 0l5 6 5-6z'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 8px center;
            padding-right: 24px;
        }

        .fw4a-filter-select:focus {
            box-shadow: inset 0 0 0 2px #3c8dbc;
        }

        .detail-card {
            background: #fdfefe;
            border: 1px solid #dfe4e8;
            border-radius: 6px;
            padding: 12px 14px;
            margin-bottom: 12px;
        }
        .detail-card h5 {
            margin: 0 0 10px 0;
            font-weight: 700;
            color: #3c8dbc;
            border-bottom: 1px solid #e5eaee;
            padding-bottom: 6px;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        .detail-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 8px 16px;
        }
        .detail-grid .full {
            grid-column: 1 / -1;
        }
        .detail-item label {
            font-size: 10.5px;
            color: #8a8f95;
            display: block;
            margin: 0;
            text-transform: uppercase;
            letter-spacing: 0.02em;
        }
        .detail-item .value {
            font-size: 13px;
            color: #333;
            word-break: break-word;
            margin-top: 1px;
        }
        .detail-item .value a {
            color: #3c8dbc;
        }
        .detail-id-card {
            background: linear-gradient(135deg, #3c8dbc, #357ca5);
            border: none;
        }
        .detail-id-title {
            font-size: 20px;
            font-weight: bold;
            color: #fff;
        }
        .detail-id-sub {
            font-size: 13px;
            color: rgba(255, 255, 255, 0.9);
            margin-top: 2px;
            word-break: break-word;
        }
        .box-body.table-responsive {
            padding-left: 0;
            margin-left: 0;
        }
        #table {
            width: max-content;
            min-width: 100%;
            margin-bottom: 0;
            margin-left: 0;
            padding-left: 0;
        }
        #table th,
        #table td {
            white-space: nowrap;
            vertical-align: middle;
        }
        #table td .fw4a-cell-text,
        #table td .transportLink .transport-text {
            display: inline-block;
            max-width: 180px;
            white-space: normal;
            word-break: break-word;
            vertical-align: middle;
        }
        #table thead tr:first-child th.fw4a-sticky,
        #table tbody td.fw4a-sticky {
            position: sticky;
            z-index: 2;
            background-color: #ffffff;
            box-shadow: 1px 0 0 #ddd;
        }
        #table thead tr:first-child th.fw4a-sticky {
            z-index: 4;
            background-color: #3c8dbc;
        }
        #table thead tr:first-child th.fw4a-sticky-last,
        #table tbody td.fw4a-sticky-last {
            box-shadow: 3px 0 0 #3c8dbc;
        }
        #tableBody tr:hover td.fw4a-sticky {
            background-color: #e8f4fd !important;
        }
        .grp-row th,
        .grp-sub th {
            text-align: center;
            vertical-align: middle !important;
        }
        .grp-row th.grp {
            background-color: #eaf1f8;
            border-top: 2px solid #3c8dbc;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: #234a6b;
            font-weight: 700;
            white-space: nowrap;
        }
        .grp-sub th {
            background-color: #f7f9fc;
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
            border-top: 1px solid #ddd;
        }
        .grp-narrow {
            max-width: 200px;
        }
        .bool-badge {
            display: inline-block;
            padding: 2px 9px;
            border-radius: 10px;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
        }
        .bool-yes {
            background-color: #d4efdf;
            color: #1e7e34;
        }
        .bool-no {
            background-color: #fdecea;
            color: #c62828;
        }
        .status-badge {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 10px;
            font-size: 11px;
            font-weight: 700;
            color: #fff !important;
        }
        #table td.status-cell {
            cursor: pointer;
        }
        #table select.status-edit-select {
            max-width: 150px;
            font-size: 11px;
            padding: 2px 4px;
        }
        .file-link {
            color: #3c8dbc;
            word-break: break-all;
            text-decoration: none;
        }
        .file-link:hover {
            text-decoration: underline;
        }
        .transportLink {
            color: #3c8dbc;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
        }
        .transportLink:hover {
            text-decoration: underline;
        }
        .transportLink {
            display: inline-flex;
            flex-direction: row;
            align-items: center;
            gap: 6px;
           
        }
        .transportLink {
            display: inline-flex;
            flex-direction: row;
            align-items: center;
            gap: 6px;
            text-decoration: none !important;
            color: #333333;
        }

        .transportLink:hover,
        .transportLink:focus,
        .transportLink:active,
        .transportLink:visited {
            text-decoration: none !important;
        }

        .transportLink .transport-icon {
            flex-shrink: 0;
            margin: 0;
            color: #2c6fbb;
        }

        .transportLink .transport-text {
            text-align: left;
            color: inherit;
            text-decoration: none !important;
        }

        .transportLink:hover .transport-text {
            text-decoration: none !important;
            color: #ff6600 !important;
        }

        .transportLink:hover .transport-icon {
            color: #ff6600 !important;
        }
            
    </style>
    </body>

</html>