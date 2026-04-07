<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../controllers/ExamStudioController.php';

error_reporting(E_ALL);
ini_set('display_errors', '1');

$controller = new ExamStudioController($conn);
echo "controller_ok" . PHP_EOL;

$sample = [
    'question' => '[html]Solve this<br><img src="https://drive.google.com/file/d/1jZBRuE-fKVmnbTyP-46QytG9vJsTkNCq/view?usp=drive_link">',
    'options' => [
        'https://drive.google.com/file/d/AAA1111111111111111/view?usp=drive_link',
        'https://drive.google.com/file/d/BBB2222222222222222/view?usp=drive_link',
        'https://drive.google.com/file/d/CCC3333333333333333/view?usp=drive_link',
        'https://drive.google.com/file/d/DDD4444444444444444/view?usp=drive_link'
    ],
    'answer' => 'a',
    'image_path' => null
];

$ref = new ReflectionClass($controller);
$method = $ref->getMethod('createExamAtomic');
echo "method_ok" . PHP_EOL;

$result = $controller->validateBatch([$sample]);
echo json_encode($result) . PHP_EOL;
