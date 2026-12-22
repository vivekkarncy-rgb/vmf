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

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid JSON payload']);
    exit;
}

$to = 'info@vmffinance.com';
$subject = isset($data['_subject']) ? strip_tags(trim($data['_subject'])) : 'New VMF Finance Enquiry';
$replyTo = isset($data['_replyto']) && filter_var($data['_replyto'], FILTER_VALIDATE_EMAIL)
    ? $data['_replyto']
    : 'info@vmffinance.com';
$channel = isset($data['Channel']) ? htmlspecialchars($data['Channel'], ENT_QUOTES, 'UTF-8') : 'Website Enquiry';
$docket = isset($data['Reference_Docket']) ? htmlspecialchars($data['Reference_Docket'], ENT_QUOTES, 'UTF-8') : ('VMF-' . date('Y') . '-' . rand(1000, 9999));

date_default_timezone_set('Asia/Kolkata');
$submittedAt = date('d M Y, h:i A') . ' IST';

$skipKeys = ['_subject', '_replyto', '_template', 'Channel', 'Reference_Docket'];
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
          <!-- Header -->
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

          <!-- Docket Strip -->
          <tr>
            <td style="background: #F0FDF4; border-bottom: 1px solid #BBF7D0; padding: 14px 28px;">
              <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
                <tr>
                  <td style="font-size: 13px; color: #166534;">
                    <strong>Reference Docket:</strong> <span style="font-family: monospace; font-size: 13.5px; font-weight: 700;">{$docket}</span>
                  </td>
                  <td align="right" style="font-size: 12px; color: #15803D;">
                    {$submittedAt}
                  </td>
                </tr>
              </table>
            </td>
          </tr>

          <!-- Details Table -->
          <tr>
            <td style="padding: 24px 28px;">
              <p style="margin: 0 0 16px 0; font-size: 14px; color: #475569; line-height: 1.55;">
                A new financing enquiry has been submitted through <strong>vmffinance.com</strong>. Full details are below:
              </p>
              <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border: 1px solid #E2E8F0; border-radius: 10px; overflow: hidden; border-collapse: collapse;">
                {$rowsHtml}
              </table>
            </td>
          </tr>

          <!-- Footer -->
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

$headers = [
    'MIME-Version: 1.0',
    'Content-Type: text/html; charset=UTF-8',
    'From: VMF Finance Website <noreply@vmffinance.com>',
    'Reply-To: ' . $replyTo,
    'X-Mailer: PHP/' . phpversion()
];

$sent = @mail($to, $subject, $htmlBody, implode("\r\n", $headers));

if ($sent) {
    echo json_encode(['success' => true, 'docket' => $docket]);
} else {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Mail server rejected message']);
}
