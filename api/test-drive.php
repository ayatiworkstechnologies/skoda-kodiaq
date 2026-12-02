<?php
// Server-side proxy for the test-drive form.
// Keeps the API key out of the browser and supports standard HTML form POSTs.

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Content-Type: application/json');
    echo json_encode(['message' => 'Method not allowed']);
    exit;
}

$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
$isJson = stripos($contentType, 'application/json') !== false;

if ($isJson) {
    header('Content-Type: application/json');
    $form = json_decode(file_get_contents('php://input'), true);
    if (!is_array($form)) {
        http_response_code(400);
        echo json_encode(['message' => 'Invalid request body.']);
        exit;
    }
} else {
    $form = $_POST;
}

if (!empty($form['website'])) {
    if ($isJson) {
        echo json_encode(['ok' => true]);
        exit;
    }
    header('Location: ../thank-you.html', true, 303);
    exit;
}

$endpoint = 'https://api.ayatiworks.com/api/v1/public/skoda-slavia/%C5%A1koda_kodiaq_-_book_a_test_drive/records';
$apiKey = 'cdf76e34f15e682a275ff49b5b4313fc209a3df302d2308b62547d381d8b4a3d';

$payload = [
    'full_name' => $form['name'] ?? null,
    'city' => $form['city'] ?? null,
    'email_address' => $form['email'] ?? null,
    'mobile_number' => $form['phone'] ?? null,
    'preferred_date' => $form['date'] ?? null,
    'preferred_time_slot' => $form['timeSlot'] ?? null,
    'marketing_consent' => !empty($form['offers']),
];

$ch = curl_init($endpoint);
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-API-Key: ' . $apiKey],
    CURLOPT_POSTFIELDS => json_encode($payload),
    CURLOPT_TIMEOUT => 20,
]);
$body = curl_exec($ch);
$status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$err = curl_error($ch);
curl_close($ch);

if ($body === false) {
    error_log('Test-drive API request failed: ' . $err);
    if ($isJson) {
        http_response_code(500);
        echo json_encode(['message' => 'Unable to submit your request. Please try again.']);
        exit;
    }
    renderHtmlError(500, 'Unable to submit your request. Please try again.');
}

$result = json_decode($body, true);
if (!is_array($result)) {
    $result = ['message' => 'The test-drive service returned an invalid response.'];
}
if ($status >= 400 && isset($result['details']['fields'][0])) {
    $f = $result['details']['fields'][0];
    $result['message'] = ($f['field'] ?? 'Request') . ': ' . ($f['message'] ?? 'Validation failed');
}

if ($isJson) {
    http_response_code($status ?: 500);
    echo json_encode($result);
    exit;
}

if ($status >= 200 && $status < 300) {
    header('Location: ../thank-you.html', true, 303);
    exit;
}

$message = $result['message'] ?? $result['detail'] ?? $result['error'] ?? 'Unable to submit your request. Please try again.';
renderHtmlError($status ?: 500, (string) $message);

function renderHtmlError(int $status, string $message): void
{
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    $safeMessage = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    echo <<<HTML
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Request Error | Škoda Kodiaq</title>
  <link rel="icon" type="image/png" sizes="300x300" href="../images/skoda-fav.png">
  <link rel="stylesheet" href="../css/styles.css">
</head>
<body>
  <main class="thank-you-page">
    <section class="thank-you-card" aria-labelledby="error-title">
      <p class="thank-you-eyebrow">BOOKING ISSUE</p>
      <h1 id="error-title">Unable to send your request.</h1>
      <p class="thank-you-copy">{$safeMessage}</p>
      <div class="thank-you-next">
        <span>Please check your details</span>
        <p>Return to the page and submit the test-drive form again, or call us directly.</p>
      </div>
      <a class="pill pill-primary thank-you-button" href="../index.html">Back to Kodiaq</a>
    </section>
  </main>
</body>
</html>
HTML;
    exit;
}
