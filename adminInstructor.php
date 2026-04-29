<?php
session_start();
include 'db_connection.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: Login.php');
    exit();
}

$success = "";
$error = "";

//  AUTO-CREATE year_level column if missing
$col_check = $conn->query("SHOW COLUMNS FROM instructors LIKE 'year_level'");
if ($col_check->num_rows == 0) {
    $conn->query("ALTER TABLE instructors ADD COLUMN year_level INT DEFAULT 1 AFTER dept_id");
    $success = "✅ Added year_level column automatically!";
}

// ADD INSTRUCTOR
if (isset($_POST['add_instructor'])) {
    $name = trim($_POST['name']);
    $dept_id = intval($_POST['dept_id']);
    $year_level = intval($_POST['year_level'] ?? 1); // Fallback to 1
    
    $stmt = $conn->prepare("INSERT INTO instructors (name, dept_id, year_level) VALUES (?, ?, ?)");
    if ($stmt) {
        $stmt->bind_param("sii", $name, $dept_id, $year_level);
        if ($stmt->execute()) {
            $success = "✅ Instructor '$name' added for {$year_level} Year!";
        } else {
            $error = "❌ Failed to add: " . $stmt->error;
        }
        $stmt->close();
    } else {
        $error = "❌ Database error: " . $conn->error;
    }
}

// UPDATE INSTRUCTOR
if (isset($_POST['update_instructor'])) {
    $instructor_id = intval($_POST['instructor_id']);
    $name = trim($_POST['edit_name']);
    $dept_id = intval($_POST['edit_dept_id']);
    $year_level = intval($_POST['edit_year_level'] ?? 1);
    
    $stmt = $conn->prepare("UPDATE instructors SET name = ?, dept_id = ?, year_level = ? WHERE id = ?");
    if ($stmt) {
        $stmt->bind_param("siii", $name, $dept_id, $year_level, $instructor_id);
        if ($stmt->execute()) {
            $success = "✅ Instructor updated!";
        } else {
            $error = "❌ Update failed: " . $stmt->error;
        }
        $stmt->close();
    }
}

// FIXED DELETE - Also deletes related evaluations
if (isset($_GET['delete'])) {
    $delete_id = intval($_GET['delete']);
    
    // Delete related evaluations first
    $conn->query("DELETE FROM evaluations WHERE instructor_id = $delete_id");
    
    // Then delete instructor
    if ($conn->query("DELETE FROM instructors WHERE id = $delete_id")) {
        $success = "🗑️ Instructor and all related evaluations deleted!";
    } else {
        $error = "❌ Failed to delete instructor!";
    }
}

//  SAFE FETCH - handles missing year_level
$instructors_result = $conn->query("SELECT *, COALESCE(year_level, 1) as year_level FROM instructors ORDER BY year_level, name");
$instructor_count = $instructors_result ? $instructors_result->num_rows : 0;

$depts = [1=>'BSIS', 2=>'BSHN', 3=>'SMBPO', 4=>'SE', 5=>'EMC'];
$years = [1=>'1st', 2=>'2nd', 3=>'3rd', 4=>'4th', 5=>'5th'];
?>

<!DOCTYPE html>
<html>
<head>
    <title>Manage Instructors</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body class="bg-light">
    <!-- NAVBAR -->
    <nav class="navbar navbar-dark bg-dark shadow-lg">
        <div class="container">
            <span class="navbar-brand h4 mb-0">
                <i class="fas fa-chalkboard-teacher me-2"></i>Manage Instructors (<?php echo $instructor_count; ?>)
            </span>
            <div>
                <a href="adminDashboard.php" class="btn btn-sm btn-outline-light me-2">
                    <i class="fas fa-users me-1"></i>Students
                </a>
                <a href="logout.php" class="btn btn-sm btn-danger">
                    <i class="fas fa-sign-out-alt me-1"></i>Logout
                </a>
            </div>
        </nav>

    <div class="container mt-5">
        <div class="row g-4">
            <!-- ADD FORM -->
            <div class="col-md-4">
                <div class="card shadow h-100">
                    <div class="card-header bg-success text-white">
                        <h5 class="mb-0"><i class="fas fa-plus-circle me-2"></i>Add Instructor</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <div class="mb-3">
                                <label class="form-label fw-bold">👨‍🏫 Name</label>
                                <input type="text" name="name" class="form-control" placeholder=" " required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-bold">🏫 Program</label>
                                <select name="dept_id" class="form-select" required>
                                    <option value="">Select...</option>
                                    <option value="1">BSIS</option>
                                    <option value="2">BSHN</option>
                                    <option value="3">SMBPO</option>
                                    <option value="4">SE</option>
                                    <option value="5">EMC</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-bold">📚 Year Level</label>
                                <select name="year_level" class="form-select" required>
                                    <option value="">Select year...</option>
                                    <option value="1">1st Year</option>
                                    <option value="2">2nd Year</option>
                                    <option value="3">3rd Year</option>
                                    <option value="4">4th Year</option>
                                    <option value="5">5th Year</option>
                                </select>
                            </div>
                            <button type="submit" name="add_instructor" class="btn btn-success w-100">
                                <i class="fas fa-plus me-2"></i>Add Instructor
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- LIST -->
            <div class="col-md-8">
                <div class="card shadow h-100">
                    <div class="card-header bg-primary text-white d-flex justify-content-between">
                        <h5 class="mb-0">
                            <i class="fas fa-list me-2"></i>Instructors 
                            <span class="badge bg-light text-dark"><?php echo $instructor_count; ?></span>
                        </h5>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead class="table-dark">
                                    <tr>
                                        <th>ID</th>
                                        <th>Name</th>
                                        <th>Program</th>
                                        <th>Year</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if($instructors_result && $instructors_result->num_rows > 0): ?>
                                        <?php $instructors_result->data_seek(0); ?>
                                        <?php while($row = $instructors_result->fetch_assoc()): ?>
                                            <tr>
                                                <td><strong>#<?php echo $row['id']; ?></strong></td>
                                                <td><?php echo htmlspecialchars($row['name']); ?></td>
                                                <td>
                                                    <span class="badge bg-info">
                                                        <?php echo $depts[$row['dept_id']] ?? 'Dept ' . $row['dept_id']; ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <span class="badge bg-warning text-dark">
                                                        <?php echo $years[$row['year_level']] ?? $row['year_level']; ?> Year
                                                    </span>
                                                </td>
                                                <td>
                                                    <button class="btn btn-warning btn-sm me-2" 
                                                            data-bs-toggle="modal" data-bs-target="#editModal"
                                                            onclick="editInstructor(<?php echo $row['id']; ?>, '<?php echo addslashes($row['name']); ?>', <?php echo $row['dept_id']; ?>, <?php echo $row['year_level']; ?>)">
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                    <a href="?delete=<?php echo $row['id']; ?>" 
                                                       class="btn btn-danger btn-sm"
                                                       onclick="return confirmDelete(<?php echo $row['id']; ?>, '<?php echo addslashes($row['name']); ?>')">
                                                        <i class="fas fa-trash"></i>
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="5" class="text-center py-5">
                                                <i class="fas fa-chalkboard-teacher fa-3x text-muted mb-3"></i>
                                                <h5 class="text-muted">No instructors</h5>
                                                <p class="text-muted">Add first instructor above!</p>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- EDIT MODAL -->
    <div class="modal fade" id="editModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-warning text-dark">
                    <h5 class="modal-title"><i class="fas fa-user-edit me-2"></i>Edit Instructor</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="instructor_id" id="edit_id">
                        <div class="mb-3">
                            <label class="form-label fw-bold">Name</label>
                            <input type="text" name="edit_name" id="edit_name" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold">Program</label>
                            <select name="edit_dept_id" id="edit_dept_id" class="form-select" required>
                                <option value="1">BSIS</option>
                                <option value="2">BSHN</option>
                                <option value="3">SMBPO</option>
                                <option value="4">SE</option>
                                <option value="5">EMC</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold">Year Level</label>
                            <select name="edit_year_level" id="edit_year_level" class="form-select" required>
                                <option value="1">1st Year</option>
                                <option value="2">2nd Year</option>
                                <option value="3">3rd Year</option>
                                <option value="4">4th Year</option>
                                <option value="5">5th Year</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="update_instructor" class="btn btn-warning">
                            <i class="fas fa-save me-1"></i>Update
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function editInstructor(id, name, dept_id, year_level) {
            document.getElementById('edit_id').value = id;
            document.getElementById('edit_name').value = name;
            document.getElementById('edit_dept_id').value = dept_id;
            document.getElementById('edit_year_level').value = year_level;
        }

        // ULTRA-SIMPLE DELETE FUNCTION - 100% WORKING
        function confirmDelete(id, name) {
            Swal.fire({
                title: 'Delete Instructor?',
                html: `All evaluations for <strong>"${name}"</strong> will also be deleted!`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#6c757d',
                confirmButtonText: '<i class="fas fa-trash"></i> Delete',
                cancelButtonText: '<i class="fas fa-times"></i> Cancel',
                buttonsStyling: false,
                customClass: {
                    confirmButton: 'btn btn-danger me-2',
                    cancelButton: 'btn btn-secondary'
                }
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location = '?delete=' + id;
                }
            });
            return false;
        }

        <?php if($success): ?>
        Swal.fire({
            icon: 'success',
            title: 'Success!',
            text: '<?php echo addslashes($success); ?>',
            timer: 4000,
            showConfirmButton: false
        });
        <?php endif; ?>

        <?php if($error): ?>
        Swal.fire({
            icon: 'error',
            title: 'Error!',
            text: '<?php echo addslashes($error); ?>'
        });
        <?php endif; ?>
    </script>
</body>
</html>