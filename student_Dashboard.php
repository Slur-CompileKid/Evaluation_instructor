<?php
session_start();
include 'db_connection.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: Login.php");
    exit();
}

$student_id = intval($_SESSION['user_id']);
$program_id = intval($_SESSION['program_id'] ?? $_SESSION['dept_id'] ?? 1);

// 🆕 FETCH FROM USERS TABLE (your table name)
$year_level = 1; // Default fallback
$username = $_SESSION['username'] ?? 'Student';

// Check if users table exists and has year_level column
$table_exists = $conn->query("SHOW TABLES LIKE 'users'")->num_rows > 0;
$column_exists = false;

if ($table_exists) {
    $col_check = $conn->query("SHOW COLUMNS FROM users LIKE 'year_level'");
    $column_exists = $col_check->num_rows > 0;
    
    //  AUTO-CREATE year_level column if missing
    if (!$column_exists) {
        $conn->query("ALTER TABLE users ADD COLUMN year_level INT DEFAULT 1 AFTER program_id");
        $column_exists = true;
    }
}

//  PRIORITY 1: Fetch from USERS table
if ($table_exists && $column_exists) {
    $stmt = $conn->prepare("SELECT year_level, username, program_id FROM users WHERE id = ? AND role = 'student'");
    if ($stmt) {
        $stmt->bind_param("i", $student_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($user = $result->fetch_assoc()) {
            $year_level = intval($user['year_level']);
            $username = $user['username'] ?: $username;
            // Update session for future use
            $_SESSION['year_level'] = $year_level;
            $_SESSION['username'] = $username;
        }
        $stmt->close();
    }
}

$success = "";
$error = "";

//  FIXED: Using date_evaluated (your column name)
if (isset($_POST['submit_eval'])) {
    $instructor_id = intval($_POST['instructor_id']);
    $rating = intval($_POST['rating']);
    $comment = trim($_POST['comment']);
    
    $stmt = $conn->prepare("INSERT INTO evaluations (student_id, instructor_id, rating, comment, date_evaluated) VALUES (?, ?, ?, ?, NOW())");
    if ($stmt === false) {
        $error = "❌ Database error: " . $conn->error;
    } else {
        $stmt->bind_param("iiis", $student_id, $instructor_id, $rating, $comment);
        if ($stmt->execute()) {
            $success = "✅ Evaluation submitted successfully!";
            //  NEW: Mark instructor as evaluated by this student
            $mark_stmt = $conn->prepare("UPDATE instructors SET evaluated_by_student = CONCAT(COALESCE(evaluated_by_student, ''), ?,',') WHERE id = ?");
            if ($mark_stmt) {
                $mark_stmt->bind_param("si", $student_id, $instructor_id);
                $mark_stmt->execute();
                $mark_stmt->close();
            }
        } else {
            $error = "❌ Submit failed: " . $stmt->error;
        }
        $stmt->close();
    }
}

// ✅ INSTRUCTOR LOOKUP using CORRECT year_level - EXCLUDE ALREADY EVALUATED
$instructors = null;
$instructor_count = 0;
$columns = ['program_id', 'dept_id'];
$found_column = false;

foreach ($columns as $col) {
    $check_col = $conn->query("SHOW COLUMNS FROM instructors LIKE '$col'");
    if ($check_col && $check_col->num_rows > 0) {
        //  FIXED: Exclude instructors already evaluated by this student
        $stmt = $conn->prepare("
            SELECT i.* FROM instructors i 
            LEFT JOIN evaluations e ON i.id = e.instructor_id AND e.student_id = ?
            WHERE i.$col = ? AND i.year_level = ? AND e.id IS NULL
        ");
        if ($stmt) {
            $stmt->bind_param("iii", $student_id, $program_id, $year_level);
            $stmt->execute();
            $instructors = $stmt->get_result();
            $instructor_count = $instructors ? $instructors->num_rows : 0;
            $found_column = true;
            $stmt->close();
            break;
        }
    }
}

// FALLBACK: Year level only - EXCLUDE ALREADY EVALUATED
if ($instructor_count == 0) {
    $stmt = $conn->prepare("
        SELECT i.* FROM instructors i 
        LEFT JOIN evaluations e ON i.id = e.instructor_id AND e.student_id = ?
        WHERE i.year_level = ? AND e.id IS NULL 
        ORDER BY i.name
    ");
    if ($stmt) {
        $stmt->bind_param("ii", $student_id, $year_level);
        $stmt->execute();
        $instructors = $stmt->get_result();
        $instructor_count = $instructors ? $instructors->num_rows : 0;
        $stmt->close();
    }
}

// Program name
$program_name = "Your Program";
$program_stmt = $conn->prepare("SELECT name FROM programs WHERE id = ?");
if ($program_stmt) {
    $program_stmt->bind_param("i", $program_id);
    $program_stmt->execute();
    $program_result = $program_stmt->get_result();
    if ($program_row = $program_result->fetch_assoc()) {
        $program_name = $program_row['name'];
    }
    $program_stmt->close();
}

//  FIXED: History query using date_evaluated
$student_evaluations = [];
$history_stmt = $conn->prepare("
    SELECT e.*, i.name as instructor_name 
    FROM evaluations e 
    JOIN instructors i ON e.instructor_id = i.id 
    WHERE e.student_id = ? 
    ORDER BY e.date_evaluated DESC 
    LIMIT 10
");
if ($history_stmt) {
    $history_stmt->bind_param("i", $student_id);
    $history_stmt->execute();
    $history_result = $history_stmt->get_result();
    while ($eval = $history_result->fetch_assoc()) {
        $student_evaluations[] = $eval;
    }
    $history_stmt->close();
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Student Dashboard - Year <?php echo $year_level; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        .star-rating { color: #ffc107; }
        .history-item { transition: all 0.3s ease; }
        .history-item:hover { transform: translateY(-2px); box-shadow: 0 8px 25px rgba(0,0,0,0.15); }
        .rating-badge { font-size: 0.85em; }
        .year-badge { 
            background: linear-gradient(45deg, #0d6efd, #6610f2);
            font-weight: bold;
        }
    </style>
</head>
<body class="bg-light">
    <!-- NAVBAR - SHOWS CORRECT YEAR LEVEL -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-lg">
        <div class="container">
            <div class="navbar-brand h4 mb-0">
                <i class="fas fa-user-graduate me-2"></i>
                Hi, <?php echo htmlspecialchars($username); ?>!
                <!-- <span class="badge year-badge ms-2 fs-6">
                    Year: <?php echo $year_level;  ?>
                </span> remove lang anay kay naw ay mantawon--> 
                <?php if (isset($_SESSION['year_level']) && $_SESSION['year_level'] != $year_level): ?>
                    <span class="badge bg-success ms-1">DB Updated!</span>
                <?php endif; ?>
            </div>
            <div class="navbar-nav">
                <a href="#history" class="nav-link btn btn-outline-light btn-sm me-2" data-bs-toggle="modal" data-bs-target="#historyModal">
                    <i class="fas fa-history me-1"></i><?php echo count($student_evaluations); ?> History
                </a>
                <a href="logout.php" class="btn btn-outline-light btn-sm">
                    <i class="fas fa-sign-out-alt me-1"></i>Logout
                </a>
            </div>
        </div>
    </nav>

    <div class="container my-5">
        <!-- SUCCESS ALERT -->
        <?php if($success): ?>
            <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
                <i class="fas fa-check-circle me-2"></i><?php echo $success; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        <?php if($error): ?>
            <div class="alert alert-warning alert-dismissible fade show shadow-sm" role="alert">
                <i class="fas fa-exclamation-triangle me-2"></i><?php echo $error; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- MAIN CARD -->
        <div class="row justify-content-center">
            <div class="col-lg-10">
                <div class="card shadow-lg border-0 mb-4">
                    <div class="card-header bg-gradient text-black p-4">
                        <h3 class="mb-1">
                            <i class="fas fa-star me-3 text-warning"></i>
                            Rate Your Instructors
                        </h3>
                        <small class="opacity-90">
                            <strong><?php echo htmlspecialchars($program_name); ?></strong> • 
                            <span class="badge year-badge px-2 py-1">Year <?php echo $year_level; ?></span>
                            <?php if($instructor_count > 0): ?>
                                <span class="badge bg-light text-dark ms-2"><?php echo $instructor_count; ?> instructor<?php echo $instructor_count > 1 ? 's' : ''; ?></span>
                            <?php endif; ?>
                            <?php if(count($student_evaluations) > 0): ?>
                                <span class="badge bg-success ms-2"><?php echo count($student_evaluations); ?> eval<?php echo count($student_evaluations) > 1 ? 's' : ''; ?></span>
                            <?php endif; ?>
                        </small>
                    </div>
                    
                    <div class="card-body p-5">
                        <?php if($instructor_count > 0): ?>
                            <form method="POST">
                                <div class="mb-4">
                                    <label class="form-label h6 fw-bold mb-3">
                                        👨‍🏫 Select Instructor (Year <?php echo $year_level; ?>)
                                    </label>
                                    <select name="instructor_id" class="form-select form-select-lg" required>
                                        <option value="">-- Choose instructor --</option>
                                        <?php 
                                        if($instructors && $instructors->num_rows > 0) {
                                            $instructors->data_seek(0);
                                            while($inst = $instructors->fetch_assoc()):
                                        ?>
                                            <option value="<?php echo $inst['id']; ?>">
                                                <?php echo htmlspecialchars($inst['name']); ?>
                                                <?php if(isset($inst['year_level'])): ?>
                                                    <small class="text-muted">(Y<?php echo $inst['year_level']; ?>)</small>
                                                <?php endif; ?>
                                            </option>
                                        <?php endwhile; } ?>
                                    </select>
                                </div>

                                <div class="mb-4">
                                    <label class="form-label h6 fw-bold mb-3">⭐ Rating</label>
                                    <select name="rating" class="form-select form-select-lg" required>
                                        <option value="">Select rating...</option>
                                        <option value="5">⭐⭐⭐⭐⭐ Excellent</option>
                                        <option value="4">⭐⭐⭐⭐ Good</option>
                                        <option value="3">⭐⭐⭐ Average</option>
                                        <option value="2">⭐⭐ Poor</option>
                                        <option value="1">⭐ Very Poor</option>
                                    </select>
                                </div>

                                <div class="mb-4">
                                    <label class="form-label h6 fw-bold mb-3">💬 Comments</label>
                                    <textarea name="comment" class="form-control" rows="4" placeholder="Your feedback..."></textarea>
                                </div>

                                <button type="submit" name="submit_eval" class="btn btn-primary btn-lg w-100 py-3 shadow-sm">
                                    <i class="fas fa-paper-plane me-2"></i>Submit Evaluation
                                </button>
                            </form>
                        <?php else: ?>
                            <div class="text-center py-5">
                                <i class="fas fa-users-slash fa-4x text-muted mb-4"></i>
                                <h4 class="text-muted">No instructors available</h4>
                                <div class="alert alert-info">
                                    <i class="fas fa-info-circle me-2"></i>
                                    You've evaluated all instructors for Year: <?php echo $year_level; ?> or no instructors assigned!
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- HISTORY MODAL -->
    <div class="modal fade" id="historyModal" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">Your History (Year <?php echo $year_level; ?>)</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-0">
                    <?php if(count($student_evaluations) > 0): ?>
                        <div class="list-group list-group-flush">
                            <?php foreach($student_evaluations as $eval): ?>
                                <div class="list-group-item history-item px-4 py-4">
                                    <div class="d-flex justify-content-between">
                                        <h6><?php echo htmlspecialchars($eval['instructor_name']); ?></h6>
                                        <span class="badge bg-warning">
                                            <i class="fas fa-star me-1 star-rating"></i><?php echo $eval['rating']; ?>/5
                                        </span>
                                    </div>
                                    <p class="text-muted small"><?php echo htmlspecialchars($eval['comment'] ?: 'No comment'); ?></p>
                                    <!--  FIXED: Using date_evaluated -->
                                    <small class="text-muted">
                                        <i class="fas fa-clock me-1"></i>
                                        <?php echo date('M j, Y g:i A', strtotime($eval['date_evaluated'])); ?>
                                    </small>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-5">
                            <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                            <h5 class="text-muted">No evaluations yet</h5>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>