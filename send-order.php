<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require __DIR__ . '/vendor/autoload.php';

header('Content-Type: application/json');

// Add as many admin emails as needed.
$adminEmails = [
    'shohag@goglobalbd.net',
    'asif@goglobalbd.net',
];

$fromEmail = 'shohag@goglobalbd.net';
$fromName  = 'ST Express Orders';

function respond(int $status, bool $success, string $message): void {
    http_response_code($status);
    echo json_encode(['success' => $success, 'message' => $message]);
    exit;
}

function clean_text(string $value): string {
    return trim(strip_tags($value));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(405, false, 'Invalid request method.');
}

$name = clean_text($_POST['name'] ?? '');
$emailRaw = trim($_POST['email'] ?? '');
$email = filter_var($emailRaw, FILTER_VALIDATE_EMAIL);
$phone = clean_text($_POST['phone'] ?? '');
$productLinkRaw = trim($_POST['product_link'] ?? '');
$productLink = filter_var($productLinkRaw, FILTER_VALIDATE_URL);

if ($name === '' || !$email || $phone === '' || !$productLink) {
    respond(422, false, 'Please fill in name, valid email, phone number, and product link.');
}

$imageTmp = null;
$imageName = null;
if (!empty($_FILES['product_image']['name'])) {
    if ($_FILES['product_image']['error'] !== UPLOAD_ERR_OK) {
        respond(422, false, 'Image upload failed. Please try another image.');
    }

    if ($_FILES['product_image']['size'] > 5 * 1024 * 1024) {
        respond(422, false, 'Image size must be 5MB or less.');
    }

    $allowedTypes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mimeType = finfo_file($finfo, $_FILES['product_image']['tmp_name']);
    finfo_close($finfo);

    if (!in_array($mimeType, $allowedTypes, true)) {
        respond(422, false, 'Only JPG, PNG, WEBP, or GIF images are allowed.');
    }

    $imageTmp = $_FILES['product_image']['tmp_name'];
    $imageName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $_FILES['product_image']['name']);
}

function make_mailer(): PHPMailer {
    global $fromEmail, $fromName;

    $mail = new PHPMailer(true);
    $mail->isSMTP();

    // Keep SMTP credentials on the server, not in JavaScript.
    // Set these in hosting environment variables or replace with your real SMTP values.
    $mail->Host       = getenv('SMTP_HOST') ?: 'smtp.yourdomain.com';
    $mail->SMTPAuth   = true;
    $mail->Username   = getenv('SMTP_USERNAME') ?: 'orders@stexpressltd.com';
    $mail->Password   = getenv('SMTP_PASSWORD') ?: 'CHANGE_THIS_PASSWORD';
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = (int) (getenv('SMTP_PORT') ?: 587);

    $mail->CharSet = 'UTF-8';
    $mail->setFrom($fromEmail, $fromName);
    $mail->isHTML(true);

    return $mail;
}

$orderHtml = "
    <h2>New Buy For Me Order Request</h2>
    <p><strong>Name:</strong> " . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . "</p>
    <p><strong>Email:</strong> " . htmlspecialchars($email, ENT_QUOTES, 'UTF-8') . "</p>
    <p><strong>Phone:</strong> " . htmlspecialchars($phone, ENT_QUOTES, 'UTF-8') . "</p>
    <p><strong>Product Link:</strong> <a href=\"" . htmlspecialchars($productLink, ENT_QUOTES, 'UTF-8') . "\">" . htmlspecialchars($productLink, ENT_QUOTES, 'UTF-8') . "</a></p>
";

try {
    // Mail to all admins.
    $adminMail = make_mailer();
    foreach ($adminEmails as $adminEmail) {
        $adminMail->addAddress($adminEmail);
    }
    $adminMail->addReplyTo($email, $name);
    $adminMail->Subject = 'New Buy For Me Order Request - ' . $name;
    $adminMail->Body = $orderHtml;
    $adminMail->AltBody = "New Buy For Me Order Request\nName: $name\nEmail: $email\nPhone: $phone\nProduct Link: $productLink";

    if ($imageTmp && $imageName) {
        $adminMail->addAttachment($imageTmp, $imageName);
    }

    $adminMail->send();

    // Confirmation mail to customer.
    $userMail = make_mailer();
    $userMail->addAddress($email, $name);
    $userMail->Subject = 'We received your ST Express order request';
    $userMail->Body = "
        <h2>Thank you, " . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . "!</h2>
        <p>We received your Buy For Me order request.</p>
        <p><strong>Product Link:</strong> <a href=\"" . htmlspecialchars($productLink, ENT_QUOTES, 'UTF-8') . "\">" . htmlspecialchars($productLink, ENT_QUOTES, 'UTF-8') . "</a></p>
        <p>Our team will review the product and send you a final quote soon.</p>
        <p>Regards,<br>ST Express</p>
    ";
    $userMail->AltBody = "Thank you, $name! We received your order request. Product Link: $productLink. Our team will send you a quote soon.";
    $userMail->send();

    respond(200, true, 'Order request submitted successfully.');
} catch (Exception $e) {
    error_log('Order mail error: ' . $e->getMessage());
    respond(500, false, 'Could not send email right now. Please contact support.');
}
