<?php
session_start();
include 'db_connection.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: Login.php');
    exit();
}

$success = "";
$error = "";

// SEARCH AND FILTER
$search_instructor = isset($_GET['search_instructor']) ? trim($_GET['search_instructor']) : '';
$instructor_filter = isset($_GET['instructor_filter']) ? intval($_GET['instructor_filter']) : 0;
$program_filter = isset($_GET['program_filter']) ? intval($_GET['program_filter']) : 0;
$show_stats = isset($_GET['show_stats']) && $_GET['show_stats'] == '1' ? 1 : 0;

// Build search query
$where_conditions = [];
$params = [];
$types = '';

if ($search_instructor) {
    $where_conditions[] = "(i.name LIKE ? OR i.id = ?)";
    $params[] = "%$search_instructor%";
    $params[] = $search_instructor;
    $types .= 'si';
}

if ($instructor_filter > 0) {
    $where_conditions[] = "e.instructor_id = ?";
    $params[] = $instructor_filter;
    $types .= 'i';
}

if ($program_filter > 0) {
    $where_conditions[] = "i.dept_id = ?";
    $params[] = $program_filter;
    $types .= 'i';
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// PRE-COMPUTE TALLY FOR ALL INSTRUCTORS (STORED IN ARRAY)
$tally = [];
$instructor_tally_query = "
    SELECT 
        i.id, i.name, i.dept_id,
        COUNT(e.id) as total_evals,
        ROUND(AVG(e.rating), 1) as avg_rating,
        SUM(CASE WHEN e.rating = 5 THEN 1 ELSE 0 END) as rating_5,
        SUM(CASE WHEN e.rating = 4 THEN 1 ELSE 0 END) as rating_4,
        SUM(CASE WHEN e.rating = 3 THEN 1 ELSE 0 END) as rating_3,
        SUM(CASE WHEN e.rating = 2 THEN 1 ELSE 0 END) as rating_2,
        SUM(CASE WHEN e.rating = 1 THEN 1 ELSE 0 END) as rating_1
    FROM instructors i 
    LEFT JOIN evaluations e ON i.id = e.instructor_id 
";
if ($program_filter > 0) {
    $instructor_tally_query .= " WHERE i.dept_id = $program_filter";
}
$instructor_tally_query .= " GROUP BY i.id, i.name, i.dept_id ORDER BY i.name";
$tally_result = $conn->query($instructor_tally_query);
while ($tally_row = $tally_result->fetch_assoc()) {
    $tally[$tally_row['id']] = $tally_row;
}

// GET INSTRUCTORS FOR FILTER
$instructors_query = "SELECT id, name FROM instructors";
if ($program_filter > 0) {
    $instructors_query .= " WHERE dept_id = $program_filter";
}
$instructors_query .= " ORDER BY name LIMIT 50";
$instructors_result = $conn->query($instructors_query);
$instructors = [];
while ($inst = $instructors_result->fetch_assoc()) {
    $instructors[] = $inst;
}

// MAIN EVALUATIONS QUERY
$query = "
    SELECT e.*, u.username, i.name as instructor_name, i.dept_id 
    FROM evaluations e 
    LEFT JOIN users u ON e.student_id = u.id 
    LEFT JOIN instructors i ON e.instructor_id = i.id 
    $where_clause
    ORDER BY e.id DESC
    LIMIT 1000
";

if (!empty($params)) {
    $stmt = $conn->prepare($query);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
} else {
    $result = $conn->query($query);
}

$count = $result ? $result->num_rows : 0;
$depts = [1=>'BSIS', 2=>'BSHN', 3=>'SMBPO', 4=>'SE', 5=>'EMC'];

// DELETE EVALUATION
if (isset($_GET['delete'])) {
    $eval_id = intval($_GET['delete']);
    if ($conn->query("DELETE FROM evaluations WHERE id = $eval_id")) {
        $success = "✅ Evaluation deleted!";
        header("Refresh:0");
    } else {
        $error = "❌ Delete failed!";
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Evaluation Results</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        .stats-section { display: none; }
        .chart-container {
            position: relative; 
            height: 200px; 
            width: 200px; 
            margin: 0 auto;
        }
        .stat-card { min-height: 380px; }
        .tally-badge { font-size: 0.75em; }
        .instructor-link { 
            cursor: pointer; 
            text-decoration: none; 
            color: #0d6efd;
        }
        .instructor-link:hover { 
            text-decoration: underline; 
            color: #0a58ca;
        }
    </style>
</head>
<body class="bg-light">
    <nav class="navbar navbar-dark bg-dark">
        <div class="container">
            <span class="navbar-brand">Evaluations (<?php echo $count; ?>)</span>
            <div>
                <a href="adminInstructor.php" class="btn btn-sm btn-light me-2">Instructors</a>
                <a href="adminDashboard.php" class="btn btn-sm btn-light me-2">Students</a>
                <a href="logout.php" class="btn btn-sm btn-danger">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <!-- SUCCESS/ERROR MESSAGES -->
        <?php if($success): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <?php echo $success; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        <?php if($error): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <?php echo $error; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- SEARCH AND FILTER -->
        <div class="card mb-4 shadow">
            <div class="card-body">
                <form method="GET" class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label">🎓 Program</label>
                        <select name="program_filter" class="form-select" onchange="this.form.submit()">
                            <option value="0">All Programs</option>
                            <?php foreach($depts as $id => $name): ?>
                                <option value="<?php echo $id; ?>" <?php echo ($program_filter == $id) ? 'selected' : ''; ?>>
                                    <?php echo $name; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">🔍 Search Instructor</label>
                        <input type="text" name="search_instructor" class="form-control" 
                               value="<?php echo htmlspecialchars($search_instructor); ?>" 
                               placeholder="Instructor name or ID">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">👤 Instructor</label>
                        <select name="instructor_filter" class="form-select">
                            <option value="0">All</option>
                            <?php foreach($instructors as $inst): ?>
                                <option value="<?php echo $inst['id']; ?>" 
                                        <?php echo ($instructor_filter == $inst['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($inst['name']); ?>
                                    <?php if(isset($tally[$inst['id']])): ?>
                                        <span class="badge bg-success ms-1 tally-badge">
                                            (<?php echo $tally[$inst['id']]['avg_rating']; ?>/5 | <?php echo $tally[$inst['id']]['total_evals']; ?>)
                                        </span>
                                    <?php endif; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary w-100 me-2">Filter</button>
                        <?php if($search_instructor || $instructor_filter || $program_filter): ?>
                            <a href="?" class="btn btn-outline-secondary">Clear</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>

        <!-- INSTRUCTOR STATISTICS (SHOWN ONLY FOR SELECTED INSTRUCTOR) -->
        <?php if($instructor_filter > 0 && isset($tally[$instructor_filter])): ?>
        <?php $stat = $tally[$instructor_filter]; ?>
        <div class="card shadow mb-4">
            <div class="card-header bg-success text-white d-flex justify-content-between">
                <h5>📊 Statistics: <?php echo htmlspecialchars($stat['name']); ?></h5>
                <a href="?program_filter=<?php echo $program_filter; ?>&search_instructor=<?php echo urlencode($search_instructor); ?>&instructor_filter=<?php echo $instructor_filter; ?>" 
                   class="btn btn-sm btn-outline-light">Hide Stats</a>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-4 text-center mb-4">
                        <div class="chart-container">
                            <canvas id="instructor_chart"></canvas>
                        </div>
                    </div>
                    <div class="col-md-8">
                        <div class="row g-3 mb-4">
                            <div class="col-6"><span class="badge bg-success fs-5 w-100 mb-1">5⭐ <strong><?php echo $stat['rating_5']; ?></strong></span></div>
                            <div class="col-6"><span class="badge bg-warning fs-5 w-100 mb-1">4⭐ <strong><?php echo $stat['rating_4']; ?></strong></span></div>
                            <div class="col-6"><span class="badge bg-warning text-dark fs-5 w-100 mb-1">3⭐ <strong><?php echo $stat['rating_3']; ?></strong></span></div>
                            <div class="col-6"><span class="badge bg-danger fs-5 w-100 mb-1">2⭐ <strong><?php echo $stat['rating_2']; ?></strong></span></div>
                            <div class="col-6"><span class="badge bg-secondary fs-5 w-100 mb-1">1⭐ <strong><?php echo $stat['rating_1']; ?></strong></span></div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="card bg-primary text-white">
                                    <div class="card-body text-center">
                                        <div class="display-6"><?php echo $stat['avg_rating']; ?>/5</div>
                                        <div>Average Rating</div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="card bg-info text-white">
                                    <div class="card-body text-center">
                                        <div class="display-6"><?php echo $stat['total_evals']; ?></div>
                                        <div>Total Evaluations</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="mt-3 text-center">
                            <span class="badge bg-dark fs-6"><?php echo $depts[$stat['dept_id']] ?? 'N/A'; ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- EVALUATIONS TABLE -->
        <div class="card shadow">
            <div class="card-header bg-primary text-white d-flex justify-content-between">
                <h5>Submitted Evaluations</h5>
                <?php if($count > 0): ?>
                    <span class="badge bg-light text-dark"><?php echo $count; ?> shown</span>
                <?php endif; ?>
            </div>
            <div class="card-body p-0">
                <?php if($result && $count > 0): ?>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-dark">
                                <tr>
                                    <th>ID</th>
                                    <th>Date</th>
                                    <th>Student</th>
                                    <th>Instructor</th>
                                    <th>Rating</th>
                                    <th>Comment</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $result->data_seek(0); ?>
                                <?php while($row = $result->fetch_assoc()): ?>
                                    <?php 
                                    $date = $row['created_at'] ?? $row['date_evaluated'] ?? date('Y-m-d H:i:s');
                                    $rating = intval($row['rating']);
                                    $color = $rating >= 4 ? 'bg-success' : ($rating >= 3 ? 'bg-warning text-dark' : 'bg-danger');
                                    $dept_name = $depts[$row['dept_id']] ?? 'Unknown';
                                    $instructor_tally_short = $tally[$row['instructor_id']] ?? null;
                                    ?>
                                    <tr>
                                        <td><strong>#<?php echo $row['id']; ?></strong></td>
                                        <td><?php echo date('M j, Y H:i', strtotime($date)); ?></td>
                                        <td><?php echo $row['username'] ?: 'Student #' . $row['student_id']; ?></td>
                                        <td>
                                            <a href="?program_filter=<?php echo $program_filter; ?>&instructor_filter=<?php echo $row['instructor_id']; ?>&show_stats=1&search_instructor=<?php echo urlencode($search_instructor); ?>" 
                                               class="instructor-link">
                                                <?php echo $row['instructor_name'] ?: 'Instructor #' . $row['instructor_id']; ?>
                                            </a>
                                            <br><small class="text-muted"><?php echo $dept_name; ?></small>
                                            <?php if($instructor_tally_short): ?>
                                                <br><span class="badge bg-success tally-badge">
                                                    📊 <?php echo $instructor_tally_short['avg_rating']; ?>/5 (<?php echo $instructor_tally_short['total_evals']; ?>)
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="badge <?php echo $color; ?> px-3 py-2">
                                                <?php echo $rating; ?>/5 ⭐
                                            </span>
                                        </td>
                                        <td>
                                            <?php 
                                            $comment = $row['comment'] ?: 'No comment';
                                            echo strlen($comment) > 50 
                                                ? substr(htmlspecialchars($comment), 0, 50) . '...' 
                                                : htmlspecialchars($comment);
                                            ?>
                                        </td>
                                        <td>
                                            <a href="?delete=<?php echo $row['id']; ?>&program_filter=<?php echo $program_filter; ?>&search_instructor=<?php echo urlencode($search_instructor); ?>&instructor_filter=<?php echo $instructor_filter; ?>&show_stats=<?php echo $show_stats; ?>" 
                                               class="btn btn-danger btn-sm"
                                               onclick="return confirm('Delete evaluation #<?php echo $row['id']; ?>?')">
                                                🗑️
                                            </a>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="text-center py-5">
                        <i class="fas fa-star fa-3x text-muted mb-3"></i>
                        <h5 class="text-muted"><?php echo ($search_instructor || $instructor_filter || $program_filter) ? 'No evaluations found' : 'No evaluations'; ?></h5>
                        <p class="text-muted">Students rate from dashboard</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <?php if($instructor_filter > 0 && isset($tally[$instructor_filter])): ?>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const ctx = document.getElementById('instructor_chart').getContext('2d');
            new Chart(ctx, {
                type: 'doughnut',
                data: {
                    labels: ['5⭐', '4⭐', '3⭐', '2⭐', '1⭐'],
                    datasets: [{
                        data: [<?php echo $stat['rating_5']; ?>, <?php echo $stat['rating_4']; ?>, <?php echo $stat['rating_3']; ?>, <?php echo $stat['rating_2']; ?>, <?php echo $stat['rating_1']; ?>],
                        backgroundColor: ['#28a745', '#ffc107', '#fd7e14', '#dc3545', '#6c757d'],
                        borderWidth: 2,
                        borderColor: '#fff'
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { 
                        legend: { display: false } 
                    },
                    cutout: '50%'
                }
            });
        });
    </script>
    <?php endif; ?>
</body>
</html>