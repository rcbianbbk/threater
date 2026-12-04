<?php
header('Content-Type: application/json');

// Get POST data
$data = json_decode(file_get_contents('php://input'), true);
$userMessage = is_array($data) && isset($data['message']) && is_string($data['message'])
    ? trim($data['message'])
    : '';

if (empty($userMessage)) {
    echo json_encode(['reply' => 'Please enter a message!']);
    exit;
}

if (strlen($userMessage) > 2000) {
    http_response_code(400);
    echo json_encode(['reply' => 'Please keep your message under 2,000 characters.']);
    exit;
}

$apiKey = getenv('GEMINI_API_KEY');
if (!is_string($apiKey) || trim($apiKey) === '') {
    error_log('Chatbot service is unavailable because GEMINI_API_KEY is not configured.');
    http_response_code(503);
    echo json_encode(['reply' => 'The chatbot is temporarily unavailable. Please try again later.']);
    exit;
}
$apiKey = trim($apiKey);

if (!function_exists('curl_init')) {
    error_log('Chatbot service is unavailable because the PHP cURL extension is not enabled.');
    http_response_code(503);
    echo json_encode(['reply' => 'The chatbot is temporarily unavailable. Please try again later.']);
    exit;
}

$url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=" . $apiKey;

// Configure the chatbot as the theater's customer support assistant.
$payload = [
    "contents" => [
        [
            "parts" => [
                ["text" => "You are CineWorld Concierge, a customer support chatbot for a cinema located at Durbar Marg, Kathmandu, Nepal. Answer politely in natural English about movies, ticket booking, payment methods (eSewa/Khalti), refunds, and location. User's question: " . $userMessage]
            ]
        ]
    ]
];

$ch = curl_init($url);
if ($ch === false) {
    error_log('Chatbot request could not be initialized.');
    http_response_code(503);
    echo json_encode(['reply' => 'The chatbot is temporarily unavailable. Please try again later.']);
    exit;
}

$encoded_payload = json_encode($payload);
if ($encoded_payload === false) {
    error_log('Chatbot request could not be encoded as JSON.');
    http_response_code(500);
    echo json_encode(['reply' => 'Unable to process your message. Please try again.']);
    exit;
}

curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $encoded_payload,
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_TIMEOUT => 15,
]);

$response = curl_exec($ch);
$curl_error = curl_error($ch);
$http_status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if (!is_string($response) || $response === '' || $http_status < 200 || $http_status >= 300) {
    error_log('Chatbot request failed: ' . ($curl_error !== '' ? $curl_error : 'HTTP ' . $http_status));
    http_response_code(502);
    echo json_encode(['reply' => 'Sorry, I am having trouble connecting right now.']);
    exit;
}

$result = json_decode($response, true);
$bot_reply = $result['candidates'][0]['content']['parts'][0]['text'] ?? null;
if (!is_string($bot_reply) || trim($bot_reply) === '') {
    error_log('Chatbot response did not contain a reply.');
    http_response_code(502);
    echo json_encode(['reply' => 'Sorry, I am having trouble connecting right now.']);
    exit;
}

echo json_encode(['reply' => $bot_reply]);
?>