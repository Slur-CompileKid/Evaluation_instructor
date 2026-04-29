<?php
session_start();
include 'db_connection.php';

// Check if admin is logged in
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: Login.php');
    exit();
}

$success = "";
$error = "";

// Handle delete only via POST to prevent accidental execution
if (isset($_POST['delete_student'])) {
    $delete_id = intval($_POST['delete_id']);
    
    // Delete evaluations first
    $conn->query("DELETE FROM evaluations WHERE student_id = $delete_id");
    
    // Delete student
    $result = $conn->query("DELETE FROM users WHERE id = $delete_id AND role = 'student'");
    
    if ($conn->affected_rows > 0) {
        $success = "deleted";
    }
}

// ADD STUDENT 
if (isset($_POST['add_student'])) {
    $username = trim($_POST['username']);
    $student_number = trim($_POST['student_number']);
    $section = trim($_POST['section']);
    $program_id = intval($_POST['program_id']);
    $major = trim($_POST['major']);
    $year_level = intval($_POST['year_level']);
    $password = trim($_POST['password']);
    
    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $conn->prepare("INSERT INTO users (username, student_number, section, password, program_id, major, year_level, role) VALUES (?, ?, ?, ?, ?, ?, ?, 'student')");
    if ($stmt) {
        $stmt->bind_param("ssssiss", $username, $student_number, $section, $hashed_password, $program_id, $major, $year_level);
        if ($stmt->execute()) {
            $success = "added";
        } else {
            $error = "Failed to add student: " . $stmt->error;
        }
        $stmt->close();
    } else {
        $error = "Database error: " . $conn->error;
    }
}

// UPDATE STUDENT
if (isset($_POST['update_student'])) {
    $student_id = intval($_POST['student_id']);
    $username = trim($_POST['edit_username']);
    $student_number = trim($_POST['edit_student_number']);
    $section = trim($_POST['edit_section']);
    $program_id = intval($_POST['edit_program_id']);
    $major = trim($_POST['edit_major']);
    $year_level = intval($_POST['edit_year_level']);
    $password = trim($_POST['edit_password']);
    
    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $conn->prepare("UPDATE users SET username = ?, student_number = ?, section = ?, password = ?, program_id = ?, major = ?, year_level = ? WHERE id = ? AND role = 'student'");
    if ($stmt) {
        $stmt->bind_param("ssssisii", $username, $student_number, $section, $hashed_password, $program_id, $major, $year_level, $student_id);
        if ($stmt->execute()) {
            if ($conn->affected_rows > 0) {
                $success = "updated";
            } else {
                $error = "No changes made or student not found.";
            }
        } else {
            $error = "Failed to update: " . $stmt->error;
        }
        $stmt->close();
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Admin Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body>
    <!-- NAVBAR -->
    <nav class="navbar navbar-dark bg-dark">
        <div class="container">
            <div class="d-flex align-items-center">
                <img src="jusa.jpg" 
                     alt="Logo" width="40" height="40" class="rounded me-2">
                <span class="navbar-brand h1 mb-0">Admin Panel</span>
            </div>
            <div>
                <a href="adminInstructor.php" class="btn btn-sm btn-outline-danger me-2">Add Instructor</a>
                <a href="adminResult.php" class="btn btn-sm btn-outline-danger me-2">Ratings</a>
                <a href="logout.php" class="btn btn-sm btn-danger">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">

        <div class="row">
            <!-- ADD STUDENT FORM -->
            <div class="col-lg-4">
                <div class="card shadow-sm">
                    <div class="card-header bg-success text-white">
                        <h5>➕ Add New Student</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <div class="mb-3">
                                <input type="text" name="username" class="form-control" placeholder="Student Name" required>
                            </div>
                            <div class="mb-3">
                                <input type="text" name="student_number" class="form-control" placeholder="Student Number" required>
                            </div>
                            <div class="mb-3">
                                <input type="text" name="section" class="form-control" placeholder="Section" required>
                            </div>
                            <div class="mb-3">
                                <select name="program_id" class="form-select" required>
                                    <option value="">📚 Select Program</option>
                                    <option value="1">BSIS</option>
                                    <option value="2">BSHN</option>
                                    <option value="3">SMBPO</option>
                                    <option value="4">SE</option>
                                    <option value="5">EMC</option>
                                    <option value="6">BSIT</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <input type="text" name="major" class="form-control" placeholder="Major" required>
                            </div>
                            <div class="mb-3">
                                <select name="year_level" class="form-select" required>
                                    <option value="">📖 Select Year Level</option>
                                    <option value="1">1st Year</option>
                                    <option value="2">2nd Year</option>
                                    <option value="3">3rd Year</option>
                                    <option value="4">4th Year</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <input type="password" name="password" class="form-control" placeholder="Password" required>
                            </div>
                            <button type="submit" name="add_student" class="btn btn-success w-100">
                                ➕ Register Student
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- STUDENTS TABLE -->
            <div class="col-lg-8">
                <div class="card shadow-sm">
                    <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center flex-wrap">
                        <h5 class="mb-0">👥 Registered Students 
                            <span class="badge bg-light text-dark ms-2" id="count">
                                <?php echo $conn->query("SELECT COUNT(*) c FROM users WHERE role='student'")->fetch_assoc()['c']; ?>
                            </span>
                        </h5>
                        <div class="input-group input-group-sm" style="width: 250px;">
                            <input type="text" class="form-control" id="searchInput" placeholder="🔍 Search students...">
                            <button class="btn btn-outline-light" type="button" onclick="clearSearch()">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead class="table-dark">
                                    <tr>
                                        <th>ID</th>
                                        <th>Student</th>
                                        <th>Section</th>
                                        <th>Program</th>
                                        <th>Major</th>
                                        <th>Year</th>
                                        <th>Student Number</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody id="studentTableBody">
                                    <?php
                                    $result = $conn->query("SELECT * FROM users WHERE role = 'student' ORDER BY id DESC");
                                    if ($result && $result->num_rows > 0) {
                                        $programs = [1=>'BSIS', 2=>'BSHN', 3=>'SMBPO', 4=>'SE', 5=>'EMC', 6=>'BSIT'];
                                        while ($row = $result->fetch_assoc()) {
                                            $prog_name = $programs[$row['program_id']] ?? 'Unknown';
                                    ?>
                                            <tr>
                                                <td><strong>#<?php echo $row['id']; ?></strong></td>
                                                <td><?php echo htmlspecialchars($row['username']); ?></td>
                                                <td><?php echo htmlspecialchars($row['section']); ?></td>
                                                <td>
                                                    <span class="badge bg-info"><?php echo $prog_name; ?></span>
                                                </td>
                                                <td><?php echo htmlspecialchars($row['major']); ?></td>
                                                <td><?php echo $row['year_level']; ?></td>
                                                <td>
                                                    <span class="badge bg-secondary"><?php echo htmlspecialchars($row['student_number']); ?></span>
                                                   
                                                </td>
                                                <td>
                                                    <!-- EDIT BUTTON -->
                                                    <button class="btn btn-warning btn-sm me-1" 
                                                            data-bs-toggle="modal" 
                                                            data-bs-target="#editModal"
                                                            onclick="loadEditForm(<?php echo $row['id']; ?>, '<?php echo addslashes($row['username']); ?>', '<?php echo addslashes($row['section']); ?>', <?php echo $row['program_id']; ?>, '<?php echo addslashes($row['major']); ?>', <?php echo $row['year_level']; ?>, '<?php echo addslashes($row['student_number']); ?>', '<?php echo addslashes($row['password']); ?>')">
                                                         <i class="fas fa-edit"></i>
                                                    </button>
                                                    <!-- DELETE BUTTON -->
                                                    <form method="POST" style="display: inline;" class="delete-form">
                                                        <input type="hidden" name="delete_id" value="<?php echo $row['id']; ?>">
                                                        <button type="submit" name="delete_student" class="btn btn-danger btn-sm" onclick="return confirm('Are you sure?')">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    </form>
                                                </td>
                                            </tr>
                                    <?php
                                        }
                                    } else {
                                    ?>
                                        <tr>
                                            <td colspan="8" class="text-center py-4">
                                                <i class="fas fa-users fa-3x text-muted mb-3 d-block"></i>
                                                No students yet. Add one above!
                                            </td>
                                        </tr>
                                    <?php } ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- UPDATE MODAL -->
    <div class="modal fade" id="editModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-warning text-dark">
                    <h5 class="modal-title">Edit Student</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="student_id" id="edit_student_id">
                        
                        <div class="mb-3">
                            <label class="form-label">Student Username</label>
                            <input type="text" name="edit_username" id="edit_username" class="form-control" required>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Student Number</label>
                            <input type="text" name="edit_student_number" id="edit_student_number" class="form-control" required>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Section</label>
                            <input type="text" name="edit_section" id="edit_section" class="form-control" required>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Program</label>
                            <select name="edit_program_id" id="edit_program_id" class="form-select" required>
                                <option value="1">BSIS</option>
                                <option value="2">BSHN</option>
                                <option value="3">SMBPO</option>
                                <option value="4">SE</option>
                                <option value="5">EMC</option>
                                <option value="6">BSIT</option>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Major</label>
                            <input type="text" name="edit_major" id="edit_major" class="form-control" required>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Year Level</label>
                            <select name="edit_year_level" id="edit_year_level" class="form-select" required>
                                <option value="1">1st Year</option>
                                <option value="2">2nd Year</option>
                                <option value="3">3rd Year</option>
                                <option value="4">4th Year</option>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Password</label>
                            <input type="password" name="edit_password" id="edit_password" class="form-control" required>
                            <div class="form-text">Enter new password</div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="update_student" class="btn btn-warning">💾 Update Student</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // SweetAlert Notifications
        <?php if ($success === 'added'): ?>
            Swal.fire({
                icon: 'success',
                title: 'Student Added!',
                text: 'New student has been successfully registered.',
                timer: 3000,
                showConfirmButton: false
            });
        <?php elseif ($success === 'updated'): ?>
            Swal.fire({
                icon: 'success',
                title: 'Student Updated!',
                text: 'Student information has been updated successfully.',
                timer: 3000,
                showConfirmButton: false
            });
        <?php elseif ($success === 'deleted'): ?>
            Swal.fire({
                icon: 'success',
                title: 'Student Deleted!',
                text: 'Student has been removed successfully.',
                timer: 3000,
                showConfirmButton: false
            });
        <?php elseif ($error): ?>
            Swal.fire({
                icon: 'error',
                title: 'Error!',
                text: '<?php echo addslashes($error); ?>',
                timer: 4000,
                showConfirmButton: false
            });
        <?php endif; ?>
        

        // Simple Bootstrap/JS Search function
        document.getElementById('searchInput').addEventListener('keyup', function() {
            const query = this.value.toLowerCase();
            const rows = document.querySelectorAll('#studentTableBody tr');
            
            rows.forEach(row => {
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(query) ? '' : 'none';
            });
        });
        
        function clearSearch() {
            document.getElementById('searchInput').value = '';
            document.querySelectorAll('#studentTableBody tr').forEach(row => {
                row.style.display = '';
            });
        }
        
        // Load edit form data
        function loadEditForm(id, username, section, program_id, major, year_level, student_number, password) {
            document.getElementById('edit_student_id').value = id;
            document.getElementById('edit_username').value = username;
            document.getElementById('edit_student_number').value = student_number;
            document.getElementById('edit_section').value = section;
            document.getElementById('edit_program_id').value = program_id;
            document.getElementById('edit_major').value = major;
            document.getElementById('edit_year_level').value = year_level;
            // document.getElementById('edit_password').value = password;
        }
    </script>
</body>
</html>