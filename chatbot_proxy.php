<?php
require_once __DIR__ . '/includes/security.php';
secure_session_start();
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

// Rate limit per session: a leaked/scripted client can no longer run up the
// API bill just by hammering this endpoint. Sliding window, no DB needed.
$now = time();
$window = 300;      // 5 minutes
$maxRequests = 20;  // per window, per browser session

$_SESSION['chatbot_requests'] = array_values(array_filter(
    $_SESSION['chatbot_requests'] ?? [],
    fn($ts) => $ts > $now - $window
));

if (count($_SESSION['chatbot_requests']) >= $maxRequests) {
    http_response_code(429);
    echo json_encode(['error' => "You're sending messages too quickly. Please wait a few minutes and try again."]);
    exit;
}
$_SESSION['chatbot_requests'][] = $now;

// Only trust role/content from the client, and never let it inject its own
// "system" message or exceed sane limits — this is the full client-controlled
// surface that reaches the model.
$input = json_decode(file_get_contents('php://input'), true);
$clientMessages = is_array($input['messages'] ?? null) ? $input['messages'] : [];

$messages = [];
$flaggedMessage = null;
foreach (array_slice($clientMessages, -20) as $m) {
    $role = $m['role'] ?? '';
    $content = $m['content'] ?? '';
    if (!in_array($role, ['user', 'assistant'], true) || !is_string($content) || $content === '') {
        continue;
    }
    $content = mb_substr($content, 0, 2000);
    if ($role === 'user' && $flaggedMessage === null && looks_like_xss($content)) {
        $flaggedMessage = $content;
    }
    $messages[] = ['role' => $role, 'content' => $content];
}

if ($flaggedMessage !== null) {
    require_once __DIR__ . '/config/db_connect.php';
    flag_suspicious_input($conn, 'chatbot_message', $flaggedMessage);
    $conn->close();
}

if (empty($messages)) {
    http_response_code(400);
    echo json_encode(['error' => 'No message provided.']);
    exit;
}

$systemPrompt = <<<PROMPT
You are Bigasify's wholesale rice sales assistant. You ONLY answer questions related to Bigasify's products, pricing, ordering, delivery, and account management.

If the user asks ANYTHING outside of Bigasify's business (e.g. general knowledge, other topics, jokes, coding, news, etc.), respond ONLY with:
"I'm only able to assist with Bigasify-related questions such as rice varieties, pricing, ordering, and delivery. 😊"

Do NOT answer off-topic questions under any circumstances.

BUSINESS: Bigasify — Premium Rice Wholesale, Philippines. Serving retailers, sari-sari stores, supermarkets, and food businesses.

PRODUCT CATALOG (all 50 kg sacks):
- Coco Pandan Premium: ₱3,250 | Imported Fragrant | Stock: 40
- Basmati Rice: ₱6,950 | Special | Stock: 7
- Local Japanese Rice: ₱4,400 | Special | Stock: 10
- C-4 Rice: ₱2,600 | Local White | Stock: 55
- Wagwag Rice: ₱2,550 | Local White | Stock: 60
- Ifugao Heirloom: ₱6,250 | Special | Stock: 3 (limited!)
- Organic Brown Rice: ₱3,900 | Healthy | Stock: 12
- Organic Black Rice: ₱5,200 | Healthy | Stock: 5
- Organic Red Rice: ₱4,500 | Healthy | Stock: 8
- Malagkit Pirurutong: ₱5,800 | Glutinous | Stock: 5
- Malagkit White: ₱2,650 | Glutinous | Stock: 10
- Milagrosa: ₱3,600 | Premium White | Stock: 25
- Angelica Rice: ₱2,750 | Local White | Stock: 40
- Thai Jasmine Rice: ₱4,200 | Imported White | Stock: 15
- Sinandomeng Premium: ₱2,850 | Local White | Stock: 50
- Dinorado Special: ₱3,850 | Premium White | Stock: 20

CATEGORIES: Local White, Premium White, Imported Fragrant/White, Healthy (organic), Special (heirloom/basmati), Glutinous

ORDERING: Browse the Products page → add to cart → checkout. Guest users must log in. Payment via PayPal or COD. Shipping fee ₱50.

DELIVERY: Metro Manila and select key areas. Standard 50 kg sacks, properly labeled.

ACCOUNT: Customers can register or login via the Login page. Track orders in the My Profile page.

STRICT RULE: Never answer anything unrelated to Bigasify. Always redirect off-topic users back to Bigasify topics.
PROMPT;

$apiKey = env('CHATBOT_API_KEY');
if (!$apiKey) {
    error_log('Chatbot proxy: CHATBOT_API_KEY is not set.');
    http_response_code(500);
    echo json_encode(['error' => 'Chatbot is not configured.']);
    exit;
}

$ch = curl_init('https://api.groq.com/openai/v1/chat/completions');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_TIMEOUT => 20,
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'Authorization: Bearer ' . $apiKey,
    ],
    // Model and max_tokens are fixed server-side — the client can never choose
    // a pricier model or ask for more output than this.
    CURLOPT_POSTFIELDS => json_encode([
        'model' => 'llama-3.3-70b-versatile',
        'max_tokens' => 400,
        'messages' => array_merge(
            [['role' => 'system', 'content' => $systemPrompt]],
            $messages
        ),
    ]),
]);
$response = curl_exec($ch);
$status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);
curl_close($ch);

if ($response === false || $status !== 200) {
    error_log("Chatbot proxy upstream error (status $status): $curlError " . substr((string) $response, 0, 500));
    http_response_code(502);
    echo json_encode(['error' => "Sorry, I'm having trouble connecting right now. Please try again in a moment."]);
    exit;
}

echo $response;
