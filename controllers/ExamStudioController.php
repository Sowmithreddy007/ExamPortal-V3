<?php
require_once __DIR__ . '/../db.php';
require __DIR__ . '/../vendor/autoload.php'; // Required for PhpSpreadsheet

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing;

// Filter to read chunks
class ChunkReadFilter implements IReadFilter
{
    private $startRow = 0;
    private $endRow = 0;

    public function setRows($startRow, $chunkSize)
    {
        $this->startRow = $startRow;
        $this->endRow = $startRow + $chunkSize;
    }

    public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
    {
        if ($row >= $this->startRow && $row < $this->endRow) {
            return true;
        }
        return false;
    }
}

class ExamStudioController
{
    private $conn;

    public function __construct($dbConnection = null)
    {
        if ($dbConnection) {
            $this->conn = $dbConnection;
        } else {
            global $conn;
            $this->conn = $conn;
        }

        $this->ensureQuestionQuestionSchema();
    }

    private function ensureQuestionQuestionSchema()
    {
        $imageColCheck = $this->conn->query("SHOW COLUMNS FROM ExamPortal_exam_questions LIKE 'image_path'");
        if ($imageColCheck && $imageColCheck->num_rows === 0) {
            $this->conn->query("ALTER TABLE ExamPortal_exam_questions ADD COLUMN image_path VARCHAR(255) DEFAULT NULL");
        }

        $hashColCheck = $this->conn->query("SHOW COLUMNS FROM ExamPortal_exam_questions LIKE 'indexed_hash'");
        if ($hashColCheck && $hashColCheck->num_rows === 0) {
            $this->conn->query("ALTER TABLE ExamPortal_exam_questions ADD COLUMN indexed_hash VARCHAR(40) DEFAULT NULL");
        }

        $this->backfillQuestionHashes();
    }

    private function backfillQuestionHashes()
    {
        $result = $this->conn->query("SELECT id, question_text FROM ExamPortal_exam_questions WHERE indexed_hash IS NULL OR indexed_hash = ''");
        if (!$result) {
            return;
        }

        $stmt = $this->conn->prepare("UPDATE ExamPortal_exam_questions SET indexed_hash = ? WHERE id = ?");
        if (!$stmt) {
            return;
        }

        while ($row = $result->fetch_assoc()) {
            $hash = $this->generateHash($row['question_text'] ?? '');
            $questionId = intval($row['id']);
            $stmt->bind_param("si", $hash, $questionId);
            $stmt->execute();
        }

        $stmt->close();
    }

    /**
     * Normalize content for hashing:
     * - Strip HTML tags
     * - Remove ALL punctuation, spaces, and special characters
     * - Convert to lowercase
     * - STRICT: Only a-z0-9 allowed
     */
    public function normalizeContent($text)
    {
        $text = strip_tags($text ?? '');
        $text = strtolower($text);
        return preg_replace('/[^a-z0-9]/', '', $text);
    }

    /**
     * Generate SHA1 hash for strict uniqueness
     */
    public function generateHash($text)
    {
        return sha1($this->normalizeContent($text));
    }

    /**
     * Atomic Validation: Check a batch of hashes against DB
     * Returns array of duplicate objects { text, hash, original_exam, original_date }
     */
    public function validateBatch($questionsData)
    {
        $duplicates = [];
        $hashesToCheck = [];
        $hashToQuestionMap = [];

        foreach ($questionsData as $q) {
            $hash = $this->generateHash($q['question']);
            $hashesToCheck[] = "'" . $this->conn->real_escape_string($hash) . "'";
            // Keep track of the question text for reporting
            $hashToQuestionMap[$hash] = $q['question'];
        }

        if (empty($hashesToCheck))
            return [];

        // Chunk the SQL check to avoid packet size limits (though 2000 hashes is small for SQL)
        // Let's do 100 at a time for safety on shared hosting
        $chunks = array_chunk($hashesToCheck, 100);

        foreach ($chunks as $chunk) {
            $hashList = implode(',', $chunk);
            $sql = "SELECT q.indexed_hash, q.question_text, e.title, e.created_at 
                    FROM ExamPortal_exam_questions q
                    JOIN ExamPortal_exams e ON q.exam_id = e.id
                    WHERE q.indexed_hash IN ($hashList)";

            $result = $this->conn->query($sql);
            while ($row = $result->fetch_assoc()) {
                $duplicates[] = [
                    'text' => $hashToQuestionMap[$row['indexed_hash']] ?? $row['question_text'], // The new text that caused conflict
                    'matched_text' => $row['question_text'],
                    'original_exam' => $row['title'],
                    'original_date' => $row['created_at']
                ];
            }
        }

        return $duplicates;
    }

    /**
     * Create Exam with ATOMIC validation
     * - If ANY duplicates found (internal or external), aborts.
     * - Returns array result: { success: bool, id: int|null, error: string|null, duplicates: array }
     */
    public function createExamAtomic($title, $duration, $trainerId, $questions = [], $filePath = null, $defaultCategory = 'General', $imageFiles = null)
    {
        // 1. Collect All Questions into a standard format
        $allQuestions = [];
        $uploadedImages = $this->prepareUploadedImages($imageFiles);

        // Manual Questions
        if (!empty($questions)) {
            foreach ($questions as $q) {
                // Ensure array structure
                $allQuestions[] = [
                    'question' => $q['question'],
                    'options' => $q['options'],
                    'answer' => $q['answer'],
                    'category' => $q['category'] ?? $defaultCategory,
                    'image_path' => $q['image_path'] ?? null
                ];
            }
        }

        // File Import (Read everything into memory? For 2000 rows, it's fine for arrays, just not objects)
        // We need all content to validate before creating.
        if ($filePath) {
            $fileQuestions = $this->readQuestionsFromFile($filePath, $defaultCategory, $uploadedImages);
            $allQuestions = array_merge($allQuestions, $fileQuestions);
        }

        if (empty($allQuestions)) {
            return ['success' => false, 'error' => "No questions provided."];
        }

        // 2. Internal Deduplication Check
        $paramHashes = [];
        $internalDuplicates = [];
        foreach ($allQuestions as $q) {
            $h = $this->generateHash($q['question']);
            if (isset($paramHashes[$h])) {
                $internalDuplicates[] = [
                    'text' => $q['question'],
                    'error' => 'Duplicate within submission'
                ];
            } else {
                $paramHashes[$h] = true;
            }
        }

        if (!empty($internalDuplicates)) {
            $this->logBlockedAttempt($title, $trainerId, $internalDuplicates);
            return ['success' => false, 'error' => "Duplicates found within the submission.", 'duplicates' => $internalDuplicates, 'parsed_questions' => $allQuestions];
        }

        // 3. External Database Check (Atomic)
        $dbDuplicates = $this->validateBatch($allQuestions);

        if (!empty($dbDuplicates)) {
            $this->logBlockedAttempt($title, $trainerId, $dbDuplicates);
            return ['success' => false, 'error' => "Questions already exist in other exams.", 'duplicates' => $dbDuplicates, 'parsed_questions' => $allQuestions];
        }

        // 4. Create Exam & Insert
        $examId = $this->createExam($title, $duration, $trainerId);
        if (!$examId) {
            return ['success' => false, 'error' => "Database error creating exam record."];
        }

        $count = 0;
        foreach ($allQuestions as $q) {
            $this->addQuestion(
                $examId,
                $q['question'],
                $q['options'][0],
                $q['options'][1],
                $q['options'][2],
                $q['options'][3],
                $q['answer'],
                $q['category'],
                $q['image_path'] ?? null
            );
            $count++;
        }

        return ['success' => true, 'id' => $examId, 'count' => $count];
    }

    // Legacy/Helper methods below

    public function createExam($title, $duration, $trainerId)
    {
        $stmt = $this->conn->prepare("INSERT INTO ExamPortal_exams (title, duration_minutes, created_by) VALUES (?, ?, ?)");
        $stmt->bind_param("sii", $title, $duration, $trainerId);
        if ($stmt->execute())
            return $this->conn->insert_id;
        return false;
    }

    public function addQuestion($examId, $text, $optA, $optB, $optC, $optD, $answer, $category, $imagePath = null)
    {
        $hash = $this->generateHash($text);
        $sql = "INSERT INTO ExamPortal_exam_questions (exam_id, question_text, option_a, option_b, option_c, option_d, correct_answer, category, indexed_hash, image_path) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("isssssssss", $examId, $text, $optA, $optB, $optC, $optD, $answer, $category, $hash, $imagePath);
        return $stmt->execute();
    }

    public function getAllExams()
    {
        return $this->conn->query("SELECT e.*, COUNT(q.id) as question_count FROM ExamPortal_exams e LEFT JOIN ExamPortal_exam_questions q ON e.id = q.exam_id GROUP BY e.id ORDER BY e.created_at DESC");
    }

    public function deleteExam($id)
    {
        $id = intval($id);
        $this->conn->query("DELETE FROM ExamPortal_exam_questions WHERE exam_id = $id");
        return $this->conn->query("DELETE FROM ExamPortal_exams WHERE id = $id");
    }
    public function toggleExamStatus($id, $currentStatus)
    {
        $id = intval($id);
        $newStatus = $currentStatus ? 0 : 1;
        $this->conn->query("UPDATE ExamPortal_exams SET is_active = $newStatus WHERE id = $id");
        return $newStatus;
    }

    // Helper to read file entirely (memory efficient enough for atomic check of ~2000 rows)
    private function readQuestionsFromFile($filePath, $defaultCategory, $uploadedImages = [])
    {
        $fileType = IOFactory::identify($filePath);
        $reader = IOFactory::createReader($fileType);
        // Keep drawing objects for XLSX so embedded images can be mapped to rows.
        $reader->setReadDataOnly(false);
        $spreadsheet = $reader->load($filePath);
        $sheet = $spreadsheet->getActiveSheet();
        $rows = $sheet->toArray();
        $embeddedImageByRow = $this->extractEmbeddedImagesByRow($sheet);

        $questions = [];
        $isHeader = true;
        foreach ($rows as $sheetRowIndex => $row) {
            // Basic array check
            if (!isset($row[0]))
                continue;
            $text = trim($row[1] ?? '');
            if (empty($text))
                continue;
            if ($isHeader && stripos(trim($row[1] ?? ''), 'Question Text') !== false) {
                $isHeader = false;
                continue;
            }
            $isHeader = false; // logic fails if no header but first row is data. Assuming header if first row.
            // Actually just check content

            $rowIndex = intval($sheetRowIndex) + 1;
            $resolvedImage = $this->resolveImagePath(trim($row[2] ?? ''), $uploadedImages);
            if ($resolvedImage === null && isset($embeddedImageByRow[$rowIndex])) {
                $resolvedImage = $embeddedImageByRow[$rowIndex];
            }

            $questions[] = [
                'question' => trim($row[1] ?? ''),
                'options' => [trim($row[3] ?? ''), trim($row[4] ?? ''), trim($row[5] ?? ''), trim($row[6] ?? '')],
                'answer' => strtolower(trim($row[7] ?? '')),
                'category' => trim($row[8] ?? '') ?: $defaultCategory,
                'image_path' => $resolvedImage
            ];
        }
        return $questions;
    }

    private function extractEmbeddedImagesByRow($sheet)
    {
        $result = [];
        $drawings = $sheet->getDrawingCollection();
        if (!$drawings || count($drawings) === 0) {
            return $result;
        }

        $uploadDir = __DIR__ . '/../uploads/question_images';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        foreach ($drawings as $index => $drawing) {
            $coordinates = (string) $drawing->getCoordinates();
            if ($coordinates === '') {
                continue;
            }

            $row = intval(preg_replace('/[^0-9]/', '', $coordinates));
            if ($row <= 0) {
                continue;
            }

            $savedPath = $this->saveDrawingToUploads($drawing, $uploadDir, $index);
            if ($savedPath !== null) {
                $result[$row] = $savedPath;
            }
        }

        return $result;
    }

    private function saveDrawingToUploads($drawing, $uploadDir, $index)
    {
        $uniquePrefix = 'xls_' . time() . '_' . mt_rand(1000, 9999) . '_' . $index;

        if ($drawing instanceof Drawing) {
            $sourcePath = $drawing->getPath();
            if (!is_string($sourcePath) || $sourcePath === '') {
                return null;
            }

            $extension = pathinfo($sourcePath, PATHINFO_EXTENSION);
            if ($extension === '') {
                $extension = 'png';
            }
            $extension = strtolower(preg_replace('/[^a-z0-9]/', '', $extension));
            if ($extension === '') {
                $extension = 'png';
            }

            $targetName = $uniquePrefix . '.' . $extension;
            $targetPath = $uploadDir . '/' . $targetName;

            if (stripos($sourcePath, 'zip://') === 0) {
                $raw = @file_get_contents($sourcePath);
                if ($raw === false) {
                    return null;
                }
                if (@file_put_contents($targetPath, $raw) === false) {
                    return null;
                }
            } else {
                if (!@copy($sourcePath, $targetPath)) {
                    return null;
                }
            }

            return 'uploads/question_images/' . $targetName;
        }

        if ($drawing instanceof MemoryDrawing) {
            $renderingFunction = $drawing->getRenderingFunction();
            $mimeType = strtolower((string) $drawing->getMimeType());

            $extension = 'png';
            if (strpos($mimeType, 'jpeg') !== false || strpos($mimeType, 'jpg') !== false) {
                $extension = 'jpg';
            } elseif (strpos($mimeType, 'gif') !== false) {
                $extension = 'gif';
            }

            $targetName = $uniquePrefix . '.' . $extension;
            $targetPath = $uploadDir . '/' . $targetName;

            $resource = $drawing->getImageResource();
            if (!$resource) {
                return null;
            }

            ob_start();
            if ($renderingFunction === MemoryDrawing::RENDERING_JPEG) {
                imagejpeg($resource);
            } elseif ($renderingFunction === MemoryDrawing::RENDERING_GIF) {
                imagegif($resource);
            } else {
                imagepng($resource);
            }
            $imageContents = ob_get_clean();

            if ($imageContents === false || $imageContents === '') {
                return null;
            }
            if (@file_put_contents($targetPath, $imageContents) === false) {
                return null;
            }

            return 'uploads/question_images/' . $targetName;
        }

        return null;
    }

    private function prepareUploadedImages($imageFiles)
    {
        $uploadedImages = [];

        if (
            empty($imageFiles) ||
            !isset($imageFiles['tmp_name']) ||
            !is_array($imageFiles['tmp_name'])
        ) {
            return $uploadedImages;
        }

        $uploadDir = __DIR__ . '/../uploads/question_images';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        foreach ($imageFiles['tmp_name'] as $index => $tmpName) {
            if (
                empty($tmpName) ||
                !isset($imageFiles['error'][$index]) ||
                $imageFiles['error'][$index] !== UPLOAD_ERR_OK
            ) {
                continue;
            }

            $originalName = basename($imageFiles['name'][$index] ?? '');
            if ($originalName === '') {
                continue;
            }

            // Ignore non-image files accidentally selected in the image uploader.
            $imageInfo = @getimagesize($tmpName);
            if ($imageInfo === false) {
                continue;
            }

            $cleanName = preg_replace('/[^A-Za-z0-9._-]/', '_', $originalName);
            $targetName = time() . '_' . $index . '_' . $cleanName;
            $targetPath = $uploadDir . '/' . $targetName;

            if (move_uploaded_file($tmpName, $targetPath)) {
                $storedPath = 'uploads/question_images/' . $targetName;
                $uploadedImages[$originalName] = $storedPath;
                $uploadedImages[$cleanName] = $storedPath;
            }
        }

        return $uploadedImages;
    }

    private function resolveImagePath($imageSpec, $uploadedImages = [])
    {
        $imageSpec = html_entity_decode(trim((string) $imageSpec), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $imageSpec = trim($imageSpec, " \t\n\r\0\x0B\"'");

        if ($imageSpec === '') {
            return null;
        }

        if (preg_match('/^https?:\/\//i', $imageSpec)) {
            $downloadedPath = $this->downloadRemoteImage($imageSpec);
            if ($downloadedPath) {
                return $downloadedPath;
            }

            // Keep remote URL only when it looks like a direct image link.
            if (preg_match('/\.(png|jpe?g|gif|webp|bmp|svg)(\?.*)?$/i', $imageSpec)) {
                return $imageSpec;
            }

            // Non-image web page URLs (for example Pinterest page links) should not
            // override embedded/image-file fallbacks.
            return null;
        }

        if (isset($uploadedImages[$imageSpec])) {
            return $uploadedImages[$imageSpec];
        }

        $cleanName = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($imageSpec));
        if (isset($uploadedImages[$cleanName])) {
            return $uploadedImages[$cleanName];
        }

        $existingPath = __DIR__ . '/../uploads/question_images/' . basename($imageSpec);
        if (file_exists($existingPath)) {
            return 'uploads/question_images/' . basename($imageSpec);
        }

        return null;
    }

    private function downloadRemoteImage($url, $depth = 0)
    {
        $uploadDir = __DIR__ . '/../uploads/question_images';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 15,
                'follow_location' => 1,
                'max_redirects' => 5,
                'header' => "User-Agent: Mozilla/5.0\r\nAccept: image/*,*/*;q=0.8\r\n"
            ],
            'ssl' => [
                'verify_peer' => false,
                'verify_peer_name' => false
            ]
        ]);

        $imageContents = @file_get_contents($url, false, $context);
        $responseHeaders = $http_response_header ?? [];

        if ($imageContents === false || $imageContents === '') {
            return null;
        }

        $contentType = '';
        foreach ($responseHeaders as $headerLine) {
            if (stripos($headerLine, 'Content-Type:') === 0) {
                $contentType = trim(substr($headerLine, strlen('Content-Type:')));
                break;
            }
        }

        $imageMeta = @getimagesizefromstring($imageContents);
        $isImageFromHeader = stripos($contentType, 'image/') === 0;
        $isImageFromBody = $imageMeta !== false;

        if (!$isImageFromHeader && !$isImageFromBody) {
            // If a web page URL is provided, try common metadata image tags.
            if ($depth < 1) {
                $metaImageUrl = $this->extractMetaImageUrl($imageContents, $url);
                if ($metaImageUrl) {
                    return $this->downloadRemoteImage($metaImageUrl, $depth + 1);
                }
            }
            return null;
        }

        $ext = 'jpg';
        if ($isImageFromBody && isset($imageMeta[2])) {
            $derivedExt = image_type_to_extension($imageMeta[2], false);
            if (!empty($derivedExt)) {
                $ext = $derivedExt;
            }
        } elseif (preg_match('/^image\/([a-z0-9.+-]+)/i', $contentType, $matches)) {
            $mimeExt = strtolower($matches[1]);
            if ($mimeExt === 'jpeg') {
                $mimeExt = 'jpg';
            } elseif ($mimeExt === 'svg+xml') {
                $mimeExt = 'svg';
            }
            $ext = preg_replace('/[^a-z0-9]/', '', $mimeExt) ?: 'jpg';
        }

        $fileName = 'remote_' . time() . '_' . mt_rand(1000, 9999) . '.' . $ext;
        $targetPath = $uploadDir . '/' . $fileName;

        if (file_put_contents($targetPath, $imageContents) === false) {
            return null;
        }

        return 'uploads/question_images/' . $fileName;
    }

    private function extractMetaImageUrl($html, $baseUrl)
    {
        $html = (string) $html;
        if ($html === '') {
            return null;
        }

        $patterns = [
            '/<meta[^>]+property=[\"\']og:image[\"\'][^>]+content=[\"\']([^\"\']+)[\"\']/i',
            '/<meta[^>]+content=[\"\']([^\"\']+)[\"\'][^>]+property=[\"\']og:image[\"\']/i',
            '/<meta[^>]+name=[\"\']twitter:image(?::src)?[\"\'][^>]+content=[\"\']([^\"\']+)[\"\']/i',
            '/<meta[^>]+content=[\"\']([^\"\']+)[\"\'][^>]+name=[\"\']twitter:image(?::src)?[\"\']/i'
        ];

        $candidate = null;
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $html, $matches)) {
                $candidate = trim((string) ($matches[1] ?? ''));
                if ($candidate !== '') {
                    break;
                }
            }
        }

        if ($candidate === null || $candidate === '') {
            return null;
        }

        if (preg_match('/^https?:\/\//i', $candidate)) {
            return $candidate;
        }

        // Resolve simple relative URLs against source URL.
        $parsed = parse_url($baseUrl);
        if (!$parsed || empty($parsed['scheme']) || empty($parsed['host'])) {
            return null;
        }

        $scheme = $parsed['scheme'];
        $host = $parsed['host'];

        if (strpos($candidate, '//') === 0) {
            return $scheme . ':' . $candidate;
        }

        if (strpos($candidate, '/') === 0) {
            return $scheme . '://' . $host . $candidate;
        }

        $basePath = isset($parsed['path']) ? dirname($parsed['path']) : '';
        if ($basePath === DIRECTORY_SEPARATOR || $basePath === '\\') {
            $basePath = '';
        }
        return $scheme . '://' . $host . rtrim($basePath, '/') . '/' . ltrim($candidate, '/');
    }

    private function logBlockedAttempt($title, $trainerId, $duplicates)
    {
        $logDir = __DIR__ . '/../storage/logs/';
        if (!is_dir($logDir))
            mkdir($logDir, 0755, true);

        $logFile = $logDir . 'blocked_exams.json';
        $logEntry = [
            'timestamp' => date('Y-m-d H:i:s'),
            'trainer_id' => $trainerId,
            'exam_title' => $title,
            'conflict_count' => count($duplicates),
            'conflicts' => $duplicates
        ];

        // Append to JSON log (read, decode, push, encode, save)
        // Or just append lines for speed on shared hosting
        // JSON array is nicer but file locking issues. Let's do JSON Lines (NDJSON)
        file_put_contents($logFile, json_encode($logEntry) . "\n", FILE_APPEND);
    }

    // Keep checkDuplicate for manual entry UI helper (Single Check) using new hash
    public function checkDuplicate($questionText, $category = null)
    {
        $hash = $this->generateHash($questionText);
        $sql = "SELECT q.question_text, e.title, e.created_at FROM ExamPortal_exam_questions q JOIN ExamPortal_exams e ON q.exam_id = e.id WHERE q.indexed_hash = ? LIMIT 1";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("s", $hash);
        $stmt->execute();
        if ($row = $stmt->get_result()->fetch_assoc()) {
            return [
                'is_duplicate' => true,
                'type' => 'exact',
                'similarity' => 100,
                'original_exam' => $row['title'],
                'original_date' => $row['created_at'],
                'matched_text' => $row['question_text']
            ];
        }
        return ['is_duplicate' => false];
    }
}
?>
