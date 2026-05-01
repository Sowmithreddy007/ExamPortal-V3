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
    private $hashVersion = 'v2';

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

        $difficultyColCheck = $this->conn->query("SHOW COLUMNS FROM ExamPortal_exam_questions LIKE 'difficulty_level'");
        if ($difficultyColCheck && $difficultyColCheck->num_rows === 0) {
            $this->conn->query("ALTER TABLE ExamPortal_exam_questions ADD COLUMN difficulty_level VARCHAR(20) DEFAULT 'Medium'");
        }

        $this->backfillQuestionHashes();
    }

    private function backfillQuestionHashes()
    {
        $markerDir = __DIR__ . '/../storage/cache';
        if (!is_dir($markerDir)) {
            mkdir($markerDir, 0755, true);
        }

        $markerFile = $markerDir . '/exam_question_hash_' . $this->hashVersion . '.done';
        if (file_exists($markerFile)) {
            return;
        }

        $result = $this->conn->query("SELECT id, question_text, option_a, option_b, option_c, option_d, correct_answer, image_path FROM ExamPortal_exam_questions");
        if (!$result) {
            return;
        }

        $stmt = $this->conn->prepare("UPDATE ExamPortal_exam_questions SET indexed_hash = ? WHERE id = ?");
        if (!$stmt) {
            return;
        }

        while ($row = $result->fetch_assoc()) {
            $hash = $this->generateHash(
                $row['question_text'] ?? '',
                $row['image_path'] ?? null,
                [
                    $row['option_a'] ?? '',
                    $row['option_b'] ?? '',
                    $row['option_c'] ?? '',
                    $row['option_d'] ?? ''
                ],
                $row['correct_answer'] ?? ''
            );
            $questionId = intval($row['id']);
            $stmt->bind_param("si", $hash, $questionId);
            $stmt->execute();
        }

        $stmt->close();

        @file_put_contents($markerFile, date('c'));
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
    public function generateHash($text, $imagePath = null, $options = [], $correctAnswer = null)
    {
        $normalizedText = $this->normalizeContent($text);
        $normalizedImage = $this->normalizeImageIdentity($imagePath);
        $inlineImageKeys = $this->extractInlineImageIdentities($text);
        $optionFingerprint = $this->buildOptionFingerprint($options);
        $correctAnswer = strtolower(trim((string) $correctAnswer));

        return sha1(
            $normalizedText
            . '|img:' . ($normalizedImage ?? 'none')
            . '|inline:' . implode(',', $inlineImageKeys)
            . '|opts:' . $optionFingerprint
            . '|ans:' . $correctAnswer
        );
    }

    private function extractInlineImageIdentities($text)
    {
        $text = (string) $text;
        $matches = [];
        $sources = [];

        if (preg_match_all('/\[\[\s*image\s*:\s*([^\]]+)\]\]/i', $text, $matches)) {
            $sources = array_merge($sources, $matches[1]);
        }

        if (preg_match_all('/<img[^>]+src=["\']([^"\']+)["\']/i', $text, $matches)) {
            $sources = array_merge($sources, $matches[1]);
        }

        if (preg_match_all('/(?:^|\n)\s*image\s*:\s*(\S+)/i', $text, $matches)) {
            $sources = array_merge($sources, $matches[1]);
        }

        $identities = [];
        foreach ($sources as $source) {
            $identity = $this->normalizeImageIdentity($source);
            if ($identity !== null) {
                $identities[] = $identity;
            }
        }

        $identities = array_values(array_unique($identities));
        sort($identities);
        return $identities;
    }

    private function buildOptionFingerprint($options)
    {
        if (!is_array($options)) {
            $options = [];
        }

        $normalizedOptions = [];
        foreach ($options as $option) {
            $option = trim((string) $option);
            if ($option === '') {
                $normalizedOptions[] = '';
                continue;
            }

            $inlineImageKeys = $this->extractInlineImageIdentities($option);
            $normalizedOptions[] = $this->normalizeContent($option) . '|img:' . implode(',', $inlineImageKeys);
        }

        return implode('||', $normalizedOptions);
    }

    private function normalizeImageIdentity($imagePath)
    {
        $imagePath = trim((string) $imagePath);
        if ($imagePath === '') {
            return null;
        }

        if (preg_match('/^https?:\/\//i', $imagePath)) {
            $directDriveUrl = $this->convertGoogleDriveToDirectImageUrl($imagePath);
            if ($directDriveUrl !== null) {
                $imagePath = $directDriveUrl;
            }
            return 'url:' . sha1(strtolower(trim($imagePath)));
        }

        $normalizedPath = str_replace('\\', '/', $imagePath);
        $absolutePath = $normalizedPath;
        if (!preg_match('/^[A-Za-z]:\//', $absolutePath) && strpos($absolutePath, '/') !== 0) {
            $absolutePath = realpath(__DIR__ . '/../' . ltrim($normalizedPath, '/'));
        }

        if (is_string($absolutePath) && $absolutePath !== '' && is_file($absolutePath)) {
            $fileHash = @sha1_file($absolutePath);
            if (is_string($fileHash) && $fileHash !== '') {
                return 'file:' . $fileHash;
            }
        }

        return 'path:' . sha1(strtolower($normalizedPath));
    }

    private function isImageDuplicate($leftImagePath, $rightImagePath)
    {
        $leftKey = $this->normalizeImageIdentity($leftImagePath);
        $rightKey = $this->normalizeImageIdentity($rightImagePath);

        if ($leftKey === null && $rightKey === null) {
            return true;
        }

        if ($leftKey === null || $rightKey === null) {
            return false;
        }

        return hash_equals($leftKey, $rightKey);
    }

    /**
     * Atomic Validation: Check a batch of hashes against DB
     * Returns array of duplicate objects { text, hash, original_exam, original_date }
     */
    public function validateBatch($questionsData)
    {
        $duplicates = [];
        $incoming = [];
        $hashesToCheck = [];
        $hashToIncomingIndexes = [];

        foreach ($questionsData as $idx => $q) {
            $questionText = $q['question'] ?? '';
            $imagePath = $q['image_path'] ?? null;
            $options = $q['options'] ?? [];
            $correctAnswer = $q['answer'] ?? '';
            $questionHash = $this->generateHash($questionText, $imagePath, $options, $correctAnswer);
            $legacyHash = $this->generateHash($questionText, null);
            $normalizedText = $this->normalizeContent($questionText);

            $incoming[$idx] = [
                'text' => $questionText,
                'image_path' => $imagePath,
                'normalized_text' => $normalizedText,
                'question_hash' => $questionHash
            ];

            foreach ([$questionHash, $legacyHash] as $hash) {
                if (!isset($hashToIncomingIndexes[$hash])) {
                    $hashToIncomingIndexes[$hash] = [];
                }
                $hashToIncomingIndexes[$hash][] = $idx;
                $hashesToCheck[$hash] = "'" . $this->conn->real_escape_string($hash) . "'";
            }
        }

        if (empty($hashesToCheck)) {
            return [];
        }

        $chunks = array_chunk(array_values($hashesToCheck), 100);
        $seenDuplicateKeys = [];

        foreach ($chunks as $chunk) {
            $hashList = implode(',', $chunk);
            $sql = "SELECT q.indexed_hash, q.question_text, q.image_path, e.title, e.created_at
                    FROM ExamPortal_exam_questions q
                    JOIN ExamPortal_exams e ON q.exam_id = e.id
                    WHERE q.indexed_hash IN ($hashList)";

            $result = $this->conn->query($sql);
            if (!$result) {
                continue;
            }

            while ($row = $result->fetch_assoc()) {
                $matchedHash = $row['indexed_hash'] ?? '';
                if ($matchedHash === '' || !isset($hashToIncomingIndexes[$matchedHash])) {
                    continue;
                }

                $dbNormalizedText = $this->normalizeContent($row['question_text'] ?? '');
                foreach ($hashToIncomingIndexes[$matchedHash] as $incomingIndex) {
                    $candidate = $incoming[$incomingIndex];
                    if ($candidate['normalized_text'] !== $dbNormalizedText) {
                        continue;
                    }

                    if (!$this->isImageDuplicate($candidate['image_path'], $row['image_path'] ?? null)) {
                        continue;
                    }

                    $dedupeKey = $candidate['question_hash'] . '|' . ($row['indexed_hash'] ?? '') . '|' . ($row['title'] ?? '');
                    if (isset($seenDuplicateKeys[$dedupeKey])) {
                        continue;
                    }
                    $seenDuplicateKeys[$dedupeKey] = true;

                    $duplicates[] = [
                        'text' => $candidate['text'],
                        'question_hash' => $candidate['question_hash'],
                        'matched_text' => $row['question_text'],
                        'original_exam' => $row['title'],
                        'original_date' => $row['created_at']
                    ];
                }
            }
        }

        return $duplicates;
    }

    /**
     * Create Exam with ATOMIC validation
     * - If ANY duplicates found (internal or external), aborts.
     * - Returns array result: { success: bool, id: int|null, error: string|null, duplicates: array }
     */
    public function createExamAtomic($title, $duration, $trainerId, $questions = [], $filePath = null, $fileOriginalName = null, $defaultCategory = 'General', $imageFiles = null, $allowDuplicates = false)
    {
        // 1. Collect All Questions into a standard format
        $allQuestions = [];
        $uploadedImages = $this->prepareUploadedImages($imageFiles);
        $defaultCategory = trim((string) $defaultCategory) !== '' ? trim((string) $defaultCategory) : 'Technical';

        // Manual Questions
        if (!empty($questions)) {
            foreach ($questions as $q) {
                $manualImage = $this->resolveImagePath($q['image_path'] ?? null, $uploadedImages);
                // Ensure array structure
                $allQuestions[] = [
                    'question' => $q['question'],
                    'options' => $q['options'],
                    'answer' => $q['answer'],
                    'category' => $q['category'] ?? $defaultCategory,
                    'difficulty' => $this->normalizeDifficulty($q['difficulty'] ?? null, 'Medium'),
                    'image_path' => $manualImage
                ];
            }
        }

        // File Import (Read everything into memory? For 2000 rows, it's fine for arrays, just not objects)
        // We need all content to validate before creating.
        if ($filePath) {
            $fileQuestions = $this->readQuestionsFromFile($filePath, $defaultCategory, $uploadedImages, $fileOriginalName);
            $allQuestions = array_merge($allQuestions, $fileQuestions);
        }

        if (empty($allQuestions)) {
            return ['success' => false, 'error' => "No questions provided."];
        }

        foreach ($allQuestions as &$question) {
            $question['question_hash'] = $this->generateHash(
                $question['question'] ?? '',
                $question['image_path'] ?? null,
                $question['options'] ?? [],
                $question['answer'] ?? ''
            );
        }
        unset($question);

        // 2. Internal Deduplication Check
        $paramHashes = [];
        $internalDuplicates = [];
        foreach ($allQuestions as $q) {
            $h = $q['question_hash'];
            if (isset($paramHashes[$h])) {
                $internalDuplicates[] = [
                    'text' => $q['question'],
                    'question_hash' => $h,
                    'error' => 'Duplicate within submission'
                ];
            } else {
                $paramHashes[$h] = true;
            }
        }

        if (!$allowDuplicates && !empty($internalDuplicates)) {
            $this->logBlockedAttempt($title, $trainerId, $internalDuplicates);
            return ['success' => false, 'error' => "Duplicates found within the submission.", 'duplicates' => $internalDuplicates, 'parsed_questions' => $allQuestions];
        }

        // 3. External Database Check (Atomic)
        $dbDuplicates = $allowDuplicates ? [] : $this->validateBatch($allQuestions);

        if (!$allowDuplicates && !empty($dbDuplicates)) {
            $this->logBlockedAttempt($title, $trainerId, $dbDuplicates);
            return ['success' => false, 'error' => "Questions already exist in other exams.", 'duplicates' => $dbDuplicates, 'parsed_questions' => $allQuestions];
        }

        // 4. Create Exam & Insert (atomic: never leave an exam with zero failed question inserts)
        $transactionStarted = false;
        try {
            $this->conn->begin_transaction();
            $transactionStarted = true;

            $examId = $this->createExam($title, $duration, $trainerId);
            if (!$examId) {
                $this->conn->rollback();
                return ['success' => false, 'error' => "Database error creating exam record."];
            }

            $count = 0;
            foreach ($allQuestions as $q) {
                $inserted = $this->addQuestion(
                    $examId,
                    $q['question'],
                    $q['options'][0],
                    $q['options'][1],
                    $q['options'][2],
                    $q['options'][3],
                    $q['answer'],
                    $q['category'],
                    $q['difficulty'] ?? 'Medium',
                    $q['image_path'] ?? null
                );

                if (!$inserted) {
                    throw new Exception("Question insert failed.");
                }
                $count++;
            }

            $this->conn->commit();
            return ['success' => true, 'id' => $examId, 'count' => $count];
        } catch (Exception $e) {
            if ($transactionStarted) {
                $this->conn->rollback();
            }
            return ['success' => false, 'error' => "Failed to save exam questions. Please verify the GIFT format/options and try again."];
        }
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

    public function addQuestion($examId, $text, $optA, $optB, $optC, $optD, $answer, $category, $difficulty = 'Medium', $imagePath = null)
    {
        $hash = $this->generateHash($text, $imagePath, [$optA, $optB, $optC, $optD], $answer);
        $difficulty = $this->normalizeDifficulty($difficulty, 'Medium');
        $sql = "INSERT INTO ExamPortal_exam_questions (exam_id, question_text, option_a, option_b, option_c, option_d, correct_answer, category, difficulty_level, indexed_hash, image_path) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("issssssssss", $examId, $text, $optA, $optB, $optC, $optD, $answer, $category, $difficulty, $hash, $imagePath);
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
    public function readQuestionsFromFile($filePath, $defaultCategory, $uploadedImages = [], $fileOriginalName = null)
    {
        $questions = [];
        $originalName = strtolower(trim((string) $fileOriginalName));
        $ext = pathinfo($originalName, PATHINFO_EXTENSION);

        if ($ext === 'zip') {
            return $this->extractAndProcessZip($filePath, $defaultCategory, $uploadedImages, $originalName);
        }

        // Primary mode: GIFT file parsing.
        if (in_array($ext, ['gift', 'txt', 'quiz'], true) || $ext === '') {
            $questions = $this->readGiftQuestionsFromFile($filePath, $defaultCategory, $uploadedImages);
            if (!empty($questions)) {
                return $questions;
            }
        }

        // Backward compatibility: keep legacy CSV/XLSX parser for existing trainers.
        try {
            $fileType = IOFactory::identify($filePath);
            $reader = IOFactory::createReader($fileType);
            $reader->setReadDataOnly(false);
            $spreadsheet = $reader->load($filePath);
            $sheet = $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray();
            $embeddedImageByRow = $this->extractEmbeddedImagesByRow($sheet);

            $isHeader = true;
            foreach ($rows as $sheetRowIndex => $row) {
                if (!isset($row[0])) {
                    continue;
                }

                $text = trim($row[1] ?? '');
                if ($text === '') {
                    continue;
                }

                if ($isHeader && stripos(trim($row[1] ?? ''), 'Question Text') !== false) {
                    $isHeader = false;
                    continue;
                }
                $isHeader = false;

                $rowIndex = intval($sheetRowIndex) + 1;
                $resolvedImage = $this->resolveImagePath(trim($row[2] ?? ''), $uploadedImages);
                if ($resolvedImage === null && isset($embeddedImageByRow[$rowIndex])) {
                    $resolvedImage = $embeddedImageByRow[$rowIndex];
                }

                $questions[] = [
                    'question' => $text,
                    'options' => [trim($row[3] ?? ''), trim($row[4] ?? ''), trim($row[5] ?? ''), trim($row[6] ?? '')],
                    'answer' => strtolower(trim($row[7] ?? '')),
                    'category' => $defaultCategory,
                    'difficulty' => $this->normalizeDifficulty(trim($row[8] ?? ''), 'Medium'),
                    'image_path' => $resolvedImage
                ];
            }
        } catch (Exception $e) {
            // If the uploaded file is not spreadsheet-compatible and not valid GIFT, return empty.
            return [];
        }

        return $questions;
    }

    private function extractAndProcessZip($filePath, $defaultCategory, $uploadedImages, $fileOriginalName)
    {
        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            return [];
        }

        $tempDir = __DIR__ . '/../uploads/temp_zip_' . uniqid();
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $zip->extractTo($tempDir);
        $zip->close();

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tempDir));
        $mainGiftFile = null;
        $imageFiles = [];

        foreach ($iterator as $file) {
            if ($file->isDir()) continue;

            $ext = strtolower($file->getExtension());
            if (in_array($ext, ['gift', 'txt', 'quiz'])) {
                if ($mainGiftFile === null) {
                    $mainGiftFile = $file->getPathname();
                }
            } elseif (in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'webp'])) {
                $imageFiles[] = $file->getPathname();
            }
        }

        if (!$mainGiftFile) {
            $this->deleteDirectory($tempDir);
            return [];
        }

        $uploadDir = __DIR__ . '/../uploads/question_images';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        foreach ($imageFiles as $imgPath) {
            $baseName = basename($imgPath);
            $cleanName = preg_replace('/[^A-Za-z0-9._-]/', '_', $baseName);
            $targetName = time() . '_' . mt_rand(1000, 9999) . '_' . $cleanName;
            $targetPath = $uploadDir . '/' . $targetName;

            if (rename($imgPath, $targetPath)) {
                $storedPath = 'uploads/question_images/' . $targetName;
                $uploadedImages[$baseName] = $storedPath;
                $uploadedImages[$cleanName] = $storedPath;
            }
        }

        $questions = $this->readQuestionsFromFile($mainGiftFile, $defaultCategory, $uploadedImages, basename($mainGiftFile));

        $this->deleteDirectory($tempDir);

        return $questions;
    }

    private function deleteDirectory($dir) {
        if (!file_exists($dir)) return true;
        if (!is_dir($dir) || is_link($dir)) return unlink($dir);
        foreach (scandir($dir) as $item) {
            if ($item == '.' || $item == '..') continue;
            if (!$this->deleteDirectory($dir . "/" . $item)) {
                chmod($dir . "/" . $item, 0777);
                if (!$this->deleteDirectory($dir . "/" . $item)) return false;
            }
        }
        return rmdir($dir);
    }

    private function readGiftQuestionsFromFile($filePath, $defaultCategory, $uploadedImages = [])
    {
        $contents = @file_get_contents($filePath);
        if (!is_string($contents) || trim($contents) === '') {
            return [];
        }

        // Strip UTF-8 BOM if present.
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents);
        $blocks = $this->splitGiftBlocks($contents);
        $questions = [];

        foreach ($blocks as $block) {
            $parsed = $this->parseGiftQuestionBlock($block, $defaultCategory, $uploadedImages);
            if ($parsed !== null) {
                $questions[] = $parsed;
            }
        }

        return $questions;
    }

    private function splitGiftBlocks($contents)
    {
        $contents = str_replace(["\r\n", "\r"], "\n", (string) $contents);
        $lines = explode("\n", $contents);
        $blocks = [];
        $current = [];

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' && !empty($current)) {
                $blocks[] = implode("\n", $current);
                $current = [];
                continue;
            }

            if ($trimmed === '') {
                continue;
            }

            if (strpos($trimmed, '//') === 0) {
                continue;
            }

            $current[] = $line;
        }

        if (!empty($current)) {
            $blocks[] = implode("\n", $current);
        }

        return $blocks;
    }

    private function parseGiftQuestionBlock($block, $defaultCategory, $uploadedImages = [])
    {
        $block = trim((string) $block);
        if ($block === '' || stripos($block, '$CATEGORY:') === 0) {
            return null;
        }

        $title = null;
        if (preg_match('/^::([^:]+)::\s*(.*)$/s', $block, $matches)) {
            $title = trim($matches[1]);
            $block = trim($matches[2]);
        }

        if (!preg_match('/^(.*)\{(.*)\}(.*)$/s', $block, $parts)) {
            return null;
        }

        $questionText = trim($parts[1]);
        $choiceSpec = trim($parts[2]);
        $tailSpec = trim($parts[3]);
        $difficulty = 'Medium';
        $category = $defaultCategory;

        if (preg_match('/#\s*difficulty\s*:\s*([^\n#]+)/i', $tailSpec, $diffMatch)) {
            $difficulty = $this->normalizeDifficulty(trim($diffMatch[1]), 'Medium');
        }

        if (preg_match('/#\s*category\s*:\s*([^\n#]+)/i', $tailSpec, $catMatch)) {
            $category = trim($catMatch[1]);
        } elseif (preg_match('/#\s*topic\s*:\s*([^\n#]+)/i', $tailSpec, $topMatch)) {
            $category = trim($topMatch[1]);
        }

        // Optional GIFT-style title fallback if question text is omitted.
        if ($questionText === '' && $title !== null) {
            $questionText = $title;
        }

        $imageSpec = $this->extractImageSpecFromGiftQuestion($questionText);
        $questionText = trim(preg_replace('/\[\[\s*image\s*:\s*[^\]]+\s*\]\]/i', '', $questionText));
        $questionText = trim(preg_replace('/\[\s*image\s*:\s*[^\]]+\s*\]/i', '', $questionText));
        $questionText = trim(preg_replace('/(?:^|\n)\s*image\s*:\s*\S+\s*$/im', '', $questionText));

        if ($questionText === '') {
            return null;
        }

        $choices = $this->parseGiftChoices($choiceSpec);
        if (count($choices) < 2) {
            return null;
        }

        $options = [];
        $correctIndex = null;
        foreach ($choices as $idx => $choice) {
            if (count($options) >= 4) {
                break;
            }
            $options[] = $choice['text'];
            if ($choice['is_correct']) {
                $correctIndex = count($options) - 1;
            }
        }

        if ($correctIndex === null) {
            return null;
        }

        while (count($options) < 4) {
            $options[] = '';
        }

        $answers = ['a', 'b', 'c', 'd'];
        $resolvedImage = $this->resolveImagePath((string) $imageSpec, $uploadedImages);

        return [
            'question' => $this->unescapeGiftText($questionText),
            'options' => array_map([$this, 'unescapeGiftText'], $options),
            'answer' => $answers[$correctIndex] ?? 'a',
            'category' => $category,
            'difficulty' => $difficulty,
            'image_path' => $resolvedImage
        ];
    }

    private function normalizeDifficulty($value, $fallback = 'Medium')
    {
        $normalized = strtolower(trim((string) $value));
        if ($normalized === 'easy') {
            return 'Easy';
        }
        if ($normalized === 'hard') {
            return 'Hard';
        }
        if ($normalized === 'medium') {
            return 'Medium';
        }
        return $fallback;
    }

    private function parseGiftChoices($choiceSpec)
    {
        $choiceSpec = trim((string) $choiceSpec);
        $len = strlen($choiceSpec);
        $choices = [];
        $currentMarker = null;
        $buffer = '';
        $escaped = false;
        $inHtmlTag = false;
        $htmlQuote = null;

        for ($i = 0; $i < $len; $i++) {
            $ch = $choiceSpec[$i];

            if ($escaped) {
                $buffer .= $ch;
                $escaped = false;
                continue;
            }

            if ($ch === '\\') {
                $escaped = true;
                $buffer .= $ch;
                continue;
            }

            if ($inHtmlTag) {
                if (($ch === '"' || $ch === "'")) {
                    if ($htmlQuote === $ch) {
                        $htmlQuote = null;
                    } elseif ($htmlQuote === null) {
                        $htmlQuote = $ch;
                    }
                } elseif ($ch === '>' && $htmlQuote === null) {
                    $inHtmlTag = false;
                }
            } elseif ($ch === '<') {
                $inHtmlTag = true;
            }

            $prevChar = $i > 0 ? $choiceSpec[$i - 1] : '';
            $isChoiceMarker = ($ch === '=' || $ch === '~')
                && !$inHtmlTag
                && ($i === 0 || preg_match('/\s/', $prevChar));

            if ($isChoiceMarker) {
                if ($currentMarker !== null) {
                    $text = trim($buffer);
                    if ($text !== '') {
                        $text = preg_replace('/#.*$/s', '', $text);
                        $choices[] = [
                            'text' => trim($text),
                            'is_correct' => ($currentMarker === '=')
                        ];
                    }
                }

                $currentMarker = $ch;
                $buffer = '';
                continue;
            }

            $buffer .= $ch;
        }

        if ($currentMarker !== null) {
            $text = trim($buffer);
            if ($text !== '') {
                $text = preg_replace('/#.*$/s', '', $text);
                $choices[] = [
                    'text' => trim($text),
                    'is_correct' => ($currentMarker === '=')
                ];
            }
        }

        return $choices;
    }

    private function extractImageSpecFromGiftQuestion($questionText)
    {
        $questionText = (string) $questionText;

        if (preg_match('/\[\[\s*image\s*:\s*([^\]\s]+)[^\]]*\]\]/i', $questionText, $m)) {
            return trim($m[1]);
        }

        if (preg_match('/\[\s*image\s*:\s*([^\]\s]+)[^\]]*\]/i', $questionText, $m)) {
            return trim($m[1]);
        }

        if (preg_match('/(?:^|\n)\s*image\s*:\s*(\S+)/i', $questionText, $m)) {
            return trim($m[1]);
        }

        return null;
    }

    private function unescapeGiftText($text)
    {
        $text = (string) $text;
        $text = str_replace(['\\~', '\\=', '\\{', '\\}', '\\#', '\\:'], ['~', '=', '{', '}', '#', ':'], $text);
        return trim($text);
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
            $directDriveUrl = $this->convertGoogleDriveToDirectImageUrl($imageSpec);
            if ($directDriveUrl !== null) {
                $imageSpec = $directDriveUrl;
            }

            $downloadedPath = $this->downloadRemoteImage($imageSpec);
            if ($downloadedPath) {
                return $downloadedPath;
            }

            // Keep remote URL when it appears renderable by the browser.
            if ($this->isLikelyRenderableImageUrl($imageSpec)) {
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

    private function convertGoogleDriveToDirectImageUrl($url)
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }

        if (!preg_match('/drive\.google\.com|docs\.google\.com/i', $url)) {
            return null;
        }

        $fileId = $this->extractGoogleDriveFileId($url);
        if ($fileId === null) {
            return null;
        }

        return 'https://drive.google.com/uc?export=view&id=' . rawurlencode($fileId);
    }

    private function extractGoogleDriveFileId($url)
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }

        if (preg_match('~/(?:file/d|thumbnail)\s*/\s*([a-zA-Z0-9_-]{10,})~x', $url, $matches)) {
            return $matches[1];
        }

        $parts = parse_url($url);
        if (!is_array($parts)) {
            return null;
        }

        $query = [];
        if (!empty($parts['query'])) {
            parse_str($parts['query'], $query);
        }

        if (!empty($query['id']) && preg_match('/^[a-zA-Z0-9_-]{10,}$/', $query['id'])) {
            return $query['id'];
        }

        return null;
    }

    private function isLikelyRenderableImageUrl($url)
    {
        $url = trim((string) $url);
        if ($url === '') {
            return false;
        }

        if (preg_match('/\.(png|jpe?g|gif|webp|bmp|svg)(\?.*)?$/i', $url)) {
            return true;
        }

        // Google Drive direct-view URLs can render without file extensions.
        if (preg_match('/drive\.google\.com\/uc\?/i', $url)) {
            return true;
        }

        return false;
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
        $hash = $this->generateHash($questionText, null);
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
