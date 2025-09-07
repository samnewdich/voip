<?php
// save_transcript.php
$data = json_decode(file_get_contents("php://input"), true);

$role = $data['role'] ?? '';
$interviewId = $data['interviewId'] ?? '';
$transcript = $data['transcript'] ?? '';

// Example: Save into database (MySQL)
$pdo = new PDO("mysql:host=localhost;dbname=admissions", "root", "");
$stmt = $pdo->prepare("INSERT INTO interview_transcripts (interview_id, role, transcript, created_at) VALUES (?, ?, ?, NOW())");
$stmt->execute([$interviewId, $role, $transcript]);

echo json_encode(["status" => "ok"]);
?>