<?php
/**
 * WhatsApp through the Meta WhatsApp Cloud API (Admin → Hospital settings: access token, phone number ID and the
 * approved authentication template). Until those are filled in, sign-in codes go by SMS through the SMS gateway.
 * The code itself is never written to the message log.
 */

function whatsapp_ready(): bool
{
    return setting('wa_token') !== '' && setting('wa_phone_id') !== '' && setting('wa_template') !== '';
}

/** Sign-in codes go as a normal SMS unless Hospital settings chooses WhatsApp (and WhatsApp is set up) */
function login_code_by_whatsapp(): bool
{
    return setting('otp_channel', 'sms') === 'whatsapp' && whatsapp_ready();
}

/**
 * Send a 6-digit sign-in code to a patient's mobile: a normal SMS, or WhatsApp when chosen (falls back to SMS).
 * @return array ['ok' => bool, 'via' => 'whatsapp'|'sms'|'none', 'response' => string]
 */
function send_login_code(string $phone, string $code): array
{
    $number = sms_number($phone);
    if (!$number) return ['ok' => false, 'via' => 'none', 'response' => 'Invalid phone number'];
    if (login_code_by_whatsapp()) {
        $url = 'https://graph.facebook.com/v21.0/' . rawurlencode(setting('wa_phone_id')) . '/messages';
        $body = json_encode([
            'messaging_product' => 'whatsapp',
            'to' => $number,
            'type' => 'template',
            'template' => [
                'name' => setting('wa_template'),
                'language' => ['code' => setting('wa_lang', 'en') ?: 'en'],
                // An authentication template: the code in the body and on its "Copy code" button
                'components' => [
                    ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $code]]],
                    ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => $code]]],
                ],
            ],
        ]);
        $res = http_request('POST', $url, ['Authorization: Bearer ' . setting('wa_token')], $body, 'application/json');
        $json = json_decode($res['body'] ?? '', true);
        $ok = $res['code'] >= 200 && $res['code'] < 300 && !empty($json['messages'][0]['id']);
        sms_log(null, $number, 'wa_login_code', 'WhatsApp sign-in code (not stored)', $ok ? 'sent' : 'failed', mb_substr(trim(($res['error'] ?? '') . ' ' . ($res['body'] ?? '')), 0, 500));
        if ($ok) return ['ok' => true, 'via' => 'whatsapp', 'response' => ''];
    }
    if (setting('sms_provider', 'off') === 'off') return ['ok' => false, 'via' => 'none', 'response' => 'Neither WhatsApp nor SMS is set up'];
    $r = send_sms($phone, "Your " . setting('hospital_name') . " sign-in code is $code. It expires in 5 minutes. Do not share it.", 'login_code');
    // send_sms() logged the text with the code: blank it out of the log
    db()->prepare("UPDATE sms_log SET message = 'SMS sign-in code (not stored)' WHERE kind = 'login_code' AND message LIKE ?")->execute(['%code is ' . $code . '%']);
    return ['ok' => $r['ok'], 'via' => 'sms', 'response' => $r['response']];
}
