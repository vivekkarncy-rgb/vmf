<?php
header('Content-Type: application/json; charset=UTF-8');
header('Access-Control-Allow-Origin: https://vmffinance.com');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Accept');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$configPath = __DIR__ . '/mail-config.php';
if (!file_exists($configPath)) {
    http_response_code(503);
    echo json_encode(['success' => false, 'message' => 'SMTP config missing']);
    exit;
}

$config = require $configPath;
$smtpHost = $config['host'] ?? 'smtp.office365.com';
$smtpPort = (int)($config['port'] ?? 587);
$smtpUser = $config['username'] ?? 'info@vmffinance.com';
$smtpPass = $config['password'] ?? '';
$toEmail  = $config['to'] ?? 'info@vmffinance.com';
$graphTenant = $config['graph_tenant_id'] ?? '';
$graphClient = $config['graph_client_id'] ?? '';
$graphSecret = $config['graph_client_secret'] ?? '';

if (!$smtpUser || (!$smtpPass && (!$graphTenant || !$graphClient || !$graphSecret))) {
    http_response_code(503);
    echo json_encode(['success' => false, 'message' => 'Mail credentials missing']);
    exit;
}

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid JSON payload']);
    exit;
}

$subject = isset($data['_subject']) ? strip_tags(trim($data['_subject'])) : 'New VMF Finance Enquiry';
$replyTo = isset($data['_replyto']) && filter_var($data['_replyto'], FILTER_VALIDATE_EMAIL)
    ? $data['_replyto']
    : $toEmail;
$channel = isset($data['Channel']) ? htmlspecialchars($data['Channel'], ENT_QUOTES, 'UTF-8') : 'Website Enquiry';

date_default_timezone_set('Asia/Kolkata');
$year = date('Y');
$submittedAt = date('d M Y, h:i A') . ' IST';

$rawCode = isset($data['Channel_Code']) ? strtoupper(trim((string)$data['Channel_Code'])) : '';
if (!in_array($rawCode, ['CF', 'CB', 'PF'], true)) {
    if (stripos($channel, 'Chatbot') !== false) {
        $rawCode = 'CB';
    } elseif (stripos($channel, 'Popup') !== false || stripos($channel, 'Product') !== false) {
        $rawCode = 'PF';
    } else {
        $rawCode = 'CF';
    }
}

function nextVmfReference($dir, $year, $code) {
    $counterFile = $dir . '/ref-counters.json';
    $key = $year . '_' . $code;
    $fp = @fopen($counterFile, 'c+');
    if ($fp && flock($fp, LOCK_EX)) {
        $rawJson = stream_get_contents($fp);
        $counters = json_decode($rawJson ?: '{}', true);
        if (!is_array($counters)) $counters = [];
        $seq = isset($counters[$key]) ? ((int)$counters[$key] + 1) : 1;
        $counters[$key] = $seq;
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($counters, JSON_PRETTY_PRINT));
        fflush($fp);
        flock($fp, LOCK_UN);
        fclose($fp);
        return sprintf('VMF-%s-%s-%05d', $year, $code, $seq);
    }
    if ($fp) fclose($fp);
    return sprintf('VMF-%s-%s-%05d', $year, $code, 1);
}

$docket = nextVmfReference(__DIR__, $year, $rawCode);
$subject = preg_replace('/VMF-\d{4}-[A-Z0-9-]+$/', $docket, $subject);

$skipKeys = ['_subject', '_replyto', '_template', 'Channel', 'Channel_Code', 'Reference_Number'];
$rowsHtml = '';
foreach ($data as $key => $val) {
    if (in_array($key, $skipKeys, true)) continue;
    $label = htmlspecialchars(str_replace('_', ' ', $key), ENT_QUOTES, 'UTF-8');
    $value = nl2br(htmlspecialchars((string)$val, ENT_QUOTES, 'UTF-8'));
    $rowsHtml .= "
      <tr>
        <td style=\"padding: 12px 16px; border-bottom: 1px solid #E2E8F0; width: 36%; font-weight: 700; color: #05244F; background: #F8FAFC; font-size: 13px; vertical-align: top;\">{$label}</td>
        <td style=\"padding: 12px 16px; border-bottom: 1px solid #E2E8F0; color: #1E293B; font-size: 13.5px; line-height: 1.55; vertical-align: top;\">{$value}</td>
      </tr>";
}

$htmlBody = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>{$subject}</title>
</head>
<body style="margin: 0; padding: 0; background-color: #F1F5F9; font-family: 'Segoe UI', Arial, Helvetica, sans-serif; color: #0F172A;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color: #F1F5F9; padding: 28px 14px;">
    <tr>
      <td align="center">
        <table role="presentation" width="620" cellspacing="0" cellpadding="0" style="max-width: 620px; width: 100%; background: #FFFFFF; border-radius: 16px; overflow: hidden; border: 1px solid #E2E8F0; box-shadow: 0 10px 28px rgba(5, 36, 79, 0.08);">
          <tr>
            <td style="background: linear-gradient(135deg, #05244F 0%, #0A3775 100%); padding: 24px 28px; color: #FFFFFF;">
              <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
                <tr>
                  <td>
                    <div style="font-size: 11px; text-transform: uppercase; letter-spacing: 0.08em; color: #7BB638; font-weight: 700; margin-bottom: 4px;">VMF Finance Limited &bull; RBI Registered NBFC-ICC</div>
                    <h1 style="margin: 0; font-size: 20px; font-weight: 800; color: #FFFFFF; letter-spacing: -0.02em;">New Customer Enquiry Received</h1>
                  </td>
                  <td align="right" style="vertical-align: top;">
                    <span style="display: inline-block; background: rgba(123, 182, 56, 0.18); border: 1px solid rgba(123, 182, 56, 0.45); color: #A7F3D0; font-size: 11px; font-weight: 700; padding: 5px 10px; border-radius: 999px;">{$channel}</span>
                  </td>
                </tr>
              </table>
            </td>
          </tr>
          <tr>
            <td style="background: #F0FDF4; border-bottom: 1px solid #BBF7D0; padding: 14px 28px;">
              <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
                <tr>
                  <td style="font-size: 13px; color: #166534;">
                    <strong>Reference Number:</strong> <span style="font-family: monospace; font-size: 13.5px; font-weight: 700;">{$docket}</span>
                  </td>
                  <td align="right" style="font-size: 12px; color: #15803D;">
                    {$submittedAt}
                  </td>
                </tr>
              </table>
            </td>
          </tr>
          <tr>
            <td style="padding: 24px 28px;">
              <p style="margin: 0 0 16px 0; font-size: 14px; color: #475569; line-height: 1.55;">
                A new enquiry has been submitted through <strong>vmffinance.com</strong>. Full details are below:
              </p>
              <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border: 1px solid #E2E8F0; border-radius: 10px; overflow: hidden; border-collapse: collapse;">
                {$rowsHtml}
              </table>
            </td>
          </tr>
          <tr>
            <td style="background: #F8FAFC; border-top: 1px solid #E2E8F0; padding: 16px 28px; font-size: 12px; color: #64748B; line-height: 1.55;">
              <strong style="color: #05244F;">VMF Finance Limited</strong> &bull; Plot No 754, 1st Floor, DBK Heights, Road No-38, Sri Swamy Ayyappa Society, Hyderabad, Telangana 500081.<br>
              Hit <strong>Reply</strong> to respond directly to <span style="color: #05244F;">{$replyTo}</span>.
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
HTML;

function smtpRead($fp) {
    $resp = '';
    while ($line = fgets($fp, 515)) {
        $resp .= $line;
        if (isset($line[3]) && $line[3] === ' ') break;
    }
    return $resp;
}

function smtpCmd($fp, $cmd, $expectCode, $redact = false) {
    fwrite($fp, $cmd . "\r\n");
    $resp = smtpRead($fp);
    if (substr($resp, 0, 3) !== (string)$expectCode) {
        $label = $redact ? '[REDACTED]' : $cmd;
        throw new RuntimeException("SMTP error after [$label]: $resp");
    }
    return $resp;
}

function sendViaMicrosoftGraph($tenantId, $clientId, $clientSecret, $fromUser, $toEmail, $replyTo, $subject, $htmlBody) {
    $tokenUrl = "https://login.microsoftonline.com/" . rawurlencode($tenantId) . "/oauth2/v2.0/token";
    $tokenBody = http_build_query([
        'client_id' => $clientId,
        'client_secret' => $clientSecret,
        'scope' => 'https://graph.microsoft.com/.default',
        'grant_type' => 'client_credentials'
    ]);

    $ch = curl_init($tokenUrl);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $tokenBody,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded']
    ]);
    $tokenResp = curl_exec($ch);
    $tokenCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $tokenData = json_decode((string)$tokenResp, true);
    if ($tokenCode !== 200 || empty($tokenData['access_token'])) {
        $err = $tokenData['error_description'] ?? ('HTTP ' . $tokenCode);
        throw new RuntimeException('Graph token error: ' . $err);
    }

    $sendUrl = "https://graph.microsoft.com/v1.0/users/" . rawurlencode($fromUser) . "/sendMail";
    $mailPayload = json_encode([
        'message' => [
            'subject' => $subject,
            'body' => [
                'contentType' => 'HTML',
                'content' => $htmlBody
            ],
            'toRecipients' => [
                ['emailAddress' => ['address' => $toEmail]]
            ],
            'replyTo' => [
                ['emailAddress' => ['address' => $replyTo]]
            ]
        ],
        'saveToSentItems' => true
    ]);

    $ch = curl_init($sendUrl);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $mailPayload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $tokenData['access_token'],
            'Content-Type: application/json'
        ]
    ]);
    $sendResp = curl_exec($ch);
    $sendCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($sendCode < 200 || $sendCode >= 300) {
        $errData = json_decode((string)$sendResp, true);
        $errMsg = $errData['error']['message'] ?? ('HTTP ' . $sendCode . ' ' . $sendResp);
        throw new RuntimeException('Graph sendMail error: ' . $errMsg);
    }
}

$graphError = '';
if ($graphTenant && $graphClient && $graphSecret && function_exists('curl_init')) {
    try {
        sendViaMicrosoftGraph($graphTenant, $graphClient, $graphSecret, $smtpUser, $toEmail, $replyTo, $subject, $htmlBody);
        echo json_encode(['success' => true, 'docket' => $docket, 'transport' => 'microsoft_graph']);
        exit;
    } catch (Throwable $ge) {
        $graphError = $ge->getMessage();
    }
}

try {
    $fp = stream_socket_client("tcp://{$smtpHost}:{$smtpPort}", $errno, $errstr, 15);
    if (!$fp) {
        throw new RuntimeException("Connect failed: $errstr ($errno)");
    }
    stream_set_timeout($fp, 15);

    $greeting = smtpRead($fp);
    if (substr($greeting, 0, 3) !== '220') {
        throw new RuntimeException("Unexpected greeting: $greeting");
    }

    smtpCmd($fp, 'EHLO vmffinance.com', 250);
    smtpCmd($fp, 'STARTTLS', 220);

    if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
        throw new RuntimeException('TLS negotiation failed');
    }

    smtpCmd($fp, 'EHLO vmffinance.com', 250);
    smtpCmd($fp, 'AUTH LOGIN', 334);
    smtpCmd($fp, base64_encode($smtpUser), 334, true);
    smtpCmd($fp, base64_encode($smtpPass), 235, true);

    smtpCmd($fp, "MAIL FROM:<{$smtpUser}>", 250);
    smtpCmd($fp, "RCPT TO:<{$toEmail}>", 250);
    smtpCmd($fp, 'DATA', 354);

    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $msgHeaders = [
        "Date: " . date('r'),
        "From: VMF Finance Website <{$smtpUser}>",
        "To: VMF Finance <{$toEmail}>",
        "Reply-To: {$replyTo}",
        "Subject: {$encodedSubject}",
        "MIME-Version: 1.0",
        "Content-Type: text/html; charset=UTF-8",
        "Content-Transfer-Encoding: base64"
    ];

    $encodedBody = chunk_split(base64_encode($htmlBody));
    $payload = implode("\r\n", $msgHeaders) . "\r\n\r\n" . $encodedBody . "\r\n.";
    smtpCmd($fp, $payload, 250);
    smtpCmd($fp, 'QUIT', 221);
    fclose($fp);

    echo json_encode(['success' => true, 'docket' => $docket, 'transport' => 'smtp']);
} catch (Throwable $e) {
    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $fromAddr = 'noreply@vmffinance.com';
    $mailHeaders = implode("\r\n", [
        "From: VMF Finance Website <{$fromAddr}>",
        "Reply-To: {$replyTo}",
        "MIME-Version: 1.0",
        "Content-Type: text/html; charset=UTF-8",
        "X-Mailer: PHP/" . phpversion()
    ]);

    if (@mail($toEmail, $encodedSubject, $htmlBody, $mailHeaders, "-f{$fromAddr}")) {
        echo json_encode(['success' => true, 'docket' => $docket, 'transport' => 'sendmail']);
    } else {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}
