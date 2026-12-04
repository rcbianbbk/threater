<?php
// chatbot_api.php (Temporary local mock response)
header('Content-Type: application/json');

$data = json_decode(file_get_contents('php://input'), true);
$userMessage = strtolower(trim($data['message'] ?? ''));

if (empty($userMessage)) {
    echo json_encode(['reply' => 'Please type a message.']);
    exit;
}

// Simple logic to test chat without external API key
if (str_contains($userMessage, 'movie') || str_contains($userMessage, 'moviw')) {
    $reply = "We have many movies available. Visit the home page to explore the catalog and book a movie.";
} else if (str_contains($userMessage, 'hello') || str_contains($userMessage, 'hey')) {
    $reply = "Namaste! How can I help you today?";
} else {
    $reply = "Thanks for your question: '" . htmlspecialchars($data['message']) . "'. Welcome to Cinema World!";
}

echo json_encode(['reply' => $reply]);
?>