<?php
// scripts/seed_and_simulate.php
require_once __DIR__ . '/../db.php';

echo "🌱 Seeding Users and Simulating Submissions...\n\n";

$batch = 'A';
$year = date('Y');
$exam_title = 'Aptitude Exam';
// Use CRC32 for ID to match other parts of the system, or fetch real ID if we had an exam table lookup
// In file-based system, we used crc32('aptitude') as exam_id in some places
$exam_id = crc32(strtolower('aptitude'));
$category = 'aptitude';

// 1. Create/Update 10 Users
$users = [];
for ($i = 1; $i <= 10; $i++) {
    $username = "TestUser_$i";
    $email = "testuser$i@example.com";
    $password = password_hash("password123", PASSWORD_DEFAULT);

    // Check if exists
    $stmt = $conn->prepare("SELECT id FROM ExamPortal_engine_user WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $res = $stmt->get_result();

    if ($row = $res->fetch_assoc()) {
        $user_id = $row['id'];
        // Ensure batch/year
        $conn->query("UPDATE ExamPortal_engine_user SET batch='$batch', year=$year WHERE id=$user_id");
        echo "✅ User $username exists (ID: $user_id). Updated Batch/Year.\n";
    } else {
        $stmt = $conn->prepare("INSERT INTO ExamPortal_engine_user (username, email, password, role, batch, year) VALUES (?, ?, ?, 'user', ?, ?)");
        $stmt->bind_param("ssssi", $username, $email, $password, $batch, $year);
        $stmt->execute();
        $user_id = $stmt->insert_id;
        echo "✅ Created User $username (ID: $user_id).\n";
    }
    $users[] = $user_id;
}

// 2. Generate Submissions for Buffer
echo "\n📝 Generating Exam Submissions...\n";

foreach ($users as $index => $uid) {
    // Randomize score and time
    // Make User 1 the winner, User 10 the loser for predictability
    // Or just random. Let's make it random but weighted.

    $score = rand(5, 20); // Max 20
    $time_taken = rand(300, 1200); // 5 to 20 mins

    $submission_data = [
        'user_id' => $uid,
        'exam_id' => $exam_id,
        'category' => $category, // 'aptitude'
        'score' => $score,
        'total_questions' => 20,
        'time_taken' => $time_taken,
        'batch' => $batch,
        'year' => $year,
        'timestamp' => time()
    ];

    $filename = time() . "_{$uid}_{$exam_id}.json";
    $filepath = __DIR__ . "/../storage/exam_buffer/" . $filename;

    if (file_put_contents($filepath, json_encode($submission_data))) {
        echo "   📄 [User $uid] Score: $score | Time: {$time_taken}s -> Buffer Created.\n";
    } else {
        echo "   ❌ Failed to create buffer for User $uid.\n";
    }
    usleep(50000); // 50ms
}

echo "\n🚀 Done! Now run 'php cron/process_ranks.php' to update the leaderboard.\n";
?>