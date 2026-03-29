<?php
// Database connection without selecting a database initially
$servername = "localhost";
$username = "root";
$password = "root@123";

// Connect to MySQL server (not to a specific database)
$conn = new mysqli($servername, $username, $password);

// Check connection
if ($conn->connect_error) {
    // If connection fails, try with common passwords
    $passwords = ["root", "12345", "password", "mysql", ""];
    $connected = false;
    
    foreach ($passwords as $pwd) {
        $conn = new mysqli($servername, $username, $pwd);
        if (!$conn->connect_error) {
            $connected = true;
            echo "✓ Connected with password\n";
            break;
        }
    }
    
    if (!$connected) {
        die("❌ Connection failed: " . $conn->connect_error . "\nPlease update the MySQL root password in setup.php");
    }
}

echo "✓ Connected to MySQL successfully!\n\n";

// Create database
$sql = "CREATE DATABASE IF NOT EXISTS engine_db";
if ($conn->query($sql) === TRUE) {
    echo "✓ Database 'engine_db' created successfully or already exists.\n";
} else {
    die("❌ Error creating database: " . $conn->error);
}

// Select the database
$conn->select_db("engine_db");

// Create tables directly
echo "\n=== CREATING TABLES ===\n\n";

// Create ExamPortal_engine_user table
$sql_user = "CREATE TABLE IF NOT EXISTS `ExamPortal_engine_user` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL UNIQUE,
  `password` varchar(255) NOT NULL,
  `role` varchar(50) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

if ($conn->query($sql_user) === TRUE) {
    echo "✓ ExamPortal_engine_user table created\n";
} else {
    echo "❌ Error creating ExamPortal_engine_user table: " . $conn->error . "\n";
}

// Create ExamPortal_exams table
$sql_exams = "CREATE TABLE IF NOT EXISTS `ExamPortal_exams` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `access_code` varchar(50) DEFAULT NULL,
  `duration_minutes` int(11) DEFAULT 20,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `is_active` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

if ($conn->query($sql_exams) === TRUE) {
    echo "✓ ExamPortal_exams table created\n";
} else {
    echo "❌ Error creating ExamPortal_exams table: " . $conn->error . "\n";
}

// Create ExamPortal_exam_questions table
$sql_exam = "CREATE TABLE IF NOT EXISTS `ExamPortal_exam_questions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `question_text` text DEFAULT NULL,
  `option_a` varchar(255) DEFAULT NULL,
  `option_b` varchar(255) DEFAULT NULL,
  `option_c` varchar(255) DEFAULT NULL,
  `option_d` varchar(255) DEFAULT NULL,
  `correct_answer` varchar(1) DEFAULT NULL,
  `category` varchar(100) DEFAULT NULL,
  `indexed_hash` varchar(40) DEFAULT NULL,
  `image_path` varchar(255) DEFAULT NULL,
  `exam_id` int(11) DEFAULT NULL,
  `sort_order` int(11) DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `category` (`category`),
  KEY `exam_id` (`exam_id`),
  KEY `indexed_hash` (`indexed_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

if ($conn->query($sql_exam) === TRUE) {
    echo "✓ ExamPortal_exam_questions table created\n";
} else {
    echo "❌ Error creating ExamPortal_exam_questions table: " . $conn->error . "\n";
}

// Create ExamPortal_exam_schedules table
$sql_schedules = "CREATE TABLE IF NOT EXISTS `ExamPortal_exam_schedules` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `exam_id` int(11) NOT NULL,
  `batch_name` varchar(50) NOT NULL,
  `grad_year` int(11) NOT NULL,
  `start_time` datetime NOT NULL,
  `end_time` datetime NOT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `exam_id` (`exam_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

if ($conn->query($sql_schedules) === TRUE) {
    echo "✓ ExamPortal_exam_schedules table created\n";
} else {
    echo "❌ Error creating ExamPortal_exam_schedules table: " . $conn->error . "\n";
}

// Create ExamPortal_exam_results table
$sql_results = "CREATE TABLE IF NOT EXISTS `ExamPortal_exam_results` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `exam_id` int(11) DEFAULT 0,
  `exam_name` varchar(100) NOT NULL,
  `category` varchar(50) DEFAULT NULL,
  `score` int(11) NOT NULL,
  `total_questions` int(11) NOT NULL,
  `time_taken` int(11) DEFAULT 0,
  `exam_date` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_user_exam` (`user_id`, `exam_id`),
  KEY `user_id` (`user_id`),
  KEY `exam_id` (`exam_id`),
  KEY `category` (`category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

if ($conn->query($sql_results) === TRUE) {
    echo "✓ ExamPortal_exam_results table created\n";
} else {
    echo "❌ Error creating ExamPortal_exam_results table: " . $conn->error . "\n";
}

// Check if users exist
$check_users = "SELECT COUNT(*) as count FROM ExamPortal_engine_user";
$result = $conn->query($check_users);
$row = $result->fetch_assoc();

if ($row['count'] == 0) {
    echo "\n=== INSERTING DEFAULT USERS ===\n\n";
    
    // Insert default users (passwords are plain text for now, should be hashed in production)
    $default_users = [
        ['admin', 'admin123', 'admin'],
        ['trainer', 'trainer123', 'trainer'],
        ['user', 'user123', 'user']
    ];
    
    foreach ($default_users as $user) {
        $username = $user[0];
        $password = $user[1]; // Hash this in production: password_hash($user[1], PASSWORD_BCRYPT)
        $role = $user[2];
        
        $sql_insert = "INSERT INTO ExamPortal_engine_user (username, password, role) VALUES (?, ?, ?)";
        $stmt = $conn->prepare($sql_insert);
        $stmt->bind_param("sss", $username, $password, $role);
        
        if ($stmt->execute()) {
            echo "✓ User '$username' created\n";
        } else {
            echo "❌ Error creating user: " . $stmt->error . "\n";
        }
        $stmt->close();
    }
} else {
    echo "✓ Users already exist\n";
}

// Check if questions exist
$check_questions = "SELECT COUNT(*) as count FROM ExamPortal_exam_questions";
$result = $conn->query($check_questions);
$row = $result->fetch_assoc();

if ($row['count'] == 0) {
    echo "\n=== INSERTING SAMPLE QUESTIONS ===\n\n";
    
    $sample_questions = [
        // Aptitude
        ['What is 15 + 25?', 'aptitude', '30', '35', '40', '45', 'b'],
        ['What is 50 * 2?', 'aptitude', '75', '100', '125', '150', 'b'],
        ['What is 144 / 12?', 'aptitude', '10', '11', '12', '13', 'c'],
        // Verbal
        ['What is the plural of "child"?', 'verbal', 'childs', 'childes', 'children', 'childre', 'c'],
        ['Fill in the blank: "She ___ to the market."', 'verbal', 'go', 'goes', 'going', 'gone', 'b'],
        // Technical
        ['What does HTML stand for?', 'technical', 'Hyper Text Multiple Language', 'Hyper Text Markup Language', 'Home Tool Markup Language', 'Hyperlinks Text Markup Language', 'b'],
        ['Which is a programming language?', 'technical', 'HTML', 'CSS', 'JavaScript', 'XML', 'c']
    ];
    
    foreach ($sample_questions as $q) {
        $sql_q = "INSERT INTO ExamPortal_exam_questions (question_text, category, option_a, option_b, option_c, option_d, correct_answer) VALUES (?, ?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql_q);
        $stmt->bind_param("sssssss", $q[0], $q[1], $q[2], $q[3], $q[4], $q[5], $q[6]);
        
        if ($stmt->execute()) {
            echo "✓ Question added\n";
        } else {
            echo "❌ Error adding question: " . $stmt->error . "\n";
        }
        $stmt->close();
    }
}

echo "\n✓ Database setup completed successfully!\n";
echo "\n=== DEFAULT CREDENTIALS ===\n";
echo "Admin    - username: admin    password: admin123\n";
echo "Trainer  - username: trainer  password: trainer123\n";
echo "User     - username: user     password: user123\n";
echo "\n🎉 Setup complete! Visit login.php to start.\n";

$conn->close();
?>
